<?php
// ============================================================
// JARVIS — ROTEIROS (etapa 3, migração 52).
// Pacote completo por formato (Reels/TikTok, Carrossel, Stories, YouTube longo): 3 ganchos, cenas com tempo
// (fala, texto na tela, o que mostrar), legenda, hashtags, capa, áudio sugerido e chamada.
// Todo roteiro é pensado para VIRALIZAR com o público geral que curte tecnologia (não é resumo de notícia).
// SEM IA PRIMEIRO: estrutura viral (gancho → promessa → demonstração → virada → comentário/compartilhamento).
// Com IA (se permitida e dentro do limite do dia): mesmo formato, escrito pela IA com o estilo do dono.
// Aprovado → entra PRONTO no plano de marketing (status 'pronto': o Marketing não gasta IA de novo).
// ============================================================
require_once __DIR__ . '/jarvis.php';
require_once __DIR__ . '/jarvis_radar.php';   // jarvis_nichos() e jr_nicho_de()

const JARVIS_FORMATOS = ['reels' => 'Reels / TikTok', 'carrossel' => 'Carrossel', 'stories' => 'Stories', 'youtube' => 'YouTube longo'];
const JARVIS_DURACOES = ['15-30' => '15 a 30 s', '30-60' => '30 a 60 s', '60-90' => '60 a 90 s'];

// Público dos roteiros: gente comum que usa celular e redes (vídeo viral é para o público geral, não para especialista).
// O antigo padrão ("donos de pequenos negócios") e respostas vagas como "viral" caem no público geral.
const JR_PUBLICO_GERAL = 'quem usa celular e redes sociais todo dia (público geral, não especialista)';
function jr_publico() {
    $p = trim((string)(jarvis_perfil()['publico'] ?? ''));
    return (mb_strlen($p) < 12 || jarvis_normalizar($p) === 'donos de pequenos negocios') ? JR_PUBLICO_GERAL : $p;
}
function jr_palavra() { return mb_strtoupper(trim((string)get_config('mkt_palavra', '')) ?: 'QUERO'); }
function jr_marca() { return trim((string)get_config('mkt_marca', '')) ?: 'GDS Sites'; }

// Hashtags simples a partir do tema + nicho (sem IA)
function jr_hashtags($tema, $nicho) {
    $base = ['tecnologia', 'curiosidades', 'dicas', 'viral'];
    $extra = ['Celular e apps' => ['dicasdecelular', 'truquesdecelular'], 'IA que impressiona' => ['inteligenciaartificial', 'ia'],
        'Golpes e segurança' => ['golpe', 'seguranca'], 'Redes e trends' => ['trend', 'tiktokbrasil'], 'Gadgets e curiosidades' => ['gadgets', 'achadinhos'],
        'Dinheiro na internet' => ['rendaextra', 'empreendedorismo'], 'IA e tecnologia' => ['inteligenciaartificial', 'tecnologia']][$nicho] ?? [];
    $doTema = array_slice(array_filter(explode(' ', jr_termo_simples($tema)), fn($w) => mb_strlen($w) >= 5), 0, 2);
    return array_values(array_unique(array_map(fn($h) => '#' . $h, array_merge($doTema, $extra, $base))));
}
function jr_termo_simples($t) { return trim(preg_replace('/[^a-z0-9 ]+/', ' ', jarvis_normalizar($t))); }

// ---------- modelos sem IA ----------
// Estrutura de vídeo viral: gancho nos 2 primeiros segundos (sem "oi, gente") → promessa que segura até o fim →
// demonstração na tela → virada/surpresa → fechamento que pede comentário e compartilhamento.
function jarvis_roteiro_modelo($tema, $formato, $duracao = '30-60', $nicho = '') {
    $tema = mb_substr(trim(strip_tags($tema)), 0, 160);
    $t = mb_strimwidth($tema, 0, 70, '…');
    $pal = jr_palavra();
    $ganchos = [
        "Para tudo: $t.",
        "Quase ninguém sabe disso: $t.",
        "Eu testei e não esperava esse resultado: $t.",
    ];
    $cta = "Manda esse vídeo para quem precisa ver e comenta $pal que eu te mando o passo a passo.";
    $pacote = ['tema' => $tema, 'formato' => $formato, 'duracao' => $duracao, 'nicho' => $nicho, 'ganchos' => $ganchos, 'cta' => $cta,
        'legenda' => "$t\n\nSalva para não esquecer e manda para quem precisa ver isso.\n\n👉 $cta",
        'hashtags' => jr_hashtags($tema, $nicho),
        'capa' => ['titulo' => mb_strimwidth($tema, 0, 48, '…'), 'subtitulo' => 'Você precisa ver isso'],
        'audio' => 'Áudio em alta no Instagram/TikTok (seta ↗ = em alta), batida rápida e baixa por trás da fala.',
        'observacao' => 'Roteiro por modelo (sem IA): troque os [colchetes] pelo que você vai mostrar. Regra do viral: resultado na tela no 1º segundo, sem apresentação, uma ideia só.'];
    if ($formato === 'reels') {
        $cenas = [
            ['tempo' => '0-2s', 'fala' => $ganchos[0], 'texto_tela' => mb_strimwidth($tema, 0, 40, '…'), 'visual' => 'Já começa no meio da ação: o resultado/a tela do celular na mão, sem "oi, gente"'],
            ['tempo' => '2-6s', 'fala' => 'Fica até o final, porque o último é o que mais surpreende.', 'texto_tela' => 'Espera o final', 'visual' => 'Corte rápido, zoom no rosto'],
            ['tempo' => '6-25s', 'fala' => 'Olha só: [mostre o passo 1], [o passo 2] e [o passo 3].', 'texto_tela' => 'Passo a passo', 'visual' => 'Gravação da tela do celular, zoom no botão certo, um corte por passo'],
            ['tempo' => '25-35s', 'fala' => '[A virada: o resultado, o perigo ou o detalhe que ninguém espera]', 'texto_tela' => 'Agora o melhor', 'visual' => 'Antes e depois lado a lado ou sua reação'],
            ['tempo' => '35-45s', 'fala' => $cta, 'texto_tela' => "Comenta $pal", 'visual' => 'Você apontando para os comentários'],
        ];
        if ($duracao === '15-30') { $cenas = [$cenas[0], ['tempo' => '2-15s', 'fala' => 'Olha: [mostre o resultado e o passo principal].', 'texto_tela' => 'Faz assim', 'visual' => 'Gravação da tela, cortes rápidos'], ['tempo' => '15-22s', 'fala' => $cta, 'texto_tela' => "Comenta $pal", 'visual' => 'Você apontando']]; }
        if ($duracao === '60-90') { array_splice($cenas, 4, 0, [['tempo' => '35-60s', 'fala' => '[O erro que quase todo mundo comete e como evitar]', 'texto_tela' => 'O erro de todo mundo', 'visual' => 'Mostre o erro na tela e depois o jeito certo']]); $cenas[5]['tempo'] = '60-70s'; }
        $pacote['cenas'] = $cenas;
    } elseif ($formato === 'carrossel') {
        $pacote['slides'] = [$ganchos[1], 'O que quase ninguém percebe: [o detalhe]', '[Passo 1, com print]', '[Passo 2, com print]',
            'O erro que todo mundo comete: [qual]', '[O resultado: antes e depois]', 'Salva e manda para alguém que precisa ver. ' . $cta];
    } elseif ($formato === 'stories') {
        $pacote['stories'] = [
            ['texto' => "Você sabia disso? $t", 'adesivo' => 'enquete', 'opcoes' => ['Sabia', 'Não fazia ideia']],
            ['texto' => '[Mostre na tela, em 1 passo]', 'adesivo' => 'nenhum'],
            ['texto' => 'Já aconteceu com você?', 'adesivo' => 'quiz', 'opcoes' => ['Já', 'Ainda não', 'Quase']],
            ['texto' => 'Me manda sua dúvida', 'adesivo' => 'pergunta'],
            ['texto' => "Responde $pal que eu te mando o passo a passo", 'adesivo' => 'nenhum'],
        ];
    } else { // youtube longo
        $pacote['capitulos'] = [
            ['tempo' => '0:00', 'titulo' => 'O resultado primeiro', 'roteiro' => $ganchos[2] . ' [Mostre o resultado final logo de cara e prometa explicar como.]'],
            ['tempo' => '0:40', 'titulo' => 'Por que isso importa para você', 'roteiro' => "$t. [Em linguagem do dia a dia, sem termo técnico.]"],
            ['tempo' => '2:30', 'titulo' => 'Teste na prática', 'roteiro' => '[Faça o teste na frente da câmera, mostrando a tela.]'],
            ['tempo' => '6:00', 'titulo' => 'O que ninguém esperava', 'roteiro' => '[A surpresa ou o detalhe escondido.]'],
            ['tempo' => '8:30', 'titulo' => 'Erros comuns', 'roteiro' => '[O que evitar.]'],
            ['tempo' => '10:30', 'titulo' => 'Fechamento', 'roteiro' => $cta . ' E se inscreva para o próximo teste.'],
        ];
        $pacote['capa']['subtitulo'] = 'Testei na prática';
    }
    return $pacote;
}

// ---------- com IA (mesmo formato) ----------
function jarvis_roteiro_ia($tema, $formato, $duracao, $nicho = '', $base = null) {
    if (!jarvis_ia_disponivel()) return null;
    $p = jarvis_perfil();
    $mem = array_map(fn($x) => '- ' . $x['texto'], jarvis_memorias(15));
    $forma = ['reels' => "REELS/TIKTOK vertical de $duracao segundos: \"cenas\" com tempo, fala, texto_tela e visual (o que mostrar).",
        'carrossel' => 'CARROSSEL de 7 slides em "slides" (cada um uma ideia curta; o último é a chamada).',
        'stories' => 'SEQUÊNCIA DE 5 STORIES em "stories" ({"texto","adesivo":"enquete|pergunta|quiz|nenhum","opcoes":[]}).',
        'youtube' => 'VÍDEO DE YOUTUBE de 8 a 12 minutos em "capitulos" ({"tempo","titulo","roteiro"}).'][$formato];
    $prompt = "Você é roteirista de vídeos VIRAIS de tecnologia para o Instagram/TikTok/YouTube de \"" . jr_marca() . "\". "
        . "Público: " . jr_publico() . ". O objetivo é viralizar (alcance, compartilhamento, comentário), não informar como jornal.\n"
        . "Regras do viral:\n"
        . "- Gancho nos 2 primeiros segundos com curiosidade, medo, surpresa ou utilidade imediata; nada de \"oi, gente\" ou apresentação.\n"
        . "- Linguagem de conversa, sem termo técnico; uma ideia só; frases curtas.\n"
        . "- Mostre em vez de explicar: tela do celular, teste na prática, antes e depois, reação.\n"
        . "- Prenda até o fim (\"o último é o melhor\") e termine pedindo comentário e compartilhamento (\"manda para quem precisa ver\").\n"
        . "- Se o tema for bastidor (empresa lançou modelo, investimento, mercado), transforme no efeito que a pessoa comum sente ou num teste prático; se não houver efeito real, diga isso na fala.\n"
        . "- Português do Brasil. Não invente números, recursos ou fatos que não estão no tema; o que precisar ser conferido fica entre [colchetes].\n"
        . "Tema: $tema\nFormato: $forma\n"
        . ($mem ? "Estilo e preferências do dono:\n" . implode("\n", $mem) . "\n" : '')
        . ($base ? "Melhore este roteiro (mantenha a estrutura, troque os [colchetes] por conteúdo real e concreto, deixe o gancho mais forte):\n" . json_encode($base, JSON_UNESCAPED_UNICODE) . "\n" : '')
        . "Chamada final: \"Comenta " . jr_palavra() . " …\" + pedido de compartilhamento.\n"
        . 'Responda só JSON: {"ganchos":["3 opções"],"cenas":[],"slides":[],"stories":[],"capitulos":[],"legenda":"","hashtags":["#…"],"capa":{"titulo":"","subtitulo":""},"audio":"tipo de áudio/música que combina","cta":""}';
    jarvis_contar_ia();
    $r = chamar_ia_json($prompt, 2200, 70, 0.8, ['esforco' => 'low']);
    if (!$r['ok']) return null;
    $d = (array)$r['dados'];
    $limpa = fn($v, $n = 400) => mb_substr(trim(strip_tags((string)$v)), 0, $n);
    $out = jarvis_roteiro_modelo($tema, $formato, $duracao, $nicho);   // estrutura garantida; a IA preenche
    $out['observacao'] = 'Escrito com IA. Confira os fatos antes de postar.';
    foreach (['legenda' => 2200, 'audio' => 300, 'cta' => 200] as $k => $n) if (!empty($d[$k])) $out[$k] = $limpa($d[$k], $n);
    $g = array_values(array_filter(array_map(fn($x) => $limpa($x, 200), (array)($d['ganchos'] ?? []))));
    if ($g) $out['ganchos'] = array_slice($g, 0, 3);
    $h = array_values(array_filter(array_map(fn($x) => '#' . preg_replace('/[^\p{L}\p{N}_]/u', '', ltrim((string)$x, '#')), (array)($d['hashtags'] ?? [])), fn($x) => mb_strlen($x) > 2));
    if ($h) $out['hashtags'] = array_slice($h, 0, 15);
    if (!empty($d['capa']['titulo'])) $out['capa'] = ['titulo' => $limpa($d['capa']['titulo'], 80), 'subtitulo' => $limpa($d['capa']['subtitulo'] ?? '', 80)];
    if ($formato === 'reels' && !empty($d['cenas'])) $out['cenas'] = array_slice(array_map(fn($c) => ['tempo' => $limpa($c['tempo'] ?? '', 12), 'fala' => $limpa($c['fala'] ?? '', 500), 'texto_tela' => $limpa($c['texto_tela'] ?? '', 80), 'visual' => $limpa($c['visual'] ?? '', 160)], (array)$d['cenas']), 0, 8);
    if ($formato === 'carrossel' && !empty($d['slides'])) $out['slides'] = array_slice(array_map(fn($x) => $limpa(is_array($x) ? implode(' ', $x) : $x, 200), (array)$d['slides']), 0, 10);
    if ($formato === 'stories' && !empty($d['stories'])) $out['stories'] = array_slice(array_map(fn($s) => ['texto' => $limpa($s['texto'] ?? '', 140), 'adesivo' => in_array($s['adesivo'] ?? '', ['enquete', 'pergunta', 'quiz', 'nenhum'], true) ? $s['adesivo'] : 'nenhum', 'opcoes' => array_slice(array_map(fn($o) => $limpa($o, 30), (array)($s['opcoes'] ?? [])), 0, 4)], (array)$d['stories']), 0, 8);
    if ($formato === 'youtube' && !empty($d['capitulos'])) $out['capitulos'] = array_slice(array_map(fn($c) => ['tempo' => $limpa($c['tempo'] ?? '', 8), 'titulo' => $limpa($c['titulo'] ?? '', 80), 'roteiro' => $limpa($c['roteiro'] ?? '', 1200)], (array)$d['capitulos']), 0, 12);
    return $out;
}

// ---------- criar, listar, mudar status ----------
function jarvis_roteiro_criar($tema, $formato = 'reels', $duracao = '30-60', $usarIa = true, $trendId = null) {
    global $pdo;
    $tema = mb_substr(trim(strip_tags((string)$tema)), 0, 160);
    if (mb_strlen($tema) < 3) return ['ok' => false, 'erro' => 'Diga o tema do roteiro.'];
    $formato = isset(JARVIS_FORMATOS[$formato]) ? $formato : 'reels';
    $duracao = isset(JARVIS_DURACOES[$duracao]) ? $duracao : '30-60';
    $nicho = '';
    if ($trendId) { try { $st = $pdo->prepare("SELECT nicho FROM jarvis_trends WHERE id=?"); $st->execute([(int)$trendId]); $nicho = (string)$st->fetchColumn(); } catch (PDOException $e) {} }
    if ($nicho === '') $nicho = (string)(jr_nicho_de($tema, jarvis_nichos())[0] ?? '');
    $pacote = $usarIa ? jarvis_roteiro_ia($tema, $formato, $duracao, $nicho) : null;
    $fonte = $pacote ? 'ia' : 'regra';
    $pacote = $pacote ?: jarvis_roteiro_modelo($tema, $formato, $duracao, $nicho);
    $st = $pdo->prepare("INSERT INTO jarvis_roteiros (tema, formato, duracao, trend_id, conteudo, fonte) VALUES (?,?,?,?,?,?) RETURNING id");
    $st->execute([$tema, $formato, $formato === 'reels' ? $duracao : null, $trendId ? (int)$trendId : null, json_encode($pacote, JSON_UNESCAPED_UNICODE), $fonte]);
    $id = (int)$st->fetchColumn();
    jarvis_registrar('roteiro', 'Criou roteiro #' . $id . ' (' . JARVIS_FORMATOS[$formato] . ', ' . ($fonte === 'ia' ? 'com IA' : 'por modelo') . '): ' . $tema, 'aguardando');
    return ['ok' => true, 'id' => $id, 'fonte' => $fonte, 'pacote' => $pacote];
}

function jarvis_roteiros($limite = 30) {
    global $pdo;
    try { return $pdo->query("SELECT * FROM jarvis_roteiros ORDER BY id DESC LIMIT " . (int)$limite)->fetchAll(); } catch (PDOException $e) { return []; }
}
function jarvis_roteiro($id) {
    global $pdo;
    $st = $pdo->prepare("SELECT * FROM jarvis_roteiros WHERE id=?"); $st->execute([(int)$id]);
    return $st->fetch() ?: null;
}

function jarvis_roteiro_recusar($id) {
    global $pdo;
    $pdo->prepare("UPDATE jarvis_roteiros SET status='recusado', atualizado_em=NOW() WHERE id=? AND status='rascunho'")->execute([(int)$id]);
    jarvis_registrar('roteiro', 'Recusou o roteiro #' . (int)$id . ' (o Jarvis aprende com isso).', 'recusado');
}

function jarvis_roteiro_melhorar($id) {
    global $pdo;
    $r = jarvis_roteiro($id);
    if (!$r || $r['status'] !== 'rascunho') return ['ok' => false, 'erro' => 'Roteiro não encontrado ou já decidido.'];
    if (!jarvis_ia_disponivel()) return ['ok' => false, 'erro' => 'A IA está desligada ou o limite de hoje acabou.'];
    $novo = jarvis_roteiro_ia($r['tema'], $r['formato'], $r['duracao'] ?: '30-60', json_decode($r['conteudo'], true)['nicho'] ?? '', json_decode($r['conteudo'], true));
    if (!$novo) return ['ok' => false, 'erro' => 'A IA não respondeu agora. Tente de novo.'];
    $pdo->prepare("UPDATE jarvis_roteiros SET conteudo=?, fonte='ia', atualizado_em=NOW() WHERE id=?")->execute([json_encode($novo, JSON_UNESCAPED_UNICODE), (int)$id]);
    jarvis_registrar('roteiro', 'Melhorou com IA o roteiro #' . (int)$id . '.');
    return ['ok' => true];
}

// Aprovar = entra PRONTO no plano de marketing (plano "Roteiros do Jarvis"), no próximo dia livre às 19h.
function jarvis_roteiro_aprovar($id) {
    global $pdo;
    $r = jarvis_roteiro($id);
    if (!$r || $r['status'] !== 'rascunho') return ['ok' => false, 'erro' => 'Roteiro não encontrado ou já decidido.'];
    $c = json_decode($r['conteudo'], true) ?: [];
    $tipo = ['reels' => 'reels', 'carrossel' => 'carrossel', 'stories' => 'story', 'youtube' => 'reels'][$r['formato']] ?? 'reels';
    $post = ['modelo' => 'impacto', 'estilo' => 'bold', 'cena_foto' => '', 'prompt_video' => '',
        'conteudo' => ['selo' => '', 'titulo' => $c['capa']['titulo'] ?? $r['tema'], 'subtitulo' => $c['capa']['subtitulo'] ?? '', 'itens' => $c['slides'] ?? [], 'antes' => [], 'depois' => [], 'preco' => '', 'cta' => mb_strimwidth($c['cta'] ?? '', 0, 40, '…')],
        'legenda' => $c['legenda'] ?? '', 'legenda_tiktok' => mb_strimwidth($c['legenda'] ?? '', 0, 150, '…'), 'hashtags' => $c['hashtags'] ?? [], 'busca' => [], 'palavra_chave' => jr_palavra(), 'dm_texto' => '',
        'roteiro' => array_map(fn($x) => ['tempo' => $x['tempo'] ?? '', 'texto_tela' => $x['texto_tela'] ?? '', 'fala' => $x['fala'] ?? ''], $c['cenas'] ?? []),
        'narracao' => implode(' ', array_map(fn($x) => $x['fala'] ?? '', $c['cenas'] ?? [])), 'stories' => $c['stories'] ?? [], 'origem' => 'jarvis', 'jarvis_roteiro_id' => (int)$id];
    $pdo->beginTransaction();
    try {
        $plano = $pdo->query("SELECT id FROM marketing_planos WHERE nome = 'Roteiros do Jarvis' ORDER BY id LIMIT 1")->fetchColumn();
        if (!$plano) {
            $st = $pdo->prepare("INSERT INTO marketing_planos (nome, publico, periodo, inicio, por_semana, stories_dia, redes, status) VALUES ('Roteiros do Jarvis', ?, 'semana', CURRENT_DATE, 0, 0, 'instagram', 'pronto') RETURNING id");
            $st->execute([mb_substr(jr_publico(), 0, 120)]); $plano = $st->fetchColumn();
        }
        $dia = $pdo->prepare("SELECT d::date FROM generate_series(CURRENT_DATE + 1, CURRENT_DATE + 60, INTERVAL '1 day') d
            WHERE NOT EXISTS (SELECT 1 FROM marketing_itens i WHERE i.plano_id = ? AND i.data = d::date) ORDER BY d LIMIT 1");
        $dia->execute([(int)$plano]); $data = $dia->fetchColumn() ?: date('Y-m-d', strtotime('+1 day'));
        $ins = $pdo->prepare("INSERT INTO marketing_itens (plano_id, data, hora, tipo, objetivo, framework, tema, gancho, status, post, meta, publicar) VALUES (?,?,?,?,?,?,?,?, 'pronto', ?, 'lead', false) RETURNING id");
        $ins->execute([(int)$plano, $data, '19:00', $tipo, 'engajar', 'jarvis', mb_substr($r['tema'], 0, 500), mb_substr($c['ganchos'][0] ?? '', 0, 500), json_encode($post, JSON_UNESCAPED_UNICODE)]);
        $item = (int)$ins->fetchColumn();
        $pdo->prepare("UPDATE jarvis_roteiros SET status='aprovado', marketing_item_id=?, atualizado_em=NOW() WHERE id=?")->execute([$item, (int)$id]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        error_log('GDS jarvis aprovar: ' . $e->getMessage());
        return ['ok' => false, 'erro' => 'Não consegui colocar no plano de marketing.'];
    }
    jarvis_registrar('roteiro', 'Aprovou o roteiro #' . (int)$id . ': entrou pronto no plano "Roteiros do Jarvis" para ' . date('d/m', strtotime($data)) . ' às 19h.');
    return ['ok' => true, 'data' => $data, 'item' => $item];
}

// Texto corrido do pacote (para copiar, mandar no WhatsApp ou mostrar na conversa)
function jarvis_roteiro_texto($r) {
    $c = is_array($r['conteudo'] ?? null) ? $r['conteudo'] : (json_decode((string)($r['conteudo'] ?? ''), true) ?: []);
    $l = ['🎬 ' . (JARVIS_FORMATOS[$r['formato']] ?? '') . (!empty($r['duracao']) ? ' · ' . (JARVIS_DURACOES[$r['duracao']] ?? '') : '') . ' — ' . $r['tema'], '', 'GANCHOS:'];
    foreach ((array)($c['ganchos'] ?? []) as $i => $g) $l[] = ($i + 1) . '. ' . $g;
    if (!empty($c['cenas'])) { $l[] = ''; $l[] = 'CENAS:'; foreach ($c['cenas'] as $x) $l[] = '[' . ($x['tempo'] ?? '') . '] ' . ($x['fala'] ?? '') . (!empty($x['texto_tela']) ? " | tela: {$x['texto_tela']}" : '') . (!empty($x['visual']) ? " | mostrar: {$x['visual']}" : ''); }
    if (!empty($c['slides'])) { $l[] = ''; $l[] = 'SLIDES:'; foreach ($c['slides'] as $i => $x) $l[] = ($i + 1) . '. ' . $x; }
    if (!empty($c['stories'])) { $l[] = ''; $l[] = 'STORIES:'; foreach ($c['stories'] as $i => $x) $l[] = ($i + 1) . '. ' . $x['texto'] . ($x['adesivo'] !== 'nenhum' ? ' [' . $x['adesivo'] . (!empty($x['opcoes']) ? ': ' . implode(' / ', $x['opcoes']) : '') . ']' : ''); }
    if (!empty($c['capitulos'])) { $l[] = ''; $l[] = 'CAPÍTULOS:'; foreach ($c['capitulos'] as $x) $l[] = "{$x['tempo']} {$x['titulo']} — {$x['roteiro']}"; }
    $l[] = ''; $l[] = 'CAPA: ' . ($c['capa']['titulo'] ?? '') . (!empty($c['capa']['subtitulo']) ? ' / ' . $c['capa']['subtitulo'] : '');
    $l[] = 'ÁUDIO: ' . ($c['audio'] ?? '');
    $l[] = ''; $l[] = 'LEGENDA:'; $l[] = $c['legenda'] ?? ''; $l[] = implode(' ', (array)($c['hashtags'] ?? []));
    if (!empty($c['observacao'])) { $l[] = ''; $l[] = 'ℹ️ ' . $c['observacao']; }
    return implode("\n", $l);
}

// ---------- Teleprompter ----------
// Texto de leitura do roteiro: só o que se FALA, na ordem. Linhas que começam com "##" são marcações
// (tempo, o que mostrar) que o teleprompter mostra pequenas e não fazem parte da fala.
// O dono pode ajustar o texto; a versão ajustada fica em conteudo['teleprompter'].
function jarvis_roteiro_teleprompter_padrao($r) {
    $c = is_array($r['conteudo'] ?? null) ? $r['conteudo'] : (json_decode((string)($r['conteudo'] ?? ''), true) ?: []);
    $b = [];
    $limpa = fn($t) => trim(preg_replace('/\s+/u', ' ', (string)$t));
    $marca = function (array $partes) use ($limpa) { $p = array_values(array_filter(array_map($limpa, $partes), 'strlen')); return $p ? '## ' . implode(' · ', $p) : ''; };
    if (!empty($c['cenas'])) foreach ($c['cenas'] as $x) {
        $b[] = $marca([$x['tempo'] ?? '', !empty($x['visual']) ? 'Mostrar: ' . $x['visual'] : '', !empty($x['texto_tela']) ? 'Na tela: ' . $x['texto_tela'] : '']);
        $b[] = $limpa($x['fala'] ?? '');
    }
    elseif (!empty($c['capitulos'])) foreach ($c['capitulos'] as $x) { $b[] = $marca([$x['tempo'] ?? '', $x['titulo'] ?? '']); $b[] = $limpa($x['roteiro'] ?? ''); }
    elseif (!empty($c['stories'])) foreach ($c['stories'] as $i => $x) {
        $ad = ($x['adesivo'] ?? 'nenhum') !== 'nenhum' ? 'Adesivo: ' . $x['adesivo'] . (!empty($x['opcoes']) ? ' (' . implode(' / ', (array)$x['opcoes']) . ')' : '') : '';
        $b[] = $marca(['Story ' . ($i + 1), $ad]); $b[] = $limpa($x['texto'] ?? '');
    }
    elseif (!empty($c['slides'])) foreach ($c['slides'] as $i => $x) { $b[] = $marca(['Slide ' . ($i + 1)]); $b[] = $limpa($x); }
    if (!array_filter($b, fn($x) => $x !== '' && !str_starts_with($x, '##'))) { // sem cenas: lê os ganchos e a chamada final
        $b = [];
        foreach ((array)($c['ganchos'] ?? []) as $i => $g) { $b[] = $marca(['Gancho ' . ($i + 1)]); $b[] = $limpa($g); }
        if (!empty($c['cta'])) { $b[] = $marca(['Chamada final']); $b[] = $limpa($c['cta']); }
    }
    return implode("\n\n", array_values(array_filter($b, 'strlen')));
}
function jarvis_roteiro_teleprompter($r) {
    $c = json_decode((string)($r['conteudo'] ?? ''), true) ?: [];
    $t = trim((string)($c['teleprompter'] ?? ''));
    return ['texto' => $t !== '' ? $t : jarvis_roteiro_teleprompter_padrao($r), 'ajustado' => $t !== ''];
}
// $texto vazio = volta ao texto do roteiro
function jarvis_roteiro_teleprompter_salvar($id, $texto) {
    global $pdo;
    $r = jarvis_roteiro($id);
    if (!$r) return ['ok' => false, 'erro' => 'Roteiro não encontrado.'];
    $texto = mb_substr(str_replace("\r", '', trim(strip_tags((string)$texto))), 0, 20000);
    $c = json_decode((string)$r['conteudo'], true) ?: [];
    if ($texto === '') unset($c['teleprompter']); else $c['teleprompter'] = $texto;
    $pdo->prepare("UPDATE jarvis_roteiros SET conteudo=?, atualizado_em=NOW() WHERE id=?")->execute([json_encode($c, JSON_UNESCAPED_UNICODE), (int)$id]);
    return ['ok' => true, 'texto' => $texto !== '' ? $texto : jarvis_roteiro_teleprompter_padrao($r), 'ajustado' => $texto !== ''];
}
