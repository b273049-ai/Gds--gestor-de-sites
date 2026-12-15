<?php
// ============================================================
// JARVIS — assistente do dono da plataforma (Admin → Jarvis). Etapa 1 (migração 50).
// Princípio: SEM IA PRIMEIRO. Cada pedido passa por um roteador de regras (comandos do negócio,
// memória, ajustes); só o que as regras não resolvem vai para a IA — e só se o dono permitir e
// o limite do dia não tiver acabado. Sem IA, nada para: ele responde pelas regras e diz o que sabe fazer.
// Tudo o que é pessoal (nome do assistente, como chama o dono, personalidade, voz, IA) é configurável
// em configuracoes.jarvis_perfil — pensado para virar recurso de outros assinantes no futuro.
// Plano completo: docs/jarvis/BRIEFING.md
// ============================================================
require_once __DIR__ . '/inteligencia.php';
require_once __DIR__ . '/jarvis_conversa.php';
require_once __DIR__ . '/vendedores.php';

const JARVIS_PERSONALIDADES = [
    'homem_de_ferro' => ['rotulo' => 'Estilo Homem de Ferro', 'desc' => 'Formal, elegante e espirituoso.'],
    'parceiro' => ['rotulo' => 'Parceiro de trabalho', 'desc' => 'Descontraído, motivador, fala como amigo.'],
    'consultor' => ['rotulo' => 'Consultor direto', 'desc' => 'Objetivo, poucas palavras, foco em números.'],
];

function jarvis_perfil() {
    if (isset($GLOBALS['jarvis_perfil_cache'])) return $GLOBALS['jarvis_perfil_cache'];
    $p = &$GLOBALS['jarvis_perfil_cache'];
    $salvo = json_decode((string)get_config('jarvis_perfil', ''), true) ?: [];
    $nomeDono = trim(explode(' ', (string)($_SESSION['nome'] ?? ''))[0]);
    return $p = array_merge([
        'nome' => 'Jarvis',                        // nome do assistente
        'tratamento' => $nomeDono ?: 'senhor',     // como ele chama o dono
        'personalidade' => 'homem_de_ferro',
        'voz' => true,                             // responde em voz (navegador) quando o pedido foi por voz
        'voz_sempre' => false,                     // fala toda resposta, mesmo digitada
        'velocidade' => 1.0,
        'tom' => 0.92,                             // tom da voz (0,5 grave … 1,5 agudo)
        'ia' => 'auto',                            // auto (só quando as regras não resolvem) | nunca
        'limite_ia_dia' => 30,
        'radar' => true,                           // radar de tendências diário (etapa 2)
        'radar_hora' => '07:30',
        'radar_whatsapp' => true,                  // manda o resumo da manhã no WhatsApp de alertas
        'nichos' => null,                          // null = nichos padrão (JARVIS_NICHOS_PADRAO)
        'publico' => 'quem usa celular e redes sociais todo dia (público geral, não especialista)', // para quem os roteiros são feitos
        'relatorio' => true,                       // relatório semanal (domingo)
        'whatsapp_comando' => true,                // atende por WhatsApp (texto e áudio) os números de alerta do dono
    ], array_intersect_key($salvo, array_flip(['whatsapp_comando', 'nome', 'tratamento', 'personalidade', 'voz', 'voz_sempre', 'velocidade', 'tom', 'ia', 'limite_ia_dia', 'radar', 'radar_hora', 'radar_whatsapp', 'nichos', 'publico', 'relatorio'])),
        // Jarvis do vendedor: chama o vendedor pelo nome dele e nunca usa IA (custo zero e nenhum dado da plataforma sai daqui)
        ($_SESSION['role'] ?? '') === 'vendedor' ? ['tratamento' => $nomeDono ?: 'parceiro', 'ia' => 'nunca', 'voz_sempre' => false] : []);
}

function jarvis_perfil_salvar($dados) {
    $atual = jarvis_perfil();
    $novo = [
        'nome' => mb_substr(trim(strip_tags((string)($dados['nome'] ?? $atual['nome']))), 0, 30) ?: 'Jarvis',
        'tratamento' => mb_substr(trim(strip_tags((string)($dados['tratamento'] ?? $atual['tratamento']))), 0, 40) ?: 'senhor',
        'personalidade' => isset(JARVIS_PERSONALIDADES[$dados['personalidade'] ?? '']) ? $dados['personalidade'] : $atual['personalidade'],
        'voz' => !empty($dados['voz']),
        'voz_sempre' => !empty($dados['voz_sempre']),
        'velocidade' => max(0.7, min(1.4, round((float)($dados['velocidade'] ?? $atual['velocidade']), 1))),
        'tom' => max(0.5, min(1.5, round((float)($dados['tom'] ?? $atual['tom']), 2))),
        'ia' => ($dados['ia'] ?? $atual['ia']) === 'nunca' ? 'nunca' : 'auto',
        'limite_ia_dia' => max(0, min(500, (int)($dados['limite_ia_dia'] ?? $atual['limite_ia_dia']))),
        'radar' => array_key_exists('radar_hora', $dados) ? !empty($dados['radar']) : $atual['radar'],
        'radar_hora' => preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string)($dados['radar_hora'] ?? '')) ? $dados['radar_hora'] : $atual['radar_hora'],
        'radar_whatsapp' => array_key_exists('radar_hora', $dados) ? !empty($dados['radar_whatsapp']) : $atual['radar_whatsapp'],
        'relatorio' => array_key_exists('radar_hora', $dados) ? !empty($dados['relatorio']) : $atual['relatorio'],
        'whatsapp_comando' => array_key_exists('radar_hora', $dados) ? !empty($dados['whatsapp_comando']) : $atual['whatsapp_comando'],
        'publico' => mb_substr(trim(strip_tags((string)($dados['publico'] ?? $atual['publico']))), 0, 80) ?: 'quem usa celular e redes sociais todo dia (público geral, não especialista)',
        'nichos' => array_key_exists('nicho_nome', $dados) ? jarvis_nichos_normalizar((array)$dados['nicho_nome'], (array)($dados['nicho_palavras'] ?? [])) : $atual['nichos'],
    ];
    set_config('jarvis_perfil', json_encode($novo, JSON_UNESCAPED_UNICODE));
    unset($GLOBALS['jarvis_perfil_cache']);
    jarvis_registrar('ajustes', 'Perfil do assistente atualizado.');
    return $novo;
}

// Nichos vindos do formulário (nome + palavras escolhidas nos botões); no máximo 6, cada um com até 30 palavras
function jarvis_nichos_normalizar($nomes, $palavras) {
    $out = [];
    foreach ($nomes as $i => $nome) {
        $nome = mb_substr(trim(strip_tags((string)$nome)), 0, 40);
        $pal = array_slice(array_values(array_unique(array_filter(array_map(fn($w) => mb_substr(trim(strip_tags($w)), 0, 40), explode(',', (string)($palavras[$i] ?? '')))))), 0, 30);
        if ($nome !== '' && $pal) $out[] = ['nome' => $nome, 'palavras' => implode(', ', $pal)];
        if (count($out) >= 6) break;
    }
    return $out ?: null;
}

// ---------- personalidade (frases sem IA) ----------
function jarvis_frase($tipo) {
    $p = jarvis_perfil(); $t = $p['tratamento'];
    $f = [
        'homem_de_ferro' => [
            'ok' => ["Às suas ordens, $t.", "Muito bem, $t.", "Pois não, $t.", "Com prazer, $t.", "Aqui está, $t.", "Já verifiquei, $t.", "Prontamente, $t.", "Dei uma olhada, $t."],
            'saudacao' => ["Bom dia, $t. Todos os sistemas operacionais.", "Olá, $t. Em que posso ser útil?", "De volta ao trabalho, $t? Estou pronto."],
            'nao_sei' => ["Receio que isso ainda esteja fora do meu alcance sem a IA, $t.", "Ainda não fui treinado para isso sem a IA, $t."],
        ],
        'parceiro' => [
            'ok' => ["Bora, $t!", "Fechou, $t!", "Deixa comigo, $t!", "Olha só, $t:", "Saiu do forno, $t!"],
            'saudacao' => ["E aí, $t! Bora fazer acontecer hoje?", "Fala, $t! Tô por aqui."],
            'nao_sei' => ["Essa eu ainda não sei sem a IA, $t."],
        ],
        'consultor' => [
            'ok' => ["Certo.", "Feito.", "Segue."],
            'saudacao' => ["Pronto. O que precisa, $t?"],
            'nao_sei' => ["Sem IA, não consigo responder isso."],
        ],
    ][$p['personalidade']] ?? [];
    $opcoes = $f[$tipo] ?? [''];
    $hora = (int)date('G');
    if ($tipo === 'saudacao' && $p['personalidade'] === 'homem_de_ferro') {
        $periodo = $hora < 12 ? 'Bom dia' : ($hora < 18 ? 'Boa tarde' : 'Boa noite');
        $opcoes[0] = "$periodo, $t. Todos os sistemas operacionais.";
    }
    return jarvis_sortear($opcoes);
}

// ---------- texto ----------
function jarvis_normalizar($s) {
    $s = mb_strtolower(trim((string)$s));
    $s = strtr($s, ['á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'é' => 'e', 'ê' => 'e', 'í' => 'i', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ü' => 'u', 'ç' => 'c']);
    return preg_replace('/\s+/', ' ', $s);
}
function jarvis_dinheiro($v) { return intel_dinheiro($v); }

// ---------- histórico, conversa, uso de IA ----------
function jarvis_registrar($acao, $detalhe, $status = 'feito') {
    global $pdo;
    try { $pdo->prepare("INSERT INTO jarvis_historico (acao, detalhe, status) VALUES (?,?,?)")->execute([mb_substr($acao, 0, 60), mb_substr((string)$detalhe, 0, 2000), $status]); } catch (PDOException $e) {}
}
function jarvis_guardar_msg($papel, $texto, $fonte = 'regra', $intencao = null, $dados = null) {
    global $pdo;
    try {
        $pdo->prepare("INSERT INTO jarvis_mensagens (papel, texto, fonte, intencao, dados) VALUES (?,?,?,?,?)")
            ->execute([$papel, mb_substr((string)$texto, 0, 8000), $fonte, $intencao, $dados ? json_encode($dados, JSON_UNESCAPED_UNICODE) : null]);
    } catch (PDOException $e) {}
}
function jarvis_conversa($limite = 40) {
    global $pdo;
    try {
        $r = $pdo->query("SELECT id, papel, texto, fonte, dados, criado_em FROM jarvis_mensagens ORDER BY id DESC LIMIT " . (int)$limite)->fetchAll();
        return array_reverse($r);
    } catch (PDOException $e) { return []; }
}
function jarvis_uso_hoje() {
    global $pdo;
    try { return (int)$pdo->query("SELECT chamadas FROM jarvis_uso_ia WHERE dia = CURRENT_DATE")->fetchColumn(); } catch (PDOException $e) { return 0; }
}
function jarvis_contar_ia() {
    global $pdo;
    try { $pdo->exec("INSERT INTO jarvis_uso_ia (dia, chamadas) VALUES (CURRENT_DATE, 1) ON CONFLICT (dia) DO UPDATE SET chamadas = jarvis_uso_ia.chamadas + 1"); } catch (PDOException $e) {}
}
function jarvis_ia_disponivel() {
    $p = jarvis_perfil();
    if ($p['ia'] === 'nunca' || !function_exists('ia_configurada') || !ia_configurada()) return false;
    return jarvis_uso_hoje() < (int)$p['limite_ia_dia'];
}

// ---------- memória (sem IA) ----------
function jarvis_memorias($limite = 50) {
    global $pdo;
    try { return $pdo->query("SELECT id, tipo, texto, criado_em FROM jarvis_memoria ORDER BY id DESC LIMIT " . (int)$limite)->fetchAll(); } catch (PDOException $e) { return []; }
}
function jarvis_lembrar($texto, $tipo = 'fato') {
    global $pdo;
    $texto = mb_substr(trim(strip_tags($texto)), 0, 500);
    if ($texto === '') return false;
    $st = $pdo->prepare("INSERT INTO jarvis_memoria (tipo, texto) VALUES (?,?) RETURNING id");
    $st->execute([$tipo, $texto]);
    $id = (int)$st->fetchColumn();
    jarvis_registrar('memoria', 'Guardou: ' . $texto);
    // Memória compartilhada: o que o dono mandou guardar vale também para o Cérebro (preferência, confiança 100)
    require_once __DIR__ . '/cerebro_nucleo.php';
    cerebro_conhecimento_salvar($texto, ['chave' => 'jarvis_memoria:' . $id, 'categoria' => 'preferencia', 'tipo' => 'preferencia', 'origem' => 'dono', 'confianca' => 100, 'fonte' => 'Dito ao Jarvis pelo dono.']);
    return true;
}

// Esquecer no Jarvis = expirar na memória compartilhada (fica no histórico de versões, não é usado mais)
function jarvis_esquecer_compartilhada($ids) {
    require_once __DIR__ . '/cerebro_nucleo.php';
    if ($ids === 'todas') {
        foreach (cerebro_q("SELECT chave FROM cerebro_conhecimento WHERE chave LIKE 'jarvis_memoria:%' AND status <> 'expirado'") as $r) cerebro_conhecimento_status($r['chave'], 'expirado', 'Dono pediu para esquecer tudo.');
        return;
    }
    foreach ((array)$ids as $id) cerebro_conhecimento_status('jarvis_memoria:' . (int)$id, 'expirado', 'Dono pediu para esquecer.');
}

function jarvis_cmd_cerebro_status($m, $orig) {
    require_once __DIR__ . '/cerebro_nucleo.php';
    return ['texto' => cerebro_status_texto(), 'cartoes' => [['titulo' => 'Cérebro', 'itens' => [['texto' => 'Abrir a central do Cérebro', 'link' => 'cerebro.php']]]]];
}

function jarvis_cmd_cerebro_parar($m, $orig) {
    require_once __DIR__ . '/cerebro_nucleo.php';
    $emerg = str_contains(jarvis_normalizar($orig), 'emergencia');
    if ($emerg) { require_once __DIR__ . '/prospeccao_piloto.php'; cerebro_controle('emergencia', true); }
    else cerebro_controle('cerebro', true);
    $t = jarvis_perfil()['tratamento'];
    return ['texto' => $emerg ? "Parada de emergência acionada, $t. O cérebro, as minhas rotinas automáticas e o piloto da prospecção estão parados. Para retomar, use Admin → Cérebro."
        : "Cérebro pausado, $t. Para retomar, use Admin → Cérebro."];
}

// ---------- números do negócio (mesma fonte do Dashboard e da Central de inteligência) ----------
function jarvis_numeros() {
    global $pdo;
    $um = function ($sql) use ($pdo) { try { return $pdo->query($sql)->fetch() ?: []; } catch (PDOException $e) { return []; } };
    $saude = intel_saude_empresas();
    $prev = intel_previsao($saude);
    $atras = $um("SELECT COUNT(*) c, COALESCE(SUM(valor),0) v FROM pagamentos_assinaturas WHERE status IN ('pendente','atrasado') AND vencimento < CURRENT_DATE");
    $quentes = $um("SELECT COUNT(*) FILTER (WHERE quer_site_em IS NOT NULL AND status NOT IN ('fechado','descartado','cliente')) quer,
        COUNT(*) FILTER (WHERE previa_aberta_em > NOW() - INTERVAL '3 days' AND status NOT IN ('fechado','descartado','negociando','cliente')) abriu,
        COUNT(*) FILTER (WHERE respondeu_em IS NOT NULL AND status='respondeu') resp FROM prospects");
    return [
        'clientes_ativos' => (int)($um("SELECT COUNT(*) c FROM empresas WHERE status='ativo'")['c'] ?? 0),
        'mrr' => (float)$prev['mrr'],
        'receita_mes' => (float)($um("SELECT COALESCE(SUM(valor),0) v FROM pagamentos_assinaturas WHERE status='pago' AND estornado_em IS NULL AND date_trunc('month', pago_em) = date_trunc('month', CURRENT_DATE)")['v'] ?? 0),
        'previsao_30' => (float)$prev['mes1'],
        'em_risco' => (float)$prev['em_risco'],
        'atrasadas' => (int)($atras['c'] ?? 0), 'atrasadas_valor' => (float)($atras['v'] ?? 0),
        'leads_quentes' => (int)($quentes['quer'] ?? 0) + (int)($quentes['abriu'] ?? 0) + (int)($quentes['resp'] ?? 0),
        'risco_alto' => count(array_filter($saude, fn($s) => $s['risco'] === 'alto')),
        'rascunhos' => (int)($um("SELECT COUNT(*) c FROM sites s JOIN empresas e ON e.id=s.empresa_id WHERE s.publicado=false AND e.status='ativo'")['c'] ?? 0),
        '_saude' => $saude, '_prev' => $prev,
    ];
}

// ---------- comandos (intenções sem IA) ----------
// Cada comando: [nome, regex sobre o texto normalizado, função]. Ordem importa (mais específico primeiro).
function jarvis_comandos() {
    return [
        // dinheiro (etapa 8, jarvis_dinheiro.php — carregado só quando usado). "anota um gasto" vem antes de "anota" (memória).
        ['despesa', '/^(eu )?(gastei|paguei|comprei|investi|lanca(r)? (uma )?despesa|despesa de|anota(r)? (um |uma )?(gasto|despesa))\b.*\d/u', 'jarvis_cmd_despesa'],
        ['segunda_via', '/segunda via( (de|do|da|pro|pra|para))?\s+(.{2,80})$/u', 'jarvis_cmd_segunda_via'],
        ['reajuste', '/(e se (eu )?(subir|aumentar|reajustar)|reajust\w*|aumentar (o |os )?(preco|precos|plano|planos)).*?\d+([.,]\d+)?\s*%/u', 'jarvis_cmd_reajuste'],
        ['ajustar_nome', '/^(me|pode me) cham(e|ar) de (.{2,40})$/u', 'jarvis_cmd_ajustar_tratamento'],
        // cérebro (núcleo, migração 61): pausar é sempre seguro por voz; retomar só pela tela Admin → Cérebro
        ['cerebro_parar', '/^(jarvis,? )?(acion\w* (a )?parada de emergencia|parada de emergencia|paus\w* (o )?cerebro)$/u', 'jarvis_cmd_cerebro_parar'],
        ['cerebro_status', '/(o que (o )?cerebro (esta|ta) fazendo|status do cerebro|como (esta|ta|anda) o cerebro|tarefas do cerebro|fila do cerebro)/u', 'jarvis_cmd_cerebro_status'],
        ['lembrar', '/^(lembre(-| )se|lembra|anota|anote|guarda|guarde|memoriza|memorize)( que| isso:?|:)? (.{3,500})$/u', 'jarvis_cmd_lembrar'],
        ['memorias', '/(o que (voce )?sabe (sobre mim|de mim)|suas memorias|minhas preferencias|o que voce lembra)/u', 'jarvis_cmd_memorias'],
        // vendas (etapa 7, jarvis_vendas.php — carregado só quando usado)
        ['cacar', '/^(cacar|cace|caca|procurar|buscar) (.{3,60}?) (em|no|na) (.{3,80})$/u', 'jarvis_cmd_cacar'],
        ['ligacao', '/roteiro de (ligacao|ligar)( para| pro| pra| com)?\s+(.{2,80})$/u', 'jarvis_cmd_ligacao'],
        ['simular', '/(simul\w* (o )?(preco|valor|desconto)|quanto fica .*\d|e se eu cobrar .*\d)/u', 'jarvis_cmd_simular'],
        ['objecao', '/(objec|o (cliente|lead) (disse|falou)|como (eu )?respond|responder quando|disse que (ta|esta) caro)/u', 'jarvis_cmd_objecao'],
        ['lista_dia', '/(lista do dia|lista de hoje|quem (eu )?chamo hoje|leads? do dia)/u', 'jarvis_cmd_lista_dia'],
        ['sumiram', '/(quem sumiu|sumiram|nao responderam|sem resposta)/u', 'jarvis_cmd_sumiram'],
        ['vendas', '/(como (estao|vao|andam) (as )?vendas|funil|vendas do mes|previsao de vendas|conversao|melhor horario)/u', 'jarvis_cmd_vendas'],
        ['concorrentes', '/(concorrent|concorrencia)/u', 'jarvis_cmd_concorrentes'],
        ['resultados', '/(resultado|relatorio da semana|relatorio semanal|desempenho|o que (funcionou|deu certo)|placar|vendas? (que voce|geradas))/u', 'jarvis_cmd_resultados'],
        ['aprovacoes', '/(aprova(r|cao|coes)|pendenc|o que (voce )?(sugere|recomenda)|sugest|tarefas? (de|pra|para) hoje)/u', 'jarvis_cmd_aprovacoes'],
        ['roteiro', '/(roteiro|script)\b.*?(sobre|de|do|da|para|com)\s+(.{3,160})$/u', 'jarvis_cmd_roteiro'],
        ['radar', '/(radar|tendencia|trend|em alta|bombando|viral|o que (esta|ta) (rolando|em alta)|ideia(s)? de (post|conteudo|video))/u', 'jarvis_cmd_radar'],
        ['consulta', '/./u', 'jarvis_cmd_consulta'],
        ['cobrar', '/(cobrar|cobranca|atrasad|inadimpl|devendo|quem (nao )?pagou|mensalidade)/u', 'jarvis_cmd_cobrar'],
        ['leads', '/(lead|quente|quem (eu )?(devo )?chamar|prospec|vender hoje|oportunidade)/u', 'jarvis_cmd_leads'],
        ['risco', '/(risco|cancelar|cancelamento|churn|sumid|clientes? (em|com) problema)/u', 'jarvis_cmd_risco'],
        ['dinheiro', '/(receita|faturamento|faturei|ganhei|recebi|quanto (eu )?(entrou|ganho|fatur|gastei)|mrr|previsao|dinheiro|lucro|despesas?|gastos|caixa)/u', 'jarvis_cmd_dinheiro_completo'],
        ['sites', '/(site|sites)( em)? (rascunho|sem publicar|parado|nao publicad)|rascunho/u', 'jarvis_cmd_sites'],
        ['whatsapp', '/(whats|zap|conector)/u', 'jarvis_cmd_whatsapp'],
        ['resumo', '/(como (estamos|esta|ta|vai)|resumo|briefing|status|panorama|novidades|o que (tem|temos) (pra|para) hoje|bom dia|boa tarde|boa noite)/u', 'jarvis_cmd_resumo'],
        ['ajuda', '/(ajuda|comandos|o que (voce )?(sabe|consegue|pode) fazer|^\?$)/u', 'jarvis_cmd_ajuda'],
        ['saudacao', '/^(oi|ola|ei|e ai|fala|hey|alo)\b|^(oi |ola )?(jarvis|' . preg_quote(jarvis_normalizar(jarvis_perfil()['nome']), '/') . ')[!.?]*$/u', 'jarvis_cmd_saudacao'],
    ];
}

// Ponto de entrada: recebe o que o dono disse e devolve a resposta (já guardada na conversa)
function jarvis_responder($entrada, $porVoz = false) {
    $entrada = mb_substr(trim(strip_tags((string)$entrada)), 0, 2000);
    if ($entrada === '') return ['ok' => false, 'erro' => 'Diga ou escreva alguma coisa.'];
    jarvis_guardar_msg('dono', $entrada, $porVoz ? 'voz' : 'texto');
    $norm = jarvis_normalizar(preg_replace('/^(ei |ok |hey )?(jarvis|' . preg_quote(jarvis_perfil()['nome'], '/') . ')[,:!]?\s+/iu', '', $entrada));
    $resp = null; $intencao = null; $cmdTexto = $entrada;
    require_once __DIR__ . '/jarvis_poderes.php';
    require_once __DIR__ . '/jarvis_motor.php';
    require_once __DIR__ . '/jarvis_util.php';
    $norm = jarvis_corrigir_transcricao($norm);
    require_once __DIR__ . '/jarvis_entende.php';
    $norm = je_vocabulario($norm);
    // 0) atalho ensinado pelo dono ("quando eu disser X, faça Y")
    if ($at = jp_atalho_para($norm)) {
        if ($at['tipo'] === 'resposta') { $intencao = 'atalho'; $resp = ['texto' => (string)$at['valor']]; }
        else { $cmdTexto = (string)$at['valor']; $norm = jarvis_corrigir_transcricao(jarvis_normalizar($cmdTexto)); }
    }
    // 1) resposta à pergunta que ficou no ar ("sim", "pode", "não") — inclusive a confirmação de uma ação
    if ($resp === null && ($r = jarvis_responder_seguir($norm))) {
        if (isset($r['repetir'])) {
            if (!empty($r['aprender'])) { require_once __DIR__ . '/jarvis_entende.php'; je_aprender($r['aprender'], $r['repetir']); }
            $cmdTexto = $r['repetir']; $norm = jarvis_normalizar($cmdTexto);
        }
        elseif (isset($r['executar'])) { $intencao = 'acao'; $resp = jp_executar($r['executar']); }
        else { $intencao = $r['intencao']; unset($r['intencao']); $resp = $r; }
    }
    // 2–5) social, poderes, utilitários, comandos do negócio
    if ($resp === null && ($rt = jarvis_rotear($norm, $cmdTexto))) [$intencao, $resp] = $rt;
    // 6) não reconheceu: entende a intenção (limpeza, sinônimos, semelhança) antes de ir para a IA
    if ($resp === null) { require_once __DIR__ . '/jarvis_entende.php'; if ($rt = je_entender($norm, $cmdTexto)) [$intencao, $resp] = $rt; }
    // 4) o resto: IA (se permitida) ou resposta honesta
    if ($resp === null) { require_once __DIR__ . '/jarvis_qualquer.php'; if ($r = jarvis_qualquer($entrada, $norm)) { $intencao = 'qualquer'; $resp = $r; } }
    if ($resp === null) { $intencao = 'conversa'; $resp = jarvis_cmd_livre($entrada); }
    $resp += ['cartoes' => [], 'fonte' => 'regra'];
    $resp['texto'] = jarvis_plural($resp['texto']);
    // próximo passo: a pergunta vai no fim do texto e fica guardada para o "sim"
    $seguir = in_array($intencao, ['sim', 'nao', 'abrir', 'social', 'acao', 'atalho', 'sugestao'], true) ? (!empty($resp['seguir']) ? $resp['seguir'] : null) : jarvis_seguir_sugerir($intencao, $resp);
    if ($seguir && !empty($seguir['abrir']) && !jarvis_link_seguro($seguir['abrir'])) $seguir = null;
    if ($seguir) { $resp['seguir'] = $seguir; if (!str_contains($resp['texto'], $seguir['pergunta'])) $resp['texto'] .= "\n\n" . $seguir['pergunta']; }
    else unset($resp['seguir']);
    jarvis_seguir_guardar($seguir);
    jarvis_guardar_msg('jarvis', $resp['texto'], $resp['fonte'], $intencao, $resp['cartoes'] ?: null);
    $p = jarvis_perfil();
    $resp['fala'] = jarvis_fala($resp);
    $resp['legenda'] = jarvis_fala($resp, false);
    $resp['falar'] = ($p['voz'] && ($porVoz || $p['voz_sempre'])) ? $resp['fala'] : '';
    $saida = ['ok' => true, 'intencao' => $intencao] + $resp;
    // chamado pelo nome ("Jarvis, …"): diz o horário antes, se o dono deixou ligado
    if (!empty($GLOBALS['jarvis_chamado'])) { require_once __DIR__ . '/jarvis_os.php'; $saida = jos_prefixar_hora($saida); }
    return $saida;
}

// Roteador sem IA: devolve [intencao, resposta] ou null. Usado direto e pela camada que entende a intenção.
function jarvis_rotear($norm, $cmdTexto) {
    $resp = null; $intencao = null;
    // 2) conversa social ("obrigado", "tudo bem?", "tchau"…)
    if ($resp === null && ($r = jarvis_social($norm))) { $intencao = $r['intencao']; unset($r['intencao']); $resp = $r; }
    // 2b) GDSOS: agenda do dono, metas do ano, painéis por voz, horário e comandos do notebook (só o dono)
    if ($resp === null) { require_once __DIR__ . '/jarvis_os.php'; if ($r = jarvis_os($norm, $cmdTexto)) { $intencao = !empty($r['seguir']['acao']) ? 'confirmar' : 'poder'; $resp = $r; } }
    // 3) poderes: mexer na plataforma, nele mesmo, abrir telas, atalhos, lembretes (só o dono)
    if ($resp === null && ($r = jarvis_poderes($norm, $cmdTexto))) { $intencao = !empty($r['seguir']['acao']) ? 'confirmar' : 'poder'; $resp = $r; }
    // 3b) abrir qualquer programa instalado no notebook (depois das telas e clientes do painel)
    if ($resp === null && ($r = jos_app_cmd($norm))) { $intencao = 'poder'; $resp = $r; }
    // 4) utilitários (contas, porcentagens, conversões, datas, geradores)
    if ($resp === null && ($r = jarvis_utilitarios($norm, $cmdTexto))) { $intencao = 'utilitario'; $resp = $r; }
    // 4b) fontes abertas exatas: clima, cotações, "minha cidade é…"
    if ($resp === null) { require_once __DIR__ . '/jarvis_qualquer.php'; if ($r = jarvis_qualquer_fontes($norm, $cmdTexto, true)) { $intencao = 'saber'; $resp = $r; } }
    // 5) comandos do negócio (o motor de consultas entra no meio, antes dos comandos genéricos)
    if ($resp === null) foreach (jarvis_comandos() as [$nome, $regex, $fn]) {
        if (preg_match($regex, $norm, $m)) {
            if (!function_exists($fn)) require_once __DIR__ . '/jarvis_vendas.php';
            if (!function_exists($fn)) require_once __DIR__ . '/jarvis_dinheiro.php';
            $r = $fn($m, $cmdTexto);
            if ($r === null) continue;
            $intencao = $nome; $resp = $r; break;
        }
    }
    // 6) fontes abertas sem IA: clima, cotações, "quem foi / o que é" (Wikipédia)
    if ($resp === null) { require_once __DIR__ . '/jarvis_qualquer.php'; if ($r = jarvis_qualquer_fontes($norm, $cmdTexto)) { $intencao = 'saber'; $resp = $r; } }
    return $resp === null ? null : [$intencao, $resp];
}

// Motor de consultas (jarvis_motor.php): devolve null quando a frase não é uma pergunta de número
function jarvis_cmd_consulta($m, $orig) {
    $q = jm_entender(jarvis_corrigir_transcricao(jarvis_normalizar($orig)));
    return $q ? jm_responder_consulta($q) : null;
}

// Erros comuns do reconhecimento de voz em português (e apelidos) → a palavra que o roteador entende
function jarvis_corrigir_transcricao($n) {
    $mapa = ['/\b(lides?|lids|lidis|leeds?)\b/u' => 'leads', '/\b(lide|lid)\b/u' => 'lead', '/\b(zap ?zap|whats ?app|uats|uatizap|whatsap)\b/u' => 'whatsapp',
        '/\b(jarbas|djarvis|jarvys|javis|jarviz|jervis|jarves)\b/u' => 'jarvis', '/\bsite gestor\b/u' => 'sitegestor', '/\b(rostinger|hostinguer)\b/u' => 'hostinger',
        '/\bpre via\b/u' => 'previa', '/\b(mrr|m r r|eme erre erre)\b/u' => 'mrr', '/\bpor cento\b/u' => '%', '/\b(prospecsao|prospeccao)\b/u' => 'prospeccao',
        '/\bdois\b(?= (clientes|leads|dias|semanas|meses|horas|minutos))/u' => '2', '/\btres\b(?= (clientes|leads|dias|semanas|meses|horas|minutos))/u' => '3',
        '/\bcinco\b(?= (clientes|leads|dias|semanas|meses|horas|minutos|maiores|melhores))/u' => '5', '/\bdez\b(?= (clientes|leads|dias|semanas|meses|horas|minutos|maiores|melhores))/u' => '10',
        '/\bquinze\b(?= dias)/u' => '15', '/\btrinta\b(?= dias)/u' => '30', '/\bsete\b(?= dias)/u' => '7', '/\bnoventa\b(?= dias)/u' => '90', '/\bsessenta\b(?= dias)/u' => '60'];
    return trim(preg_replace(array_keys($mapa), array_values($mapa), $n));
}

// ---------- implementação dos comandos ----------
function jarvis_cmd_saudacao($m, $orig) {
    $n = jarvis_numeros();
    $extra = $n['atrasadas'] || $n['leads_quentes'] || $n['risco_alto']
        ? ' Há ' . implode(', ', array_filter([$n['leads_quentes'] ? $n['leads_quentes'] . ' lead(s) quente(s)' : '', $n['atrasadas'] ? $n['atrasadas'] . ' cobrança(s) atrasada(s)' : '', $n['risco_alto'] ? $n['risco_alto'] . ' cliente(s) em risco' : ''])) . '.'
        : ' Tudo tranquilo por aqui.';
    return ['texto' => jarvis_frase('saudacao') . $extra];
}

function jarvis_cmd_ajuda($m, $orig) {
    require_once __DIR__ . '/jarvis_motor.php';
    $p = jarvis_perfil(); $cat = jarvis_catalogo();
    $linhas = array_map(fn($g) => number_format($g[1], 0, ',', '.') . ' — ' . $g[0] . ': "' . implode('", "', array_slice($g[3], 0, 3)) . '"', $cat['grupos']);
    $total = number_format($cat['total'], 0, ',', '.');
    return ['texto' => jarvis_frase('ok') . " Sem IA eu sei fazer $total coisas diferentes, na hora:\n• " . implode("\n• ", $linhas)
        . "\nA lista completa, com exemplos, está na aba Comandos."
        . (jarvis_ia_disponivel() ? "\nPara o resto, uso a IA (" . jarvis_uso_hoje() . '/' . $p['limite_ia_dia'] . ' hoje).' : ''),
        'cartoes' => [['titulo' => 'Comandos', 'itens' => [['texto' => "Ver os $total comandos com exemplos", 'link' => 'jarvis.php?aba=comandos']]]],
        'falar' => jarvis_frase('ok') . " Sem inteligência artificial eu sei fazer $total coisas: respondo qualquer número da plataforma por período, comparo e separo por plano, cidade ou cliente, mexo em clientes, leads e vendedores com a sua confirmação, ajusto a mim mesmo, abro telas, faço contas, conversões, datas e lembretes."];
}

function jarvis_cmd_resumo($m, $orig) {
    $n = jarvis_numeros();
    $acoes = intel_acoes($n['_saude']);
    $itens = [];
    foreach (array_slice($acoes, 0, 5) as $a) $itens[] = ['texto' => $a['icone'] . ' ' . $a['titulo'] . ' — ' . $a['detalhe'], 'link' => $a['link'] ?? ''];
    $texto = jarvis_frase('ok') . ' ' . $n['clientes_ativos'] . ' cliente(s) ativo(s), ' . jarvis_dinheiro($n['mrr']) . ' de recorrente por mês e ' . jarvis_dinheiro($n['receita_mes']) . ' recebidos este mês.';
    $texto .= $acoes ? ' A prioridade agora: ' . mb_strtolower(mb_substr($acoes[0]['titulo'], 0, 1)) . mb_substr($acoes[0]['titulo'], 1) . '.' : ' Nenhuma pendência importante.';
    return ['texto' => $texto, 'cartoes' => $itens ? [['titulo' => 'O que fazer primeiro', 'itens' => $itens]] : []];
}

function jarvis_cmd_dinheiro($m, $orig) {
    $n = jarvis_numeros();
    $texto = jarvis_frase('ok') . ' Este mês entraram ' . jarvis_dinheiro($n['receita_mes']) . '. Recorrente: ' . jarvis_dinheiro($n['mrr']) . ' por mês. '
        . 'Previsão para os próximos 30 dias: ' . jarvis_dinheiro($n['previsao_30']) . ($n['em_risco'] > 0 ? ', com ' . jarvis_dinheiro($n['em_risco']) . ' em risco.' : '.')
        . ($n['atrasadas'] ? ' E há ' . jarvis_dinheiro($n['atrasadas_valor']) . ' atrasados para cobrar.' : '');
    return ['texto' => $texto, 'cartoes' => [['titulo' => 'Dinheiro', 'itens' => [
        ['texto' => 'Recebido no mês: ' . jarvis_dinheiro($n['receita_mes']), 'link' => 'financeiro.php'],
        ['texto' => 'Recorrente (MRR): ' . jarvis_dinheiro($n['mrr']), 'link' => 'relatorios.php'],
        ['texto' => 'Previsão 30 dias: ' . jarvis_dinheiro($n['previsao_30']), 'link' => 'index.php'],
        ['texto' => 'Atrasado: ' . jarvis_dinheiro($n['atrasadas_valor']) . ' (' . $n['atrasadas'] . ')', 'link' => 'financeiro.php']]]]];
}

function jarvis_cmd_concorrentes($m, $orig) {
    require_once __DIR__ . '/jarvis_concorrentes.php';
    $l = jc_lista(true);
    if (!$l) return ['texto' => 'Ainda não acompanho nenhum concorrente, ' . jarvis_perfil()['tratamento'] . '. Cadastre em Jarvis → Concorrentes (nome e site).',
        'cartoes' => [['titulo' => 'Atalho', 'itens' => [['texto' => 'Cadastrar concorrentes', 'link' => 'jarvis.php?aba=concorrentes']]]]];
    $itens = [];
    foreach ($l as $c) { $mud = json_decode((string)$c['mudancas'], true) ?: []; $itens[] = ['texto' => $c['nome'] . ' — ' . ($mud && $c['mudou_em'] ? 'mudou em ' . date('d/m', strtotime($c['mudou_em'])) . ': ' . mb_strimwidth($mud[0], 0, 120, '…') : 'sem mudanças recentes'), 'link' => 'jarvis.php?aba=concorrentes']; }
    return ['texto' => jarvis_frase('ok') . ' Acompanho ' . count($l) . ' concorrente(s). Verifico todo dia de manhã.', 'cartoes' => [['titulo' => 'Concorrentes', 'itens' => $itens]]];
}

function jarvis_cmd_resultados($m, $orig) {
    require_once __DIR__ . '/jarvis_resultados.php';
    return ['texto' => jarvis_relatorio_texto(7), 'cartoes' => [['titulo' => 'Detalhes', 'itens' => [['texto' => 'Abrir Resultados (placar das trends e vendas)', 'link' => 'jarvis.php?aba=resultados']]]],
        'falar' => jarvis_frase('ok') . ' Aqui está o relatório da semana.'];
}

function jarvis_cmd_aprovacoes($m, $orig) {
    require_once __DIR__ . '/jarvis_acoes.php';
    if (time() - (int)get_config('jarvis_acoes_ultima', '0') >= 600) jarvis_acoes_gerar();
    $p = jarvis_acoes_pendentes(20);
    if (!$p) return ['texto' => jarvis_frase('ok') . ' Nada esperando a sua aprovação agora.'];
    return ['texto' => jarvis_frase('ok') . ' ' . count($p) . ' ação(ões) preparada(s) esperando o seu ok. Abra a aba Aprovações para revisar a mensagem e enviar.',
        'cartoes' => [['titulo' => 'Esperando aprovação', 'itens' => array_map(fn($a) => ['texto' => (JARVIS_ACOES_TIPOS[$a['tipo']] ?? '') . ' — ' . $a['titulo'], 'link' => 'jarvis.php?aba=aprovacoes#a' . (int)$a['id']], array_slice($p, 0, 6))]]];
}

function jarvis_cmd_roteiro($m, $orig) {
    require_once __DIR__ . '/jarvis_roteiros.php';
    $n = jarvis_normalizar($orig);
    $formato = str_contains($n, 'carrossel') ? 'carrossel' : (str_contains($n, 'stories') || str_contains($n, 'story') ? 'stories' : (str_contains($n, 'youtube') ? 'youtube' : 'reels'));
    // tema: o que vem depois de "sobre/de/para" no texto ORIGINAL (mantém acentos e maiúsculas)
    $tema = preg_match('/\b(?:sobre|para|com)\s+(.{3,160})$/iu', trim($orig), $x) ? trim($x[1], ' .!?') : trim(end($m), ' .!?');
    $tema = preg_replace('/^(o|a|os|as)\s+(reels?|carrossel|stories|story|youtube|v[ií]deo)\s+(de|sobre)\s+/iu', '', $tema);
    $r = jarvis_roteiro_criar($tema, $formato, '30-60', true);
    if (!$r['ok']) return ['texto' => $r['erro']];
    $txt = jarvis_roteiro_texto(['tema' => $tema, 'formato' => $formato, 'duracao' => $formato === 'reels' ? '30-60' : null, 'conteudo' => $r['pacote']]);
    return ['texto' => jarvis_frase('ok') . ' Roteiro #' . $r['id'] . ' pronto (' . ($r['fonte'] === 'ia' ? 'com IA' : 'por modelo, sem IA') . "). Aprove na aba Roteiros para entrar no plano de marketing.\n\n" . $txt,
        'fonte' => $r['fonte'], 'cartoes' => [['titulo' => 'Roteiro #' . $r['id'], 'itens' => array_merge($formato !== 'carrossel' ? [['texto' => 'Gravar com o teleprompter', 'link' => 'teleprompter.php?id=' . $r['id']]] : [], [['texto' => 'Abrir para aprovar, recusar ou melhorar', 'link' => 'jarvis.php?aba=roteiros#r' . $r['id']]])]],
        'falar' => jarvis_frase('ok') . ' O roteiro está pronto. O primeiro gancho é: ' . ($r['pacote']['ganchos'][0] ?? '')];
}

function jarvis_cmd_radar($m, $orig) {
    require_once __DIR__ . '/jarvis_radar.php';
    if (!jarvis_radar_hoje(1)) {
        $c = jarvis_radar_coletar();
        if (!$c['itens']) return ['texto' => 'Não consegui falar com as fontes de tendência agora, ' . jarvis_perfil()['tratamento'] . '. Tente de novo em alguns minutos.'];
    }
    // na conversa, sem repetir "Bom dia, fulano" (o cumprimento é da rotina da manhã)
    $r = jarvis_radar_resumo();
    foreach (['texto', 'falar'] as $k) if (isset($r[$k])) $r[$k] = preg_replace('/^(Bom dia|Boa tarde|Boa noite),[^.!]*[.!]\s*/u', $k === 'falar' ? '' : jarvis_frase('ok') . ' ', $r[$k]);
    return $r;
}

function jarvis_cmd_cobrar($m, $orig) {
    global $pdo;
    try {
        $rs = $pdo->query("SELECT e.nome, pa.valor, pa.vencimento, (CURRENT_DATE - pa.vencimento) AS dias FROM pagamentos_assinaturas pa JOIN empresas e ON e.id = pa.empresa_id
            WHERE pa.status IN ('pendente','atrasado') AND pa.vencimento < CURRENT_DATE ORDER BY pa.vencimento LIMIT 10")->fetchAll();
    } catch (PDOException $e) { $rs = []; }
    if (!$rs) return ['texto' => jarvis_frase('ok') . ' Ninguém atrasado. Todas as mensalidades em dia.'];
    $total = array_sum(array_map(fn($r) => (float)$r['valor'], $rs));
    return ['texto' => jarvis_frase('ok') . ' ' . count($rs) . ' mensalidade(s) atrasada(s), ' . jarvis_dinheiro($total) . ' no total. A mais antiga é de ' . $rs[0]['nome'] . ', há ' . (int)$rs[0]['dias'] . ' dia(s).',
        'cartoes' => [['titulo' => 'Para cobrar', 'itens' => array_map(fn($r) => ['texto' => $r['nome'] . ' — ' . jarvis_dinheiro($r['valor']) . ' · ' . (int)$r['dias'] . ' dia(s) de atraso', 'link' => 'financeiro.php'], $rs)]]];
}

function jarvis_cmd_leads($m, $orig) {
    global $pdo;
    try {
        $rs = $pdo->query("SELECT id, nome, cidade,
                CASE WHEN quer_site_em IS NOT NULL THEN 'clicou em \"Quero este site\"'
                     WHEN respondeu_em IS NOT NULL AND status='respondeu' THEN 'respondeu e espera você'
                     WHEN previa_aberta_em > NOW() - INTERVAL '3 days' THEN 'abriu a prévia há pouco'
                     ELSE 'Score IA ' || COALESCE(score_ia, 0) END AS motivo
            FROM prospects WHERE COALESCE(status,'novo') NOT IN ('fechado','descartado','cliente')" . vend_filtro_livre() . "
              AND (quer_site_em IS NOT NULL OR (respondeu_em IS NOT NULL AND status='respondeu') OR previa_aberta_em > NOW() - INTERVAL '3 days' OR COALESCE(score_ia,0) >= 70)
            ORDER BY (quer_site_em IS NOT NULL) DESC, (status='respondeu') DESC, previa_aberta_em DESC NULLS LAST, score_ia DESC NULLS LAST LIMIT 8")->fetchAll();
    } catch (PDOException $e) { $rs = []; }
    if (!$rs) return ['texto' => jarvis_frase('ok') . ' Nenhum lead quente agora. Sugiro abrir a Prospecção e chamar as empresas sem site da fila do dia.',
        'cartoes' => [['titulo' => 'Atalho', 'itens' => [['texto' => 'Abrir a fila do dia', 'link' => 'prospeccao.php#fila']]]]];
    return ['texto' => jarvis_frase('ok') . ' ' . count($rs) . ' lead(s) quente(s). Comece por ' . $rs[0]['nome'] . ': ' . $rs[0]['motivo'] . '.',
        'cartoes' => [['titulo' => 'Quem chamar agora', 'itens' => array_map(fn($r) => ['texto' => $r['nome'] . ($r['cidade'] ? ' (' . $r['cidade'] . ')' : '') . ' — ' . $r['motivo'], 'link' => 'comercial.php?aba=pesquisa&id=' . (int)$r['id']], $rs)]]];
}

function jarvis_cmd_risco($m, $orig) {
    $saude = intel_saude_empresas();
    $altos = array_values(array_filter($saude, fn($s) => $s['risco'] !== 'baixo'));
    if (!$altos) return ['texto' => jarvis_frase('ok') . ' Nenhum cliente em risco agora. Bom momento para oferecer domínio próprio e Pix.'];
    usort($altos, fn($a, $b) => ($b['risco'] === 'alto') <=> ($a['risco'] === 'alto'));
    return ['texto' => jarvis_frase('ok') . ' ' . count($altos) . ' cliente(s) pedindo atenção. O mais urgente: ' . $altos[0]['nome'] . '.',
        'cartoes' => [['titulo' => 'Clientes em risco', 'itens' => array_map(fn($s) => ['texto' => ($s['risco'] === 'alto' ? '🔴 ' : '🟡 ') . $s['nome'] . (!empty($s['ruim']) ? ' — ' . implode(', ', array_slice((array)$s['ruim'], 0, 2)) : ''), 'link' => 'empresa_editar.php?id=' . (int)($s['id'] ?? 0)], array_slice($altos, 0, 8))]]];
}

function jarvis_cmd_sites($m, $orig) {
    global $pdo;
    try { $rs = $pdo->query("SELECT e.id, e.nome FROM sites s JOIN empresas e ON e.id = s.empresa_id WHERE s.publicado = false AND e.status = 'ativo' ORDER BY e.criado_em DESC LIMIT 10")->fetchAll(); } catch (PDOException $e) { $rs = []; }
    if (!$rs) return ['texto' => jarvis_frase('ok') . ' Todos os clientes ativos estão com o site no ar.'];
    return ['texto' => jarvis_frase('ok') . ' ' . count($rs) . ' cliente(s) pagando com o site ainda em rascunho. Cliente sem site no ar costuma cancelar.',
        'cartoes' => [['titulo' => 'Sites em rascunho', 'itens' => array_map(fn($r) => ['texto' => $r['nome'], 'link' => 'site_hub.php?empresa_id=' . (int)$r['id']], $rs)]]];
}

function jarvis_cmd_whatsapp($m, $orig) {
    global $pdo;
    $a = function_exists('wa_api') ? wa_api() : ['tipo' => ''];
    $online = $a['tipo'] === 'ponte' && function_exists('wa_ponte_online') ? wa_ponte_online() : null;
    try { $r = $pdo->query("SELECT COUNT(*) FILTER (WHERE status IN ('pendente','manual')) fila, COUNT(*) FILTER (WHERE status='erro' AND criado_em > NOW() - INTERVAL '7 days') erros FROM whatsapp_mensagens")->fetch(); } catch (PDOException $e) { $r = ['fila' => 0, 'erros' => 0]; }
    $estado = $a['tipo'] === '' ? 'não está configurado' : ($online === false ? 'está com o conector DESLIGADO' : 'está funcionando');
    return ['texto' => jarvis_frase('ok') . " O WhatsApp da plataforma $estado. Na fila: " . (int)$r['fila'] . '. Falhas na semana: ' . (int)$r['erros'] . '.',
        'cartoes' => [['titulo' => 'WhatsApp', 'itens' => [['texto' => 'Abrir a tela do WhatsApp', 'link' => 'whatsapp.php']]]]];
}

// O regex casa no texto normalizado (sem acento); o que se guarda sai do texto ORIGINAL do dono
function jarvis_trecho_original($orig, $regex) {
    return preg_match($regex, trim($orig), $x) ? trim(end($x), " .!") : '';
}

function jarvis_cmd_lembrar($m, $orig) {
    $texto = jarvis_trecho_original($orig, '/(?:lembre(?:-| )se|lembra|anota|anote|guarda|guarde|memoriza|memorize)(?: que| isso:?|:)? (.{3,500})$/iu') ?: trim(end($m));
    jarvis_lembrar($texto);
    return ['texto' => jarvis_frase('ok') . ' Guardado na memória: "' . $texto . '".'];
}

function jarvis_cmd_memorias($m, $orig) {
    $mem = jarvis_memorias(15);
    if (!$mem) return ['texto' => 'Ainda não guardei nada, ' . jarvis_perfil()['tratamento'] . '. Diga "lembre-se que …" e eu anoto.'];
    return ['texto' => jarvis_frase('ok') . ' Isto é o que eu sei (' . count($mem) . ' item(ns)).',
        'cartoes' => [['titulo' => 'Memória', 'itens' => array_map(fn($x) => ['texto' => $x['texto'], 'link' => ''], $mem)]]];
}

function jarvis_cmd_ajustar_tratamento($m, $orig) {
    $novo = jarvis_trecho_original($orig, '/cham(?:e|ar) de (.{2,40})$/iu') ?: trim(end($m), " .!");
    jarvis_perfil_salvar(['tratamento' => $novo] + jarvis_perfil());
    return ['texto' => 'Entendido. A partir de agora, ' . mb_strimwidth($novo, 0, 40) . '.'];
}

// Conversa livre: IA só se permitido e dentro do limite; senão, resposta honesta + sugestões
function jarvis_cmd_livre($entrada) {
    if (!jarvis_ia_disponivel()) {
        $p = jarvis_perfil();
        $motivo = $p['ia'] === 'nunca' ? 'a IA está desligada nos ajustes' : (!ia_configurada() ? 'nenhuma IA está configurada' : 'o limite de IA de hoje acabou (' . jarvis_uso_hoje() . '/' . $p['limite_ia_dia'] . ')');
        return ['texto' => jarvis_frase('nao_sei') . ' (' . $motivo . '.) Diga "ajuda" para ver o que faço sem IA.'];
    }
    $p = jarvis_perfil(); $n = jarvis_numeros();
    $mem = array_map(fn($x) => '- ' . $x['texto'], jarvis_memorias(20));
    require_once __DIR__ . '/cerebro_nucleo.php';
    foreach (cerebro_conhecimento_contexto(8) as $c) $mem[] = '- (aprendido pelo cérebro) ' . $c;
    $hist = array_map(fn($x) => ($x['papel'] === 'dono' ? 'Dono' : $p['nome']) . ': ' . mb_strimwidth($x['texto'], 0, 400, '…'), array_slice(jarvis_conversa(8), 0, -1));
    $estilo = ['homem_de_ferro' => 'formal, elegante e espirituoso como o J.A.R.V.I.S. do Homem de Ferro', 'parceiro' => 'descontraído e motivador, como um parceiro de trabalho brasileiro', 'consultor' => 'objetivo e direto, com poucas palavras'][$p['personalidade']];
    $prompt = "Você é {$p['nome']}, o assistente pessoal do dono de uma plataforma que vende sites, agendamento e WhatsApp para pequenos negócios. "
        . "Chame o dono de \"{$p['tratamento']}\". Tom: $estilo. Português do Brasil. "
        . "Isto é uma CONVERSA FALADA, como o J.A.R.V.I.S. falando com o Tony Stark: responda em até 3 frases naturais, sem listas, sem markdown, sem emojis; "
        . "pode ter um humor sutil e elegante; quando fizer sentido, termine oferecendo um próximo passo concreto. "
        . "Use SÓ os números abaixo quando falar do negócio; nunca invente dados. Se não souber, diga.\n\n"
        . "Números de hoje: {$n['clientes_ativos']} clientes ativos; recorrente " . jarvis_dinheiro($n['mrr']) . "/mês; recebido no mês " . jarvis_dinheiro($n['receita_mes'])
        . "; {$n['atrasadas']} cobranças atrasadas (" . jarvis_dinheiro($n['atrasadas_valor']) . "); {$n['leads_quentes']} leads quentes; {$n['risco_alto']} clientes em risco alto.\n"
        . ($mem ? "O que você sabe sobre o dono:\n" . implode("\n", $mem) . "\n" : '')
        . ($hist ? "Conversa recente:\n" . implode("\n", $hist) . "\n" : '')
        . "\nDono: $entrada\n{$p['nome']}:";
    jarvis_contar_ia();
    $r = chamar_ia($prompt, 700, 40, 0.6, null, ['esforco' => 'low']);
    if (!$r['ok']) return ['texto' => jarvis_frase('nao_sei') . ' (A IA não respondeu: ' . mb_strimwidth((string)($r['erro'] ?? ''), 0, 120, '…') . ')'];
    jarvis_registrar('ia', 'Respondeu com IA (' . jarvis_uso_hoje() . '/' . $p['limite_ia_dia'] . ' hoje).');
    return ['texto' => mb_substr(trim($r['texto']), 0, 3000), 'fonte' => 'ia'];
}

// Link só para telas do próprio painel do admin (o que sai daqui vira href na tela)
function jarvis_link_seguro($l) {
    return is_string($l) && preg_match('/^[a-z_]+\.php([?#][a-zA-Z0-9_=&%#.\-]*)?$/', $l) ? $l : '';
}
