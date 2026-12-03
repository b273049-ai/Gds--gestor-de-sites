<?php
// ============================================================
// JARVIS DO VENDEDOR — o mesmo Jarvis de voz, mas olhando só para o vendedor logado:
// os leads dele, quem chamar hoje, quanto ele já ganhou, quanto ganha se fechar N sites,
// a tabela de preços e respostas prontas para as objeções do cliente.
// Sem IA (custo zero) e sem nenhum número do financeiro da plataforma.
// O histórico e a pergunta no ar ficam na sessão do próprio vendedor.
// ============================================================
require_once __DIR__ . '/jarvis.php';
require_once __DIR__ . '/vendedores.php';

const JVEND_NUMEROS = ['um' => 1, 'uma' => 1, 'dois' => 2, 'duas' => 2, 'tres' => 3, 'quatro' => 4, 'cinco' => 5, 'seis' => 6, 'sete' => 7, 'oito' => 8,
    'nove' => 9, 'dez' => 10, 'onze' => 11, 'doze' => 12, 'quinze' => 15, 'vinte' => 20, 'trinta' => 30, 'quarenta' => 40, 'cinquenta' => 50, 'cem' => 100];

function jvend_hist() { return array_values((array)($_SESSION['jv_hist'] ?? [])); }
function jvend_hist_add($papel, $texto, $fonte = 'regra', $cartoes = []) {
    $h = jvend_hist();
    $h[] = ['papel' => $papel, 'texto' => mb_substr((string)$texto, 0, 2000), 'fonte' => $fonte, 'cartoes' => $cartoes ?: null];
    $_SESSION['jv_hist'] = array_slice($h, -30);
}

function jvend_comandos() {
    return [
        ['ajuda', '/^(ajuda|socorro|o que (voce|vc) (faz|sabe)|comandos|help|me ajuda)\b/u', 'jvend_cmd_ajuda'],
        ['simular', '/(se eu (vender|fechar)|quanto (eu )?(ganho|ganharia|vou ganhar|recebo) (se|vendendo|fechando|com)|simul|fechando \d+|vendendo \d+)/u', 'jvend_cmd_simular'],
        ['ganhos', '/(quanto (eu )?(ganhei|ja ganhei|recebi|tenho a receber|vou receber|fiz|faturei)|minha(s)? comiss|meus ganhos|meu dinheiro|a receber|quanto eu fiz|minhas vendas|vendi quanto|quanto vendi)/u', 'jvend_cmd_ganhos'],
        ['objecao', '/(caro|vou pensar|deixa eu pensar|ja tenho|tenho instagram|so instagram|sem dinheiro|nao tenho dinheiro|nao tenho tempo|objec|como (eu )?respond|o cliente (disse|falou)|cliente (disse|falou)|depois eu vejo|mais pra frente|nao preciso|pra que serve|socio|mensalidade|ifood|sobrinho|ja tenho site|desconto|nao conheco|mes que vem|nao sei mexer|ja tentei)/u', 'jvend_cmd_objecao'],
        ['precos', '/(preco|tabela|quanto (eu )?cobr|taxa|plano|mensalidade|valor minimo|minimo|quanto custa)/u', 'jvend_cmd_precos'],
        ['hoje', '/(quem (eu )?(chamo|chamar|ligo|ligar|procuro)|lista|meus leads|leads|proximo cliente|o que (eu )?faco hoje|por onde comec)/u', 'jvend_cmd_hoje'],
        ['negociando', '/(negocia|quente|respond|abriu|abriram|previa)/u', 'jvend_cmd_negociando'],
        ['resumo', '/(como (eu )?(estou|estamos|to|ta|vai)|resumo|meu dia|situacao|panorama|como anda)/u', 'jvend_cmd_resumo'],
        ['saudacao', '/^(oi|ola|bom dia|boa tarde|boa noite|e ai|hey|fala|salve)( jarvis)?$/u', 'jvend_cmd_saudacao'],
    ];
}

function jvend_responder($entrada, $porVoz = false) {
    $entrada = mb_substr(trim(strip_tags((string)$entrada)), 0, 600);
    if ($entrada === '') return ['ok' => false, 'erro' => 'Diga ou escreva alguma coisa.'];
    jvend_hist_add('dono', $entrada, $porVoz ? 'voz' : 'texto');
    $p = jarvis_perfil();
    $norm = jarvis_normalizar(preg_replace('/^(ei |ok |hey )?(jarvis|' . preg_quote($p['nome'], '/') . ')[,:!]?\s+/iu', '', $entrada));
    $resp = null; $intencao = null;
    if ($r = jarvis_responder_seguir($norm)) {
        if (isset($r['repetir'])) $norm = jarvis_normalizar((string)$r['repetir']);
        else { $intencao = $r['intencao']; unset($r['intencao']); $resp = $r; }
    }
    if ($resp === null && ($r = jarvis_social($norm))) { $intencao = 'social'; unset($r['intencao']); $resp = $r; }
    if ($resp === null) foreach (jvend_comandos() as [$nome, $regex, $fn]) {
        if (preg_match($regex, $norm, $m)) { $intencao = $nome; $resp = $fn($norm); break; }
    }
    if ($resp === null) {
        $intencao = 'nao_sei';
        $resp = ['texto' => 'Essa eu ainda não sei responder, ' . $p['tratamento'] . '. Posso dizer quem chamar hoje, quanto você já ganhou, simular seus ganhos, mostrar a tabela de preços ou ajudar a responder um cliente que achou caro.',
                 'seguir' => ['pergunta' => 'Quer ver quem chamar hoje?', 'comando' => 'quem chamar hoje']];
    }
    $resp += ['cartoes' => [], 'fonte' => 'regra'];
    $resp['texto'] = jarvis_plural($resp['texto']);
    $seguir = in_array($intencao, ['sim', 'nao', 'abrir', 'social'], true) ? null : ($resp['seguir'] ?? null);
    if ($seguir && !empty($seguir['abrir']) && !jarvis_link_seguro($seguir['abrir'])) $seguir = null;
    if ($seguir) { $resp['seguir'] = $seguir; if (!str_contains($resp['texto'], $seguir['pergunta'])) $resp['texto'] .= "\n\n" . $seguir['pergunta']; }
    else unset($resp['seguir']);
    jarvis_seguir_guardar($seguir);
    jvend_hist_add('jarvis', $resp['texto'], 'regra', $resp['cartoes']);
    $resp['fala'] = jarvis_fala($resp);
    $resp['legenda'] = jarvis_fala($resp, false);
    $resp['falar'] = ($p['voz'] && $porVoz) ? $resp['fala'] : '';
    return ['ok' => true, 'intencao' => $intencao] + $resp;
}

// ---------- apresentação ----------
function jvend_briefing() {
    $p = jarvis_perfil(); $t = $p['tratamento']; $vid = vend_id(); $n = vend_numeros($vid);
    $hora = (int)date('G');
    $oi = $hora < 12 ? 'Bom dia' : ($hora < 18 ? 'Boa tarde' : 'Boa noite');
    $partes = ["$oi, $t."];
    if ($n['vendas_total'] === 0 && $n['leads_ativos'] === 0) $partes[] = 'Bem-vindo à equipe. Para começar, busque negócios sem site na sua cidade: cada um que você achar fica reservado para você.';
    else {
        $partes[] = $n['vendas_mes'] ? "Este mês você fechou {$n['vendas_mes']} site(s) e já garantiu " . vend_dinheiro($n['comissao_mes']) . ' de comissão.' : 'Ainda não saiu venda este mês. Hoje pode ser o dia.';
        if ($n['negociando']) $partes[] = "{$n['negociando']} cliente(s) estão negociando com você.";
        if ($n['chamar_hoje']) $partes[] = "Tem {$n['chamar_hoje']} lead(s) para chamar hoje.";
        if ($n['a_receber'] > 0) $partes[] = 'E ' . vend_dinheiro($n['a_receber']) . ' de comissão liberada para receber.';
    }
    $seguir = $n['negociando'] ? ['pergunta' => 'Vemos quem está negociando?', 'comando' => 'quem esta negociando']
        : ($n['chamar_hoje'] ? ['pergunta' => 'Quer a lista de quem chamar hoje?', 'comando' => 'quem chamar hoje']
        : ['pergunta' => 'Abro a busca de negócios sem site?', 'abrir' => 'leads.php#buscar']);
    $resp = ['texto' => jarvis_plural(implode(' ', $partes)) . "\n\n" . $seguir['pergunta'], 'seguir' => $seguir, 'cartoes' => jvend_cartao_hoje($vid)];
    jarvis_seguir_guardar($seguir);
    jvend_hist_add('jarvis', $resp['texto'], 'regra', $resp['cartoes']);
    return ['ok' => true, 'fala' => jarvis_fala($resp), 'legenda' => jarvis_fala($resp, false)] + $resp;
}

function jvend_cartao_hoje($vid, $limite = 5) {
    $itens = [];
    foreach (array_slice(vend_leads($vid, 'hoje', $limite), 0, $limite) as $l) {
        $itens[] = ['texto' => $l['nome'] . ($l['bairro'] ? ' · ' . $l['bairro'] : ($l['cidade'] ? ' · ' . $l['cidade'] : '')) . ' — ' . (VEND_STATUS_LEAD[$l['status']] ?? $l['status']), 'link' => 'leads.php#l' . (int)$l['id']];
    }
    return $itens ? [['titulo' => 'Chamar hoje', 'itens' => $itens]] : [];
}

// ---------- comandos ----------
function jvend_cmd_ajuda($m) {
    return ['texto' => 'Posso dizer quem chamar hoje, quem está negociando, quanto você já ganhou e quanto tem a receber, simular seus ganhos ("quanto ganho se fechar 10 sites?"), mostrar a tabela de preços e te ajudar a responder o cliente ("o cliente achou caro").',
        'cartoes' => [['titulo' => 'Experimente dizer', 'itens' => [['texto' => 'Como estou?'], ['texto' => 'Quem eu chamo hoje?'], ['texto' => 'Quanto ganho se fechar 10 sites?'], ['texto' => 'Qual a taxa mínima?'], ['texto' => 'O cliente achou caro']]]]];
}

function jvend_cmd_saudacao($m) {
    $t = jarvis_perfil()['tratamento']; $h = (int)date('G');
    return ['texto' => ($h < 12 ? 'Bom dia' : ($h < 18 ? 'Boa tarde' : 'Boa noite')) . ", $t. Pronto para vender?", 'seguir' => ['pergunta' => 'Quer o seu resumo?', 'comando' => 'como estou']];
}

function jvend_cmd_resumo($m) {
    $vid = vend_id(); $n = vend_numeros($vid); $t = jarvis_perfil()['tratamento'];
    $txt = jarvis_frase('ok') . " Este mês: {$n['vendas_mes']} venda(s), " . vend_dinheiro($n['comissao_mes']) . ' de comissão. ';
    $txt .= "Você tem {$n['leads_ativos']} lead(s) ativos, {$n['negociando']} negociando e {$n['chamar_hoje']} para chamar hoje.";
    if ($n['a_receber'] > 0) $txt .= ' Comissão liberada para receber: ' . vend_dinheiro($n['a_receber']) . '.';
    $seguir = $n['chamar_hoje'] ? ['pergunta' => 'Quer a lista de quem chamar hoje?', 'comando' => 'quem chamar hoje'] : ['pergunta' => 'Abro a busca de negócios sem site?', 'abrir' => 'leads.php#buscar'];
    return ['texto' => $txt, 'seguir' => $seguir, 'cartoes' => [['titulo' => 'Seus números', 'itens' => [
        ['texto' => 'Vendas no mês: ' . $n['vendas_mes']], ['texto' => 'Comissão do mês: ' . vend_dinheiro($n['comissao_mes'])],
        ['texto' => 'Esperando o cliente pagar: ' . vend_dinheiro($n['aguardando'])], ['texto' => 'Liberada para receber: ' . vend_dinheiro($n['a_receber'])],
        ['texto' => 'Previsão (quem está negociando): ' . vend_dinheiro($n['previsao_comissao'])]]]]];
}

function jvend_cmd_ganhos($m) {
    $n = vend_numeros(vend_id());
    $txt = jarvis_frase('ok') . ' Este mês você vendeu ' . vend_dinheiro($n['criacao_mes']) . ' em criação de sites, e a sua parte é ' . vend_dinheiro($n['comissao_mes']) . '. ';
    $txt .= 'Liberado para receber: ' . vend_dinheiro($n['a_receber']) . '. Esperando o cliente pagar: ' . vend_dinheiro($n['aguardando']) . '. Já recebido no total: ' . vend_dinheiro($n['recebido_total']) . '.';
    return ['texto' => $txt, 'seguir' => ['pergunta' => 'Quer simular quanto ganha fechando 10 sites?', 'comando' => 'quanto ganho se fechar 10 sites'],
        'cartoes' => [['titulo' => 'Seus ganhos', 'itens' => [['texto' => 'Abrir Meus ganhos', 'link' => 'index.php#ganhos']]]]];
}

function jvend_cmd_simular($norm) {
    $txt = ' ' . $norm . ' ';
    $sites = 0; $valor = null;
    if (preg_match('/(?:r\$|reais|por|a|de)\s*(\d{3,6})(?:[.,]\d{2})?\s*(?:reais)?/u', $txt, $mv) && (int)$mv[1] >= 100) $valor = (float)$mv[1];
    if (preg_match('/(\d{1,4})\s*(sites?|vendas?|clientes?)/u', $txt, $ms)) $sites = (int)$ms[1];
    else foreach (JVEND_NUMEROS as $pal => $num) if (preg_match('/\b' . $pal . '\s+(sites?|vendas?|clientes?)/u', $txt)) { $sites = $num; break; }
    if (!$sites && preg_match('/\b(\d{1,3})\b/u', $txt, $mn) && (int)$mn[1] < 100) $sites = (int)$mn[1];
    if (!$sites) $sites = 10;
    $s = vend_simular(vend_id(), $sites, $valor);
    $cfg = vend_config();
    $txt = jarvis_frase('ok') . " Fechando {$s['sites']} site(s) a " . vend_dinheiro($s['valor']) . ' cada, você ganha ' . vend_dinheiro($s['total']) . '. São ' . vend_dinheiro($s['por_site']) . ' por site, ' . rtrim(rtrim(number_format($s['pct'], 2, ',', ''), '0'), ',') . '% da criação.';
    if ($valor !== null && $valor < $cfg['taxa_minima']) $txt .= ' Lembrando: a criação não pode ser menor que ' . vend_dinheiro($cfg['taxa_minima']) . ', então calculei pelo mínimo.';
    $porDia = round($s['sites'] / 22, 1);
    $txt .= " Isso dá cerca de " . str_replace('.', ',', (string)$porDia) . ' venda(s) por dia útil no mês.';
    return ['texto' => $txt, 'seguir' => ['pergunta' => 'Quer ver quem chamar hoje para começar?', 'comando' => 'quem chamar hoje']];
}

function jvend_cmd_precos($m) {
    $cfg = vend_config(); $pct = vend_pct(vend_id());
    $itens = [['texto' => 'Criação do site: a partir de ' . vend_dinheiro($cfg['taxa_minima']) . ' (sua parte: ' . vend_dinheiro($cfg['taxa_minima'] * $pct / 100) . ')']];
    foreach (vend_planos() as $pl) $itens[] = ['texto' => vend_plano_nome($pl['nome']) . ': ' . vend_dinheiro($pl['valor']) . ($pl['ciclo'] === 'anual' ? ' por ano' : ' por mês')];
    $txt = jarvis_frase('ok') . ' A taxa mínima de criação é ' . vend_dinheiro($cfg['taxa_minima']) . ', e você fica com ' . rtrim(rtrim(number_format($pct, 2, ',', ''), '0'), ',') . '% dela. Os planos começam em ' . vend_dinheiro($cfg['plano_minimo']) . ' por mês; a mensalidade fica com a plataforma, que mantém o site no ar.';
    return ['texto' => $txt, 'cartoes' => [['titulo' => 'Tabela de preços', 'itens' => $itens]], 'seguir' => ['pergunta' => 'Quer simular seus ganhos com 5 sites?', 'comando' => 'quanto ganho se fechar 5 sites']];
}

function jvend_cmd_hoje($m) {
    $vid = vend_id(); $c = jvend_cartao_hoje($vid, 6);
    if (!$c) return ['texto' => jarvis_frase('ok') . ' Não tem ninguém para chamar agora. Hora de buscar negócios sem site: cada um que você achar fica reservado para você.',
        'seguir' => ['pergunta' => 'Abro a busca?', 'abrir' => 'leads.php#buscar']];
    $primeiro = preg_replace('/ — .*$/u', '', $c[0]['itens'][0]['texto']);
    return ['texto' => jarvis_frase('ok') . ' ' . count($c[0]['itens']) . ' lead(s) para hoje. Comece por ' . $primeiro . '. Mande a primeira mensagem pelo botão do WhatsApp na sua lista.',
        'cartoes' => $c, 'seguir' => ['pergunta' => 'Abro a sua lista de hoje?', 'abrir' => 'leads.php?f=hoje']];
}

function jvend_cmd_negociando($m) {
    $vid = vend_id(); $itens = [];
    foreach (vend_leads($vid, 'ativos', 50) as $l) {
        if (!in_array($l['status'], ['negociando', 'respondeu'], true) && !$l['previa_aberta_em']) continue;
        $itens[] = ['texto' => $l['nome'] . ' — ' . ($l['status'] === 'negociando' ? 'negociando' : ($l['status'] === 'respondeu' ? 'respondeu' : 'abriu a prévia')), 'link' => 'leads.php#l' . (int)$l['id']];
        if (count($itens) >= 6) break;
    }
    if (!$itens) return ['texto' => jarvis_frase('ok') . ' Ninguém está negociando ainda. Quem abre a prévia costuma responder: mande a prévia para os leads que já te responderam.',
        'seguir' => ['pergunta' => 'Quer a lista de quem chamar hoje?', 'comando' => 'quem chamar hoje']];
    return ['texto' => jarvis_frase('ok') . ' ' . count($itens) . ' cliente(s) quentes. Comece por ' . preg_replace('/ — .*$/u', '', $itens[0]['texto']) . '. Quando ele topar, toque em "Fechei a venda" na sua lista.',
        'cartoes' => [['titulo' => 'Mais perto de fechar', 'itens' => $itens]], 'seguir' => ['pergunta' => 'Abro a lista?', 'abrir' => 'leads.php?f=negociando']];
}

// Respostas prontas para as objeções mais comuns (o vendedor adapta com as palavras dele)
function jvend_cmd_objecao($norm) {
    $cfg = vend_config();
    $mapa = [
        '/(caro|sem dinheiro|nao tenho dinheiro)/u' => 'Quando acharem caro, mostre a conta: um único cliente novo por mês já paga o plano de ' . vend_dinheiro($cfg['plano_minimo']) . '. Pergunte quanto vale um cliente para ele e compare. Se precisar, divida a criação, mas sem baixar de ' . vend_dinheiro($cfg['taxa_minima']) . '.',
        '/(vou pensar|deixa eu pensar|depois eu vejo|mais pra frente)/u' => 'Quando disserem "vou pensar", pergunte com calma: "o que te deixou em dúvida, o valor ou se vai funcionar?". Resolva a dúvida real e combine um dia para voltar a falar. Deixe a prévia com ele, ela vende sozinha.',
        '/(ja tenho(?! (um )?site)|tenho instagram|so instagram)/u' => 'Se ele já tem Instagram, ótimo: o site não substitui, completa. No Instagram o cliente não agenda, não vê preço organizado e não acha no Google. Mostre na prévia o botão de agendar ou pedir e o endereço no mapa.',
        '/(nao tenho tempo)/u' => 'Se ele não tem tempo, esse é o argumento: o site responde, mostra preço e agenda sozinho, sem ele parar o trabalho. E quem monta tudo somos nós, ele só aprova.',
        '/(nao preciso|pra que serve)/u' => 'Se ele acha que não precisa, pergunte quantos clientes chegam procurando no Google. Quem procura e não acha site vai para o concorrente. A prévia mostra como ele apareceria.',
    ];
    foreach ($mapa as $re => $txt) if (preg_match($re, $norm)) return ['texto' => $txt];
    // As outras objeções do Kit de vendas
    require_once __DIR__ . '/vendedor_kit.php';
    $chaves = ['socio' => '/(socio|esposa|marido|mulher|falar com)/u', 'mensalidade' => '/mensalidade/u', 'ifood' => '/(ifood|aplicativo de entrega|app de entrega)/u',
        'sobrinho' => '/(sobrinho|amigo faz|de graca)/u', 'ja_tenho_site' => '/(ja tenho site|tenho um site)/u', 'desconto' => '/desconto/u',
        'confianca' => '/(nao conheco|confian|golpe)/u', 'depois' => '/(mes que vem|semana que vem)/u', 'tecnologia' => '/(nao sei mexer|tecnologia)/u',
        'ja_tentei' => '/(ja tentei|nao deu resultado)/u', 'whatsapp' => '/(atendo (tudo )?pelo whats|so whats)/u', 'google_basta' => '/(perfil do google|google basta)/u'];
    foreach (vk_objecoes() as $o) if (isset($chaves[$o[0]]) && preg_match($chaves[$o[0]], $norm)) return ['texto' => $o[2] . ' Depois pergunte: ' . $o[3]];
    return ['texto' => 'Me diga o que o cliente falou, por exemplo "achou caro", "vou pensar", "já tenho Instagram" ou "não tenho tempo", que eu te dou a resposta.'];
}
