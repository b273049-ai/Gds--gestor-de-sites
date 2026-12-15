<?php
// ============================================================
// JARVIS — PODERES (Jarvis Pro): ele MEXE na plataforma e nele mesmo, sem IA.
//  • Ações: empresas (suspender, reativar, cancelar, publicar/tirar o site do ar, trocar plano, prorrogar vencimento,
//    limpar cache, mandar mensagem), leads (mudar situação, adiar, anotar, preparar mensagem, passar para vendedor),
//    vendedores (ativar/desativar, liberar leads, confirmar venda e comissão), aprovações (aprovar/recusar em lote),
//    chaves da plataforma (piloto, radar, relatório, IA, metas, limites, preços de venda) e rotinas (radar, concorrentes,
//    sugestões, régua de cobrança).
//  • Nele mesmo: nome, personalidade, velocidade e tom da voz, falar sempre, trocar de voz, atalhos ensinados
//    ("quando eu disser X, faça Y"), lembretes no WhatsApp, desfazer a última ação.
//  • Navegação: abre qualquer tela do painel pelo nome.
// Regras de segurança:
//  - Só o dono (sessão admin) ou o canal de WhatsApp do dono (números de alerta) usam os poderes.
//  - Tudo o que muda dado importante PERGUNTA ANTES ("Confirma…?"); a ação fica guardada no SERVIDOR (estado da
//    conversa) e só roda com o "sim". Nada que vem do navegador escolhe o que executar.
//  - IDs são procurados no banco pelo nome dito; situações, chaves e campos vêm de listas fixas; SQL só com prepare.
//  - Tudo vai para o histórico do Jarvis, e a última ação reversível pode ser desfeita ("desfazer").
// ============================================================
require_once __DIR__ . '/jarvis.php';
require_once __DIR__ . '/comercial_pisos.php';

function jp_pode_agir() { return ($_SESSION['role'] ?? '') === 'admin' || !empty($GLOBALS['jarvis_canal_whatsapp']); }
function jp_t() { return jarvis_perfil()['tratamento']; }
function jp_orig($orig, $re) { return preg_match($re, trim((string)$orig), $x) ? trim(end($x), " .!?\"'") : ''; }

// ---------- achar pelo nome ----------
// Devolve ['um' => linha] quando há um só candidato claro, ['varios' => [...]] quando é ambíguo, [] quando não acha.
function jp_pontuar($nomeAlvo, $busca) {
    $a = jarvis_normalizar($nomeAlvo); $b = trim(preg_replace('/^(a|o|as|os|da|do|de)\s+/u', '', jarvis_normalizar($busca)));
    if ($b === '' || $a === '') return 0;
    if ($a === $b) return 100;
    if (str_contains($a, $b)) return 85 - min(20, (int)((mb_strlen($a) - mb_strlen($b)) / 3));
    $pal = array_filter(explode(' ', $b), fn($w) => mb_strlen($w) > 2);
    $palA = explode(' ', $a);
    if ($pal && count(array_filter(explode(' ', $b), fn($w) => mb_strlen($w) > 2 ? str_contains($a, $w) : in_array($w, $palA, true))) === count(explode(' ', $b))) return 70;
    similar_text($a, $b, $pct);
    return $pct >= 75 ? (int)$pct - 10 : 0;
}
function jp_escolher($linhas, $busca, $campo = 'nome') {
    $pts = [];
    $sem = preg_replace('/^(a |o )?(empresa|cliente|loja|lead|prospect|vendedora?|conta d[aeo])\s+/u', '', jarvis_normalizar($busca));
    foreach ($linhas as $l) { $s = max(jp_pontuar($l[$campo], $busca), $sem !== '' ? jp_pontuar($l[$campo], $sem) - 2 : 0); if ($s >= 60) $pts[] = [$s, $l]; }
    if (!$pts) return [];
    usort($pts, fn($x, $y) => $y[0] <=> $x[0]);
    if (count($pts) === 1 || $pts[0][0] >= 100 || $pts[0][0] - $pts[1][0] >= 15) return ['um' => $pts[0][1]];
    return ['varios' => array_map(fn($p) => $p[1], array_slice($pts, 0, 4))];
}
function jp_achar_empresa($busca) {
    global $pdo;
    try { $rs = $pdo->query("SELECT e.id, e.nome, e.status, e.slug, e.plano_id, e.vencimento, e.whatsapp, e.telefone FROM empresas e ORDER BY e.id DESC LIMIT 2000")->fetchAll(); } catch (PDOException $e) { return []; }
    return jp_escolher($rs, $busca);
}
function jp_achar_lead($busca) {
    global $pdo;
    $pal = array_values(array_filter(explode(' ', jarvis_normalizar($busca)), fn($w) => mb_strlen($w) > 2));
    if (!$pal) return [];
    usort($pal, fn($a, $b) => mb_strlen($b) <=> mb_strlen($a));
    try {
        $st = $pdo->prepare("SELECT id, nome, cidade, status, whatsapp, optout_em, vendedor_id, proximo_contato, observacoes FROM prospects WHERE nome ILIKE ? ORDER BY atualizado_em DESC NULLS LAST LIMIT 60");
        $st->execute(['%' . mb_substr($pal[0], 0, 40) . '%']);
        $rs = $st->fetchAll();
    } catch (PDOException $e) { return []; }
    return jp_escolher($rs, $busca);
}
function jp_achar_vendedor($busca) {
    global $pdo;
    try { $rs = $pdo->query("SELECT id, nome, ativo FROM usuarios WHERE role = 'vendedor' ORDER BY nome")->fetchAll(); } catch (PDOException $e) { return []; }
    return jp_escolher($rs, $busca);
}
function jp_ambiguo($tipo, $varios, $refazer) {
    $nomes = array_map(fn($l) => $l['nome'] . (!empty($l['cidade']) ? ' (' . $l['cidade'] . ')' : ''), $varios);
    return ['texto' => "Encontrei mais de um $tipo, " . jp_t() . ': ' . implode('; ', $nomes) . '. Qual deles? Repita o pedido com o nome completo.',
        'cartoes' => [['titulo' => 'Qual deles?', 'itens' => array_map(fn($n) => ['texto' => $n, 'link' => ''], $nomes)]]];
}
function jp_nao_achei($tipo, $busca) { return ['texto' => "Não encontrei nenhum $tipo chamado \"" . mb_strimwidth($busca, 0, 60, '…') . '", ' . jp_t() . '. Confira o nome e tente de novo.', 'nao_achei' => true]; }

// Pede confirmação: a ação fica guardada no servidor e roda no "sim"
function jp_confirmar($pergunta, $acao, $texto = '') {
    $pergunta = jarvis_plural($pergunta);
    $risco = jp_risco($acao);
    if ($risco === 'critico' && !empty($GLOBALS['jarvis_canal_whatsapp']))
        return ['texto' => 'Essa é uma ação crítica, ' . jp_t() . ': só faço pelo painel (Admin → Jarvis), com o senhor logado. Pelo WhatsApp não.', 'risco' => $risco];
    $aviso = ['alto' => '⚠ Ação de risco alto.', 'critico' => '⛔ Ação crítica (difícil de desfazer).'][$risco] ?? '';
    return ['texto' => trim($aviso . ' ' . ($texto !== '' ? $texto . ' ' : '') . $pergunta), 'risco' => $risco, 'seguir' => ['pergunta' => $pergunta, 'acao' => $acao]];
}

// ---------- Matriz de risco das ações (missão 2026-12, fase G) ----------
// baixo: só mexe na conversa/memória do Jarvis · médio: manda 1 mensagem ou muda algo reversível ·
// alto: dinheiro, plano, configuração de venda, tira do ar, envio em lote · crítico: corta o acesso de cliente
// (suspender/cancelar), apaga toda a memória, devolve a carteira de um vendedor ou mexe no computador.
// Toda ação passa por confirmação; crítico só pelo painel; tudo fica registrado (cerebro_mudancas, origem jarvis).
function jp_risco($a) {
    if (!is_array($a)) return 'alto';
    $tipo = (string)($a['tipo'] ?? '');
    switch ($tipo) {
        case 'conversa_apagar': case 'lead_nota': case 'lead_adiar': case 'perfil': return 'baixo';
        case 'lead_status': case 'rotina': case 'empresa_vencimento_volta': return 'medio';
        case 'config': case 'venda_status': return 'alto';
        case 'memoria_apagar': return ($a['ids'] ?? '') === 'todas' ? 'critico' : 'baixo';
        case 'empresa_status': return in_array($a['status'] ?? '', ['suspenso', 'cancelado'], true) ? 'critico' : 'alto';
        case 'vendedor_liberar': return 'critico';
        case 'os':
            // desligar/reiniciar o computador é crítico; apagar tudo da agenda/notas é alto; o resto é baixo
            $op = (string)($a['op'] ?? '');
            if ($op === 'pc') return in_array((string)($a['pc']['acao'] ?? ''), ['desligar', 'reiniciar', 'hibernar', 'suspender', 'sair', 'lixeira'], true) ? 'critico' : 'medio';
            return in_array($op, ['agenda_limpar', 'notas_limpar', 'painel_apagar', 'meta_apagar'], true) ? 'alto' : (in_array($op, ['agenda_apagar', 'agenda_mover'], true) ? 'medio' : 'baixo');
        case 'site_publicar': return !empty($a['publicar']) ? 'medio' : 'alto';
        case 'vendedor_ativo': return !empty($a['ativo']) ? 'medio' : 'alto';
        case 'empresa_plano': case 'numero': case 'venda': return 'alto';
        case 'aprovar': return count((array)($a['ids'] ?? [])) > 5 ? 'alto' : 'medio';
        case 'mensagem': case 'empresa_vencimento': case 'lead_vendedor': case 'despesa_remover': case 'recusar': case 'ligar': return 'medio';
    }
    return 'alto'; // desconhecido: trata como alto
}

function jp_auditar($a, $risco, $resultado) {
    try {
        require_once __DIR__ . '/cerebro.php';
        $canal = !empty($GLOBALS['jarvis_canal_whatsapp']) ? 'whatsapp' : 'painel';
        cerebro_mudanca('jarvis_acao', 'Jarvis executou "' . (string)($a['tipo'] ?? '?') . '" (risco ' . $risco . ', pelo ' . $canal . ', usuário ' . (int)($_SESSION['usuario_id'] ?? 0) . ')',
            ['acao' => $a], ['resultado' => mb_substr((string)($resultado['texto'] ?? ''), 0, 300)], 'aplicada', 'jarvis', $risco);
    } catch (Throwable $e) { error_log('GDS auditoria Jarvis: ' . $e->getMessage()); }
}

// ---------- telas do painel (navegação) ----------
function jp_telas() {
    return [
        'index.php' => ['Início', 'inicio|painel|dashboard|home|tela inicial|pagina inicial'],
        'empresas.php' => ['Empresas', 'empresas|clientes|lista de clientes|assinantes'],
        'financeiro.php' => ['Financeiro', 'financeiro|cobrancas|pagamentos|mensalidades|faturas'],
        'relatorios.php' => ['Relatórios', 'relatorios|graficos|relatorio'],
        'planos.php' => ['Planos', 'planos|precos dos planos'],
        'segmentos.php' => ['Segmentos', 'segmentos|nichos|ramos'],
        'prospeccao.php' => ['Prospecção', 'prospeccao|cacada|cacadas|piloto|piloto automatico|fila do dia'],
        'comercial.php' => ['Comercial', 'comercial|propostas|score|arena|analisador( de sites)?|pesquisa de leads'],
        'ligacoes.php' => ['Ligações', 'ligacoes|telefonemas'],
        'marketing.php' => ['Marketing', 'marketing|posts|redes sociais|instagram|tiktok'],
        'whatsapp.php' => ['WhatsApp', 'whatsapp|zap|conector|fila do whatsapp'],
        'configuracoes.php' => ['Configurações', 'configuracoes|configuracao|chaves|integracoes|ajustes da plataforma'],
        'diagnostico.php' => ['Diagnóstico', 'diagnostico|saude do sistema|erros do sistema'],
        'dominios.php' => ['Domínios', 'dominios|dominio'],
        'templates.php' => ['Modelos', 'templates|modelos de site'],
        'ia_estudio.php' => ['Estúdio IA', 'estudio|estudio ia|estudio de ia'],
        'ia_criador_site.php' => ['Criador de site com IA', 'criador de sites?|criar site com ia|gerador de sites?'],
        'vendedores.php' => ['Vendedores', 'vendedores|equipe de vendas|comissoes|vendedoras'],
        'jarvis.php?aba=aprovacoes' => ['Aprovações do Jarvis', 'aprovacoes|aprovacao|pendencias do jarvis'],
        'jarvis.php?aba=vendas' => ['Vendas do Jarvis', 'vendas|funil|funil de vendas'],
        'jarvis.php?aba=dinheiro' => ['Dinheiro do Jarvis', 'dinheiro|caixa|despesas|lucro'],
        'jarvis.php?aba=radar' => ['Radar de tendências', 'radar|tendencias|trends'],
        'jarvis.php?aba=roteiros' => ['Roteiros', 'roteiros|scripts'],
        'jarvis.php?aba=resultados' => ['Resultados do Jarvis', 'resultados|placar'],
        'jarvis.php?aba=concorrentes' => ['Concorrentes', 'concorrentes|concorrencia'],
        'jarvis.php?aba=memoria' => ['Memória do Jarvis', 'memoria|historico|sua memoria'],
        'jarvis.php?aba=ajustes' => ['Ajustes do Jarvis', 'ajustes|seus ajustes|ajustes do jarvis|configuracoes do jarvis'],
        'jarvis.php?aba=comandos' => ['Comandos do Jarvis', 'comandos|lista de comandos|catalogo|o que voce faz'],
        'jarvis.php' => ['Conversa', 'conversa|jarvis'],
    ];
}

// ---------- chaves que ele pode mudar (lista fixa) ----------
function jp_chaves() {
    return [
        'piloto' => ['piloto automático', 'prosp_auto', 'bool', true],
        'radar' => ['radar de tendências', 'perfil:radar', 'bool', false],
        'relatorio' => ['relatório semanal', 'perfil:relatorio', 'bool', false],
        'resumo_whats' => ['resumo da manhã no WhatsApp', 'perfil:radar_whatsapp', 'bool', false],
        'whats_comando' => ['atender o senhor pelo WhatsApp', 'perfil:whatsapp_comando', 'bool', false],
        'ia' => ['uso de IA', 'perfil:ia', 'ia', false],
        'voz' => ['minha voz', 'perfil:voz', 'bool', false],
        'voz_sempre' => ['falar todas as respostas', 'perfil:voz_sempre', 'bool', false],
    ];
}
// números que ele pode ajustar: [rótulo, chave, mín, máx, decimal?]
function jp_numeros_cfg() {
    return [
        'meta' => ['meta de vendas do mês', 'jarvis_meta_vendas', 0, 10000, false, '/\bmeta( de vendas)?( do mes)?\b/u'],
        'limite_piloto' => ['limite diário do piloto', 'prosp_auto_max', 5, 300, false, '/\blimite (diario )?(do|de) piloto\b|\bpiloto (para|pra) \d+ (por dia|mensagens)\b/u'],
        'limite_ia' => ['limite diário de IA', 'perfil:limite_ia_dia', 0, 500, false, '/\blimite (diario )?(de|da) ia\b/u'],
        // Pisos comerciais (fase C): o Jarvis só consegue SUBIR o mínimo; baixar do piso exige exceção do admin por lead
        'preco_minimo' => ['preço mínimo de venda', 'jarvis_preco_minimo', GDS_PISO_MENSAL, 100000, true, '/\bpreco minimo\b/u'],
        'taxa_minima' => ['taxa mínima de criação dos vendedores', 'vend_taxa_minima', GDS_PISO_CRIACAO, 100000, true, '/\btaxa minima\b/u'],
        'plano_minimo' => ['plano mínimo dos vendedores', 'vend_plano_minimo', GDS_PISO_MENSAL, 100000, true, '/\bplano minimo\b/u'],
        'comissao' => ['comissão padrão dos vendedores (%)', 'vend_comissao_pct', 0, 100, true, '/\bcomissao (padrao )?(dos vendedores|da equipe|padrao)\b/u'],
        'buscas_vendedor' => ['buscas por dia de cada vendedor', 'vend_buscas_dia', 0, 200, false, '/\bbuscas (por dia )?(dos|de cada) vendedor\w*\b/u'],
        'alerta_queda' => ['alerta de queda de receita (%)', 'jarvis_queda_pct', 5, 90, false, '/\balerta de queda\b/u'],
        'dias_negociar' => ['dias para negociar atraso', 'jarvis_dias_negociar', 8, 90, false, '/\bdias (para|pra) negociar\b/u'],
    ];
}
function jp_ler_cfg($chave) {
    if (str_starts_with($chave, 'perfil:')) { $v = jarvis_perfil()[substr($chave, 7)] ?? null; return is_bool($v) ? ($v ? '1' : '0') : (string)$v; }
    return (string)get_config($chave, '');
}
function jp_gravar_cfg($chave, $valor) {
    if (str_starts_with($chave, 'perfil:')) {
        $campo = substr($chave, 7);
        $p = jarvis_perfil();
        $novo = json_decode((string)get_config('jarvis_perfil', ''), true) ?: [];
        $novo = array_merge(array_intersect_key($p, array_flip(['nome', 'tratamento', 'personalidade', 'voz', 'voz_sempre', 'velocidade', 'tom', 'ia', 'limite_ia_dia', 'radar', 'radar_hora', 'radar_whatsapp', 'nichos', 'publico', 'relatorio', 'whatsapp_comando'])), $novo);
        $novo[$campo] = $valor;
        set_config('jarvis_perfil', json_encode($novo, JSON_UNESCAPED_UNICODE));
        unset($GLOBALS['jarvis_perfil_cache']);
        return;
    }
    set_config($chave, (string)$valor);
}

// ---------- desfazer ----------
function jp_desfazer_guardar($desc, $inversa) { jarvis_estado_gravar('jarvis_desfazer', json_encode(['desc' => $desc, 'acao' => $inversa, 'em' => time()], JSON_UNESCAPED_UNICODE)); }

// ---------- atalhos ensinados e lembretes ----------
function jp_atalhos() { return json_decode((string)get_config('jarvis_atalhos', '[]'), true) ?: []; }
function jp_atalho_para($norm) {
    foreach (jp_atalhos() as $a) if (($a['gatilho'] ?? '') === rtrim($norm, ' ?!.')) return $a;
    return null;
}
function jp_lembretes() { return json_decode((string)get_config('jarvis_lembretes', '[]'), true) ?: []; }

// Rotina (cron.php, a cada 5 min): manda os lembretes vencidos no WhatsApp de alertas do dono
function jarvis_lembretes_rotina() {
    $l = jp_lembretes(); if (!$l) return [];
    $agora = time(); $resto = []; $env = 0;
    foreach ($l as $x) {
        if ((int)$x['quando'] <= $agora) {
            if (!function_exists('prosp_alertar')) require_once __DIR__ . '/prospeccao.php';
            prosp_alertar('⏰ ' . jarvis_perfil()['nome'] . ': lembrete — ' . $x['texto']);
            jarvis_registrar('lembrete', 'Lembrou: ' . $x['texto']); $env++;
        } else $resto[] = $x;
    }
    if ($env) set_config('jarvis_lembretes', json_encode(array_values($resto), JSON_UNESCAPED_UNICODE));
    return $env ? ['jarvis_lembretes' => $env] : [];
}

// "em 10 minutos", "daqui a 2 horas", "amanhã às 9", "hoje às 15h30", "dia 20 às 10", "dia 20/12 às 8:15"
function jp_quando($n) {
    if (preg_match('/\b(?:em|daqui a|daqui)\s+(\d{1,3})\s*(minutos?|min|horas?|h|dias?)\b/u', $n, $x)) {
        $mult = str_starts_with($x[2], 'm') ? 60 : (str_starts_with($x[2], 'h') ? 3600 : 86400);
        return time() + max(1, (int)$x[1]) * $mult;
    }
    $h = null; $mi = 0;
    if (preg_match('/\bas\s+(\d{1,2})(?:\s*(?:h|:)\s*(\d{2}))?\s*(?:h|horas)?\b/u', $n, $x)) { $h = (int)$x[1]; $mi = isset($x[2]) && $x[2] !== '' ? (int)$x[2] : 0; }
    if ($h !== null && ($h > 23 || $mi > 59)) return null;
    $base = null;
    if (preg_match('/\bdepois de amanha\b/u', $n)) $base = strtotime('+2 days', strtotime('today'));
    elseif (preg_match('/\bamanha\b/u', $n)) $base = strtotime('tomorrow');
    elseif (preg_match('/\bhoje\b/u', $n)) $base = strtotime('today');
    elseif (preg_match('/\bdia (\d{1,2})(?:\/(\d{1,2}))?\b/u', $n, $x)) {
        $mes = isset($x[2]) && $x[2] !== '' ? (int)$x[2] : (int)date('n'); $ano = (int)date('Y');
        if (!checkdate($mes, (int)$x[1], $ano)) return null;
        $base = mktime(0, 0, 0, $mes, (int)$x[1], $ano);
        if ($base < strtotime('today')) $base = isset($x[2]) && $x[2] !== '' ? mktime(0, 0, 0, $mes, (int)$x[1], $ano + 1) : strtotime('+1 month', $base);
    }
    if ($base === null && $h !== null) { $base = strtotime('today'); if ($base + $h * 3600 + $mi * 60 <= time()) $base = strtotime('tomorrow'); }
    if ($base === null) return null;
    return $base + ($h ?? 9) * 3600 + $mi * 60;
}

// ============================================================
// ROTEADOR DOS PODERES — devolve a resposta ou null (aí segue para os outros comandos)
// ============================================================
function jarvis_poderes($norm, $orig) {
    if (!jp_pode_agir()) return null;
    $n = rtrim($norm, ' ?!.');
    $t = jp_t();

    // --- desfazer ---
    if (preg_match('/^(desfaz(er)?|desfaca|volta(r)? atras|cancela(r)? (o que voce fez|a ultima acao)|desfaz isso|desfaca isso)$/u', $n)) {
        $d = json_decode(jarvis_estado_ler('jarvis_desfazer'), true);
        if (!$d || time() - (int)$d['em'] > 86400) return ['texto' => "Não tenho nada recente para desfazer, $t."];
        jarvis_estado_gravar('jarvis_desfazer', '');
        $r = jp_executar($d['acao'], false);
        return ['texto' => 'Desfeito: ' . $d['desc'] . '. ' . ($r['texto'] ?? '')];
    }

    // --- navegação ---
    if (preg_match('/^(abr\w*|abre|ir (para|pra|pro|ao|a)|vai (para|pra|pro)|va (para|pra)|leva(r)?(-me| me)? (para|pra|pro|ao|a)|me leva (para|pra|pro|ao|a)|mostr\w* a tela( de| do| da)?|entr\w* (em|no|na)|acess\w*)( (a|o|as|os))?( tela| pagina| aba)?( (de|do|da|das|dos))? (.{2,40})$/u', $n, $x)) {
        $alvo = trim(end($x));
        foreach (jp_telas() as $link => [$rot, $re]) if (preg_match('/^(' . $re . ')$/u', $alvo)) return ['texto' => "Abrindo $rot, $t.", 'abrir' => $link];
        // "abrir a empresa X" / "abrir o cadastro da X"
        $alvo2 = preg_replace('/^(cadastro|ficha|painel|site|empresa|cliente)( (da|do|de))? /u', '', $alvo);
        $e = jp_achar_empresa($alvo2);
        if (isset($e['um'])) return ['texto' => 'Abrindo ' . $e['um']['nome'] . ", $t.", 'abrir' => (str_starts_with($alvo, 'site') ? 'site_hub.php?empresa_id=' : 'empresa_editar.php?id=') . (int)$e['um']['id']];
        if (isset($e['varios'])) return jp_ambiguo('cliente', $e['varios'], '');
        if ($alvo2 !== $alvo) return jp_nao_achei('cliente', $alvo2); // pediu cadastro/ficha de alguém que não existe
        return null;
    }

    // --- ajustes nele mesmo ---
    if ($r = jp_ajustes_proprios($n, $orig)) return $r;

    // --- atalhos ensinados ---
    if (preg_match('/^quando eu (disser|falar|pedir|mandar)\s+(.{2,60}?),?\s+(voce )?(faca|faz|fazer|execute|executa|rode|roda|responda|responde|diga|diz|fale|fala|mostre|mostra|abra|abre)\s+(.{2,300})$/u', $n, $x)) {
        $gat = trim($x[2], " \"'.,"); $verbo = $x[4];
        $valorOrig = jp_orig($orig, '/\b(?:fa[cç]a|faz|fazer|execute|executa|rode|roda|responda|responde|diga|diz|fale|fala|mostre|mostra|abra|abre)\s+(.{2,300})$/iu');
        $resposta = (bool)preg_match('/^(responda|responde|diga|diz|fale|fala)$/u', $verbo);
        $valor = $resposta ? mb_substr($valorOrig, 0, 300) : trim($x[5], " \"'.");
        if (in_array($verbo, ['abra', 'abre'], true)) $valor = 'abrir ' . $valor;
        if ($valor === '') return null;
        $lista = array_values(array_filter(jp_atalhos(), fn($a) => $a['gatilho'] !== $gat));
        if (count($lista) >= 100) return ['texto' => "Já tenho 100 atalhos, $t. Apague algum antes (\"esqueça o atalho …\")."];
        $lista[] = ['gatilho' => $gat, 'tipo' => $resposta ? 'resposta' : 'comando', 'valor' => $valor];
        set_config('jarvis_atalhos', json_encode($lista, JSON_UNESCAPED_UNICODE));
        jarvis_registrar('ajustes', 'Aprendeu o atalho "' . $gat . '".');
        return ['texto' => "Aprendido, $t. Quando o senhor disser \"$gat\", eu " . ($resposta ? 'respondo: "' . $valor . '"' : 'faço: "' . $valor . '"') . '.'];
    }
    if (preg_match('/^(meus |quais (sao )?(os )?(meus )?|lista(r)? (os )?(meus )?)atalhos$/u', $n)) {
        $l = jp_atalhos();
        if (!$l) return ['texto' => "Ainda não aprendi nenhum atalho, $t. Diga, por exemplo: \"quando eu disser bom dia equipe, faça resumo\"."];
        return ['texto' => count($l) . " atalho(s) ensinado(s), $t.", 'cartoes' => [['titulo' => 'Atalhos', 'itens' => array_map(fn($a) => ['texto' => '"' . $a['gatilho'] . '" → ' . ($a['tipo'] === 'resposta' ? 'responder "' . $a['valor'] . '"' : $a['valor']), 'link' => ''], $l)]]];
    }
    if (preg_match('/^(esquec\w*|apag\w*|remov\w*|exclu\w*) (o )?atalho\s+(.{2,60})$/u', $n, $x)) {
        $gat = trim($x[3], " \"'."); $l = jp_atalhos(); $novo = array_values(array_filter($l, fn($a) => $a['gatilho'] !== $gat));
        if (count($novo) === count($l)) return ['texto' => "Não conheço o atalho \"$gat\", $t."];
        set_config('jarvis_atalhos', json_encode($novo, JSON_UNESCAPED_UNICODE));
        return ['texto' => "Esqueci o atalho \"$gat\", $t."];
    }

    // --- lembretes ---
    if (preg_match('/^(me )?(lembr\w*|avis\w*)( me)?\b/u', $n) && !preg_match('/^lembr\w*(-| )se\b/u', $n) && ($quando = jp_quando($n))) {
        $orig = preg_replace('/\b((?:lembr|avis)\w*)\s+de\s+mim\b/iu', '$1', (string)$orig); // "lembra de mim amanhã…"
        $txt = jp_orig($orig, '/\b(?:de|que|para|pra)\s+(.{2,200}?)(?:\s+(?:em|daqui a|daqui|amanh[ãa]|hoje|depois de amanh[ãa]|dia \d{1,2}(?:\/\d{1,2})?|[àa]s\s+\d{1,2}).*)?$/iu');
        if ($txt === '' || preg_match('/^(daqui|em \d)/iu', $txt)) $txt = jp_orig($orig, '/(?:minutos?|min|horas?|h|dias?|amanh[ãa]|hoje|\d{1,2}(?:h|:\d{2})?)\s+(?:de|que|para|pra)\s+(.{2,200})$/iu');
        if ($txt === '') return ['texto' => "Lembrar de quê, $t? Diga, por exemplo: \"me lembra amanhã às 9 de ligar para o João\"."];
        if ($quando > time() + 366 * 86400) return ['texto' => "Esse lembrete está longe demais, $t. Até um ano."];
        $l = jp_lembretes(); if (count($l) >= 50) return ['texto' => "Já tenho 50 lembretes guardados, $t. Diga \"cancela os lembretes\" para limpar."];
        $l[] = ['quando' => $quando, 'texto' => mb_substr($txt, 0, 200), 'em' => time()];
        set_config('jarvis_lembretes', json_encode($l, JSON_UNESCAPED_UNICODE));
        jarvis_registrar('lembrete', 'Agendou: ' . $txt . ' (' . date('d/m H:i', $quando) . ')');
        $seg = $quando - time();
        return ['texto' => "Combinado, $t. " . (date('Y-m-d', $quando) === date('Y-m-d') ? 'Hoje às ' : (date('Y-m-d', $quando) === date('Y-m-d', strtotime('tomorrow')) ? 'Amanhã às ' : 'Dia ' . date('d/m', $quando) . ' às ')) . date('H:i', $quando)
            . " eu aviso no seu WhatsApp: \"$txt\"." . ($seg <= 3 * 3600 ? ' Se esta tela estiver aberta, também aviso por aqui.' : ''),
            'timer' => $seg <= 3 * 3600 ? ['segundos' => $seg, 'texto' => 'Lembrete: ' . $txt] : null];
    }
    if (preg_match('/^(meus |quais (sao )?(os )?(meus )?)lembretes$/u', $n)) {
        $l = jp_lembretes(); usort($l, fn($a, $b) => $a['quando'] <=> $b['quando']);
        if (!$l) return ['texto' => "Nenhum lembrete agendado, $t."];
        return ['texto' => count($l) . " lembrete(s) agendado(s), $t. O próximo: " . $l[0]['texto'] . ', ' . date('d/m \à\s H:i', $l[0]['quando']) . '.',
            'cartoes' => [['titulo' => 'Lembretes', 'itens' => array_map(fn($x) => ['texto' => date('d/m H:i', $x['quando']) . ' — ' . $x['texto'], 'link' => ''], $l)]]];
    }
    if (preg_match('/^(cancel\w*|apag\w*|limp\w*) (todos )?(os )?(meus )?lembretes$/u', $n)) {
        set_config('jarvis_lembretes', '[]');
        return ['texto' => "Lembretes cancelados, $t."];
    }

    // --- chaves liga/desliga ---
    if (preg_match('/^(lig\w*|ativ\w*|acion\w*|habilit\w*|desliga\w*|desativ\w*|paus\w*|par\w*|desabilit\w*|suspend\w*) (o |a )?(piloto( automatico)?|radar( de tendencias)?|relatorio( semanal)?|resumo da manha|resumo no whats\w*|whats\w* do jarvis|atendimento (pelo|no) whats\w*|ia|inteligencia artificial)$/u', $n, $x)) {
        $ligar = !preg_match('/^(desliga|desativ|paus|par|desabilit|suspend)/u', $x[1]);
        $alvo = $x[3];
        $k = str_starts_with($alvo, 'piloto') ? 'piloto' : (str_starts_with($alvo, 'radar') ? 'radar' : (str_starts_with($alvo, 'relatorio') ? 'relatorio' : (str_starts_with($alvo, 'resumo') ? 'resumo_whats' : (str_contains($alvo, 'whats') ? 'whats_comando' : 'ia'))));
        [$rot, $chave, $tipo, $pedir] = jp_chaves()[$k];
        $valor = $tipo === 'ia' ? ($ligar ? 'auto' : 'nunca') : ($ligar ? '1' : '0');
        $acao = ['tipo' => 'config', 'k' => $k, 'valor' => $valor];
        if ($pedir) return jp_confirmar('Confirma ' . ($ligar ? 'LIGAR' : 'DESLIGAR') . " o $rot?", $acao, $ligar ? 'Ligado, o piloto começa a mandar mensagens de prospecção sozinho, dentro dos limites que o senhor definiu.' : '');
        return jp_executar($acao);
    }
    foreach (jp_numeros_cfg() as $k => [$rot, $chave, $min, $max, $dec, $re]) {
        if (preg_match($re, $n) && preg_match('/\b(para|pra|em|de|=|como)\s+(r\$\s*)?(\d{1,6}(?:[.,]\d{1,2})?)\s*(%|por cento|reais)?$/u', $n, $x) && preg_match('/^(defin\w*|mud\w*|coloc\w*|ajust\w*|alter\w*|pass\w*|sob\w*|aument\w*|baix\w*|diminu\w*|reduz\w*|troc\w*|a meta|meta|limite|preco|taxa|plano|comissao)/u', $n)) {
            $v = (float)str_replace(',', '.', $x[3]);
            if ($v < $min || $v > $max) return ['texto' => "O $rot precisa ficar entre $min e $max, $t."];
            return jp_confirmar("Confirma mudar \"$rot\" para " . ($dec && $k !== 'comissao' ? jarvis_dinheiro($v) : str_replace('.', ',', (string)$v) . (str_contains($rot, '%') ? '%' : '')) . '?', ['tipo' => 'numero', 'k' => $k, 'valor' => $v]);
        }
    }

    // --- rotinas sob demanda ---
    if (preg_match('/^(atualiz\w*|rod\w*|colet\w*|busc\w*) (o )?radar( agora)?$/u', $n)) return jp_executar(['tipo' => 'rotina', 'qual' => 'radar']);
    if (preg_match('/^(verific\w*|olh\w*|confer\w*|checa\w*) (os )?concorrentes( agora)?$/u', $n)) return jp_executar(['tipo' => 'rotina', 'qual' => 'concorrentes']);
    if (preg_match('/^(ger\w*|prepar\w*|cri\w*|atualiz\w*) (as |novas )?(sugestoes|acoes)( agora)?$/u', $n)) return jp_executar(['tipo' => 'rotina', 'qual' => 'sugestoes']);
    if (preg_match('/^(ger\w*|rod\w*|prepar\w*|aplic\w*) (a )?regua( de cobranca)?( agora)?$/u', $n)) return jp_executar(['tipo' => 'rotina', 'qual' => 'regua']);

    // --- aprovações em lote ---
    if (preg_match('/^(aprov\w*|envi\w*|mand\w*|dispar\w*) (todas|tudo|todas as (acoes|sugestoes|mensagens|aprovacoes)|as aprovacoes)( pendentes)?$/u', $n)) {
        require_once __DIR__ . '/jarvis_acoes.php';
        $p = jarvis_acoes_pendentes(30);
        if (!$p) return ['texto' => "Nada esperando aprovação, $t."];
        return jp_confirmar('Confirma aprovar e enviar ' . count($p) . ' ação(ões) agora?', ['tipo' => 'aprovar', 'ids' => array_map(fn($a) => (int)$a['id'], $p)],
            'Vou enviar: ' . implode('; ', array_map(fn($a) => $a['titulo'], array_slice($p, 0, 3))) . (count($p) > 3 ? ' e mais ' . (count($p) - 3) : '') . '.');
    }
    if (preg_match('/^(aprov\w*|envi\w*) (a )?(primeira|proxima)( acao| sugestao| mensagem)?$/u', $n)) {
        require_once __DIR__ . '/jarvis_acoes.php';
        $p = jarvis_acoes_pendentes(1);
        if (!$p) return ['texto' => "Nada esperando aprovação, $t."];
        return jp_confirmar('Confirma enviar: ' . $p[0]['titulo'] . '?', ['tipo' => 'aprovar', 'ids' => [(int)$p[0]['id']]], 'A mensagem é: "' . mb_strimwidth($p[0]['mensagem'], 0, 220, '…') . '".');
    }
    if (preg_match('/^(recus\w*|descart\w*|rejeit\w*) (todas|tudo|todas as (acoes|sugestoes|mensagens|aprovacoes))( pendentes)?$/u', $n)) {
        require_once __DIR__ . '/jarvis_acoes.php';
        $p = jarvis_acoes_pendentes(100);
        if (!$p) return ['texto' => "Nada esperando aprovação, $t."];
        return jp_confirmar('Confirma recusar ' . count($p) . ' sugestão(ões)?', ['tipo' => 'recusar', 'ids' => array_map(fn($a) => (int)$a['id'], $p)]);
    }

    // --- despesa, memória, conversa ---
    if (preg_match('/^(apag\w*|remov\w*|exclu\w*|cancel\w*|desfaz\w*) (a )?ultima despesa$/u', $n)) {
        global $pdo;
        try { $d = $pdo->query("SELECT id, descricao, valor FROM jarvis_despesas WHERE COALESCE(ativa,true) = true ORDER BY id DESC LIMIT 1")->fetch(); } catch (PDOException $e) { $d = null; }
        if (!$d) return ['texto' => "Não há despesa para apagar, $t."];
        return jp_confirmar('Confirma apagar a despesa "' . $d['descricao'] . '" de ' . jarvis_dinheiro($d['valor']) . '?', ['tipo' => 'despesa_remover', 'id' => (int)$d['id']]);
    }
    if (preg_match('/^(esquec\w*|esqueca|apag\w* da memoria|tir\w* da memoria)( que| isso| tudo)?\s*(.{0,200})$/u', $n, $x) && !str_contains($n, 'atalho')) {
        global $pdo;
        $alvo = trim($x[3]);
        if ($alvo === '' || preg_match('/^(tudo|todas?|toda a memoria)$/u', $alvo) || trim($x[2] ?? '') === 'tudo') {
            return jp_confirmar("Confirma apagar TODA a minha memória sobre o senhor?", ['tipo' => 'memoria_apagar', 'ids' => 'todas']);
        }
        $mem = array_values(array_filter(jarvis_memorias(200), fn($m) => str_contains(jarvis_normalizar($m['texto']), $alvo)));
        if (!$mem) return ['texto' => "Não guardei nada sobre \"$alvo\", $t."];
        return jp_confirmar('Confirma esquecer ' . (count($mem) === 1 ? '"' . $mem[0]['texto'] . '"' : count($mem) . ' lembranças') . '?', ['tipo' => 'memoria_apagar', 'ids' => array_map(fn($m) => (int)$m['id'], array_slice($mem, 0, 20))]);
    }
    if (preg_match('/^(apag\w*|limp\w*|zer\w*) (a |nossa |toda a )?conversa$/u', $n)) return jp_confirmar('Confirma apagar toda a nossa conversa?', ['tipo' => 'conversa_apagar']);

    // --- empresas ---
    if ($r = jp_cmd_empresa($n, $orig)) return $r;
    // --- leads ---
    if ($r = jp_cmd_lead($n, $orig)) return $r;
    // --- vendedores ---
    if ($r = jp_cmd_vendedor($n, $orig)) return $r;
    return null;
}

// ---------- ajustes nele mesmo ----------
function jp_ajustes_proprios($n, $orig) {
    $t = jp_t(); $p = jarvis_perfil();
    if (preg_match('/^(seu nome (agora )?(e|sera|vai ser)|mud\w* (o )?seu nome (para|pra)|troc\w* (o )?seu nome (para|pra)|vou te chamar de|te chamar de|a partir de agora (voce )?(se chama|e))\s+(.{2,30})$/u', $n)) {
        $nome = mb_substr(trim(jp_orig($orig, '/(?<=\s)(?:[ée]|ser[áa]|vai ser|para|pra|chamar de|se chama)\s+(.{2,30})$/iu'), " .!\"'"), 0, 30);
        if ($nome === '' || preg_match('/[<>{}]/', $nome)) return null;
        jp_gravar_cfg('perfil:nome', $nome); jarvis_registrar('ajustes', 'Novo nome do assistente: ' . $nome);
        return ['texto' => "Entendido. A partir de agora, sou $nome, $t. A palavra para me chamar também muda.", 'controle' => 'recarregar_cfg', 'cfg' => ['nome' => $nome]];
    }
    $pers = null;
    if (preg_match('/\b(seja|fique|fala|fale|modo|ser|voltar a ser|personalidade)\b.*\b(formal|elegante|serio|homem de ferro|britanico|mordomo)\b/u', $n)) $pers = 'homem_de_ferro';
    elseif (preg_match('/\b(seja|fique|fala|fale|modo|ser|personalidade)\b.*\b(descontraid\w+|parceiro|amigo|informal|brother|parca|animado|leve)\b/u', $n)) $pers = 'parceiro';
    elseif (preg_match('/\b(seja|fique|fala|fale|modo|ser|personalidade)\b.*\b(diret\w+|objetiv\w+|consultor|curt\w+|breve|seco|sucinto|resumido)\b/u', $n)) $pers = 'consultor';
    if ($pers) {
        jp_desfazer_guardar('personalidade de volta', ['tipo' => 'perfil', 'campo' => 'personalidade', 'valor' => $p['personalidade']]);
        jp_gravar_cfg('perfil:personalidade', $pers); jarvis_registrar('ajustes', 'Personalidade: ' . $pers);
        return ['texto' => ['homem_de_ferro' => "Como desejar, $t. Voltando ao protocolo formal.", 'parceiro' => "Fechou, $t! Agora é papo de parceiro.", 'consultor' => 'Certo. Respostas curtas.'][$pers]];
    }
    $vel = null; $tom = null;
    if (preg_match('/\b(fal\w*|fala|fale)\b.*\bmais (rapido|depressa|ligeiro)\b|\bacelera\w*( a voz| a fala)?$/u', $n)) $vel = $p['velocidade'] + 0.1;
    elseif (preg_match('/\b(fal\w*|fala|fale)\b.*\bmais (devagar|lento|pausad\w+|calmo)\b|\bdevagar$/u', $n)) $vel = $p['velocidade'] - 0.1;
    elseif (preg_match('/\bvelocidade( da voz| da fala)? (normal|padrao)\b/u', $n)) $vel = 1.0;
    elseif (preg_match('/\bvelocidade( da voz| da fala)? (para|pra|em|=)\s*(\d(?:[.,]\d)?)\b/u', $n, $x)) $vel = (float)str_replace(',', '.', $x[3]);
    if (preg_match('/\bvoz mais (grave|grossa|baixa|profunda)\b|\bengross\w* a voz\b/u', $n)) $tom = ($p['tom'] ?? 0.92) - 0.1;
    elseif (preg_match('/\bvoz mais (aguda|fina|alta)\b|\bafin\w* a voz\b/u', $n)) $tom = ($p['tom'] ?? 0.92) + 0.1;
    elseif (preg_match('/\b(tom|voz) (normal|padrao)\b/u', $n)) $tom = 0.92;
    if ($vel !== null || $tom !== null) {
        $cfg = [];
        if ($vel !== null) { $vel = max(0.7, min(1.4, round($vel, 1))); jp_gravar_cfg('perfil:velocidade', $vel); $cfg['velocidade'] = $vel; }
        if ($tom !== null) { $tom = max(0.5, min(1.5, round($tom, 2))); jp_gravar_cfg('perfil:tom', $tom); $cfg['tom'] = $tom; }
        jarvis_registrar('ajustes', 'Voz ajustada: ' . json_encode($cfg));
        return ['texto' => 'Assim está melhor, ' . $t . '?' . ($vel !== null ? ' Velocidade ' . str_replace('.', ',', (string)$vel) . '.' : '') . ($tom !== null ? ' Tom ' . str_replace('.', ',', (string)$tom) . '.' : ''), 'controle' => 'recarregar_cfg', 'cfg' => $cfg];
    }
    if (preg_match('/^(fal\w*|fala|fale) (sempre|tudo|todas as respostas|em voz alta sempre)$|^(sempre )?responda (sempre )?(em voz|falando)$/u', $n)) {
        jp_gravar_cfg('perfil:voz_sempre', true); jp_gravar_cfg('perfil:voz', true);
        return ['texto' => "Combinado, $t. Vou falar todas as respostas, mesmo as escritas.", 'controle' => 'recarregar_cfg', 'cfg' => ['voz_sempre' => true, 'voz' => true]];
    }
    if (preg_match('/^(so|somente|apenas) (fal\w*|responda em voz) quando eu falar$|^(nao )?fal\w* (so|somente) quando eu (falar|perguntar por voz)$/u', $n)) {
        jp_gravar_cfg('perfil:voz_sempre', false);
        return ['texto' => "Certo, $t. Só falo quando o senhor falar comigo.", 'controle' => 'recarregar_cfg', 'cfg' => ['voz_sempre' => false]];
    }
    if (preg_match('/^(troc\w*|mud\w*|outra|proxima|alterna\w*) (de |a |sua )?voz$|^(usa|use|quero) (uma )?voz (masculina|feminina|de homem|de mulher)$|^voz (masculina|feminina)$/u', $n, $x)) {
        $gen = preg_match('/feminina|mulher/u', $n) ? 'f' : (preg_match('/masculina|homem/u', $n) ? 'm' : '');
        return ['texto' => "Trocando a voz, $t. O que acha desta?", 'controle' => 'voz_trocar', 'genero' => $gen];
    }
    if (preg_match('/^(ativ\w*|lig\w*|volt\w* a usar) (a |sua )?voz$|^pode falar$|^modo voz$/u', $n)) { jp_gravar_cfg('perfil:voz', true); return ['texto' => "Voz ligada, $t.", 'controle' => 'voz_ligar']; }
    if (preg_match('/^(desativ\w*|deslig\w*|tir\w*) (a |sua )?voz$|^modo (texto|silencioso)$|^so escreve$/u', $n)) { jp_gravar_cfg('perfil:voz', false); return ['texto' => 'Voz desligada. Sigo por escrito.', 'controle' => 'voz_desligar']; }
    if (preg_match('/\b(fal\w*|voz) mais (alto|baixo)\b|\b(aument\w*|abaix\w*|diminu\w*|sobe|baixa) (o )?volume\b|^volume\b/u', $n))
        return ['texto' => "O volume é o do aparelho, $t: use os botões de volume do celular ou do computador. Eu já falo no máximo que o navegador permite."];
    // "melhora a sua voz", "voz mais natural", "sua voz está robótica"…: escolhe a voz mais natural do aparelho
    // e volta tom e velocidade ao natural (tom abaixo de 1 deixa as vozes do celular com cara de robô)
    if (preg_match('/\bvoz\b/u', $n) && preg_match('/\b(melhor\w*|natural|naturais|humana|bonita|realista|robotic\w*|robo|ruim|estranha|feia|chata|artificial|metalica|esquisita|perfeit\w*|aprimor\w*|caprich\w*)\b/u', $n)
        && !preg_match('/\b(grave|grossa|aguda|fina|devagar|rapid\w*|masculina|feminina)\b/u', $n)) {
        jp_gravar_cfg('perfil:tom', 1.0); jp_gravar_cfg('perfil:velocidade', 1.0);
        return ['texto' => "Pronto, $t. Escolhi a voz mais natural deste aparelho e deixei tom e ritmo naturais. Se ainda não gostar, diga \"troca a voz\" para ouvir a próxima, ou \"voz feminina\" / \"voz masculina\".",
            'falar' => "Pronto, $t. Escolhi a voz mais natural deste aparelho. Ficou melhor assim?",
            'controle' => 'voz_melhor', 'cfg' => ['tom' => 1.0, 'velocidade' => 1.0]];
    }
    if (preg_match('/^(quem e voce|qual e o seu nome)$/u', $n)) return null; // social
    return null;
}

// ---------- empresas ----------
function jp_cmd_empresa($n, $orig) {
    $t = jp_t();
    $acoes = [
        'suspenso' => '/^(suspend\w*|bloque\w*|congel\w*) (a |o )?(.{2,80})$/u',
        'ativo' => '/^(reativ\w*|desbloque\w*|descongel\w*|ativ\w*|liber\w* (o acesso|a conta) d[aeo]) (a |o )?(.{2,80})$/u',
        'cancelado' => '/^cancel\w* (a |o )?(empresa|cliente|conta|assinatura) (d[aeo] )?(.{2,80})$/u',
        'pendente' => '/^(marc\w*|coloc\w*|deix\w*) (a |o )?(.{2,80}) como pendente$/u',
    ];
    foreach ($acoes as $status => $re) if (preg_match($re, $n, $x)) {
        $busca = $status === 'pendente' ? $x[3] : end($x);
        if (preg_match('/^(o |a )?(piloto|radar|relatorio|ia|voz|lembretes?|atalhos?|vendedor)/u', $busca)) return null;
        $e = jp_achar_empresa($busca);
        if (isset($e['varios'])) return jp_ambiguo('cliente', $e['varios'], '');
        if (!isset($e['um'])) return $status === 'ativo' ? null : jp_nao_achei('cliente', $busca);
        $emp = $e['um'];
        if ($emp['status'] === $status) return ['texto' => $emp['nome'] . " já está " . ['suspenso' => 'suspensa', 'ativo' => 'ativa', 'cancelado' => 'cancelada', 'pendente' => 'pendente'][$status] . ", $t."];
        $efeito = ['suspenso' => 'O site sai do ar e o login dela fica bloqueado.', 'cancelado' => 'O site sai do ar e o login fica bloqueado.', 'ativo' => 'O site volta ao ar e o login é liberado.', 'pendente' => ''][$status];
        return jp_confirmar('Confirma ' . ['suspenso' => 'SUSPENDER', 'ativo' => 'REATIVAR', 'cancelado' => 'CANCELAR', 'pendente' => 'deixar pendente'][$status] . ' ' . $emp['nome'] . '?', ['tipo' => 'empresa_status', 'id' => (int)$emp['id'], 'status' => $status], $efeito);
    }
    if (preg_match('/^(publi\w*|coloc\w* no ar|bot\w* no ar) (o )?site (d[aeo] )?(.{2,80})$/u', $n, $x) || preg_match('/^(coloc\w*|bot\w*) (o )?site (d[aeo] )?(.{2,80}) no ar$/u', $n, $x)) {
        $e = jp_achar_empresa($x[4]); if (isset($e['varios'])) return jp_ambiguo('cliente', $e['varios'], ''); if (!isset($e['um'])) return jp_nao_achei('cliente', $x[4]);
        return jp_confirmar('Confirma PUBLICAR o site de ' . $e['um']['nome'] . '?', ['tipo' => 'site_publicar', 'id' => (int)$e['um']['id'], 'publicar' => true]);
    }
    if (preg_match('/^(despubli\w*|tir\w* do ar|tir\w* (o )?site d[aeo]|escond\w* (o )?site d[aeo]) (o site d[aeo] )?(.{2,80})$/u', $n, $x) || preg_match('/^tir\w* (o )?site (d[aeo] )?(.{2,80}) do ar$/u', $n, $x)) {
        $b = end($x); $e = jp_achar_empresa($b); if (isset($e['varios'])) return jp_ambiguo('cliente', $e['varios'], ''); if (!isset($e['um'])) return jp_nao_achei('cliente', $b);
        return jp_confirmar('Confirma TIRAR DO AR o site de ' . $e['um']['nome'] . '?', ['tipo' => 'site_publicar', 'id' => (int)$e['um']['id'], 'publicar' => false]);
    }
    if (preg_match('/^(limp\w*|atualiz\w*|renov\w*|zer\w*) (o )?cache (do site )?(d[aeo] )?(.{2,80})$/u', $n, $x)) {
        if (preg_match('/^(todos|tudo|geral|de todos)/u', $x[5])) { gds_cache_invalidar(0); jarvis_registrar('acao', 'Limpou o cache de todos os sites.'); return ['texto' => "Cache de todos os sites limpo, $t. As próximas visitas já veem a versão nova."]; }
        $e = jp_achar_empresa($x[5]); if (isset($e['varios'])) return jp_ambiguo('cliente', $e['varios'], ''); if (!isset($e['um'])) return jp_nao_achei('cliente', $x[5]);
        gds_cache_invalidar((int)$e['um']['id']); jarvis_registrar('acao', 'Limpou o cache do site de ' . $e['um']['nome']);
        return ['texto' => 'Cache do site de ' . $e['um']['nome'] . " limpo, $t."];
    }
    if (preg_match('/^(mud\w*|troc\w*|alter\w*|pass\w*|coloc\w*) (o )?plano (d[aeo] )?(.{2,80}) (para|pra|pro) (o )?(plano )?(.{2,40})$/u', $n, $x)) {
        global $pdo;
        $e = jp_achar_empresa($x[4]); if (isset($e['varios'])) return jp_ambiguo('cliente', $e['varios'], ''); if (!isset($e['um'])) return jp_nao_achei('cliente', $x[4]);
        try { $planos = $pdo->query("SELECT id, nome, valor FROM planos WHERE ativo = true ORDER BY valor")->fetchAll(); } catch (PDOException $ex) { $planos = []; }
        $pl = jp_escolher($planos, $x[8]);
        if (!isset($pl['um'])) return ['texto' => "Não achei o plano \"$x[8]\", $t. Planos ativos: " . implode(', ', array_map(fn($p) => $p['nome'] . ' (' . jarvis_dinheiro($p['valor']) . ')', $planos)) . '.'];
        return jp_confirmar('Confirma passar ' . $e['um']['nome'] . ' para o plano ' . $pl['um']['nome'] . ' (' . jarvis_dinheiro($pl['um']['valor']) . ')?', ['tipo' => 'empresa_plano', 'id' => (int)$e['um']['id'], 'plano_id' => (int)$pl['um']['id']],
            'Vale para as próximas cobranças.');
    }
    if (preg_match('/^(prorrog\w*|estend\w*|adi\w*|empurr\w*) (o )?vencimento (d[aeo] )?(.{2,80}) (em|por|para daqui a|mais) (\d{1,3}) dias?$/u', $n, $x)) {
        $e = jp_achar_empresa($x[4]); if (isset($e['varios'])) return jp_ambiguo('cliente', $e['varios'], ''); if (!isset($e['um'])) return jp_nao_achei('cliente', $x[4]);
        $dias = max(1, min(365, (int)$x[6]));
        $base = $e['um']['vencimento'] ? strtotime($e['um']['vencimento']) : strtotime('today');
        return jp_confirmar('Confirma prorrogar o vencimento de ' . $e['um']['nome'] . " em $dias dia(s), para " . date('d/m/Y', strtotime("+$dias days", $base)) . '?', ['tipo' => 'empresa_vencimento', 'id' => (int)$e['um']['id'], 'dias' => $dias]);
    }
    // separador da mensagem: ":" ou "," ou "falando/dizendo/avisando (que)"
    $sep = '(?:\s*[:,]\s*|\s+(?:falando|dizendo|avisando|escrevendo|com a mensagem|que diz)(?: que)?\s+)';
    if (preg_match('/^(mand\w*|envi\w*|escrev\w*) (uma )?mensagem (para|pro|pra) (a |o )?(.{2,80}?)' . $sep . '(.{3,800})$/u', $n, $x) || preg_match('/^(mand\w*|envi\w*|escrev\w*) (para|pro|pra) (a |o )?(.{2,80}?)' . $sep . '(.{3,800})$/u', $n, $x)) {
        $busca = count($x) === 7 ? $x[5] : $x[4];
        $msg = preg_match('/(?:[:,]|\b(?:falando|dizendo|avisando|escrevendo|com a mensagem|que diz)(?: que)?)\s*(.{3,800})$/iu', trim((string)$orig), $mm) ? trim($mm[1]) : '';
        $alvo = null; $tipoAlvo = '';
        $e = jp_achar_empresa($busca);
        if (isset($e['um'])) { $alvo = $e['um']; $tipoAlvo = 'cliente'; }
        else { $l = jp_achar_lead($busca); if (isset($l['um'])) { $alvo = $l['um']; $tipoAlvo = 'lead'; } elseif (isset($e['varios'])) return jp_ambiguo('cliente', $e['varios'], ''); elseif (isset($l['varios'])) return jp_ambiguo('lead', $l['varios'], ''); }
        if (!$alvo) return jp_nao_achei('cliente ou lead', $busca);
        $tel = preg_replace('/\D/', '', (string)($alvo['whatsapp'] ?: ($alvo['telefone'] ?? '')));
        if (strlen($tel) < 10) return ['texto' => $alvo['nome'] . " não tem WhatsApp cadastrado, $t."];
        if ($tipoAlvo === 'lead' && !empty($alvo['optout_em'])) return ['texto' => $alvo['nome'] . " pediu para não receber mensagens, $t."];
        return jp_confirmar('Confirma enviar para ' . $alvo['nome'] . ': "' . mb_strimwidth($msg, 0, 200, '…') . '"?', ['tipo' => 'mensagem', 'alvo' => $tipoAlvo, 'id' => (int)$alvo['id'], 'msg' => mb_substr($msg, 0, 800)]);
    }
    if (preg_match('/^(como (esta|ta|vai|anda)|resumo|ficha|dados|situacao|informac\w+|me fala) (d[aeo]|sobre|com) (a |o )?(.{2,80})$/u', $n, $x)
        || (preg_match('/^como (esta|ta|vai|anda) ()(a|o) ()(.{2,80})$/u', $n, $x) && !preg_match('/^(whats\w*|zap|dinheiro|caixa|financeiro|radar|sistema|piloto|plataforma|negocio|tempo|clima|conector|banco|site|meu dia|dia|grana|coisa|coisas|vida|situacao|agenda|semana|mes|ano)$/u', $x[5]))) {
        $x[6] = $x[5];
        $e = jp_achar_empresa($x[6]);
        if (isset($e['um'])) return jp_resumo_empresa((int)$e['um']['id']);
        $l = jp_achar_lead($x[6]);
        if (isset($l['um'])) return jp_resumo_lead((int)$l['um']['id']);
        $v = jp_achar_vendedor($x[6]);
        if (isset($v['um'])) return jp_resumo_vendedor((int)$v['um']['id']);
        if (isset($e['varios'])) return jp_ambiguo('cliente', $e['varios'], '');
        return null;
    }
    return null;
}

function jp_resumo_empresa($id) {
    global $pdo; $t = jp_t();
    $st = $pdo->prepare("SELECT e.*, pl.nome AS plano_nome, pl.valor AS plano_valor, sg.nome AS seg_nome, s.publicado FROM empresas e LEFT JOIN planos pl ON pl.id = e.plano_id LEFT JOIN segmentos sg ON sg.id = e.segmento_id LEFT JOIN sites s ON s.empresa_id = e.id WHERE e.id = ?");
    $st->execute([$id]); $e = $st->fetch(); if (!$e) return null;
    $um = function ($sql) use ($pdo, $id) { try { $q = $pdo->prepare($sql); $q->execute([$id]); return $q->fetch() ?: []; } catch (PDOException $ex) { return []; } };
    $pg = $um("SELECT MAX(pago_em) ult, COALESCE(SUM(valor) FILTER (WHERE status='pago'),0) total, COUNT(*) FILTER (WHERE status IN ('pendente','atrasado') AND vencimento < CURRENT_DATE) atras, COALESCE(SUM(valor) FILTER (WHERE status IN ('pendente','atrasado') AND vencimento < CURRENT_DATE),0) vatras FROM pagamentos_assinaturas WHERE empresa_id = ?");
    $ag = $um("SELECT COUNT(*) c FROM agendamentos WHERE empresa_id = ? AND data_hora >= date_trunc('month', CURRENT_DATE) AND status <> 'cancelado'");
    $pd = $um("SELECT COUNT(*) c, COALESCE(SUM(valor),0) v FROM pedidos WHERE empresa_id = ? AND criado_em >= date_trunc('month', CURRENT_DATE) AND COALESCE(status,'') <> 'cancelado'");
    $av = $um("SELECT COUNT(*) c, COALESCE(AVG(nota),0) m FROM avaliacoes WHERE empresa_id = ?");
    $stRot = ['ativo' => 'ativa', 'suspenso' => 'suspensa', 'cancelado' => 'cancelada', 'pendente' => 'pendente'][$e['status']] ?? $e['status'];
    $texto = jarvis_frase('ok') . ' ' . $e['nome'] . " está $stRot" . ($e['plano_nome'] ? ', no ' . $e['plano_nome'] . ' (' . jarvis_dinheiro($e['plano_valor']) . ')' : ', sem plano') . '. O site está ' . ($e['publicado'] ? 'no ar' : 'em rascunho') . '.'
        . ((int)($pg['atras'] ?? 0) ? ' Tem ' . (int)$pg['atras'] . ' mensalidade(s) atrasada(s), ' . jarvis_dinheiro($pg['vatras']) . '.' : ' Mensalidades em dia.');
    $itens = [
        ['texto' => 'Segmento: ' . ($e['seg_nome'] ?: '—') . ' · modo ' . ($e['modo_atendimento'] ?: 'padrão'), 'link' => 'empresa_editar.php?id=' . $id],
        ['texto' => 'Vencimento: ' . ($e['vencimento'] ? date('d/m/Y', strtotime($e['vencimento'])) : '—') . ' · último pagamento: ' . (!empty($pg['ult']) ? date('d/m/Y', strtotime($pg['ult'])) : 'nenhum'), 'link' => 'financeiro.php'],
        ['texto' => 'Total já pago: ' . jarvis_dinheiro($pg['total'] ?? 0), 'link' => 'financeiro.php'],
        ['texto' => 'Neste mês: ' . (int)($ag['c'] ?? 0) . ' agendamento(s), ' . (int)($pd['c'] ?? 0) . ' pedido(s) (' . jarvis_dinheiro($pd['v'] ?? 0) . ')', 'link' => 'site_hub.php?empresa_id=' . $id],
        ['texto' => 'Avaliações: ' . (int)($av['c'] ?? 0) . ((int)($av['c'] ?? 0) ? ' · nota ' . number_format((float)$av['m'], 1, ',', '') : '') . ($e['google_nota'] ? ' · Google ' . number_format((float)$e['google_nota'], 1, ',', '') : ''), 'link' => 'empresa_editar.php?id=' . $id],
    ];
    return ['texto' => jarvis_plural($texto), 'cartoes' => [['titulo' => $e['nome'], 'itens' => $itens]], 'seguir' => ['pergunta' => 'Abro o cadastro dela?', 'abrir' => 'empresa_editar.php?id=' . $id]];
}

function jp_resumo_lead($id) {
    global $pdo;
    $st = $pdo->prepare("SELECT p.*, u.nome AS vend FROM prospects p LEFT JOIN usuarios u ON u.id = p.vendedor_id WHERE p.id = ?"); $st->execute([$id]); $p = $st->fetch(); if (!$p) return null;
    $texto = jarvis_frase('ok') . ' O lead ' . $p['nome'] . ($p['cidade'] ? ', de ' . $p['cidade'] : '') . ', está como ' . ($p['status'] ?: 'novo') . '.'
        . ($p['quer_site_em'] ? ' Ele clicou em "Quero este site".' : ($p['respondeu_em'] ? ' Respondeu em ' . date('d/m', strtotime($p['respondeu_em'])) . '.' : ($p['contatado_em'] ? ' Foi chamado em ' . date('d/m', strtotime($p['contatado_em'])) . '.' : ' Ainda não foi chamado.')));
    $itens = [['texto' => 'Score IA: ' . ($p['score_ia'] !== null ? (int)$p['score_ia'] : '—') . ' · nota Google ' . ($p['nota'] ? number_format((float)$p['nota'], 1, ',', '') : '—'), 'link' => 'comercial.php?aba=pesquisa&id=' . $id],
        ['texto' => 'WhatsApp: ' . ($p['whatsapp'] ?: '—') . ($p['optout_em'] ? ' (pediu para parar)' : ''), 'link' => 'prospeccao.php?id=' . $id],
        ['texto' => 'Próximo contato: ' . ($p['proximo_contato'] ? date('d/m', strtotime($p['proximo_contato'])) : '—') . ' · vendedor: ' . ($p['vend'] ?: 'nenhum'), 'link' => 'prospeccao.php?id=' . $id]];
    if (trim((string)$p['observacoes']) !== '') $itens[] = ['texto' => 'Notas: ' . mb_strimwidth((string)$p['observacoes'], 0, 200, '…'), 'link' => ''];
    return ['texto' => $texto, 'cartoes' => [['titulo' => 'Lead: ' . $p['nome'], 'itens' => $itens]]];
}

function jp_resumo_vendedor($id) {
    require_once __DIR__ . '/vendedores.php';
    global $pdo;
    $st = $pdo->prepare("SELECT id, nome, ativo, email FROM usuarios WHERE id = ? AND role = 'vendedor'"); $st->execute([$id]); $u = $st->fetch(); if (!$u) return null;
    $n = vend_numeros($id);
    return ['texto' => jarvis_plural(jarvis_frase('ok') . ' ' . $u['nome'] . ($u['ativo'] ? '' : ' (desativado)') . ': ' . (int)$n['vendas_mes'] . ' venda(s) no mês, ' . vend_dinheiro($n['comissao_mes']) . ' de comissão no mês e ' . vend_dinheiro($n['a_receber']) . ' a receber. Está negociando com ' . (int)$n['negociando'] . ' cliente(s).'),
        'cartoes' => [['titulo' => $u['nome'], 'itens' => [['texto' => 'Abrir Vendedores', 'link' => 'vendedores.php']]]]];
}

// ---------- leads ----------
function jp_cmd_lead($n, $orig) {
    $t = jp_t();
    $mapaSt = ['novo' => 'novo', 'contatado' => 'contatado', 'chamado' => 'contatado', 'respondeu' => 'respondeu', 'negociando' => 'negociando', 'negociacao' => 'negociando', 'em negociacao' => 'negociando', 'fechado' => 'fechado', 'fechou' => 'fechado', 'descartado' => 'descartado', 'perdido' => 'descartado'];
    if (preg_match('/^(marc\w*|mov\w*|coloc\w*|pass\w*|mud\w*) (o )?(lead|prospect|contato) (.{2,80}) (como|para|pra|em) (novo|contatado|chamado|respondeu|negociando|em negociacao|negociacao|fechado|fechou|descartado|perdido)$/u', $n, $x)
        || preg_match('/^(descart\w*) (o )?(lead|prospect) (.{2,80})()()$/u', $n, $x)) {
        $st = $x[6] !== '' ? $mapaSt[$x[6]] : 'descartado';
        $l = jp_achar_lead($x[4]); if (isset($l['varios'])) return jp_ambiguo('lead', $l['varios'], ''); if (!isset($l['um'])) return jp_nao_achei('lead', $x[4]);
        $r = jp_executar(['tipo' => 'lead_status', 'id' => (int)$l['um']['id'], 'status' => $st]);
        return $r;
    }
    if (preg_match('/^(adi\w*|reagend\w*|cham\w* de novo|lembr\w* de chamar) (o )?(lead )?(.{2,80}) (para|pra|em|daqui a) (amanha|depois de amanha|(\d{1,3}) dias?|uma semana|(\d{1,2}) semanas?)$/u', $n, $x)) {
        $l = jp_achar_lead($x[4]); if (isset($l['varios'])) return jp_ambiguo('lead', $l['varios'], ''); if (!isset($l['um'])) return null;
        $dias = $x[6] === 'amanha' ? 1 : ($x[6] === 'depois de amanha' ? 2 : ($x[6] === 'uma semana' ? 7 : (!empty($x[8]) ? (int)$x[8] * 7 : (int)($x[7] ?? 1))));
        $dias = max(1, min(365, $dias));
        return jp_executar(['tipo' => 'lead_adiar', 'id' => (int)$l['um']['id'], 'dias' => $dias]);
    }
    if (preg_match('/^(anot\w*|registr\w*|escrev\w*) (no|na|do|da|sobre o|sobre a) (lead )?(.{2,60}?)\s*[:,]\s*(.{3,500})$/u', $n, $x)) {
        $l = jp_achar_lead($x[4]); if (isset($l['varios'])) return jp_ambiguo('lead', $l['varios'], ''); if (!isset($l['um'])) return null;
        $nota = jp_orig($orig, '/[:,]\s*(.{3,500})$/u');
        return jp_executar(['tipo' => 'lead_nota', 'id' => (int)$l['um']['id'], 'nota' => mb_substr($nota, 0, 500)]);
    }
    if (preg_match('/^(prepar\w*|escrev\w*|mont\w*|cri\w*) (uma |a )?mensagem (para|pro|pra) (o )?(lead )?(.{2,80})$/u', $n, $x)) {
        require_once __DIR__ . '/jarvis_vendas.php';
        $l = jp_achar_lead($x[6]); if (isset($l['varios'])) return jp_ambiguo('lead', $l['varios'], ''); if (!isset($l['um'])) return jp_nao_achei('lead', $x[6]);
        $ok = jv_sugerir_contato((int)$l['um']['id']);
        jarvis_registrar('vendas', 'Preparou mensagem para o lead ' . $l['um']['nome']);
        return $ok ? ['texto' => "Mensagem para " . $l['um']['nome'] . " preparada, $t. Está nas Aprovações esperando o seu ok.", 'seguir' => ['pergunta' => 'Quer enviar agora?', 'comando' => 'aprovar a proxima']]
            : ['texto' => $l['um']['nome'] . " já tem mensagem na fila, pediu para parar ou está sem WhatsApp, $t."];
    }
    if (preg_match('/^(atribu\w*|pass\w*|entreg\w*|dar|da|de) (o )?lead (.{2,80}) (para|pro|pra|ao|a) (o |a )?(vendedor |vendedora )?(.{2,40})$/u', $n, $x)) {
        $l = jp_achar_lead($x[3]); if (isset($l['varios'])) return jp_ambiguo('lead', $l['varios'], ''); if (!isset($l['um'])) return jp_nao_achei('lead', $x[3]);
        $v = jp_achar_vendedor($x[7]); if (isset($v['varios'])) return jp_ambiguo('vendedor', $v['varios'], ''); if (!isset($v['um'])) return jp_nao_achei('vendedor', $x[7]);
        return jp_confirmar('Confirma passar o lead ' . $l['um']['nome'] . ' para ' . $v['um']['nome'] . '?', ['tipo' => 'lead_vendedor', 'id' => (int)$l['um']['id'], 'vendedor_id' => (int)$v['um']['id']]);
    }
    return null;
}

// ---------- vendedores ----------
function jp_cmd_vendedor($n, $orig) {
    $t = jp_t();
    if (preg_match('/^(desativ\w*|bloque\w*|suspend\w*|ativ\w*|reativ\w*|desbloque\w*) (o |a )?(vendedor|vendedora) (.{2,40})$/u', $n, $x)) {
        $ativo = !preg_match('/^(desativ|bloque|suspend)/u', $x[1]);
        $v = jp_achar_vendedor($x[4]); if (isset($v['varios'])) return jp_ambiguo('vendedor', $v['varios'], ''); if (!isset($v['um'])) return jp_nao_achei('vendedor', $x[4]);
        if ((bool)$v['um']['ativo'] === $ativo) return ['texto' => $v['um']['nome'] . ' já está ' . ($ativo ? 'ativo' : 'desativado') . ", $t."];
        return jp_confirmar('Confirma ' . ($ativo ? 'ATIVAR' : 'DESATIVAR') . ' o acesso de ' . $v['um']['nome'] . '?', ['tipo' => 'vendedor_ativo', 'id' => (int)$v['um']['id'], 'ativo' => $ativo], $ativo ? '' : 'Ele perde o acesso na hora.');
    }
    if (preg_match('/^(liber\w*|devolv\w*|solt\w*) (os )?leads (do|da) (vendedor |vendedora )?(.{2,40})$/u', $n, $x)) {
        $v = jp_achar_vendedor($x[5]); if (isset($v['varios'])) return jp_ambiguo('vendedor', $v['varios'], ''); if (!isset($v['um'])) return jp_nao_achei('vendedor', $x[5]);
        return jp_confirmar('Confirma devolver para a base os leads ainda não fechados de ' . $v['um']['nome'] . '?', ['tipo' => 'vendedor_liberar', 'id' => (int)$v['um']['id']]);
    }
    if (preg_match('/^(marc\w*|confirm\w*|dar baixa n\w*) (a )?(venda|comissao) (do|da|de|para) (.{2,80}?)( como pag[ao]| paga| pago)?$/u', $n, $x)) {
        global $pdo;
        $para = $x[3] === 'venda' ? 'pago' : 'comissao_paga'; $de = $para === 'pago' ? 'aguardando' : 'pago';
        try { $st = $pdo->prepare("SELECT v.id, v.cliente_nome AS nome, v.comissao, u.nome AS vend FROM vendas_vendedor v JOIN usuarios u ON u.id = v.vendedor_id WHERE v.status = ? ORDER BY v.id DESC LIMIT 200"); $st->execute([$de]); $rs = $st->fetchAll(); } catch (PDOException $e) { $rs = []; }
        $alvo = jp_escolher($rs, $x[5]);
        if (!isset($alvo['um'])) { $alvo = jp_escolher($rs, $x[5], 'vend'); }
        if (isset($alvo['varios'])) return jp_ambiguo('venda', $alvo['varios'], '');
        if (!isset($alvo['um'])) return ['texto' => 'Não achei venda ' . ($de === 'aguardando' ? 'esperando pagamento' : 'com comissão liberada') . " de \"$x[5]\", $t."];
        $vv = $alvo['um'];
        return jp_confirmar($para === 'pago' ? 'Confirma que o cliente ' . $vv['nome'] . ' pagou? A comissão de ' . jarvis_dinheiro($vv['comissao']) . ' fica liberada para ' . $vv['vend'] . '.'
            : 'Confirma que a comissão de ' . jarvis_dinheiro($vv['comissao']) . ' (' . $vv['nome'] . ') foi paga a ' . $vv['vend'] . '?', ['tipo' => 'venda_status', 'id' => (int)$vv['id'], 'de' => $de, 'para' => $para]);
    }
    return null;
}

// ============================================================
// EXECUTAR (só com ação guardada no servidor; tudo revalidado aqui)
// ============================================================
function jp_executar($a, $guardarDesfazer = true) {
    if (!jp_pode_agir() || !is_array($a)) return ['texto' => 'Não tenho permissão para isso.'];
    $risco = jp_risco($a);
    // Crítico nunca pelo WhatsApp, nem se a ação foi guardada antes por outro caminho
    if ($risco === 'critico' && !empty($GLOBALS['jarvis_canal_whatsapp'])) return ['texto' => 'Ação crítica: só pelo painel, ' . jp_t() . '.'];
    $r = jp_executar_acao($a, $guardarDesfazer);
    jp_auditar($a, $risco, is_array($r) ? $r : []);
    return $r;
}

function jp_executar_acao($a, $guardarDesfazer = true) {
    global $pdo;
    $t = jp_t(); $tipo = (string)($a['tipo'] ?? ''); $id = (int)($a['id'] ?? 0);
    try {
        switch ($tipo) {
            case 'os':
                require_once __DIR__ . '/jarvis_os.php';
                return jos_executar($a);
            case 'empresa_status':
                $st = (string)$a['status'];
                if (!in_array($st, ['ativo', 'suspenso', 'cancelado', 'pendente'], true)) break;
                $q = $pdo->prepare("SELECT nome, status FROM empresas WHERE id = ?"); $q->execute([$id]); $e = $q->fetch(); if (!$e) return ['texto' => "Esse cliente não existe mais, $t."];
                $pdo->prepare("UPDATE empresas SET status = ? WHERE id = ?")->execute([$st, $id]);
                $pdo->prepare("UPDATE usuarios SET ativo = ? WHERE empresa_id = ? AND role = 'empresa'")->execute([in_array($st, ['ativo', 'pendente'], true) ? 'true' : 'false', $id]);
                gds_cache_invalidar($id);
                if ($guardarDesfazer) jp_desfazer_guardar($e['nome'] . ' voltou para ' . $e['status'], ['tipo' => 'empresa_status', 'id' => $id, 'status' => $e['status']]);
                jarvis_registrar('acao', $e['nome'] . ': ' . $e['status'] . ' → ' . $st);
                return ['texto' => "Feito, $t. " . $e['nome'] . ' agora está ' . ['ativo' => 'ativa', 'suspenso' => 'suspensa', 'cancelado' => 'cancelada', 'pendente' => 'pendente'][$st] . '. Se mudar de ideia, diga "desfazer".'];
            case 'site_publicar':
                $pub = !empty($a['publicar']);
                $q = $pdo->prepare("SELECT e.nome, s.publicado FROM empresas e JOIN sites s ON s.empresa_id = e.id WHERE e.id = ?"); $q->execute([$id]); $e = $q->fetch();
                if (!$e) return ['texto' => "Esse cliente ainda não tem site criado, $t."];
                $pdo->prepare("UPDATE sites SET publicado = ?, atualizado_em = NOW() WHERE empresa_id = ?")->execute([$pub ? 'true' : 'false', $id]);
                gds_cache_invalidar($id);
                if ($guardarDesfazer) jp_desfazer_guardar('site de ' . $e['nome'] . ($pub ? ' voltou para rascunho' : ' voltou ao ar'), ['tipo' => 'site_publicar', 'id' => $id, 'publicar' => (bool)$e['publicado']]);
                jarvis_registrar('acao', 'Site de ' . $e['nome'] . ($pub ? ' publicado.' : ' tirado do ar.'));
                return ['texto' => "Pronto, $t. O site de " . $e['nome'] . ($pub ? ' está no ar.' : ' saiu do ar.')];
            case 'empresa_plano':
                $q = $pdo->prepare("SELECT e.nome, e.plano_id, (SELECT nome FROM planos WHERE id = ?) AS novo FROM empresas e WHERE e.id = ?"); $q->execute([(int)$a['plano_id'], $id]); $e = $q->fetch();
                if (!$e || $e['novo'] === null) break;
                $pdo->prepare("UPDATE empresas SET plano_id = ? WHERE id = ?")->execute([(int)$a['plano_id'], $id]);
                if ($guardarDesfazer && $e['plano_id']) jp_desfazer_guardar('plano de ' . $e['nome'] . ' voltou ao anterior', ['tipo' => 'empresa_plano', 'id' => $id, 'plano_id' => (int)$e['plano_id']]);
                jarvis_registrar('acao', $e['nome'] . ' passou para o plano ' . $e['novo']);
                return ['texto' => "Feito, $t. " . $e['nome'] . ' agora está no ' . $e['novo'] . '.'];
            case 'empresa_vencimento':
                $dias = max(-365, min(365, (int)$a['dias']));
                $q = $pdo->prepare("SELECT vencimento FROM empresas WHERE id = ?"); $q->execute([$id]); $antes = $q->fetchColumn();
                if ($antes === false) break;
                $q = $pdo->prepare("UPDATE empresas SET vencimento = COALESCE(vencimento, CURRENT_DATE) + ?::int WHERE id = ? RETURNING nome, vencimento"); $q->execute([$dias, $id]); $e = $q->fetch();
                if (!$e) break;
                // desfazer devolve exatamente a data de antes (inclusive "sem vencimento")
                if ($guardarDesfazer) jp_desfazer_guardar('vencimento de ' . $e['nome'] . ' voltou', ['tipo' => 'empresa_vencimento_volta', 'id' => $id, 'valor' => $antes]);
                jarvis_registrar('acao', 'Vencimento de ' . $e['nome'] . ' agora ' . $e['vencimento']);
                return ['texto' => "Pronto, $t. O vencimento de " . $e['nome'] . ' agora é ' . date('d/m/Y', strtotime($e['vencimento'])) . '.'];
            case 'empresa_vencimento_volta':
                $v = $a['valor'] ?? null;
                if ($v !== null && !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$v)) break;
                $q = $pdo->prepare("UPDATE empresas SET vencimento = ?::date WHERE id = ? RETURNING nome"); $q->execute([$v, $id]); $nm = $q->fetchColumn();
                if ($nm === false) break;
                jarvis_registrar('acao', 'Vencimento de ' . $nm . ' voltou para ' . ($v ?: 'vazio'));
                return ['texto' => "Pronto, $t. O vencimento de $nm voltou" . ($v ? ' para ' . date('d/m/Y', strtotime($v)) : ' a ficar em branco') . '.'];
            case 'mensagem':
                require_once __DIR__ . '/jarvis_acoes.php';
                $msg = mb_substr(trim(strip_tags((string)$a['msg'])), 0, 800);
                if ($msg === '') break;
                if ($a['alvo'] === 'cliente') { $q = $pdo->prepare("SELECT nome, COALESCE(NULLIF(whatsapp,''), telefone) AS tel FROM empresas WHERE id = ?"); }
                else { $q = $pdo->prepare("SELECT nome, whatsapp AS tel FROM prospects WHERE id = ? AND optout_em IS NULL"); }
                $q->execute([$id]); $alvo = $q->fetch(); if (!$alvo) break;
                $chave = 'jarvis_msg:' . $a['alvo'] . ':' . $id . ':' . substr(md5($msg . date('YmdHi')), 0, 10);
                ja_sugerir($chave, $a['alvo'] === 'lead' ? 'followup' : 'risco', 'Mensagem pedida pelo dono: ' . $alvo['nome'], $alvo['nome'], $alvo['tel'], $msg, $a['alvo'] === 'lead' ? 'prospeccao.php?id=' . $id : 'empresa_editar.php?id=' . $id, $id);
                $q = $pdo->prepare("SELECT id FROM jarvis_acoes WHERE chave = ?"); $q->execute([$chave]); $aid = (int)$q->fetchColumn();
                $r = $aid ? jarvis_acao_aprovar($aid) : ['ok' => false, 'erro' => 'não consegui preparar'];
                if (!$r['ok']) return ['texto' => 'Não consegui enviar: ' . $r['erro']];
                return ['texto' => $r['status'] === 'executada' ? "Enviado para " . $alvo['nome'] . ", $t." : "O WhatsApp da plataforma não está configurado, $t. Deixei o link pronto nas Aprovações (feitas) para um toque."];
            case 'lead_status':
                $st = (string)$a['status'];
                if (!in_array($st, ['novo', 'contatado', 'respondeu', 'negociando', 'fechado', 'descartado'], true)) break;
                $q = $pdo->prepare("SELECT nome, status FROM prospects WHERE id = ?"); $q->execute([$id]); $l = $q->fetch(); if (!$l) break;
                $pdo->prepare("UPDATE prospects SET status = ?, atualizado_em = NOW(), contatado_em = CASE WHEN ? <> 'novo' THEN COALESCE(contatado_em, NOW()) ELSE contatado_em END WHERE id = ?")->execute([$st, $st, $id]);
                if ($guardarDesfazer) jp_desfazer_guardar('lead ' . $l['nome'] . ' voltou para ' . ($l['status'] ?: 'novo'), ['tipo' => 'lead_status', 'id' => $id, 'status' => $l['status'] ?: 'novo']);
                jarvis_registrar('vendas', 'Lead ' . $l['nome'] . ': ' . ($l['status'] ?: 'novo') . ' → ' . $st);
                return ['texto' => "Feito, $t. O lead " . $l['nome'] . " agora está como $st."];
            case 'lead_adiar':
                $dias = max(1, min(365, (int)$a['dias']));
                $q = $pdo->prepare("UPDATE prospects SET proximo_contato = CURRENT_DATE + ?::int, atualizado_em = NOW() WHERE id = ? RETURNING nome, proximo_contato"); $q->execute([$dias, $id]); $l = $q->fetch(); if (!$l) break;
                jarvis_registrar('vendas', 'Adiou o lead ' . $l['nome'] . ' para ' . $l['proximo_contato']);
                return ['texto' => "Anotado, $t. Volto a lembrar do lead " . $l['nome'] . ' em ' . date('d/m', strtotime($l['proximo_contato'])) . '.'];
            case 'lead_nota':
                $nota = mb_substr(trim(strip_tags((string)$a['nota'])), 0, 500); if ($nota === '') break;
                $q = $pdo->prepare("UPDATE prospects SET observacoes = TRIM(BOTH E'\\n' FROM COALESCE(observacoes,'') || E'\\n' || ?), atualizado_em = NOW() WHERE id = ? RETURNING nome"); $q->execute([date('d/m') . ' — ' . $nota, $id]);
                $nome = $q->fetchColumn(); if (!$nome) break;
                jarvis_registrar('vendas', 'Anotou no lead ' . $nome);
                return ['texto' => "Anotado no lead $nome, $t."];
            case 'lead_vendedor':
                $vid = (int)$a['vendedor_id'];
                $q = $pdo->prepare("SELECT nome FROM usuarios WHERE id = ? AND role = 'vendedor'"); $q->execute([$vid]); $vn = $q->fetchColumn(); if (!$vn) break;
                $q = $pdo->prepare("UPDATE prospects SET vendedor_id = ?, vendedor_em = NOW() WHERE id = ? RETURNING nome"); $q->execute([$vid, $id]); $ln = $q->fetchColumn(); if (!$ln) break;
                jarvis_registrar('vendas', "Passou o lead $ln para $vn");
                return ['texto' => "Feito, $t. O lead $ln agora é de $vn."];
            case 'vendedor_ativo':
                $at = !empty($a['ativo']);
                $q = $pdo->prepare("UPDATE usuarios SET ativo = ? WHERE id = ? AND role = 'vendedor' RETURNING nome"); $q->execute([$at ? 'true' : 'false', $id]); $vn = $q->fetchColumn(); if (!$vn) break;
                if (!$at) $pdo->prepare("DELETE FROM sessoes_lembradas WHERE usuario_id = ?")->execute([$id]);
                if ($guardarDesfazer) jp_desfazer_guardar("acesso de $vn voltou", ['tipo' => 'vendedor_ativo', 'id' => $id, 'ativo' => !$at]);
                jarvis_registrar('acao', "Vendedor $vn " . ($at ? 'ativado' : 'desativado'));
                return ['texto' => "Pronto, $t. $vn está " . ($at ? 'com acesso liberado.' : 'sem acesso.')];
            case 'vendedor_liberar':
                $q = $pdo->prepare("UPDATE prospects SET vendedor_id = NULL WHERE vendedor_id = ? AND status IN ('novo','contatado','respondeu','descartado')"); $q->execute([$id]);
                jarvis_registrar('acao', 'Liberou ' . $q->rowCount() . ' lead(s) de um vendedor');
                return ['texto' => jarvis_plural("Feito, $t. " . $q->rowCount() . ' lead(s) voltaram para a base.')];
            case 'venda_status':
                $de = (string)$a['de']; $para = (string)$a['para'];
                if (!in_array([$de, $para], [['aguardando', 'pago'], ['pago', 'comissao_paga']], true)) break;
                $q = $pdo->prepare("UPDATE vendas_vendedor SET status = ?, pago_em = CASE WHEN ? = 'pago' THEN NOW() ELSE pago_em END, comissao_paga_em = CASE WHEN ? = 'comissao_paga' THEN NOW() ELSE comissao_paga_em END WHERE id = ? AND status = ? RETURNING cliente_nome");
                $q->execute([$para, $para, $para, $id, $de]); $cn = $q->fetchColumn();
                if (!$cn) return ['texto' => "Essa venda já mudou de situação, $t."];
                jarvis_registrar('vendas', "Venda $cn: $de → $para");
                return ['texto' => $para === 'pago' ? "Pagamento de $cn confirmado, $t. A comissão foi liberada para o vendedor." : "Comissão de $cn marcada como paga, $t."];
            case 'aprovar':
                require_once __DIR__ . '/jarvis_acoes.php';
                $ok = 0; $man = 0; $err = [];
                foreach (array_slice((array)$a['ids'], 0, 30) as $aid) { $r = jarvis_acao_aprovar((int)$aid); if ($r['ok']) { $r['status'] === 'manual' ? $man++ : $ok++; } else $err[] = $r['erro']; }
                return ['texto' => jarvis_plural("Pronto, $t. $ok enviada(s)" . ($man ? ", $man com link pronto (WhatsApp da plataforma não configurado)" : '') . ($err ? '. ' . count($err) . ' não foram: ' . $err[0] : '') . '.')];
            case 'recusar':
                require_once __DIR__ . '/jarvis_acoes.php';
                foreach (array_slice((array)$a['ids'], 0, 100) as $aid) jarvis_acao_recusar((int)$aid);
                return ['texto' => "Recusadas, $t."];
            case 'config':
                $k = (string)$a['k']; $c = jp_chaves()[$k] ?? null; if (!$c) break;
                $valor = $c[2] === 'ia' ? ($a['valor'] === 'nunca' ? 'nunca' : 'auto') : ($a['valor'] === '1' ? '1' : '0');
                $antes = jp_ler_cfg($c[1]);
                jp_gravar_cfg($c[1], str_starts_with($c[1], 'perfil:') && $c[2] === 'bool' ? $valor === '1' : $valor);
                if ($k === 'piloto' && $valor === '1' && (int)get_config('prosp_auto_inicio', '0') === 0) set_config('prosp_auto_inicio', (string)time());
                if ($guardarDesfazer) jp_desfazer_guardar($c[0] . ' voltou como estava', ['tipo' => 'config', 'k' => $k, 'valor' => $antes === 'true' ? '1' : $antes]);
                jarvis_registrar('ajustes', ucfirst($c[0]) . ': ' . ($valor === '1' || $valor === 'auto' ? 'ligado' : 'desligado'));
                $lig = $valor === '1' || $valor === 'auto';
                return ['texto' => "Feito, $t. " . ucfirst($c[0]) . ($lig ? ' ligado.' : ' desligado.'), 'controle' => in_array($k, ['voz', 'voz_sempre'], true) ? 'recarregar_cfg' : null, 'cfg' => $k === 'voz_sempre' ? ['voz_sempre' => $lig] : []];
            case 'numero':
                $k = (string)$a['k']; $c = jp_numeros_cfg()[$k] ?? null; if (!$c) break;
                $v = max($c[2], min($c[3], (float)$a['valor'])); $v = $c[4] ? round($v, 2) : (int)$v;
                $antes = jp_ler_cfg($c[1]);
                jp_gravar_cfg($c[1], str_starts_with($c[1], 'perfil:') ? $v : ($c[4] ? number_format($v, 2, '.', '') : (string)$v));
                if ($guardarDesfazer && $antes !== '') jp_desfazer_guardar($c[0] . ' voltou para ' . $antes, ['tipo' => 'numero', 'k' => $k, 'valor' => (float)$antes]);
                jarvis_registrar('ajustes', ucfirst($c[0]) . ': ' . $v);
                return ['texto' => "Feito, $t. " . ucfirst($c[0]) . ' agora é ' . ($c[4] && $k !== 'comissao' ? jarvis_dinheiro($v) : str_replace('.', ',', (string)$v)) . '.'];
            case 'perfil':
                $campo = (string)$a['campo'];
                if ($campo !== 'personalidade' || !isset(JARVIS_PERSONALIDADES[$a['valor'] ?? ''])) break;
                jp_gravar_cfg('perfil:personalidade', $a['valor']);
                return ['texto' => 'Personalidade restaurada.'];
            case 'rotina':
                @set_time_limit(180);
                $q2 = (string)$a['qual'];
                if ($q2 === 'radar') { require_once __DIR__ . '/jarvis_radar.php'; $c = jarvis_radar_coletar(); return ['texto' => $c['itens'] ? "Radar atualizado, $t. " . count($c['itens']) . ' tendência(s) lidas.' : "As fontes de tendência não responderam agora, $t."]; }
                if ($q2 === 'concorrentes') { require_once __DIR__ . '/jarvis_concorrentes.php'; $rel = jarvis_concorrentes_verificar_todos(); return ['texto' => $rel ? count($rel) . " concorrente(s) com mudança, $t. Veja a aba Concorrentes." : "Nenhuma mudança nos concorrentes desde a última leitura, $t."]; }
                if ($q2 === 'sugestoes') { require_once __DIR__ . '/jarvis_acoes.php'; $nn = jarvis_acoes_gerar(); return ['texto' => jarvis_plural($nn ? "$nn nova(s) sugestão(ões) nas Aprovações, $t." : "Nenhuma sugestão nova agora, $t.")]; }
                if ($q2 === 'regua') { require_once __DIR__ . '/jarvis_dinheiro.php'; $nn = jd_regua_gerar(); return ['texto' => jarvis_plural((int)$nn ? (int)$nn . " cobrança(s) preparada(s) nas Aprovações, $t." : "Ninguém para cobrar pela régua agora, $t.")]; }
                break;
            case 'despesa_remover':
                require_once __DIR__ . '/jarvis_dinheiro.php';
                return ['texto' => jd_despesa_remover($id) ? "Despesa apagada, $t." : "Não achei essa despesa, $t."];
            case 'memoria_apagar':
                if ($a['ids'] === 'todas') { $pdo->exec("DELETE FROM jarvis_memoria"); jarvis_esquecer_compartilhada('todas'); jarvis_registrar('memoria', 'Apagou toda a memória.'); return ['texto' => "Memória apagada, $t. Começo do zero."]; }
                $ids = array_values(array_filter(array_map('intval', (array)$a['ids'])));
                if (!$ids) break;
                $pdo->prepare("DELETE FROM jarvis_memoria WHERE id IN (" . implode(',', array_fill(0, count($ids), '?')) . ")")->execute($ids);
                jarvis_esquecer_compartilhada($ids);
                jarvis_registrar('memoria', 'Esqueceu ' . count($ids) . ' item(ns).');
                return ['texto' => "Esquecido, $t."];
            case 'conversa_apagar':
                $pdo->exec("DELETE FROM jarvis_mensagens");
                jarvis_registrar('conversa', 'Conversa apagada pelo dono.');
                return ['texto' => "Conversa apagada, $t."];
        }
    } catch (PDOException $e) {
        error_log('GDS jarvis poderes: ' . $tipo . ' ' . $e->getMessage());
        return ['texto' => "Não consegui fazer isso agora, $t. O banco recusou a mudança."];
    }
    return ['texto' => "Não consegui fazer isso, $t."];
}
