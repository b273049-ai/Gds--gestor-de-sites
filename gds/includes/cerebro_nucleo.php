<?php
// ============================================================
// CÉREBRO + JARVIS — NÚCLEO (migração 61)
//   • Fila única de tarefas (cerebro_tarefas): o Cérebro cria, o Jarvis executa, o engenheiro (Claude Code)
//     e o dono recebem o que é deles. Estados com registro (cerebro_tarefa_log), trava contra execução dupla,
//     retentativa com espera e recuperação de tarefa interrompida.
//   • Memória compartilhada (cerebro_conhecimento): fato, hipótese, conclusão, preferência…, com fonte, confiança,
//     validade e versões. Nada de conversa vira conhecimento sozinho: entra só o que alguém salvou de propósito
//     (o dono pelo Jarvis, ou uma rotina com evidência).
//   • Controles do dono: pausar o Cérebro, pausar as rotinas automáticas do Jarvis e parada de emergência.
//     Os controles e limites só mudam pela tela do admin; nenhuma tarefa ou IA consegue alterá-los.
// Nada aqui derruba página: sem tabela, as funções devolvem vazio.
// ============================================================
require_once __DIR__ . '/cerebro.php';

const CEREBRO_ESTADOS = ['nova', 'em_andamento', 'aguardando_aprovacao', 'pausada', 'concluida', 'falhou', 'cancelada'];
const CEREBRO_ESTADOS_ABERTOS = ['nova', 'em_andamento', 'aguardando_aprovacao', 'pausada'];
const CEREBRO_DESTINOS = ['jarvis', 'cerebro', 'engenheiro', 'dono'];
const CEREBRO_ATORES = ['dono', 'jarvis', 'cerebro', 'engenheiro', 'sistema'];
// Prioridade-base por área: segurança e dados sempre na frente; vendas nunca passam por cima delas.
const CEREBRO_AREAS = ['seguranca' => 95, 'dados' => 85, 'clientes' => 70, 'financeiro' => 65, 'operacao' => 55, 'comercial' => 50, 'produto' => 40, 'aprendizado' => 30];
const CEREBRO_CATEGORIAS = ['comercial', 'produto', 'engenharia', 'seguranca', 'cliente', 'operacao', 'preferencia', 'geral'];
const CEREBRO_TIPOS_CONH = ['fato', 'hipotese', 'conclusao', 'preferencia', 'procedimento', 'limitacao', 'decisao', 'erro'];
const CEREBRO_TRAVA_MIN = 10;   // minutos que um executor tem antes de a tarefa voltar para a fila

// Configurações que SÓ o dono muda (tela do admin). cerebro_aplicar_config() já recusa tudo fora da lista
// permitida; esta lista existe para a tela e para o teste que garante que nenhuma rotina as altera.
const CEREBRO_CONFIG_DO_DONO = ['cerebro_pausado', 'jarvis_auto_pausado', 'cerebro_emergencia', 'ia_teto_mensal', 'ia_provider', 'ia_provider_reserva', 'mkt_preco'];

function nucleo_pronto() {
    static $ok = null;
    if ($ok !== null) return $ok;
    global $pdo;
    try { $ok = (bool)$pdo->query("SELECT to_regclass('public.cerebro_tarefas') IS NOT NULL AND to_regclass('public.cerebro_conhecimento') IS NOT NULL")->fetchColumn(); }
    catch (Throwable $e) { $ok = false; }
    return $ok;
}

// ---------- controles do dono ----------
function cerebro_pausado() { return get_config('cerebro_pausado', '0') === '1' || cerebro_emergencia(); }
function jarvis_auto_pausado() { return get_config('jarvis_auto_pausado', '0') === '1' || cerebro_emergencia(); }
function cerebro_emergencia() { return get_config('cerebro_emergencia', '0') === '1'; }

// Só chamada pela tela do admin e pelo comando de voz do dono (pausar é sempre seguro; retomar é só pela tela)
function cerebro_controle($o_que, $ligar, $ator = 'dono') {
    $mapa = ['cerebro' => 'cerebro_pausado', 'jarvis' => 'jarvis_auto_pausado', 'emergencia' => 'cerebro_emergencia'];
    if (!isset($mapa[$o_que])) return false;
    set_config($mapa[$o_que], $ligar ? '1' : '0');
    if ($o_que === 'emergencia' && $ligar && function_exists('prosp_piloto_pausar')) {
        try { prosp_piloto_pausar('Parada de emergência acionada pelo dono.'); } catch (Throwable $e) {}
    }
    $txt = [
        'cerebro' => $ligar ? 'Cérebro pausado' : 'Cérebro retomado',
        'jarvis' => $ligar ? 'Rotinas automáticas do Jarvis pausadas' : 'Rotinas automáticas do Jarvis retomadas',
        'emergencia' => $ligar ? 'Parada de emergência acionada' : 'Parada de emergência desligada',
    ][$o_que];
    $txt .= $ator === 'dono' ? ' pelo dono' : '';
    if (function_exists('jarvis_registrar')) jarvis_registrar('controle', $txt . '.', 'feito');
    cerebro_registrar('controle', ['ator' => $ator === 'dono' ? 'dono' : 'sistema', 'meta' => ['o_que' => $o_que, 'ligado' => $ligar ? 1 : 0]]);
    return true;
}

// ---------- fila de tarefas ----------
function cerebro_prioridade($area, $ajuste = 0) {
    return max(0, min(100, (CEREBRO_AREAS[$area] ?? 50) + (int)$ajuste));
}

function cerebro_tarefa_log($id, $de, $para, $ator = 'sistema', $nota = '') {
    global $pdo;
    try {
        $pdo->prepare("INSERT INTO cerebro_tarefa_log (tarefa_id, de, para, ator, nota) VALUES (?,?,?,?,?)")
            ->execute([(int)$id, $de, $para, in_array($ator, CEREBRO_ATORES, true) ? $ator : 'sistema', $nota !== '' ? mb_substr($nota, 0, 2000) : null]);
    } catch (Throwable $e) {}
}

// Cria uma tarefa. Com $chave, a mesma tarefa aberta não é criada duas vezes (devolve o id da existente).
function cerebro_tarefa_criar($tipo, $titulo, $o = []) {
    if (!nucleo_pronto()) return null;
    global $pdo;
    $area = array_key_exists($o['area'] ?? '', CEREBRO_AREAS) ? $o['area'] : 'operacao';
    $destino = in_array($o['destino'] ?? '', CEREBRO_DESTINOS, true) ? $o['destino'] : 'jarvis';
    $origem = in_array($o['origem'] ?? '', CEREBRO_ATORES, true) ? $o['origem'] : 'cerebro';
    $estado = ($o['estado'] ?? '') === 'aguardando_aprovacao' ? 'aguardando_aprovacao' : 'nova';
    $chave = isset($o['chave']) ? mb_substr((string)$o['chave'], 0, 160) : null;
    // Chave com período (rotina por hora/dia, aviso do dia): já feita neste período = não repete.
    // Antes a trava só olhava tarefas abertas e a rotina era recriada a cada volta do cron (≈290 por dia).
    if ($chave !== null && !empty($o['uma_vez'])) {
        $ja = $pdo->prepare("SELECT id FROM cerebro_tarefas WHERE chave=? ORDER BY id DESC LIMIT 1");
        $ja->execute([$chave]);
        if ($id = $ja->fetchColumn()) return (int)$id;
    }
    $dados = isset($o['dados']) ? json_encode($o['dados'], JSON_UNESCAPED_UNICODE) : null;
    try {
        $st = $pdo->prepare("INSERT INTO cerebro_tarefas (chave, tipo, titulo, origem, destino, area, prioridade, estado, dados, max_tentativas, pai_id)
            VALUES (?,?,?,?,?,?,?,?,?,?,?)
            ON CONFLICT (chave) WHERE estado IN ('nova','em_andamento','aguardando_aprovacao','pausada') DO NOTHING RETURNING id");
        $st->execute([$chave, mb_substr($tipo, 0, 40), mb_substr($titulo, 0, 300), $origem, $destino, $area,
            cerebro_prioridade($area, $o['ajuste'] ?? 0), $estado, $dados, max(1, min(10, (int)($o['max_tentativas'] ?? 3))), isset($o['pai_id']) ? (int)$o['pai_id'] : null]);
        $id = $st->fetchColumn();
        if ($id) { cerebro_tarefa_log($id, null, $estado, $origem, 'Criada.'); return (int)$id; }
        if ($chave === null) return null;
        $ex = $pdo->prepare("SELECT id FROM cerebro_tarefas WHERE chave=? AND estado IN ('nova','em_andamento','aguardando_aprovacao','pausada') LIMIT 1");
        $ex->execute([$chave]);
        return (int)$ex->fetchColumn() ?: null;
    } catch (Throwable $e) { return null; }
}

// Muda o estado verificando o estado atual (sem corrida: o UPDATE só vale se o estado ainda for o esperado)
function cerebro_tarefa_mudar($id, array $de, $para, $ator = 'sistema', $nota = '', $extra = []) {
    if (!nucleo_pronto() || !in_array($para, CEREBRO_ESTADOS, true)) return false;
    global $pdo;
    $sets = ['estado = ?', 'atualizado_em = NOW()'];
    $args = [$para];
    if (in_array($para, ['concluida', 'falhou', 'cancelada'], true)) $sets[] = 'concluida_em = NOW()';
    if ($para !== 'em_andamento') $sets[] = 'travada_ate = NULL';
    foreach (['resultado' => 'json', 'evidencia' => 'txt', 'erro' => 'txt', 'prioridade' => 'int'] as $c => $t) {
        if (!array_key_exists($c, $extra)) continue;
        $sets[] = "$c = ?";
        $args[] = $t === 'json' ? json_encode($extra[$c], JSON_UNESCAPED_UNICODE) : ($t === 'int' ? max(0, min(100, (int)$extra[$c])) : mb_substr((string)$extra[$c], 0, 4000));
    }
    try {
        // Compara-e-troca: lê o estado atual e só muda se ele ainda for o mesmo (o registro guarda o estado real de antes)
        $atual = $pdo->prepare("SELECT estado FROM cerebro_tarefas WHERE id = ?");
        $atual->execute([(int)$id]);
        $antes = (string)$atual->fetchColumn();
        if ($antes === '' || !in_array($antes, $de, true)) return false;
        $st = $pdo->prepare("UPDATE cerebro_tarefas SET " . implode(', ', $sets) . " WHERE id = ? AND estado = ? RETURNING id");
        $st->execute(array_merge($args, [(int)$id, $antes]));
        if (!$st->fetchColumn()) return false;
    } catch (Throwable $e) { return false; }
    cerebro_tarefa_log($id, $antes, $para, $ator, $nota);
    return true;
}

// Pega até $n tarefas de um destino, por prioridade, travando cada uma (SKIP LOCKED: dois executores nunca pegam a mesma)
function cerebro_tarefa_pegar($destino, $n = 3, $tipos = null) {
    if (!nucleo_pronto() || !in_array($destino, CEREBRO_DESTINOS, true)) return [];
    global $pdo;
    $filtroTipo = '';
    $args = [$destino];
    if ($tipos) { $filtroTipo = ' AND tipo IN (' . implode(',', array_fill(0, count($tipos), '?')) . ')'; $args = array_merge($args, array_values($tipos)); }
    $args[] = max(1, min(20, (int)$n));
    try {
        $st = $pdo->prepare("UPDATE cerebro_tarefas SET estado = 'em_andamento', tentativas = tentativas + 1, travada_ate = NOW() + INTERVAL '" . CEREBRO_TRAVA_MIN . " minutes', atualizado_em = NOW()
            WHERE id IN (SELECT id FROM cerebro_tarefas WHERE destino = ? AND estado = 'nova' AND (tentar_apos IS NULL OR tentar_apos <= NOW())$filtroTipo
                         ORDER BY prioridade DESC, id LIMIT ? FOR UPDATE SKIP LOCKED)
            RETURNING *");
        $st->execute($args);
        $r = $st->fetchAll();
        usort($r, fn($a, $b) => [$b['prioridade'], $a['id']] <=> [$a['prioridade'], $b['id']]);
        foreach ($r as $t) cerebro_tarefa_log($t['id'], 'nova', 'em_andamento', $destino === 'engenheiro' ? 'engenheiro' : 'jarvis', 'Tentativa ' . $t['tentativas'] . '.');
        return $r;
    } catch (Throwable $e) { return []; }
}

function cerebro_tarefa_concluir($id, $resultado, $evidencia = '', $ator = 'jarvis') {
    return cerebro_tarefa_mudar($id, ['em_andamento'], 'concluida', $ator, 'Concluída.', ['resultado' => $resultado, 'evidencia' => $evidencia]);
}

// Falha: volta para a fila com espera crescente (2, 4, 8… min) até o limite de tentativas; depois fica 'falhou'
function cerebro_tarefa_falhar($id, $erro, $ator = 'jarvis') {
    if (!nucleo_pronto()) return false;
    global $pdo;
    $t = cerebro_q("SELECT tentativas, max_tentativas FROM cerebro_tarefas WHERE id=? AND estado='em_andamento'", [(int)$id]);
    if (!$t) return false;
    if ((int)$t[0]['tentativas'] >= (int)$t[0]['max_tentativas']) {
        return cerebro_tarefa_mudar($id, ['em_andamento'], 'falhou', $ator, 'Falhou de vez: ' . $erro, ['erro' => $erro]);
    }
    $espera = 2 ** max(1, (int)$t[0]['tentativas']);
    if (!cerebro_tarefa_mudar($id, ['em_andamento'], 'nova', $ator, "Falhou; nova tentativa em $espera min: $erro", ['erro' => $erro])) return false;
    try { $pdo->prepare("UPDATE cerebro_tarefas SET tentar_apos = NOW() + (? || ' minutes')::interval WHERE id=?")->execute([(string)$espera, (int)$id]); } catch (Throwable $e) {}
    return true;
}

// Recuperação: tarefa travada além do prazo (executor caiu no meio) volta para a fila ou falha se esgotou
function cerebro_tarefas_recuperar() {
    if (!nucleo_pronto()) return 0;
    $n = 0;
    foreach (cerebro_q("SELECT id FROM cerebro_tarefas WHERE estado='em_andamento' AND travada_ate < NOW() LIMIT 50") as $t) {
        if (cerebro_tarefa_falhar($t['id'], 'Interrompida (o prazo da trava venceu sem resposta).', 'sistema')) $n++;
    }
    return $n;
}

// Ações do dono na tela: cancelar, pausar, retomar, aprovar (aguardando_aprovacao → nova), mudar prioridade
function cerebro_tarefa_acao_dono($id, $acao, $valor = null) {
    switch ($acao) {
        case 'cancelar': return cerebro_tarefa_mudar($id, ['nova', 'aguardando_aprovacao', 'pausada'], 'cancelada', 'dono', 'Cancelada pelo dono.');
        case 'pausar':   return cerebro_tarefa_mudar($id, ['nova', 'aguardando_aprovacao'], 'pausada', 'dono', 'Pausada pelo dono.');
        case 'retomar':  return cerebro_tarefa_mudar($id, ['pausada'], 'nova', 'dono', 'Retomada pelo dono.');
        case 'aprovar':  return cerebro_tarefa_mudar($id, ['aguardando_aprovacao'], 'nova', 'dono', 'Aprovada pelo dono.');
        case 'prioridade':
            $p = max(0, min(100, (int)$valor));
            $t = cerebro_q("SELECT estado FROM cerebro_tarefas WHERE id=?", [(int)$id]);
            if (!$t || !in_array($t[0]['estado'], CEREBRO_ESTADOS_ABERTOS, true)) return false;
            return cerebro_tarefa_mudar($id, [$t[0]['estado']], $t[0]['estado'], 'dono', "Prioridade alterada para $p.", ['prioridade' => $p]);
    }
    return false;
}

// ---------- memória compartilhada ----------
function cerebro_chave_texto($texto) {
    $t = mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string)$texto)));
    return 'txt:' . md5($t);
}

// Salva (ou atualiza com versão) um conhecimento. Texto igual de outra origem não duplica: vira nova versão.
function cerebro_conhecimento_salvar($texto, $o = []) {
    if (!nucleo_pronto()) return null;
    global $pdo;
    $texto = mb_substr(trim(strip_tags((string)$texto)), 0, 2000);
    if ($texto === '') return null;
    $chave = mb_substr((string)($o['chave'] ?? cerebro_chave_texto($texto)), 0, 160);
    $cat = in_array($o['categoria'] ?? '', CEREBRO_CATEGORIAS, true) ? $o['categoria'] : 'geral';
    $tipo = in_array($o['tipo'] ?? '', CEREBRO_TIPOS_CONH, true) ? $o['tipo'] : 'hipotese';
    $origem = in_array($o['origem'] ?? '', CEREBRO_ATORES, true) && ($o['origem'] ?? '') !== 'sistema' ? $o['origem'] : 'cerebro';
    $conf = max(0, min(100, (int)($o['confianca'] ?? ($origem === 'dono' ? 100 : 50))));
    $fonte = isset($o['fonte']) ? mb_substr((string)$o['fonte'], 0, 1000) : null;
    $validade = isset($o['valido_ate']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$o['valido_ate']) ? $o['valido_ate'] : null;
    $emp = isset($o['empresa_id']) ? (int)$o['empresa_id'] : null;
    try {
        $pdo->beginTransaction();
        $st = $pdo->prepare("SELECT * FROM cerebro_conhecimento WHERE chave=? FOR UPDATE");
        $st->execute([$chave]);
        $atual = $st->fetch();
        if (!$atual) {
            $ins = $pdo->prepare("INSERT INTO cerebro_conhecimento (chave, categoria, tipo, texto, fonte, confianca, origem, valido_ate, empresa_id) VALUES (?,?,?,?,?,?,?,?,?) RETURNING id");
            $ins->execute([$chave, $cat, $tipo, $texto, $fonte, $conf, $origem, $validade, $emp]);
            $id = (int)$ins->fetchColumn();
        } else {
            $id = (int)$atual['id'];
            // Mesmo texto com outros espaços/maiúsculas não é mudança; tipo, confiança ou situação diferentes são
            $mudou = cerebro_chave_texto($atual['texto']) !== cerebro_chave_texto($texto) || $atual['tipo'] !== $tipo || (int)$atual['confianca'] !== $conf || $atual['status'] !== 'ativo';
            if ($mudou) {
                cerebro_versao_guardar($atual, $o['motivo'] ?? 'Atualizado.', $origem);
                $pdo->prepare("UPDATE cerebro_conhecimento SET texto=?, tipo=?, categoria=?, confianca=?, fonte=COALESCE(?, fonte), valido_ate=?, status='ativo', versao=versao+1, origem=?, atualizado_em=NOW() WHERE id=?")
                    ->execute([$texto, $tipo, $cat, $conf, $fonte, $validade, $origem, $id]);
            } elseif ($validade !== null) {
                // Confirmado de novo sem mudança: só renova a validade (sem criar versão)
                $pdo->prepare("UPDATE cerebro_conhecimento SET valido_ate=GREATEST(COALESCE(valido_ate, ?::date), ?::date), fonte=COALESCE(?, fonte) WHERE id=?")->execute([$validade, $validade, $fonte, $id]);
            }
        }
        $pdo->commit();
        return $id;
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); return null; }
}

function cerebro_versao_guardar($linha, $motivo, $autor) {
    global $pdo;
    $pdo->prepare("INSERT INTO cerebro_conhecimento_versoes (conhecimento_id, versao, texto, tipo, confianca, status, fonte, motivo, autor) VALUES (?,?,?,?,?,?,?,?,?)")
        ->execute([(int)$linha['id'], (int)$linha['versao'], $linha['texto'], $linha['tipo'], (int)$linha['confianca'], $linha['status'], $linha['fonte'],
            mb_substr((string)$motivo, 0, 300), in_array($autor, CEREBRO_ATORES, true) ? $autor : 'sistema']);
}

// Muda o status (expirar, mandar revisar, reativar) guardando a versão anterior
function cerebro_conhecimento_status($idOuChave, $status, $motivo, $autor = 'dono') {
    if (!nucleo_pronto() || !in_array($status, ['ativo', 'revisar', 'expirado'], true)) return false;
    global $pdo;
    $campo = is_int($idOuChave) ? 'id' : 'chave';
    try {
        $pdo->beginTransaction();
        $st = $pdo->prepare("SELECT * FROM cerebro_conhecimento WHERE $campo=? FOR UPDATE");
        $st->execute([$idOuChave]);
        $l = $st->fetch();
        if (!$l || $l['status'] === $status) { $pdo->commit(); return (bool)$l; }
        cerebro_versao_guardar($l, $motivo, $autor);
        $pdo->prepare("UPDATE cerebro_conhecimento SET status=?, versao=versao+1, atualizado_em=NOW() WHERE id=?")->execute([$status, (int)$l['id']]);
        $pdo->commit();
        return true;
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); return false; }
}

// Recupera uma versão antiga (vira a atual; a atual vai para o histórico)
function cerebro_conhecimento_restaurar($id, $versao) {
    $v = cerebro_q("SELECT * FROM cerebro_conhecimento_versoes WHERE conhecimento_id=? AND versao=?", [(int)$id, (int)$versao]);
    $l = cerebro_q("SELECT chave, categoria, valido_ate FROM cerebro_conhecimento WHERE id=?", [(int)$id]);
    if (!$v || !$l) return false;
    return (bool)cerebro_conhecimento_salvar($v[0]['texto'], ['chave' => $l[0]['chave'], 'categoria' => $l[0]['categoria'], 'tipo' => $v[0]['tipo'],
        'confianca' => $v[0]['confianca'], 'origem' => 'dono', 'fonte' => $v[0]['fonte'], 'valido_ate' => $l[0]['valido_ate'], 'motivo' => "Restaurada a versão {$v[0]['versao']}."]);
}

// Conhecimento ativo e válido, para contexto do Jarvis e da IA (só da plataforma: nunca de uma empresa cliente).
// O que o dono disse ao Jarvis (jarvis_memoria:*) já entra pela memória do próprio Jarvis; aqui não repete.
function cerebro_conhecimento_contexto($limite = 10) {
    if (!nucleo_pronto()) return [];
    return array_map(fn($r) => $r['texto'] . ($r['tipo'] === 'hipotese' ? ' (hipótese, ainda não confirmada)' : ''),
        cerebro_q("SELECT texto, tipo FROM cerebro_conhecimento WHERE status='ativo' AND empresa_id IS NULL AND (valido_ate IS NULL OR valido_ate >= CURRENT_DATE)
                   AND chave NOT LIKE 'jarvis_memoria:%' AND confianca >= 60 ORDER BY confianca DESC, atualizado_em DESC LIMIT " . max(1, min(30, (int)$limite))));
}

// Rotina de higiene: o que passou da validade vai para "revisar" (não some: o dono decide)
function cerebro_conhecimento_revisar_vencidos() {
    $n = 0;
    foreach (cerebro_q("SELECT id FROM cerebro_conhecimento WHERE status='ativo' AND valido_ate < CURRENT_DATE LIMIT 100") as $r) {
        if (cerebro_conhecimento_status((int)$r['id'], 'revisar', 'Passou da validade.', 'cerebro')) $n++;
    }
    return $n;
}

// ---------- executores do Jarvis (lista fechada: tarefa de tipo desconhecido falha, nunca é "adivinhada") ----------
function cerebro_executores() {
    return [
        'saude_plataforma' => 'cerebro_exec_saude',
        'expirar_acoes' => 'cerebro_exec_expirar_acoes',
    ];
}

// Confere a saúde real da plataforma. Cada item tem evidência (de onde veio o número).
function cerebro_exec_saude($t) {
    global $pdo;
    $ach = [];
    $erroSchema = get_config('schema_erro', '');
    $ach[] = ['item' => 'banco', 'ok' => $erroSchema === '', 'detalhe' => $erroSchema === '' ? 'Banco na versão ' . get_config('schema_versao', '?') . ', sem erro de migração.' : 'Erro de migração: ' . mb_substr($erroSchema, 0, 200)];
    $prov = get_config('ia_provider', 'gemini'); $res = get_config('ia_provider_reserva', '');
    $ach[] = ['item' => 'ia', 'ok' => ia_configurada(), 'detalhe' => ia_configurada() ? 'IA principal: ' . ia_nome_provedor($prov) . ($res !== '' && ia_chave($res) !== '' ? '; reserva: ' . ia_nome_provedor($res) . '.' : '; sem IA reserva.') : 'Nenhuma IA configurada.'];
    $f = cerebro_q("SELECT COALESCE(SUM(chamadas),0)::int c, COALESCE(SUM(falhas),0)::int f FROM ia_uso WHERE dia >= CURRENT_DATE - 1");
    $c = (int)($f[0]['c'] ?? 0); $fa = (int)($f[0]['f'] ?? 0);
    $ach[] = ['item' => 'ia_falhas', 'ok' => $c < 10 || $fa / max(1, $c) < 0.3, 'detalhe' => "IA nas últimas 48 h: $c chamadas, $fa falhas (ia_uso)."];
    $ag = cerebro_q("SELECT COUNT(*)::int n, COALESCE(MIN(criado_em)::date::text,'') d FROM jarvis_acoes WHERE status='aguardando'");
    $nAg = (int)($ag[0]['n'] ?? 0);
    $ach[] = ['item' => 'aprovacoes', 'ok' => $nAg <= 30, 'detalhe' => "$nAg ação(ões) do Jarvis aguardando aprovação" . ($nAg ? ' (a mais antiga de ' . $ag[0]['d'] . ').' : '.')];
    $fal = cerebro_q("SELECT COUNT(*)::int n FROM cerebro_tarefas WHERE estado='falhou' AND concluida_em > NOW() - INTERVAL '24 hours'");
    $ach[] = ['item' => 'tarefas', 'ok' => (int)($fal[0]['n'] ?? 0) === 0, 'detalhe' => (int)($fal[0]['n'] ?? 0) . ' tarefa(s) do cérebro falharam nas últimas 24 h.'];
    if (function_exists('prosp_piloto_cfg')) {
        try { $pc = prosp_piloto_cfg(); $pausa = get_config('prosp_auto_pausa', ''); $ach[] = ['item' => 'piloto', 'ok' => true, 'detalhe' => 'Piloto da prospecção ' . (!empty($pc['ligado']) ? 'ligado' : 'desligado') . ($pausa !== '' ? ' (pausado: ' . mb_substr($pausa, 0, 120) . ')' : '') . '.']; } catch (Throwable $e) {}
    }
    $problemas = array_values(array_filter($ach, fn($a) => !$a['ok']));
    foreach ($problemas as $p) {
        // O mesmo problema ainda aberto (de outro dia) só ganha o texto novo: nada de um aviso repetido por dia
        $aberto = $pdo->prepare("SELECT id FROM cerebro_tarefas WHERE tipo='verificar' AND chave LIKE ? AND estado IN ('nova','em_andamento','aguardando_aprovacao','pausada') ORDER BY id DESC LIMIT 1");
        $aberto->execute(['verificar:' . $p['item'] . ':%']);
        if ($idAb = $aberto->fetchColumn()) {
            $pdo->prepare("UPDATE cerebro_tarefas SET titulo=?, atualizado_em=NOW() WHERE id=?")->execute([mb_substr('Verificar: ' . $p['detalhe'], 0, 300), (int)$idAb]);
            continue;
        }
        cerebro_tarefa_criar('verificar', 'Verificar: ' . $p['detalhe'], ['destino' => 'dono', 'area' => $p['item'] === 'banco' ? 'dados' : 'operacao',
            'chave' => 'verificar:' . $p['item'] . ':' . date('Y-m-d'), 'origem' => 'jarvis', 'pai_id' => (int)$t['id']]);
    }
    return ['resultado' => ['itens' => $ach, 'problemas' => count($problemas)],
        'evidencia' => 'configuracoes (schema_versao, schema_erro, ia_*), ia_uso, jarvis_acoes, cerebro_tarefas' . (function_exists('prosp_piloto_cfg') ? ', piloto' : '') . '.'];
}

// Decisão do dono (2026-12-08): sugestão do Jarvis aguardando há mais de 14 dias, ou substituída por uma mais nova
// do mesmo assunto, vira 'expirada' (não é apagada; continua no histórico).
function cerebro_exec_expirar_acoes($t) {
    global $pdo;
    $dias = max(7, (int)get_config('jarvis_acoes_validade_dias', '14'));
    $velhas = $pdo->exec("UPDATE jarvis_acoes SET status='expirada', resultado='Expirou: mais de $dias dias sem decisão.', decidido_em=NOW() WHERE status='aguardando' AND criado_em < NOW() - INTERVAL '$dias days'");
    $dup = $pdo->exec("UPDATE jarvis_acoes a SET status='expirada', resultado='Expirou: substituída por uma sugestão mais nova do mesmo assunto.', decidido_em=NOW()
        WHERE a.status='aguardando' AND a.ref_id IS NOT NULL AND EXISTS (SELECT 1 FROM jarvis_acoes b WHERE b.status='aguardando' AND b.tipo=a.tipo AND b.ref_id=a.ref_id AND b.id > a.id)");
    return ['resultado' => ['velhas' => (int)$velhas, 'substituidas' => (int)$dup, 'validade_dias' => $dias], 'evidencia' => 'UPDATE em jarvis_acoes (status aguardando → expirada).'];
}

// ---------- rotina (cron, a cada 5 min) ----------
// O Cérebro agenda o que é dele (por hora/dia, com chave: nunca duplica) e o Jarvis executa a fila dele,
// dentro de um orçamento de tempo, porque cada execução do cron tem no máximo ~120 s na hospedagem.
function cerebro_tarefas_rotina($segundos = 25) {
    if (!nucleo_pronto()) return ['tarefas' => 'sem banco'];
    if (cerebro_emergencia()) return ['tarefas' => 'parada de emergência'];
    $inicio = microtime(true);
    $res = ['recuperadas' => cerebro_tarefas_recuperar()];
    if (!cerebro_pausado()) {
        cerebro_tarefa_criar('saude_plataforma', 'Conferir a saúde da plataforma', ['area' => 'operacao', 'chave' => 'saude:' . date('Y-m-d-H'), 'uma_vez' => true]);
        cerebro_tarefa_criar('expirar_acoes', 'Expirar sugestões velhas do Jarvis', ['area' => 'operacao', 'ajuste' => -20, 'chave' => 'expirar_acoes:' . date('Y-m-d'), 'uma_vez' => true]);
        if (get_config('cerebro_conh_revisao_dia', '') !== date('Y-m-d')) { set_config('cerebro_conh_revisao_dia', date('Y-m-d')); $res['conhecimento_a_revisar'] = cerebro_conhecimento_revisar_vencidos(); }
    }
    if (jarvis_auto_pausado()) return $res + ['executadas' => 0, 'jarvis' => 'pausado'];
    $exec = cerebro_executores();
    $feitas = 0; $falhas = 0;
    while (microtime(true) - $inicio < $segundos) {
        $lote = cerebro_tarefa_pegar('jarvis', 1);
        if (!$lote) break;
        $t = $lote[0];
        $fn = $exec[$t['tipo']] ?? null;
        if (!$fn || !function_exists($fn)) {
            cerebro_tarefa_mudar($t['id'], ['em_andamento'], 'falhou', 'jarvis', 'Sem executor para o tipo "' . $t['tipo'] . '".', ['erro' => 'Tipo sem executor.']);
            $falhas++; continue;
        }
        try {
            $t['dados'] = json_decode((string)$t['dados'], true) ?: [];
            $r = $fn($t);
            cerebro_tarefa_concluir($t['id'], $r['resultado'] ?? $r, $r['evidencia'] ?? '');
            $feitas++;
        } catch (Throwable $e) {
            cerebro_tarefa_falhar($t['id'], mb_substr($e->getMessage(), 0, 300));
            $falhas++;
        }
    }
    return $res + ['executadas' => $feitas, 'falhas' => $falhas];
}

// Resumo para o Jarvis responder "o que o cérebro está fazendo?"
function cerebro_status_texto() {
    if (!nucleo_pronto()) return 'O núcleo do cérebro ainda não está no banco.';
    $c = []; foreach (cerebro_q("SELECT estado, COUNT(*)::int n FROM cerebro_tarefas GROUP BY 1") as $r) $c[$r['estado']] = $r['n'];
    $h = cerebro_q("SELECT COUNT(*)::int n FROM cerebro_tarefas WHERE estado='concluida' AND concluida_em > NOW() - INTERVAL '24 hours'");
    $k = cerebro_q("SELECT COUNT(*)::int n FROM cerebro_conhecimento WHERE status='ativo'");
    $estado = cerebro_emergencia() ? 'em parada de emergência' : (cerebro_pausado() ? 'pausado' : 'ativo');
    return "Cérebro $estado. Nas últimas 24 horas concluí " . (int)($h[0]['n'] ?? 0) . ' tarefa(s). Na fila: ' . (int)($c['nova'] ?? 0) . ' nova(s), '
        . (int)($c['aguardando_aprovacao'] ?? 0) . ' esperando sua aprovação e ' . (int)($c['falhou'] ?? 0) . ' com falha. Memória: ' . (int)($k[0]['n'] ?? 0) . ' conhecimento(s) ativo(s).';
}
