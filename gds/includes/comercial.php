<?php
// ============================================================
// INTELIGÊNCIA COMERCIAL (Admin → Inteligência Comercial) — migração 47
// Em cima dos mesmos leads da Prospecção (tabela prospects):
//  • Painel: presença digital no Google (com site × sem site), situação do funil e as melhores oportunidades.
//  • Lead Score IA: nota 0–100 com o motivo e o próximo passo (junta a pontuação automática e a leitura da IA).
//  • Analisador de Sites: abre o site do lead e mede o que importa para vender (celular, HTTPS, velocidade,
//    WhatsApp, agendamento/cardápio, SEO local) → nota, checklist e argumento de venda.
//  • Pesquisa profunda: dossiê do lead a partir das avaliações do Google, horário, site e categoria.
//  • Gerador de propostas: proposta com diagnóstico, solução, entregas e o preço de um plano cadastrado,
//    com link público (site/proposta.php) que avisa quando o lead abre e deixa ele aceitar.
//  • Biblioteca de prompts e Arena de IA (o mesmo pedido em cada IA configurada, lado a lado).
// Regra: nada de número inventado — tudo sai do banco, do Google ou do próprio site analisado.
// ============================================================
require_once __DIR__ . '/ia_helper.php';

const COM_STATUS = ['novo' => 'Novo', 'contatado' => 'Contatado', 'respondeu' => 'Respondeu', 'negociando' => 'Negociando', 'cliente' => 'Cliente', 'descartado' => 'Descartado'];

function com_tem_site($p) {
    return pg_bool($p['tem_site'] ?? false) || trim((string)($p['site'] ?? '')) !== '';
}

// ---------- Painel ----------
function com_painel() {
    global $pdo;
    $q = fn($sql) => $pdo->query($sql)->fetch();
    $tot = $q("SELECT COUNT(*) AS n,
        COUNT(*) FILTER (WHERE COALESCE(tem_site, false) OR COALESCE(site, '') <> '') AS com_site,
        ROUND(AVG(nota)::numeric, 1) AS nota_media,
        COUNT(*) FILTER (WHERE status = 'cliente') AS clientes,
        COUNT(*) FILTER (WHERE COALESCE(score_ia, 0) >= 70) AS quentes_ia
        FROM prospects WHERE COALESCE(status, '') <> 'descartado'");
    $n = (int)$tot['n']; $com = (int)$tot['com_site']; $sem = $n - $com;
    $funil = [];
    foreach ($pdo->query("SELECT COALESCE(status, 'novo') AS s, COUNT(*) AS n FROM prospects GROUP BY 1")->fetchAll() as $r) $funil[$r['s']] = (int)$r['n'];
    // Oportunidades: sem site, bem avaliados e com muita gente avaliando (quem tem movimento e não aparece na busca)
    $top = $pdo->query("SELECT id, nome, categoria, cidade, bairro, nota, avaliacoes, pontuacao, score_ia, status, whatsapp
        FROM prospects WHERE COALESCE(status, 'novo') NOT IN ('cliente', 'descartado') AND NOT (COALESCE(tem_site, false) OR COALESCE(site, '') <> '')
        ORDER BY COALESCE(score_ia, pontuacao, 0) DESC, COALESCE(nota, 0) * LN(COALESCE(avaliacoes, 0) + 2) DESC LIMIT 8")->fetchAll();
    $porSeg = $pdo->query("SELECT COALESCE(NULLIF(categoria, ''), 'Sem categoria') AS seg, COUNT(*) AS n,
        COUNT(*) FILTER (WHERE NOT (COALESCE(tem_site, false) OR COALESCE(site, '') <> '')) AS sem
        FROM prospects WHERE COALESCE(status, '') <> 'descartado' GROUP BY 1 ORDER BY sem DESC, n DESC LIMIT 6")->fetchAll();
    $insight = '';
    if ($n > 0) {
        $bem = (int)$pdo->query("SELECT COUNT(*) FROM prospects WHERE COALESCE(status, 'novo') NOT IN ('cliente', 'descartado')
            AND NOT (COALESCE(tem_site, false) OR COALESCE(site, '') <> '') AND COALESCE(nota, 0) >= 4.3 AND COALESCE(avaliacoes, 0) >= 50")->fetchColumn();
        $insight = $sem . ' de ' . $n . ' empresas (' . round($sem / $n * 100) . '%) não têm site próprio.'
            . ($bem ? ' ' . $bem . ' delas têm nota 4,3 ou mais e 50+ avaliações no Google: clientes que já existem e não aparecem na busca. Comece por elas.' : '')
            . ($com ? ' As ' . $com . ' que têm site podem ser analisadas no Analisador de Sites para achar o argumento de venda.' : '');
    }
    return ['total' => $n, 'com_site' => $com, 'sem_site' => $sem, 'pct_sem' => $n ? round($sem / $n * 100) : 0, 'pct_com' => $n ? round($com / $n * 100) : 0,
        'nota_media' => $tot['nota_media'], 'clientes' => (int)$tot['clientes'], 'quentes_ia' => (int)$tot['quentes_ia'], 'funil' => $funil, 'top' => $top, 'por_seg' => $porSeg, 'insight' => $insight];
}

// Dados do lead em texto para a IA (só o que existe de verdade)
function com_lead_texto($p) {
    $l = ['Nome: ' . $p['nome'], 'Categoria: ' . ($p['categoria'] ?: '—'), 'Cidade/bairro: ' . trim(($p['bairro'] ?? '') . ', ' . ($p['cidade'] ?? ''), ', ')];
    if ((float)$p['nota'] > 0) $l[] = 'Google: nota ' . number_format((float)$p['nota'], 1, ',', '') . ' com ' . (int)$p['avaliacoes'] . ' avaliações';
    $l[] = 'Site próprio: ' . (com_tem_site($p) ? ($p['site'] ?: 'sim') : 'NÃO tem');
    if (!empty($p['instagram'])) $l[] = 'Instagram: ' . $p['instagram'];
    $l[] = 'WhatsApp: ' . (!empty($p['whatsapp']) ? 'tem' : 'não encontrado');
    $l[] = 'Situação no funil: ' . (COM_STATUS[$p['status'] ?? 'novo'] ?? $p['status']);
    $hor = json_decode((string)($p['horario'] ?? ''), true);
    if (is_array($hor) && $hor) $l[] = 'Horário no Google: ' . implode('; ', array_slice(array_map('strval', $hor), 0, 7));
    $rev = json_decode((string)($p['avaliacoes_texto'] ?? ''), true);
    if (is_array($rev) && $rev) {
        $l[] = 'Avaliações reais do Google:';
        foreach (array_slice($rev, 0, 8) as $r) if (!empty($r['texto'])) $l[] = '- (' . (int)($r['nota'] ?? 0) . '★) ' . mb_strimwidth(trim((string)$r['texto']), 0, 280, '…');
    }
    $an = json_decode((string)($p['analise_site'] ?? ''), true);
    if (is_array($an) && isset($an['nota'])) {
        $l[] = 'Análise do site: nota ' . $an['nota'] . '/100. Problemas: ' . implode('; ', array_map(fn($c) => $c['rotulo'], array_filter($an['itens'] ?? [], fn($c) => empty($c['ok']))));
    }
    return implode("\n", $l);
}

// ---------- Lead Score IA ----------
function com_score_ia($p) {
    $prompt = "Você é um gerente comercial que vende sites e sistema de agendamento/pedidos para pequenos negócios brasileiros.\n"
        . "Dê uma nota de 0 a 100 para a CHANCE deste lead fechar e a URGÊNCIA de abordar, só com os dados abaixo (não invente nada).\n"
        . "Pesa mais: não ter site próprio, ter muitas avaliações boas (movimento), ter WhatsApp, ramo que vive de agendamento ou pedido.\n\n"
        . com_lead_texto($p) . "\n\nResponda só JSON: {\"nota\": 0-100, \"motivo\": \"2 frases curtas com os dados que pesaram\", \"proximo_passo\": \"1 frase: o que fazer agora\", \"canal\": \"whatsapp|ligacao|visita\"}";
    $r = chamar_ia_json($prompt, 600, 40, 0.3, ['esforco' => 'low']);
    if (!$r['ok']) return $r;
    $d = (array)$r['dados'];
    $nota = max(0, min(100, (int)($d['nota'] ?? 0)));
    $motivo = mb_substr(trim((string)($d['motivo'] ?? '')), 0, 400);
    $passo = mb_substr(trim((string)($d['proximo_passo'] ?? '')), 0, 240);
    $canal = in_array($d['canal'] ?? '', ['whatsapp', 'ligacao', 'visita'], true) ? $d['canal'] : 'whatsapp';
    global $pdo;
    $pdo->prepare("UPDATE prospects SET score_ia=?, score_ia_motivo=?, score_ia_em=NOW() WHERE id=?")
        ->execute([$nota, json_encode(['motivo' => $motivo, 'proximo_passo' => $passo, 'canal' => $canal], JSON_UNESCAPED_UNICODE), (int)$p['id']]);
    return ['ok' => true, 'nota' => $nota, 'motivo' => $motivo, 'proximo_passo' => $passo, 'canal' => $canal];
}

// ---------- Analisador de Sites ----------
function com_url_valida($url) {
    $url = trim((string)$url);
    if ($url !== '' && !preg_match('#^https?://#i', $url)) $url = 'https://' . $url;
    if (!filter_var($url, FILTER_VALIDATE_URL)) return '';
    $h = strtolower((string)parse_url($url, PHP_URL_HOST));
    // nada de endereço interno (o servidor é quem abre o site)
    if ($h === '' || $h === 'localhost' || preg_match('/^(127\.|10\.|192\.168\.|169\.254\.|0\.)/', $h) || preg_match('/^172\.(1[6-9]|2\d|3[01])\./', $h) || str_ends_with($h, '.local') || str_ends_with($h, '.internal')) return '';
    if (filter_var($h, FILTER_VALIDATE_IP)) {
        if (!filter_var($h, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) return '';
    } else {
        $ip = gethostbyname($h);
        if ($ip !== $h && !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) return '';
    }
    return $url;
}

// Segue os redirecionamentos um a um, validando cada endereço (um site não pode mandar o servidor para a rede interna)
function com_baixar_site($url) {
    $inicio = microtime(true); $info = []; $erro = ''; $html = '';
    for ($salto = 0; $salto <= 4; $salto++) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_HEADER => true, CURLOPT_TIMEOUT => 15, CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_USERAGENT => 'Mozilla/5.0 (Linux; Android 13) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124 Mobile Safari/537.36 GDS-Analisador',
            CURLOPT_ENCODING => '', CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS, CURLOPT_MAXFILESIZE => 6 * 1024 * 1024]);
        $resp = curl_exec($ch);
        $info = curl_getinfo($ch);
        $erro = curl_error($ch);
        curl_close($ch);
        if ($resp === false) return ['', $info + ['url' => $url], $erro];
        $tamCab = (int)($info['header_size'] ?? 0);
        $cab = substr((string)$resp, 0, $tamCab);
        $html = (string)substr((string)$resp, $tamCab);
        $cod = (int)($info['http_code'] ?? 0);
        if ($cod >= 300 && $cod < 400 && preg_match('/^location:\s*(\S+)/im', $cab, $m)) {
            $prox = trim($m[1]);
            if (!preg_match('#^https?://#i', $prox)) {   // endereço relativo
                $pu = parse_url($url);
                $prox = $pu['scheme'] . '://' . $pu['host'] . (isset($pu['port']) ? ':' . $pu['port'] : '') . (str_starts_with($prox, '/') ? $prox : '/' . $prox);
            }
            $url = com_url_valida($prox);
            if ($url === '') return ['', ['http_code' => 0, 'url' => $prox, 'total_time' => microtime(true) - $inicio], 'redirecionou para um endereço não permitido'];
            continue;
        }
        break;
    }
    $info['url'] = $url;
    $info['total_time'] = microtime(true) - $inicio;
    return [$html, $info, $erro];
}

function com_analisar_site($url) {
    $url = com_url_valida($url);
    if ($url === '') return ['ok' => false, 'erro' => 'Endereço de site inválido.'];
    [$html, $info, $erro] = com_baixar_site($url);
    $codigo = (int)($info['http_code'] ?? 0);
    if ($html === '' || $codigo >= 400 || $codigo === 0) {
        return ['ok' => true, 'url' => $url, 'nota' => 0, 'fora_do_ar' => true, 'tempo_ms' => (int)round(($info['total_time'] ?? 0) * 1000),
            'itens' => [['chave' => 'no_ar', 'rotulo' => 'Site no ar', 'ok' => false, 'detalhe' => $codigo ? "O site respondeu com erro $codigo." : 'O site não abriu (' . ($erro ?: 'sem resposta') . ').']],
            'resumo' => 'O site não abriu. Para o cliente, é como se a empresa não tivesse site.'];
    }
    $final = (string)($info['url'] ?? $url);
    $baixo = mb_strtolower(mb_substr($html, 0, 600000));
    $tempo = (int)round(($info['total_time'] ?? 0) * 1000);
    $kb = (int)round(strlen($html) / 1024);
    preg_match('#<title[^>]*>(.*?)</title>#is', $html, $mt);
    $titulo = trim(html_entity_decode(strip_tags($mt[1] ?? ''), ENT_QUOTES, 'UTF-8'));
    $temDesc = (bool)preg_match('#<meta[^>]+name=["\']description["\'][^>]+content=["\'][^"\']{30,}#i', $html) || (bool)preg_match('#<meta[^>]+content=["\'][^"\']{30,}["\'][^>]+name=["\']description#i', $html);
    $plataforma = '';
    foreach (['wix.com' => 'Wix', 'linktr.ee' => 'Linktree', 'wordpress' => 'WordPress', 'shopify' => 'Shopify', 'nuvemshop' => 'Nuvemshop', 'goomer' => 'Goomer', 'anota.ai' => 'Anota AI', 'ifood' => 'iFood', 'squarespace' => 'Squarespace', 'webnode' => 'Webnode', 'blogspot' => 'Blogger'] as $k => $v)
        if (str_contains($baixo, $k) || str_contains(strtolower($final), $k)) { $plataforma = $v; break; }
    preg_match_all('/(?:©|&copy;|copyright)\s*(?:\d{4}\s*[-–]\s*)?(20\d{2})/iu', $html, $anos);
    $ano = $anos[1] ? max(array_map('intval', $anos[1])) : 0;
    preg_match_all('#<img\b[^>]*>#i', $html, $imgs);
    $semAlt = count(array_filter($imgs[0], fn($t) => !preg_match('/\balt=["\'][^"\']+/i', $t)));
    $itens = [
        ['chave' => 'https', 'rotulo' => 'Cadeado de segurança (HTTPS)', 'ok' => str_starts_with(strtolower($final), 'https://'), 'peso' => 12, 'detalhe' => str_starts_with(strtolower($final), 'https://') ? 'Abre com HTTPS.' : 'Abre sem cadeado: o navegador mostra "Não seguro".'],
        ['chave' => 'celular', 'rotulo' => 'Feito para celular', 'ok' => (bool)preg_match('#<meta[^>]+name=["\']viewport#i', $html), 'peso' => 16, 'detalhe' => preg_match('#<meta[^>]+name=["\']viewport#i', $html) ? 'Tem ajuste para tela de celular.' : 'Sem ajuste de celular: no telefone abre pequeno, como versão de computador.'],
        ['chave' => 'velocidade', 'rotulo' => 'Abre rápido', 'ok' => $tempo > 0 && $tempo < 2500, 'peso' => 12, 'detalhe' => 'Resposta em ' . number_format($tempo / 1000, 1, ',', '') . ' s, página de ' . $kb . ' KB' . ($tempo >= 2500 ? ' (lento: muita gente desiste antes de abrir).' : '.')],
        ['chave' => 'whatsapp', 'rotulo' => 'Botão de WhatsApp', 'ok' => (bool)preg_match('#wa\.me/|api\.whatsapp\.com|whatsapp://#i', $html), 'peso' => 16, 'detalhe' => preg_match('#wa\.me/|api\.whatsapp\.com|whatsapp://#i', $html) ? 'Tem link direto para o WhatsApp.' : 'Não tem link direto para o WhatsApp.'],
        ['chave' => 'acao', 'rotulo' => 'Agendar, pedir ou pedir orçamento pelo site', 'ok' => (bool)preg_match('/agend|reserv|card[aá]pio|pe[çc]a (j[aá]|agora)|fazer pedido|carrinho|or[çc]amento|marcar hor[aá]rio/iu', $baixo), 'peso' => 16, 'detalhe' => preg_match('/agend|reserv|card[aá]pio|pe[çc]a (j[aá]|agora)|fazer pedido|carrinho|or[çc]amento|marcar hor[aá]rio/iu', $baixo) ? 'O site leva a uma ação (agendar, pedir ou orçar).' : 'O cliente não consegue agendar, pedir ou orçar pelo site: só olha.'],
        ['chave' => 'seo', 'rotulo' => 'Título e descrição para o Google', 'ok' => mb_strlen($titulo) >= 10 && $temDesc, 'peso' => 10, 'detalhe' => (mb_strlen($titulo) >= 10 ? 'Título: "' . mb_strimwidth($titulo, 0, 70, '…') . '".' : 'Sem título bom.') . ($temDesc ? ' Tem descrição.' : ' Sem descrição para o Google.')],
        ['chave' => 'local', 'rotulo' => 'Endereço e telefone visíveis', 'ok' => (bool)preg_match('/(rua|av\.|avenida|travessa|alameda|rod\.)\s/iu', $baixo) && (bool)preg_match('/tel:|\(\d{2}\)\s?\d{4,5}-?\d{4}/', $html), 'peso' => 8, 'detalhe' => 'Endereço e telefone ajudam a aparecer no Google Maps e passar confiança.'],
        ['chave' => 'schema', 'rotulo' => 'Ficha da empresa para o Google (dados estruturados)', 'ok' => (bool)preg_match('/LocalBusiness|"@type"\s*:\s*"(Restaurant|Store|BeautySalon|HairSalon|Dentist|Organization)/i', $html), 'peso' => 5, 'detalhe' => 'Dados estruturados fazem o Google mostrar horário, nota e endereço.'],
        ['chave' => 'atualizado', 'rotulo' => 'Site atualizado', 'ok' => !$ano || $ano >= (int)date('Y') - 1, 'peso' => 5, 'detalhe' => $ano ? 'Rodapé com o ano ' . $ano . ($ano < (int)date('Y') - 1 ? ' (parece abandonado).' : '.') : 'Sem ano no rodapé.'],
    ];
    if ($plataforma === 'Linktree') $itens[] = ['chave' => 'proprio', 'rotulo' => 'Site próprio', 'ok' => false, 'peso' => 0, 'detalhe' => 'É só uma página de links (Linktree), não um site.'];
    if (in_array($plataforma, ['iFood', 'Goomer', 'Anota AI'], true)) $itens[] = ['chave' => 'proprio', 'rotulo' => 'Site próprio', 'ok' => false, 'peso' => 0, 'detalhe' => 'É uma página do ' . $plataforma . ' (paga comissão por pedido), não um site próprio.'];
    $total = array_sum(array_column($itens, 'peso'));
    $nota = $total ? (int)round(array_sum(array_map(fn($i) => $i['ok'] ? $i['peso'] : 0, $itens)) / $total * 100) : 0;
    if (array_filter($itens, fn($i) => $i['chave'] === 'proprio')) $nota = min($nota, 40);
    return ['ok' => true, 'url' => $final, 'nota' => $nota, 'tempo_ms' => $tempo, 'kb' => $kb, 'titulo' => $titulo, 'plataforma' => $plataforma, 'imagens_sem_alt' => $semAlt,
        'itens' => array_map(fn($i) => array_diff_key($i, ['peso' => 1]), $itens)];
}

// Argumento de venda a partir da análise (IA); sem IA, o próprio checklist já serve
function com_argumento_site($p, $an) {
    $falhas = array_values(array_filter($an['itens'], fn($i) => empty($i['ok'])));
    if (!$falhas) return ['ok' => true, 'texto' => 'O site já está bem feito. O argumento aqui é o sistema: agenda/pedidos automáticos, lembrete no WhatsApp e marketing com IA.'];
    $prompt = "Você vende sites profissionais com agendamento/pedido online e WhatsApp automático para pequenos negócios.\n"
        . "Escreva o ARGUMENTO DE VENDA para o dono de \"" . ($p['nome'] ?? 'empresa') . "\" (" . ($p['categoria'] ?? '') . ") com base SÓ nestes problemas reais encontrados no site dele (nota " . $an['nota'] . "/100):\n"
        . implode("\n", array_map(fn($f) => '- ' . $f['rotulo'] . ': ' . $f['detalhe'], $falhas))
        . "\n\nTom: conversa de WhatsApp, respeitoso, sem jargão técnico, máximo 5 linhas, termine com uma pergunta. Não invente números nem resultados.";
    $r = chamar_ia($prompt, 500, 40, 0.6, null, ['esforco' => 'low']);
    return $r['ok'] ? ['ok' => true, 'texto' => trim($r['texto'])] : ['ok' => true, 'texto' => '', 'aviso' => $r['erro']];
}

function com_salvar_analise($id, $an) {
    global $pdo;
    $pdo->prepare("UPDATE prospects SET analise_site=?, analise_site_em=NOW() WHERE id=?")->execute([json_encode($an, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), (int)$id]);
}

// ---------- Pesquisa profunda ----------
function com_pesquisa($p) {
    $prompt = "Faça um DOSSIÊ COMERCIAL deste negócio para um vendedor que vai abordá-lo oferecendo site profissional com agendamento/pedidos online e WhatsApp automático.\n"
        . "Use SOMENTE os dados abaixo (avaliações reais do Google, horário, site). Quando um dado não existir, diga \"não informado\". Nunca invente números, faturamento ou nomes.\n\n"
        . com_lead_texto($p) . "\n\n"
        . "Responda só JSON: {\"resumo\": \"o que é o negócio e para quem, 2 frases\", \"pontos_fortes\": [\"o que os clientes elogiam\"], \"reclamacoes\": [\"o que os clientes reclamam (se houver)\"], "
        . "\"oportunidades\": [\"o que o site/sistema resolve para ESTE negócio\"], \"abordagem\": \"primeira mensagem de WhatsApp, até 4 linhas, citando algo real\", \"objecoes\": [{\"objecao\": \"...\", \"resposta\": \"...\"}], \"melhor_horario\": \"quando abordar, pelo horário dele\"}";
    $r = chamar_ia_json($prompt, 1600, 60, 0.5, ['esforco' => 'low']);
    if (!$r['ok']) return $r;
    $d = (array)$r['dados'];
    $lista = fn($k, $n = 6) => array_slice(array_values(array_filter(array_map(fn($x) => is_string($x) ? mb_substr(trim($x), 0, 300) : '', (array)($d[$k] ?? [])))), 0, $n);
    $obj = [];
    foreach (array_slice((array)($d['objecoes'] ?? []), 0, 5) as $o) if (is_array($o) && !empty($o['objecao'])) $obj[] = ['objecao' => mb_substr((string)$o['objecao'], 0, 200), 'resposta' => mb_substr((string)($o['resposta'] ?? ''), 0, 400)];
    $out = ['resumo' => mb_substr(trim((string)($d['resumo'] ?? '')), 0, 500), 'pontos_fortes' => $lista('pontos_fortes'), 'reclamacoes' => $lista('reclamacoes'), 'oportunidades' => $lista('oportunidades'),
        'abordagem' => mb_substr(trim((string)($d['abordagem'] ?? '')), 0, 700), 'objecoes' => $obj, 'melhor_horario' => mb_substr(trim((string)($d['melhor_horario'] ?? '')), 0, 200)];
    global $pdo;
    $pdo->prepare("UPDATE prospects SET pesquisa_ia=?, pesquisa_ia_em=NOW() WHERE id=?")->execute([json_encode($out, JSON_UNESCAPED_UNICODE), (int)$p['id']]);
    return ['ok' => true] + $out;
}

// ---------- Propostas ----------
function com_planos() {
    global $pdo;
    try { return $pdo->query("SELECT id, nome, valor, ciclo FROM planos WHERE COALESCE(ativo, true) ORDER BY valor")->fetchAll(); } catch (PDOException $e) { return []; }
}

function com_gerar_proposta($p, $planoId, $obs = '') {
    global $pdo;
    $plano = null;
    foreach (com_planos() as $pl) if ((int)$pl['id'] === (int)$planoId) $plano = $pl;
    if (!$plano) return ['ok' => false, 'erro' => 'Escolha um plano cadastrado (Admin → Planos).'];
    // Piso (fase C): proposta para cliente novo não sai com plano abaixo de R$ 100/mês sem exceção do lead
    require_once __DIR__ . '/comercial_pisos.php';
    $chk = comercial_validar_preco('mensal', comercial_mensal_do_plano($plano['valor'], $plano['ciclo'] ?? 'mensal'), (int)$p['id']);
    if (!$chk['ok']) return ['ok' => false, 'erro' => 'Plano abaixo do piso. ' . $chk['erro']];
    $an = json_decode((string)($p['analise_site'] ?? ''), true);
    $prompt = "Escreva uma PROPOSTA COMERCIAL curta e profissional, em português do Brasil, para \"" . $p['nome'] . "\".\n"
        . "O que vendemos: site profissional da empresa, com agendamento/pedido online (conforme o ramo), WhatsApp automático (confirmação, lembrete, avaliação), painel para o dono e marketing com IA.\n"
        . "Plano oferecido: " . $plano['nome'] . " — R$ " . number_format((float)$plano['valor'], 2, ',', '.') . "/" . ($plano['ciclo'] === 'anual' ? 'ano' : 'mês') . ".\n"
        . ($obs !== '' ? "Observações do vendedor: $obs\n" : '')
        . "\nDados reais do lead:\n" . com_lead_texto($p) . "\n\n"
        . "Não invente números de resultado, prazos impossíveis nem garantias. Responda só JSON: {\"titulo\": \"...\", \"diagnostico\": \"o que hoje faz a empresa perder clientes, 3-4 frases com os dados reais\", "
        . "\"solucao\": \"o que vamos entregar, 3 frases\", \"entregas\": [\"5 a 7 itens concretos\"], \"como_funciona\": [\"3 passos do início até o site no ar\"], \"proximo_passo\": \"1 frase convidando a aceitar\"}";
    $r = chamar_ia_json($prompt, 1500, 60, 0.6, ['esforco' => 'low']);
    if (!$r['ok']) return $r;
    $d = (array)$r['dados'];
    $lista = fn($k, $n) => array_slice(array_values(array_filter(array_map(fn($x) => is_string($x) ? mb_substr(trim($x), 0, 240) : '', (array)($d[$k] ?? [])))), 0, $n);
    $conteudo = ['diagnostico' => mb_substr(trim((string)($d['diagnostico'] ?? '')), 0, 1200), 'solucao' => mb_substr(trim((string)($d['solucao'] ?? '')), 0, 900),
        'entregas' => $lista('entregas', 8), 'como_funciona' => $lista('como_funciona', 4), 'proximo_passo' => mb_substr(trim((string)($d['proximo_passo'] ?? '')), 0, 300),
        'plano' => ['nome' => $plano['nome'], 'valor' => (float)$plano['valor'], 'ciclo' => $plano['ciclo']], 'nota_site' => is_array($an) ? ($an['nota'] ?? null) : null,
        'empresa' => ['nome' => $p['nome'], 'categoria' => $p['categoria'], 'cidade' => $p['cidade'], 'nota' => (float)$p['nota'], 'avaliacoes' => (int)$p['avaliacoes'], 'tem_site' => com_tem_site($p)]];
    $titulo = mb_substr(trim((string)($d['titulo'] ?? '')) ?: 'Proposta para ' . $p['nome'], 0, 200);
    $token = bin2hex(random_bytes(12));
    $pdo->prepare("INSERT INTO comercial_propostas (prospect_id, token, titulo, conteudo, plano_id, valor) VALUES (?,?,?,?,?,?)")
        ->execute([(int)$p['id'], $token, $titulo, json_encode($conteudo, JSON_UNESCAPED_UNICODE), (int)$plano['id'], (float)$plano['valor']]);
    return ['ok' => true, 'token' => $token, 'titulo' => $titulo, 'link' => com_link_proposta($token)];
}

function com_link_proposta($token) {
    $base = rtrim((string)get_config('plataforma_url', ''), '/');
    if ($base === '') {
        $host = preg_replace('/[^a-z0-9.\-:]/i', '', $_SERVER['HTTP_HOST'] ?? '');
        $https = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
        $base = ($https ? 'https://' : 'http://') . $host;
    }
    return $base . '/site/proposta.php?t=' . $token;
}

function com_propostas($limite = 30) {
    global $pdo;
    return $pdo->query("SELECT cp.id, cp.token, cp.titulo, cp.valor, cp.criado_em, cp.vista_em, cp.vistas, cp.aceita_em, p.nome AS lead_nome, p.id AS lead_id
        FROM comercial_propostas cp LEFT JOIN prospects p ON p.id = cp.prospect_id ORDER BY cp.id DESC LIMIT " . (int)$limite)->fetchAll();
}

// ---------- Biblioteca de prompts ----------
function com_prompts_padrao() {
    return [
        ['titulo' => 'Primeira mensagem no WhatsApp', 'categoria' => 'Abordagem', 'texto' => "Escreva uma primeira mensagem de WhatsApp para {nome}, {categoria} em {cidade} com nota {nota} no Google ({avaliacoes} avaliações). Elogie algo real, diga em 1 frase o que um site com agendamento/pedido faria por eles e termine com uma pergunta. Máximo 4 linhas."],
        ['titulo' => 'Resposta para "está caro"', 'categoria' => 'Objeções', 'texto' => "O dono de {nome} ({categoria}) disse que está caro. Escreva uma resposta curta e respeitosa que compare o valor do plano com 1 cliente a mais por mês nesse ramo, sem inventar números, e proponha um teste."],
        ['titulo' => 'Follow-up depois de 3 dias sem resposta', 'categoria' => 'Abordagem', 'texto' => "Escreva um follow-up leve para {nome} que não respondeu há 3 dias. Traga uma novidade útil para {categoria} e não pressione. Máximo 3 linhas."],
        ['titulo' => 'Roteiro de ligação de 1 minuto', 'categoria' => 'Ligação', 'texto' => "Monte um roteiro de ligação de 1 minuto para {nome} ({categoria}, {cidade}): abertura, 1 pergunta de dor, a solução em 1 frase e o pedido de 10 minutos para mostrar a prévia."],
        ['titulo' => 'Post de Instagram para o cliente', 'categoria' => 'Marketing', 'texto' => "Crie a legenda de um post de Instagram para {nome} ({categoria} em {cidade}) convidando a agendar/pedir pelo site novo. Gancho na primeira linha, 3 linhas no corpo e uma chamada clara."],
        ['titulo' => 'Pesquisa de concorrência local', 'categoria' => 'Pesquisa', 'texto' => "Liste o que um cliente de {categoria} em {cidade} costuma comparar antes de escolher (preço, localização, avaliações, agendamento online…) e como {nome}, com nota {nota}, pode se destacar com um site. Sem inventar dados de concorrentes."],
    ];
}

function com_prompts() {
    global $pdo;
    $meus = $pdo->query("SELECT id, titulo, categoria, texto, usos FROM comercial_prompts ORDER BY categoria, titulo")->fetchAll();
    $padrao = array_map(fn($x, $i) => $x + ['id' => 'p' . $i, 'usos' => 0, 'padrao' => true], com_prompts_padrao(), array_keys(com_prompts_padrao()));
    return array_merge($meus, $padrao);
}

function com_preencher_prompt($texto, $p) {
    if (!$p) return $texto;
    return strtr($texto, ['{nome}' => $p['nome'], '{categoria}' => $p['categoria'] ?: 'negócio', '{cidade}' => $p['cidade'] ?: 'sua cidade', '{bairro}' => $p['bairro'] ?: '',
        '{nota}' => (float)$p['nota'] > 0 ? number_format((float)$p['nota'], 1, ',', '') : 'sem nota', '{avaliacoes}' => (string)(int)$p['avaliacoes']]);
}

// ---------- Arena de IA ----------
function com_ias_disponiveis() {
    $out = [];
    foreach (['gemini', 'anthropic', 'openai'] as $prov) if (ia_chave($prov) !== '') $out[] = $prov;
    return $out;
}

function com_arena($prompt) {
    $out = [];
    if (!function_exists('ia_teto_estourado')) require_once __DIR__ . '/cerebro.php';
    if (ia_teto_estourado()) return [['provedor' => '', 'nome' => 'IA', 'ok' => false, 'texto' => '', 'erro' => 'O teto mensal de custo de IA foi atingido (Admin → Cérebro).', 'ms' => 0]];
    foreach (com_ias_disponiveis() as $prov) {
        $t0 = microtime(true);
        $r = chamar_ia_provedor($prov, $prompt, 900, 45, 0.7, null, ['esforco' => 'low']);
        ia_uso_registrar($prov, 'includes/comercial-arena', $prompt, $r['texto'] ?? '', !empty($r['ok']));
        $out[] = ['provedor' => $prov, 'nome' => ia_nome_provedor($prov), 'ok' => $r['ok'], 'texto' => $r['ok'] ? trim($r['texto']) : '', 'erro' => $r['ok'] ? '' : ($r['erro'] ?? 'falhou'),
            'ms' => (int)round((microtime(true) - $t0) * 1000)];
    }
    return $out;
}

function com_arena_voto($prov) {
    if (!in_array($prov, ['gemini', 'anthropic', 'openai'], true)) return;
    $v = json_decode((string)get_config('com_arena_votos', '{}'), true) ?: [];
    $v[$prov] = (int)($v[$prov] ?? 0) + 1;
    set_config('com_arena_votos', json_encode($v));
}

// ---------- Termos do serviço (a proposta vira um contrato simples; Jarvis etapa 7) ----------
function com_termos_padrao() {
    return "1. Serviço: criação e hospedagem do site da empresa, com painel para a própria empresa atualizar textos, fotos e preços.\n"
        . "2. Valor: {valor} {ciclo} (plano {plano}), por Pix, cartão ou boleto.\n"
        . "3. Prazo: o site fica no ar em até 7 dias depois de recebermos as fotos e as informações da empresa.\n"
        . "4. Sem fidelidade: a empresa pode cancelar quando quiser, avisando com 30 dias. O site sai do ar no fim do período pago.\n"
        . "5. Conteúdo: textos, fotos e preços enviados pela empresa são de responsabilidade dela.\n"
        . "6. Dados: os dados são tratados conforme a LGPD e a política de privacidade da plataforma.";
}
function com_termos($plano = []) {
    $t = trim((string)get_config('com_termos', '')) ?: com_termos_padrao();
    $valor = 'R$ ' . number_format((float)($plano['valor'] ?? 0), 2, ',', '.');
    $nome = trim((string)($plano['nome'] ?? ''));
    if ($nome === '') $t = str_replace([' (plano {plano})', '(plano {plano})', 'plano {plano}'], ['', '', 'plano'], $t);
    return strtr($t, ['{valor}' => $valor, '{plano}' => $nome, '{ciclo}' => (($plano['ciclo'] ?? '') === 'anual' ? 'por ano' : 'por mês')]);
}
