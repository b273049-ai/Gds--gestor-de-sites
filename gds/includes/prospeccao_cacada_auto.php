<?php
// ============================================================
// CAÇADA AUTOMÁTICA DO CÉREBRO (pedido do dono, 2026-12-09)
// Todo dia às 5h o Cérebro olha quem RESPONDEU de verdade (por segmento, cidade, estado e pela combinação
// segmento × cidade), monta uma caçada de até N buscas no que mais responde (e uma parte explorando o que
// ainda não foi testado) e liga o piloto no perfil "Cérebro": até o teto da rampa de aquecimento (30 → 60 → 120 → 200 por dia) das 8h às 20h,
// com o freio de recusas ligado e o intervalo entre envios calculado pela meta e pela saúde do número.
// Nada é inventado: sem histórico, ele explora; amostra pequena é suavizada pela média geral.
// ============================================================
require_once __DIR__ . '/prospeccao.php';

const PCA_SUAVE = 20;        // "peso" da média geral nas taxas (amostra pequena não vira verdade)
const PCA_EXPLORAR = 0.25;   // parte das buscas para combinações ainda não testadas
const PCA_SEM_REPETIR = 14;  // dias sem repetir a mesma busca (segmento + área)
const PCA_MAX_AREAS = 12;    // cidades distintas por caçada (cada uma é geocodificada)

function pca_cfg() {
    return [
        'ligado' => get_config('prosp_cacada_auto', '0') === '1',
        'buscas' => max(5, min(100, (int)get_config('prosp_cacada_auto_buscas', '40'))),
        'hora' => max(0, min(23, (int)get_config('prosp_cacada_auto_hora', '5'))),
        'ultima' => json_decode((string)get_config('prosp_cacada_auto_ultima', ''), true) ?: null,
    ];
}

// "Cidade - UF" / "…, Cidade - UF, 01234-567" → UF
function pca_uf($endereco, $cidade = '') {
    if (preg_match_all('/(?:^|[\s,])-\s*([A-Z]{2})(?=\s*(?:,|$))/u', (string)$endereco, $m) && $m[1]) return end($m[1]);
    if (preg_match('/-\s*([A-Z]{2})\s*$/u', (string)$cidade, $m)) return $m[1];
    return '';
}
function pca_norm($t) { return trim(preg_replace('/\s+/', ' ', mb_strtolower(preg_replace('/\s*-\s*[A-Z]{2}\s*$/u', '', trim((string)$t))))); }
function pca_taxa($r, $n, $g) { return ($r + PCA_SUAVE * $g) / ($n + PCA_SUAVE); }

// Ranking do que mais responde (últimos $dias), só com leads realmente contatados
function pca_ranking($dias = 120) {
    global $pdo;
    $st = $pdo->prepare("SELECT COALESCE(segmento_slug,'') seg, COALESCE(NULLIF(TRIM(cidade),''),'') cidade, MAX(endereco) endereco,
            COUNT(*)::int n, COUNT(respondeu_em)::int r, COUNT(*) FILTER (WHERE empresa_id IS NOT NULL OR status='fechado')::int f
        FROM prospects WHERE contatado_em IS NOT NULL AND contatado_em > NOW() - (?::int || ' days')::interval GROUP BY 1, 2");
    $st->execute([(int)$dias]);
    $linhas = $st->fetchAll();
    $N = array_sum(array_column($linhas, 'n')); $R = array_sum(array_column($linhas, 'r'));
    $g = $N ? max(0.01, $R / $N) : 0.08; // sem histórico: ponto de partida neutro (só ordena a exploração)
    $agrupar = function ($chave) use ($linhas, $g) {
        $o = [];
        foreach ($linhas as $l) { $k = $chave($l); if ($k === '') continue; $o[$k] ??= ['n' => 0, 'r' => 0, 'f' => 0]; foreach (['n', 'r', 'f'] as $c) $o[$k][$c] += (int)$l[$c]; }
        foreach ($o as &$x) $x['taxa'] = pca_taxa($x['r'], $x['n'], $g);
        unset($x);
        uasort($o, fn($a, $b) => $b['taxa'] <=> $a['taxa'] ?: $b['n'] <=> $a['n']);
        return $o;
    };
    $ufDe = [];
    foreach ($linhas as $l) if ($l['cidade'] !== '' && ($u = pca_uf($l['endereco'], $l['cidade'])) !== '') $ufDe[pca_norm($l['cidade'])] = $u;
    return [
        'global' => $g, 'enviados' => $N, 'responderam' => $R, 'dias' => (int)$dias, 'uf_de' => $ufDe,
        'segmentos' => $agrupar(fn($l) => $l['seg']),
        'cidades' => $agrupar(fn($l) => $l['cidade'] !== '' ? pca_norm($l['cidade']) : ''),
        'estados' => $agrupar(fn($l) => pca_uf($l['endereco'], $l['cidade'])),
        'combos' => $agrupar(fn($l) => $l['seg'] !== '' && $l['cidade'] !== '' ? $l['seg'] . '|' . pca_norm($l['cidade']) : ''),
    ];
}

// Ranking guardado por 1 hora (o piloto consulta a cada envio)
function pca_ranking_cache() {
    $c = json_decode((string)get_config('prosp_cacada_rank', ''), true);
    if (is_array($c) && ($c['em'] ?? 0) > time() - 3600) return $c['rk'];
    $rk = pca_ranking();
    set_config('prosp_cacada_rank', json_encode(['em' => time(), 'rk' => $rk], JSON_UNESCAPED_UNICODE));
    return $rk;
}

// Taxa de resposta esperada para segmento + cidade: a da combinação quando há amostra; senão segmento × cidade
function pca_estimar($rk, $seg, $cidadeNorm) {
    $g = $rk['global'];
    $cb = $rk['combos'][$seg . '|' . $cidadeNorm] ?? null;
    if ($cb && $cb['n'] >= PCA_SUAVE) return ['taxa' => $cb['taxa'], 'n' => $cb['n']];
    $s = $rk['segmentos'][$seg]['taxa'] ?? $g; $c = $rk['cidades'][$cidadeNorm]['taxa'] ?? $g;
    $e = max(0.0, min(1.0, $g * ($s / $g) * ($c / $g)));
    if ($cb) $e = pca_taxa($cb['r'], $cb['n'], $e); // pouca amostra da combinação: puxa para ela aos poucos
    return ['taxa' => $e, 'n' => (int)($cb['n'] ?? 0)];
}

// Plano de buscas do dia: [[seg_slug, seg_nome, area, taxa, n, motivo], ...]
function pca_planejar($rk, $buscas) {
    global $pdo;
    $segs = $pdo->query("SELECT slug, nome FROM segmentos WHERE ativo IS NOT FALSE ORDER BY nome")->fetchAll();
    if (!$segs) return ['ok' => false, 'erro' => 'Nenhum segmento ativo para caçar.'];
    // cidades conhecidas: onde já houve leads e as áreas das caçadas dos últimos 180 dias
    $areas = [];
    foreach ($pdo->query("SELECT TRIM(cidade) c, MAX(endereco) e, COUNT(*) n FROM prospects WHERE COALESCE(TRIM(cidade),'') <> '' GROUP BY 1 ORDER BY 3 DESC LIMIT 80")->fetchAll() as $x) {
        $uf = pca_uf($x['e'], $x['c']); $k = pca_norm($x['c']);
        $areas[$k] ??= $x['c'] . ($uf && !preg_match('/-\s*[A-Z]{2}\s*$/u', $x['c']) ? ' - ' . $uf : '');
    }
    foreach ($pdo->query("SELECT areas FROM prospect_cacadas WHERE criado_em > NOW() - INTERVAL '180 days' ORDER BY id DESC LIMIT 60")->fetchAll(PDO::FETCH_COLUMN) as $j)
        foreach ((array)json_decode((string)$j, true) as $a) { $a = trim((string)$a); if ($a !== '') $areas[pca_norm(preg_replace('/^.*,\s*/u', '', $a))] ??= $a; }
    if (!$areas) return ['ok' => false, 'erro' => 'Ainda não sei em que cidades você trabalha. Faça a primeira caçada manual (Prospecção → Caçada) e eu aprendo a partir dela.'];
    // buscas recentes não se repetem
    $recentes = [];
    $st = $pdo->query("SELECT t.segmento_slug, t.area FROM prospect_tarefas t JOIN prospect_cacadas c ON c.id = t.cacada_id WHERE c.criado_em > NOW() - INTERVAL '" . PCA_SEM_REPETIR . " days'");
    foreach ($st->fetchAll() as $t) $recentes[$t['segmento_slug'] . '|' . pca_norm(preg_replace('/^.*,\s*/u', '', (string)$t['area']))] = 1;
    $cand = [];
    foreach ($areas as $k => $area) foreach ($segs as $s) {
        if (isset($recentes[$s['slug'] . '|' . $k])) continue;
        $e = pca_estimar($rk, $s['slug'], $k);
        $cand[] = ['seg' => $s['slug'], 'nome' => $s['nome'], 'area' => $area, 'cidade' => $k, 'taxa' => $e['taxa'], 'n' => $e['n']];
    }
    if (!$cand) return ['ok' => false, 'erro' => 'Todas as combinações de segmento e cidade foram buscadas nos últimos ' . PCA_SEM_REPETIR . ' dias.'];
    $usados = [];
    $usar = function ($lista, $qtd, $motivo, &$plano, &$cidades) use (&$usados) {
        foreach ($lista as $c) {
            if (count($plano) >= $qtd) break;
            $k = $c['seg'] . '|' . $c['cidade'];
            if (isset($usados[$k]) || (!isset($cidades[$c['cidade']]) && count($cidades) >= PCA_MAX_AREAS)) continue;
            $usados[$k] = 1; $cidades[$c['cidade']] = 1; $plano[] = $c + ['motivo' => $motivo];
        }
    };
    $plano = []; $cidades = [];
    $exploraN = $rk['enviados'] < 30 ? $buscas : (int)round($buscas * PCA_EXPLORAR); // sem histórico: tudo é exploração
    usort($cand, fn($a, $b) => $b['taxa'] <=> $a['taxa']);
    $testadas = array_values(array_filter($cand, fn($c) => $c['n'] > 0 || isset($rk['segmentos'][$c['seg']]) || isset($rk['cidades'][$c['cidade']])));
    $usar($testadas, $buscas - $exploraN, 'responde mais', $plano, $cidades);
    $resto = $cand;
    usort($resto, fn($a, $b) => $a['n'] <=> $b['n'] ?: $b['taxa'] <=> $a['taxa']); // menos testado primeiro
    $usar($resto, $buscas, 'explorando', $plano, $cidades);
    return ['ok' => true, 'plano' => $plano];
}

// Cria a caçada do plano (mesmo formato das caçadas manuais; o cron processa as buscas)
function pca_criar($plano, $fonte = 'auto') {
    global $pdo;
    $f = prosp_fonte_efetiva($fonte);
    $caixas = []; $faltou = [];
    foreach (array_unique(array_column($plano, 'area')) as $a) { $c = prosp_geocodificar($a); if ($c) $caixas[$a] = $c; else $faltou[] = $a; }
    $plano = array_values(array_filter($plano, fn($p) => isset($caixas[$p['area']])));
    if (!$plano) return ['ok' => false, 'erro' => 'Não encontrei no mapa as cidades do plano: ' . implode(', ', $faltou)];
    $pdo->beginTransaction();
    $segs = []; foreach ($plano as $p) $segs[$p['seg']] = ['slug' => $p['seg'], 'nome' => $p['nome']];
    $st = $pdo->prepare("INSERT INTO prospect_cacadas (nome, segmentos, areas, densidade, fonte, total) VALUES (?,?,?,1,?,?) RETURNING id");
    $st->execute(['🧠 Caçada automática ' . date('d/m'), json_encode(array_values($segs), JSON_UNESCAPED_UNICODE), json_encode(array_keys($caixas), JSON_UNESCAPED_UNICODE), $f, count($plano)]);
    $id = (int)$st->fetchColumn();
    $ins = $pdo->prepare("INSERT INTO prospect_tarefas (cacada_id, segmento_slug, termo, area, caixa) VALUES (?,?,?,?,?)");
    foreach ($plano as $p) $ins->execute([$id, $p['seg'], mb_substr($p['nome'], 0, 120), mb_substr($p['area'], 0, 150), json_encode($caixas[$p['area']])]);
    $pdo->commit();
    return ['ok' => true, 'id' => $id, 'total' => count($plano), 'faltou' => $faltou];
}

// Texto curto do ranking (para o Cérebro guardar e para o aviso no WhatsApp)
function pca_resumo_texto($rk) {
    $nomes = [];
    try { global $pdo; foreach ($pdo->query("SELECT slug, nome FROM segmentos")->fetchAll() as $s) $nomes[$s['slug']] = $s['nome']; } catch (PDOException $e) {}
    $top = function ($lista, $rot) use ($nomes) {
        $o = [];
        foreach (array_slice(array_filter($lista, fn($x) => $x['n'] >= 10), 0, 3, true) as $k => $x) $o[] = ($nomes[$k] ?? mb_convert_case($k, MB_CASE_TITLE)) . ' ' . round($x['r'] / max(1, $x['n']) * 100) . '% (' . $x['r'] . ' de ' . $x['n'] . ')';
        return $o ? $rot . ': ' . implode(', ', $o) : '';
    };
    $p = array_filter([$top($rk['segmentos'], 'Segmentos'), $top($rk['cidades'], 'Cidades'), $top($rk['estados'], 'Estados')]);
    return $p ? 'Quem mais responde (' . $rk['dias'] . ' dias, ' . $rk['enviados'] . ' contatados): ' . implode('. ', $p) . '.' : '';
}

// O que fazer às 5h (o cron chama a cada volta; roda uma vez por dia)
function pca_rotina($forcar = false) {
    $c = pca_cfg();
    if (!$forcar && (!$c['ligado'] || (int)date('G') < $c['hora'] || get_config('prosp_cacada_auto_dia', '') === date('Y-m-d'))) return ['cacada_auto' => 'nada a fazer'];
    set_config('prosp_cacada_auto_dia', date('Y-m-d')); // marca antes: duas voltas do cron não criam duas caçadas
    $rk = pca_ranking(); set_config('prosp_cacada_rank', json_encode(['em' => time(), 'rk' => $rk], JSON_UNESCAPED_UNICODE));
    $pl = pca_planejar($rk, $c['buscas']);
    $res = $pl['ok'] ? pca_criar($pl['plano']) : $pl;
    $quentes = $pl['ok'] ? count(array_filter($pl['plano'], fn($p) => $p['motivo'] === 'responde mais')) : 0;
    $resumo = ['quando' => time(), 'ok' => $res['ok'], 'erro' => $res['erro'] ?? '', 'cacada_id' => $res['id'] ?? null, 'buscas' => $res['total'] ?? 0,
        'quentes' => $quentes, 'explorando' => ($res['total'] ?? 0) - $quentes, 'enviados_base' => $rk['enviados'],
        'plano' => $pl['ok'] ? array_map(fn($p) => ['seg' => $p['nome'], 'area' => $p['area'], 'taxa' => round($p['taxa'] * 100, 1), 'motivo' => $p['motivo']], array_slice($pl['plano'], 0, 40)) : []];
    set_config('prosp_cacada_auto_ultima', json_encode($resumo, JSON_UNESCAPED_UNICODE));
    // o Cérebro guarda o que aprendeu (memória versionada; a mesma chave é atualizada a cada dia)
    $txt = pca_resumo_texto($rk);
    if ($txt !== '') {
        try { require_once __DIR__ . '/cerebro_nucleo.php'; cerebro_conhecimento_salvar($txt, ['chave' => 'prospeccao_quem_responde', 'categoria' => 'comercial', 'tipo' => 'conclusao',
            'confianca' => min(90, 30 + (int)floor($rk['enviados'] / 10)), 'fonte' => 'prospects.respondeu_em por segmento, cidade e UF (' . $rk['dias'] . ' dias)']); } catch (Throwable $e) { error_log('GDS caçada automática (memória): ' . $e->getMessage()); }
    }
    // liga o piloto no perfil do Cérebro (pausa por freio continua pausa: o dono decide religar)
    $piloto = '';
    if ($res['ok'] && $c['ligado']) {
        if (get_config('prosp_auto', '0') !== '1' || get_config('prosp_auto_perfil', '') !== 'cerebro') { set_config('prosp_auto', '1'); set_config('prosp_auto_perfil', 'cerebro'); }
        if (!(int)get_config('prosp_auto_inicio', '0')) set_config('prosp_auto_inicio', (string)time());
        $pausa = get_config('prosp_auto_pausa', '');
        $piloto = $pausa !== '' ? ' O piloto está PAUSADO pelo freio (' . $pausa . '): confira e religue em Prospecção.' : ' Piloto ligado: até ' . (function_exists('prosp_piloto_limite_hoje') ? prosp_piloto_limite_hoje() : 30) . ' mensagens hoje, das ' . (function_exists('prosp_janela_global') ? prosp_janela_global()[0] : 8) . 'h às ' . (function_exists('prosp_janela_global') ? prosp_janela_global()[1] : 20) . 'h.';
    }
    if (function_exists('prosp_alertar')) prosp_alertar($res['ok']
        ? "🧠 Caçada automática criada: {$res['total']} buscas ($quentes no que mais responde, " . ($res['total'] - $quentes) . " explorando)." . $piloto . ($txt ? "\n$txt" : '')
        : '🧠 Caçada automática não rodou hoje: ' . $res['erro']);
    return ['cacada_auto' => $res['ok'] ? $res['total'] . ' buscas criadas' : 'erro: ' . $res['erro']];
}

// Intervalo até a próxima mensagem no perfil "Cérebro": divide o tempo que falta até o fim da janela comercial (20h) pelo que falta da
// meta, encurta com o número saudável, alonga com sinal de risco. Sempre aleatório e entre 1 e 15 minutos.
function pca_intervalo($limite, $enviadasHoje, $saudeNivel, $agora = null) {
    $agora = $agora ?: time();
    $fimH = function_exists('prosp_janela_global') ? prosp_janela_global()[1] : 20;
    $fim = strtotime(date('Y-m-d', $agora) . sprintf(' %02d:00:00', $fimH));
    $falta = max(1, $limite - $enviadasHoje - 1);
    $base = max(60, ($fim - $agora)) / $falta;
    $base *= ['bom' => 0.9, 'pouco' => 1.0, 'atencao' => 1.6, 'ruim' => 2.5][$saudeNivel] ?? 1.0;
    $seg = (int)round($base * (random_int(65, 135) / 100));
    return max(60, min(900, $seg));
}

// Ordem dos leads novos no perfil "Cérebro": primeiro quem está nas combinações que mais respondem
function pca_ordenar_leads(array $leads) {
    if (count($leads) < 2) return $leads;
    $rk = pca_ranking_cache();
    foreach ($leads as &$l) $l['_pca'] = pca_estimar($rk, (string)$l['segmento_slug'], pca_norm((string)$l['cidade']))['taxa'];
    unset($l);
    usort($leads, fn($a, $b) => $b['_pca'] <=> $a['_pca'] ?: (int)$b['pontuacao'] <=> (int)$a['pontuacao']);
    return $leads;
}
