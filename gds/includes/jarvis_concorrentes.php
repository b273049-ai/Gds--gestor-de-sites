<?php
// ============================================================
// JARVIS — ESPIÃO DE CONCORRENTES (etapa 6, migração 54). Sem IA e sem custo.
// Uma vez por dia (cron) — ou no botão — abre o site de cada concorrente com o mesmo leitor seguro do Analisador
// de Sites (com_url_valida/com_baixar_site: recusa endereço interno, inclusive em redirecionamento) e compara
// com a leitura anterior: título, descrição, seções (h1–h3), preços (R$) e o texto todo. Também procura notícias
// com o nome do concorrente (Google Notícias, RSS). O Instagram de terceiros não tem API gratuita: fica só como link.
// ============================================================
require_once __DIR__ . '/jarvis.php';
require_once __DIR__ . '/comercial.php';      // com_url_valida, com_baixar_site
require_once __DIR__ . '/jarvis_radar.php';   // jr_http, jr_xml, jr_url

function jc_lista($soAtivos = false) {
    global $pdo;
    try { return $pdo->query("SELECT * FROM jarvis_concorrentes" . ($soAtivos ? " WHERE ativo" : '') . " ORDER BY nome")->fetchAll(); } catch (PDOException $e) { return []; }
}

function jc_adicionar($nome, $site, $instagram) {
    global $pdo;
    $nome = mb_substr(trim(strip_tags((string)$nome)), 0, 120);
    if ($nome === '') return ['ok' => false, 'erro' => 'Informe o nome do concorrente.'];
    $site = trim((string)$site);
    if ($site !== '' && com_url_valida($site) === '') return ['ok' => false, 'erro' => 'Endereço do site inválido.'];
    $ig = preg_replace('/[^a-z0-9._]/i', '', ltrim(trim((string)$instagram), '@'));
    if ((int)$pdo->query("SELECT COUNT(*) FROM jarvis_concorrentes")->fetchColumn() >= 20) return ['ok' => false, 'erro' => 'Máximo de 20 concorrentes.'];
    $st = $pdo->prepare("INSERT INTO jarvis_concorrentes (nome, site, instagram) VALUES (?,?,?) RETURNING id");
    $st->execute([$nome, $site !== '' ? com_url_valida($site) : null, $ig ?: null]);
    $id = (int)$st->fetchColumn();
    jarvis_registrar('concorrentes', 'Passou a acompanhar: ' . $nome . '.');
    return ['ok' => true, 'id' => $id];
}

function jc_remover($id) {
    global $pdo;
    $pdo->prepare("DELETE FROM jarvis_concorrentes WHERE id=?")->execute([(int)$id]);
}

// Leitura de um site: o que importa para comparar
function jc_retrato_site($url) {
    [$html, $info] = com_baixar_site($url);
    if ($html === '' || (int)($info['http_code'] ?? 0) >= 400) return null;
    $html = mb_substr($html, 0, 800000);
    preg_match('#<title[^>]*>(.*?)</title>#is', $html, $t);
    preg_match('#<meta[^>]+name=["\']description["\'][^>]+content=["\']([^"\']*)#i', $html, $d);
    preg_match_all('#<h[1-3][^>]*>(.*?)</h[1-3]>#is', $html, $h);
    $limpa = fn($x) => trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string)$x), ENT_QUOTES, 'UTF-8')));
    $secoes = array_values(array_unique(array_filter(array_map(fn($x) => mb_substr($limpa($x), 0, 120), $h[1] ?? []), fn($x) => mb_strlen($x) >= 3)));
    $texto = $limpa(preg_replace('#<(script|style|noscript)\b[^>]*>.*?</\1>#is', ' ', $html));
    preg_match_all('/R\$\s?\d{1,3}(?:\.\d{3})*(?:,\d{2})?/u', $texto, $pr);
    return ['titulo' => mb_substr($limpa($t[1] ?? ''), 0, 200), 'descricao' => mb_substr($limpa($d[1] ?? ''), 0, 300),
        'secoes' => array_slice($secoes, 0, 40), 'precos' => array_slice(array_values(array_unique($pr[0] ?? [])), 0, 40), 'hash' => md5($texto), 'tamanho' => mb_strlen($texto)];
}

function jc_noticias($nome) {
    $url = jr_url('GDS_GNEWS_BASE_URL', 'https://news.google.com') . '/rss/search?' . http_build_query(['q' => '"' . $nome . '" when:7d', 'hl' => 'pt-BR', 'gl' => 'BR', 'ceid' => 'BR:pt-419']);
    $x = jr_xml(jr_http($url));
    $out = [];
    if ($x) foreach ($x->channel->item as $it) {
        $link = (string)$it->link;
        if (preg_match('#^https?://#i', $link)) $out[] = ['titulo' => mb_substr(trim((string)$it->title), 0, 200), 'link' => $link];
        if (count($out) >= 5) break;
    }
    return $out;
}

// Compara com a leitura anterior e devolve a lista de mudanças (texto curto para o dono)
function jc_comparar($antes, $agora) {
    if (!$antes) return [];
    $m = [];
    if (!empty($antes['site']) && !empty($agora['site'])) {
        $a = $antes['site']; $b = $agora['site'];
        if ($a['titulo'] !== $b['titulo']) $m[] = 'Título do site mudou: "' . $b['titulo'] . '"';
        if ($a['descricao'] !== $b['descricao'] && $b['descricao'] !== '') $m[] = 'Descrição para o Google mudou.';
        $novas = array_values(array_diff($b['secoes'], $a['secoes'])); $sairam = array_values(array_diff($a['secoes'], $b['secoes']));
        if ($novas) $m[] = 'Seção nova: ' . implode(' · ', array_slice($novas, 0, 4));
        if ($sairam) $m[] = 'Seção removida: ' . implode(' · ', array_slice($sairam, 0, 3));
        $pNovos = array_values(array_diff($b['precos'], $a['precos'])); $pSairam = array_values(array_diff($a['precos'], $b['precos']));
        if ($pNovos || $pSairam) $m[] = 'Preços mudaram' . ($pNovos ? ' — agora aparecem: ' . implode(', ', array_slice($pNovos, 0, 5)) : '') . ($pSairam ? ' — saíram: ' . implode(', ', array_slice($pSairam, 0, 5)) : '');
        if (!$m && $a['hash'] !== $b['hash'] && abs($a['tamanho'] - $b['tamanho']) > 300) $m[] = 'O texto do site mudou (' . ($b['tamanho'] > $a['tamanho'] ? 'cresceu' : 'diminuiu') . ' ' . abs($b['tamanho'] - $a['tamanho']) . ' caracteres).';
    } elseif (empty($antes['site']) !== empty($agora['site'])) {
        $m[] = empty($agora['site']) ? 'O site saiu do ar (não abriu hoje).' : 'O site voltou a abrir.';
    }
    $linksAntes = array_column((array)($antes['noticias'] ?? []), 'link');
    foreach ((array)($agora['noticias'] ?? []) as $n) if (!in_array($n['link'], $linksAntes, true)) $m[] = 'Notícia nova: ' . $n['titulo'];
    return array_slice($m, 0, 12);
}

function jc_verificar($c) {
    global $pdo;
    $antes = json_decode((string)$c['retrato'], true) ?: null;
    $agora = ['site' => $c['site'] ? jc_retrato_site($c['site']) : null, 'noticias' => jc_noticias($c['nome'])];
    $mud = jc_comparar($antes, $agora);
    $pdo->prepare("UPDATE jarvis_concorrentes SET retrato=?, mudancas=CASE WHEN ? THEN ? ELSE mudancas END, verificado_em=NOW(), mudou_em=CASE WHEN ? THEN NOW() ELSE mudou_em END WHERE id=?")
        ->execute([json_encode($agora, JSON_UNESCAPED_UNICODE), $mud ? 'true' : 'false', json_encode($mud, JSON_UNESCAPED_UNICODE), $mud ? 'true' : 'false', (int)$c['id']]);
    return ['primeira' => !$antes, 'mudancas' => $mud, 'abriu' => (bool)$agora['site']];
}

function jarvis_concorrentes_verificar_todos() {
    $relato = [];
    foreach (jc_lista(true) as $c) {
        $r = jc_verificar($c);
        if ($r['mudancas']) $relato[] = '🕵️ ' . $c['nome'] . ":\n• " . implode("\n• ", $r['mudancas']);
    }
    if ($relato) jarvis_registrar('concorrentes', 'Mudanças encontradas em ' . count($relato) . ' concorrente(s).');
    return $relato;
}

// Rotina diária (cron), depois do horário do radar
function jarvis_concorrentes_rotina() {
    $p = jarvis_perfil();
    if (!jc_lista(true)) return ['jarvis_concorrentes' => 'nenhum'];
    if (get_config('jarvis_conc_dia', '') === date('Y-m-d') || date('H:i') < ($p['radar_hora'] ?? '07:30')) return ['jarvis_concorrentes' => 'aguardando'];
    set_config('jarvis_conc_dia', date('Y-m-d'));
    $relato = jarvis_concorrentes_verificar_todos();
    if ($relato) {
        $txt = '🕵️ ' . $p['nome'] . " — o que mudou nos concorrentes:\n\n" . implode("\n\n", $relato);
        jarvis_guardar_msg('jarvis', $txt, 'regra', 'concorrentes');
        if (!empty($p['radar_whatsapp'])) { if (!function_exists('prosp_alertar')) require_once __DIR__ . '/prospeccao.php'; prosp_alertar(mb_substr($txt, 0, 3500)); }
    }
    return ['jarvis_concorrentes' => count($relato) . ' com mudança'];
}
