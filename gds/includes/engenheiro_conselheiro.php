<?php
// ============================================================
// ENGENHEIRO CONSELHEIRO (2026-12-09) — o Claude Code do dono ligado à plataforma, além da engenharia:
//   1) RETRATO: a cada execução (de hora em hora, com o PC ligado) ele lê eng_situacao(): leads esperando,
//      conversas recentes da vendedora, clientes em risco, sites com problema e alertas do Cérebro.
//   2) DICAS: devolve dicas (eng_receber_dicas). O SERVIDOR decide o destino de cada uma, nunca o engenheiro:
//        • mensagem para LEAD que já conversou: sai sozinha só se passar em TODAS as travas de eng_envio_seguro()
//          (decisão do dono: "executa o que é seguro sozinho"); senão vira aprovação;
//        • mensagem para CLIENTE (empresa), dica de design, de regra da vendedora ou geral: sempre aprovação;
//        • dica da vendedora aprovada vira orientação que a IA da vendedora passa a seguir (sem mexer em preço).
//   3) SITES: o dono pede um site (Cérebro → Controles); o engenheiro lê eng_site_dados(), monta o HTML pelo Padrão
//      GDS e entrega (eng_site_entregar). O site fica como VERSÃO (não vai para o ar): o dono vê a prévia e aprova.
// Quem responde os clientes na hora continua sendo a vendedora atual (Gemini/Groq): o plano do Claude do dono não
// pode ser usado como robô de atendimento a terceiros (termos de uso) e o agendamento roda de hora em hora.
// ============================================================
require_once __DIR__ . '/cerebro_nucleo.php';
require_once __DIR__ . '/jarvis_acoes.php';

const ENG_AUTO_POR_DIA = 10;            // mensagens que saem sozinhas por dia (as demais esperam aprovação)
const ENG_DICAS_POR_ENVIO = 20;
const ENG_TIPOS_DICA = ['mensagem', 'design', 'vendedora', 'regra', 'geral'];

function eng_q($sql, $args = []) { try { return cerebro_q($sql, $args); } catch (Throwable $e) { return []; } }
function eng_limpa($v, $n) { return mb_substr(trim(preg_replace('/[ \t]+/u', ' ', strip_tags((string)$v))), 0, $n); }

// Horário em que mensagem automática pode sair (padrão 8h–20h; o dono muda em Controles)
function eng_auto_horario() {
    $h = (string)get_config('eng_auto_horario', '8-20');
    return preg_match('/^(\d{1,2})-(\d{1,2})$/', $h, $m) && (int)$m[1] < (int)$m[2] && (int)$m[2] <= 24 ? [(int)$m[1], (int)$m[2]] : [8, 20];
}
function eng_auto_ligado() { return get_config('eng_auto_envio', '1') === '1'; }

// ---------- 1) Retrato da plataforma (só o necessário: sem telefone, e-mail nem dado de pagamento) ----------
function eng_situacao() {
    $leads = eng_q("SELECT p.id, p.nome, p.categoria, p.cidade, p.status, p.ia_intencao,
            (SELECT direcao FROM prospect_conversa c WHERE c.prospect_id = p.id ORDER BY c.criado_em DESC, c.id DESC LIMIT 1) AS ultima_direcao,
            (SELECT MAX(criado_em) FROM prospect_conversa c WHERE c.prospect_id = p.id) AS ultima_em
        FROM prospects p
        WHERE p.optout_em IS NULL AND COALESCE(p.status,'novo') NOT IN ('fechado','descartado','cliente')
          AND EXISTS (SELECT 1 FROM prospect_conversa c WHERE c.prospect_id = p.id AND c.direcao = 'in' AND c.criado_em > NOW() - INTERVAL '7 days')
        ORDER BY ultima_em DESC LIMIT 25");
    foreach ($leads as &$l) {
        $l['conversa'] = array_reverse(array_map(fn($c) => ['de' => $c['direcao'] === 'in' ? 'lead' : $c['autor'], 'texto' => mb_substr((string)$c['texto'], 0, 400), 'quando' => $c['criado_em']],
            eng_q("SELECT direcao, autor, texto, criado_em FROM prospect_conversa WHERE prospect_id = ? ORDER BY criado_em DESC, id DESC LIMIT 8", [(int)$l['id']])));
        $l['esperando_resposta'] = $l['ultima_direcao'] === 'in';
        $l['horas_sem_mensagem'] = $l['ultima_em'] ? (int)floor((time() - strtotime($l['ultima_em'])) / 3600) : null;
        unset($l['ultima_direcao']);
    }
    unset($l);
    $clientes = [];
    if (function_exists('intel_saude_empresas')) foreach (intel_saude_empresas(200) as $s) {
        if (!in_array($s['risco'] ?? '', ['alto', 'medio'], true)) continue;
        $clientes[] = ['empresa_id' => (int)$s['id'], 'nome' => $s['nome'], 'risco' => $s['risco'], 'problemas' => array_slice((array)($s['ruim'] ?? []), 0, 4), 'sugestoes' => array_slice((array)($s['sugestoes'] ?? []), 0, 3)];
        if (count($clientes) >= 20) break;
    }
    $sites = eng_q("SELECT e.id AS empresa_id, e.nome, e.slug, s.publicado, s.ia_modo_total, (s.banner_imagem IS NULL OR s.banner_imagem = '') AS sem_foto_topo,
            s.atualizado_em FROM empresas e JOIN sites s ON s.empresa_id = e.id WHERE e.status = 'ativo' ORDER BY s.atualizado_em ASC NULLS FIRST LIMIT 20");
    $alertas = eng_q("SELECT id, tipo, titulo, area, estado, criado_em FROM cerebro_tarefas WHERE estado IN ('nova','aguardando_aprovacao','falhou') AND destino <> 'engenheiro' ORDER BY prioridade DESC, id DESC LIMIT 15");
    $piloto = [];
    try { require_once __DIR__ . '/prospeccao_piloto.php'; $st = prosp_piloto_status(); $piloto = ['ligado' => !empty($st['ligado']), 'pausa' => $st['pausa'] ?? '', 'enviadas_hoje' => $st['hoje'] ?? null, 'saude' => $st['saude']['nivel'] ?? null]; } catch (Throwable $e) {}
    $pend = eng_q("SELECT tipo, titulo, criado_em FROM jarvis_acoes WHERE status = 'aguardando' ORDER BY id DESC LIMIT 15");
    return [
        'gerado_em' => date('c'),
        'leads_em_conversa' => $leads,
        'clientes_em_risco' => $clientes,
        'sites' => $sites,
        'alertas_do_cerebro' => $alertas,
        'piloto_prospeccao' => $piloto,
        'aprovacoes_esperando_o_dono' => $pend,
        'regras' => [
            'Dica de mensagem: mande tipo "mensagem" com prospect_id OU empresa_id e o texto. Nunca mande telefone: o servidor busca.',
            'Mensagem para lead sai sozinha só se o servidor achar seguro (conversou nos últimos 7 dias, sem mensagem há 24 h, sem pedido para parar, das ' . implode('h às ', eng_auto_horario()) . 'h, até ' . ENG_AUTO_POR_DIA . ' por dia, texto curto sem preço, desconto, promessa ou link). O resto vai para aprovação do dono.',
            'Nunca ofereça preço, desconto, prazo ou condição: isso é do dono. Identifique-se como assistente virtual quando for o primeiro contato; nunca finja ser pessoa.',
            'Dicas de design citam empresa_id; dicas da vendedora viram orientação depois que o dono aprova.',
        ],
    ];
}

// ---------- 2) Dicas ----------
// Trava de segurança das mensagens automáticas. Devolve [ok, motivo].
function eng_envio_seguro($p, $texto, $agora = null) {
    $agora = $agora ?? time();
    if (!eng_auto_ligado()) return [false, 'envio automático desligado em Controles'];
    if (cerebro_emergencia() || cerebro_pausado()) return [false, 'Cérebro pausado'];
    [$ini, $fim] = eng_auto_horario(); $h = (int)date('G', $agora);
    if ($h < $ini || $h >= $fim) return [false, "fora do horário ({$ini}h–{$fim}h)"];
    if (empty($p['whatsapp'])) return [false, 'lead sem WhatsApp'];
    if (!empty($p['optout_em']) || in_array($p['ia_intencao'] ?? '', ['nao_quer', 'parar'], true) || in_array($p['status'] ?? '', ['fechado', 'descartado', 'cliente'], true)) return [false, 'lead pediu para parar ou já encerrou'];
    $conv = eng_q("SELECT MAX(criado_em) FILTER (WHERE direcao = 'in') AS ultima_in, MAX(criado_em) AS ultima FROM prospect_conversa WHERE prospect_id = ?", [(int)$p['id']])[0] ?? [];
    if (empty($conv['ultima_in']) || strtotime($conv['ultima_in']) < $agora - 7 * 86400) return [false, 'o lead não conversou nos últimos 7 dias'];
    if (strtotime($conv['ultima']) > $agora - 24 * 3600) return [false, 'teve mensagem nas últimas 24 h'];
    if (eng_q("SELECT 1 FROM jarvis_acoes WHERE tipo = 'eng_msg' AND ref_id = ? AND status IN ('executada','manual') AND decidido_em > NOW() - INTERVAL '3 days' LIMIT 1", [(int)$p['id']])) return [false, 'já recebeu mensagem automática nos últimos 3 dias'];
    if ((int)(eng_q("SELECT COUNT(*) n FROM jarvis_acoes WHERE tipo = 'eng_msg' AND resultado LIKE 'Automática%' AND decidido_em::date = CURRENT_DATE")[0]['n'] ?? 0) >= ENG_AUTO_POR_DIA) return [false, 'limite de ' . ENG_AUTO_POR_DIA . ' automáticas por dia'];
    $t = jarvis_normalizar($texto);
    if (mb_strlen($texto) > 400) return [false, 'texto longo (mais de 400 caracteres)'];
    if (preg_match('#https?://|www\.|\.com\b|\.br\b#i', $texto)) return [false, 'tem link'];
    if (preg_match('/r\$|\d+\s*%|\d+[.,]\d{2}\b|reais|desconto|promoc|gratis|de graca|brinde|garant|prazo|parcel|condicao especial|so hoje|ultima chance/u', $t)) return [false, 'fala de preço, desconto, prazo ou promessa'];
    if (preg_match('/\b(sou (o|a) [a-z]+ em pessoa|sou humano|sou uma pessoa|nao sou (um )?robo)\b/u', $t)) return [false, 'se apresenta como pessoa'];
    return [true, ''];
}

function eng_receber_dicas($lista) {
    global $pdo;
    $out = ['recebidas' => 0, 'automaticas' => 0, 'para_aprovar' => 0, 'ignoradas' => 0, 'detalhes' => []];
    foreach (array_slice(is_array($lista) ? $lista : [], 0, ENG_DICAS_POR_ENVIO) as $d) {
        if (!is_array($d)) { $out['ignoradas']++; continue; }
        $tipo = in_array($d['tipo'] ?? '', ENG_TIPOS_DICA, true) ? $d['tipo'] : '';
        $titulo = eng_limpa($d['titulo'] ?? '', 200); $texto = eng_limpa($d['texto'] ?? '', 1500);
        if ($tipo === '' || $titulo === '' || $texto === '') { $out['ignoradas']++; $out['detalhes'][] = 'ignorada: tipo, título ou texto faltando'; continue; }
        $out['recebidas']++;
        $pid = (int)($d['prospect_id'] ?? 0); $eid = (int)($d['empresa_id'] ?? 0);
        $dia = date('Y-m-d'); $h = substr(md5($titulo . $texto), 0, 10);
        if ($tipo === 'mensagem' && $pid) {
            $p = eng_q("SELECT id, nome, whatsapp, status, optout_em, ia_intencao FROM prospects WHERE id = ?", [$pid])[0] ?? null;
            if (!$p) { $out['ignoradas']++; $out['detalhes'][] = "lead $pid não existe"; continue; }
            if (!ja_sugerir("eng:msg:$pid:$dia:$h", 'eng_msg', '🧠 ' . $titulo, $p['nome'], $p['whatsapp'], $texto, 'comercial.php?aba=pesquisa&id=' . $pid, $pid)) { $out['detalhes'][] = 'repetida: ' . $titulo; continue; }
            $aid = (int)$pdo->lastInsertId();
            [$ok, $motivo] = eng_envio_seguro($p, $texto);
            if ($ok) {
                $r = eng_enviar_lead($aid, $p, $texto);
                if ($r['ok']) { $out['automaticas']++; $out['detalhes'][] = "enviada sozinha para {$p['nome']}"; continue; }
                $motivo = 'o envio falhou (' . mb_substr((string)($r['erro'] ?? ''), 0, 80) . ')';
            }
            $pdo->prepare("UPDATE jarvis_acoes SET resultado = ? WHERE id = ? AND status = 'aguardando'")->execute(['Esperando você: ' . $motivo . '.', $aid]);
            $out['para_aprovar']++; $out['detalhes'][] = "para aprovar ({$p['nome']}): $motivo";
        } elseif ($tipo === 'mensagem' && $eid) {
            $e = eng_q("SELECT id, nome, whatsapp FROM empresas WHERE id = ?", [$eid])[0] ?? null;
            if (!$e) { $out['ignoradas']++; $out['detalhes'][] = "empresa $eid não existe"; continue; }
            if (ja_sugerir("eng:cli:$eid:$dia:$h", 'eng_msg', '🧠 ' . $titulo, $e['nome'], $e['whatsapp'], $texto, 'empresa_editar.php?id=' . $eid, null)) { $out['para_aprovar']++; $out['detalhes'][] = "para aprovar (cliente {$e['nome']}): mensagem para cliente sempre espera você"; }
        } elseif ($tipo === 'mensagem') {
            $out['ignoradas']++; $out['detalhes'][] = 'mensagem sem prospect_id nem empresa_id';
        } else {
            $alvo = $eid ? (eng_q("SELECT nome FROM empresas WHERE id = ?", [$eid])[0]['nome'] ?? '') : '';
            $link = $tipo === 'design' && $eid ? 'site_hub.php?empresa_id=' . $eid : 'cerebro.php?aba=memoria';
            $meta = $tipo . ($eid ? ':' . $eid : '');
            if (ja_sugerir("eng:dica:$dia:$h", 'eng_dica', '🧠 ' . ['design' => 'Design', 'vendedora' => 'Vendedora', 'regra' => 'Regra', 'geral' => 'Dica'][$tipo] . ': ' . $titulo, $alvo ?: $meta, null, $texto, $link, $eid ?: null)) {
                $pdo->prepare("UPDATE jarvis_acoes SET resultado = ? WHERE id = ?")->execute(['dica:' . $meta, (int)$pdo->lastInsertId()]);
                $out['para_aprovar']++;
            }
        }
    }
    if ($out['automaticas'] || $out['para_aprovar']) jarvis_registrar('engenheiro', "Dicas do engenheiro: {$out['automaticas']} mensagem(ns) enviada(s) sozinha(s), {$out['para_aprovar']} esperando você.", $out['para_aprovar'] ? 'aguardando' : 'feito');
    return $out;
}

// Envio automático pelo mesmo caminho da prospecção (fila, conversa registrada, histórico)
function eng_enviar_lead($acaoId, $p, $texto) {
    global $pdo;
    require_once __DIR__ . '/prospeccao_piloto.php';
    $trava = $pdo->prepare("UPDATE jarvis_acoes SET status = 'executando', decidido_em = NOW() WHERE id = ? AND status = 'aguardando'");
    $trava->execute([(int)$acaoId]);
    if (!$trava->rowCount()) return ['ok' => false, 'erro' => 'já processada'];
    $r = prosp_enviar_plataforma($p, $texto, 'prosp_humano');
    $pdo->prepare("UPDATE jarvis_acoes SET status = ?, resultado = ? WHERE id = ?")->execute([$r['ok'] ? 'executada' : 'aguardando', $r['ok'] ? 'Automática (segura): ' . (!empty($r['fila']) ? 'na fila do WhatsApp.' : 'enviada.') : null, (int)$acaoId]);
    if ($r['ok']) jarvis_registrar('engenheiro', 'Mensagem automática (segura) para ' . $p['nome'] . '.', 'feito');
    return $r;
}

// Aprovar uma dica que não é mensagem (chamado por jarvis_acao_aprovar)
function eng_dica_aprovar($a) {
    $meta = preg_match('/^dica:([a-z]+)(?::(\d+))?/', (string)$a['resultado'], $m) ? $m : [null, 'geral', null];
    $tipo = $meta[1]; $eid = (int)($meta[2] ?? 0);
    $titulo = preg_replace('/^🧠 [^:]+: /u', '', (string)$a['titulo']);
    if ($tipo === 'design' || $tipo === 'regra') {
        $tid = cerebro_tarefa_criar($tipo === 'design' ? 'design' : 'melhoria', $titulo, ['destino' => 'engenheiro', 'origem' => 'dono', 'area' => $tipo === 'design' ? 'produto' : 'operacao',
            'chave' => 'eng:dica:' . (int)$a['id'], 'dados' => ['descricao' => (string)$a['mensagem'], 'empresa_id' => $eid ?: null, 'aprovada_pelo_dono' => true]]);
        return ['ok' => (bool)$tid, 'status' => 'executada', 'res' => $tid ? "Virou a tarefa #$tid do engenheiro (ele faz num branch e pede o seu OK para publicar)." : 'Não consegui criar a tarefa.'];
    }
    $id = cerebro_conhecimento_salvar((string)$a['mensagem'], ['chave' => ($tipo === 'vendedora' ? 'vendedora:' : 'eng_dica:') . (int)$a['id'], 'categoria' => $tipo === 'vendedora' ? 'comercial' : 'geral',
        'tipo' => $tipo === 'vendedora' ? 'procedimento' : 'conclusao', 'origem' => 'dono', 'confianca' => 90, 'fonte' => 'Dica do engenheiro aprovada pelo dono']);
    return ['ok' => (bool)$id, 'status' => 'executada', 'res' => $id ? ($tipo === 'vendedora' ? 'Virou orientação da vendedora (ela já usa na próxima resposta).' : 'Guardada na memória do Cérebro.') : 'Não consegui guardar.'];
}

// Orientações aprovadas que a IA da vendedora segue (as regras fixas de preço continuam acima delas)
function eng_orientacoes_vendedora($limite = 6) {
    if (!nucleo_pronto()) return [];
    return array_column(eng_q("SELECT texto FROM cerebro_conhecimento WHERE status = 'ativo' AND chave LIKE 'vendedora:%' ORDER BY atualizado_em DESC LIMIT " . max(1, min(10, (int)$limite))), 'texto');
}

// ---------- 3) Sites feitos pelo engenheiro ----------
function eng_site_pedir($empresaId, $briefing) {
    $e = eng_q("SELECT id, nome FROM empresas WHERE id = ? AND status <> 'cancelado'", [(int)$empresaId])[0] ?? null;
    if (!$e) return ['ok' => false, 'erro' => 'Escolha uma empresa.'];
    $briefing = eng_limpa($briefing, 2000);
    $tid = cerebro_tarefa_criar('site', 'Site novo para ' . $e['nome'], ['destino' => 'engenheiro', 'origem' => 'dono', 'area' => 'produto', 'ajuste' => 10,
        'chave' => 'eng:site:' . (int)$e['id'], 'dados' => ['empresa_id' => (int)$e['id'], 'briefing' => $briefing]]);
    if (!$tid) return ['ok' => false, 'erro' => 'Não consegui criar o pedido.'];
    jarvis_registrar('engenheiro', 'Pediu ao engenheiro um site para ' . $e['nome'] . '.', 'aguardando');
    return ['ok' => true, 'tarefa_id' => $tid];
}

function eng_site_dados($t) {
    require_once __DIR__ . '/atendimento.php';
    require_once __DIR__ . '/ia_site_engine.php';
    $d = json_decode((string)$t['dados'], true) ?: [];
    $ctx = ia_contexto_empresa((int)($d['empresa_id'] ?? 0));
    if (!$ctx) return null;
    $modo = $ctx['atendimento']['modo'] ?? 'contato';
    $marc = ia_marcadores_do_modo($modo, $ctx);
    $atual = eng_q("SELECT html_gerado FROM sites WHERE empresa_id = ?", [(int)$ctx['id']])[0]['html_gerado'] ?? '';
    return ['empresa_id' => (int)$ctx['id'], 'nome' => $ctx['nome'], 'forma_de_atendimento' => $modo, 'briefing_do_dono' => (string)($d['briefing'] ?? ''), 'contexto' => ia_contexto_texto($ctx),
        'marcadores_obrigatorios' => array_values($marc), 'marcadores_disponiveis' => IA_MARCADORES, 'regras_tecnicas' => ia_regras_tecnicas(),
        'html_atual' => mb_substr((string)$atual, 0, 60000),
        'como_entregar' => 'Documento HTML completo (até </html>), em html_b64 (base64). Siga a skill padrao-gds do repositório. Os {{MARCADORES}} viram os componentes vivos (agendamento, serviços, contato…): use os obrigatórios. Sem script externo além dos liberados nas regras.'];
}

function eng_site_entregar($t, $html, $resumo) {
    global $pdo;
    require_once __DIR__ . '/ia_site_engine.php';
    $d = json_decode((string)$t['dados'], true) ?: [];
    $eid = (int)($d['empresa_id'] ?? 0);
    $dados = eng_site_dados($t);
    if (!$dados) return ['ok' => false, 'erro' => 'Empresa do pedido não existe mais.'];
    if (strlen($html) > 600000 || stripos($html, '</html>') === false || stripos($html, '<body') === false) return ['ok' => false, 'erro' => 'Mande um documento HTML completo (com <body> e </html>), até 600 KB.'];
    $html = ia_pos_processar_html($html, $dados['marcadores_obrigatorios']);
    $faltam = array_values(array_filter($dados['marcadores_obrigatorios'], fn($m) => !str_contains($html, $m)));
    if ($faltam) return ['ok' => false, 'erro' => 'Faltam marcadores: ' . implode(', ', $faltam)];
    $resumo = eng_limpa($resumo, 400) ?: 'Site feito pelo engenheiro';
    $vid = ia_salvar_versao($eid, $html, 'engenheiro', $resumo, null, ['tarefa_id' => (int)$t['id']]);
    $link = 'engenheiro_site.php?v=' . (int)$vid;
    ja_sugerir('eng:site:' . (int)$vid, 'eng_site', '🧱 Site novo para ' . $dados['nome'] . ' (feito pelo engenheiro)', $dados['nome'], null,
        $resumo . "\n\nAbra a prévia, confira no celular e aprove para colocar no ar. Recusar mantém o site atual.", $link, $vid);
    $pdo->prepare("UPDATE jarvis_acoes SET resultado = ? WHERE chave = ?")->execute(['site:' . $eid . ':' . (int)$vid, 'eng:site:' . (int)$vid]);
    cerebro_tarefa_mudar((int)$t['id'], ['em_andamento'], 'concluida', 'engenheiro', 'Site entregue como versão #' . (int)$vid . ' (esperando a aprovação do dono em Jarvis → Aprovações).');
    jarvis_registrar('engenheiro', 'Entregou o site de ' . $dados['nome'] . ' para você aprovar.', 'aguardando');
    return ['ok' => true, 'versao_id' => (int)$vid];
}

// Aprovar o site: aplica a versão (o que estava no ar fica no histórico de versões para voltar)
function eng_site_aprovar($a) {
    global $pdo;
    require_once __DIR__ . '/ia_site_engine.php';
    if (!preg_match('/^site:(\d+):(\d+)$/', (string)$a['resultado'], $m)) return ['ok' => false, 'status' => 'erro', 'res' => 'Pedido de site inválido.'];
    $v = eng_q("SELECT html FROM site_versoes WHERE id = ? AND empresa_id = ?", [(int)$m[2], (int)$m[1]])[0] ?? null;
    if (!$v) return ['ok' => false, 'status' => 'erro', 'res' => 'Versão não encontrada.'];
    ia_aplicar_html_no_site((int)$m[1], $v['html']);
    if (function_exists('gds_cache_invalidar')) gds_cache_invalidar((int)$m[1]);
    return ['ok' => true, 'status' => 'executada', 'res' => 'Site aplicado (versão #' . (int)$m[2] . '). Para voltar, use o histórico de versões do Estúdio IA.'];
}
