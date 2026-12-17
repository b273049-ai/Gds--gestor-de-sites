<?php
// Missão Mestra (2026-12-15) — causa-raiz das "77 quedas em 24 h" do conector.
// O padrão abaixo reproduz o que aconteceu em produção: religações automáticas de ~4 s (428 e 500 "Stream Errored
// (ack)" a cada ~50 min), uma rajada de 428 e falhas de comunicação com o site. Só a queda real conta para a rampa.
require_once $RAIZ . '/includes/whatsapp_ponte.php';
require_once $RAIZ . '/includes/prospeccao_piloto.php';

function wa_teste_eventos($agora) {
    $ev = [];
    // 10 quedas 500 a cada 50 min, todas voltando em 4 s (padrão periódico)
    for ($i = 0; $i < 10; $i++) {
        $t = $agora - 80000 + $i * 3004;
        $ev[] = ['em' => $t, 'tipo' => 'caiu', 'inst' => 'gds', 'codigo' => 500, 'det' => 'Stream Errored (ack)'];
        $ev[] = ['em' => $t + 4, 'tipo' => 'conectou', 'inst' => 'gds', 'codigo' => 500, 'seg' => 4];
    }
    // rajada: 10 quedas 428 em 12 min, voltando em 4 s
    for ($i = 0; $i < 10; $i++) {
        $t = $agora - 40000 + $i * 72;
        $ev[] = ['em' => $t, 'tipo' => 'caiu', 'inst' => 'gds', 'codigo' => 428, 'det' => 'Connection Terminated'];
        $ev[] = ['em' => $t + 4, 'tipo' => 'conectou', 'inst' => 'gds', 'codigo' => 428, 'seg' => 4];
    }
    // 3 falhas de comunicação com o site
    for ($i = 0; $i < 3; $i++) $ev[] = ['em' => $agora - 30000 + $i * 900, 'tipo' => 'site_falhou', 'seg' => 31, 'det' => 'erro: fetch failed'];
    // 2 quedas reais: o aparelho sumiu 20 min e uma queda que demorou 5 min para voltar
    $ev[] = ['em' => $agora - 20000, 'tipo' => 'sumiu', 'seg' => 1200];
    $ev[] = ['em' => $agora - 10000, 'tipo' => 'caiu', 'inst' => 'gds', 'codigo' => 408, 'det' => 'Connection was lost'];
    $ev[] = ['em' => $agora - 9700, 'tipo' => 'conectou', 'inst' => 'gds', 'codigo' => 408, 'seg' => 300];
    // reinício normal (não conta) e evento velho (fora das 24 h)
    $ev[] = ['em' => $agora - 5000, 'tipo' => 'reiniciou', 'seg' => 10];
    $ev[] = ['em' => $agora - 90000, 'tipo' => 'caiu', 'inst' => 'gds', 'codigo' => 428];
    return $ev;
}

teste('whatsapp: religação automática de segundos não conta como queda real', function () {
    $agora = 2000000000;
    $c = wa_ponte_classificar(wa_teste_eventos($agora), $agora);
    $r = [count($c['reais']), count($c['rapidas']), count($c['site'])];
    return $r === [2, 20, 3] ?: 'reais/rápidas/site = ' . json_encode($r);
});
teste('whatsapp: tempo fora soma sumiço + volta lenta + religações e calcula a disponibilidade', function () {
    $agora = 2000000000;
    $c = wa_ponte_classificar(wa_teste_eventos($agora), $agora);
    // 1200 (sumiu) + 300 (408) + 20 × 4 s
    return ($c['fora'] === 1580 && $c['disponibilidade'] === 98.2) ?: json_encode([$c['fora'], $c['disponibilidade']]);
});
teste('whatsapp: detecta rajada (8+ quedas em 15 min) e padrão periódico de ~50 min', function () {
    $agora = 2000000000;
    $c = wa_ponte_classificar(wa_teste_eventos($agora), $agora);
    $p = $c['periodica'];
    return ($c['tempestade'] >= 8 && $p && $p['codigo'] === 500 && $p['min'] === 50 && $p['n'] === 10) ?: json_encode([$c['tempestade'], $p]);
});
teste('whatsapp: queda seguida de deslogado não vira religação rápida', function () {
    $agora = 2000000000;
    $ev = [['em' => $agora - 100, 'tipo' => 'caiu', 'inst' => 'x', 'codigo' => 401],
           ['em' => $agora - 95, 'tipo' => 'deslogado', 'inst' => 'x', 'codigo' => 401],
           ['em' => $agora - 90, 'tipo' => 'conectou', 'inst' => 'x', 'seg' => 10]];
    $c = wa_ponte_classificar($ev, $agora);
    return (count($c['reais']) === 2 && count($c['rapidas']) === 0) ?: json_encode([count($c['reais']), count($c['rapidas'])]);
});
teste('whatsapp: evento "disjuntor" do conector 1.6 é aceito e explicado', function () {
    $e = wa_ponte_evento_limpo(['tipo' => 'disjuntor', 'em' => time(), 'inst' => 'gds', 'n' => 6, 'seg' => 300]);
    $m = wa_ponte_motivo($e);
    $falso = wa_ponte_evento_limpo(['tipo' => 'qualquer_coisa', 'em' => time()]);
    return ($e && $e['n'] === 6 && $m[3] === 'aviso' && str_contains($m[1], '5 min') && $falso === null) ?: json_encode([$e, $m]);
});
teste('whatsapp: todo motivo tem gravidade (antes "pareamento_falhou" gerava aviso de índice)', function () {
    foreach (['caiu', 'conectou', 'deslogado', 'substituido', 'bloqueado', 'morto', 'travado', 'reiniciou', 'site_falhou', 'pareamento_falhou', 'disjuntor', 'sumiu'] as $t) {
        $m = wa_ponte_motivo(['tipo' => $t, 'seg' => 10, 'n' => 1, 'det' => '']);
        if (!isset($m[3]) || !in_array($m[3], ['info', 'aviso', 'grave'], true)) return "sem gravidade: $t";
    }
    return true;
});
teste('whatsapp: horário vindo do conector só vale se for plausível', function () {
    return (wa_ponte_epoch(time() - 60) > 0 && wa_ponte_epoch(time() + 99999) === 0 && wa_ponte_epoch(5) === 0 && wa_ponte_epoch('abc') === 0) ?: 'epoch';
});
teste('rampa: religações rápidas não derrubam; 2 h fora do ar ou rajada derrubam', function () {
    $ok = prosp_rampa_decidir(2, 9, ['nivel' => 'bom', 'quedas_24h' => 0, 'enviados_24h' => 40]);
    $fora = prosp_rampa_decidir(2, 9, ['nivel' => 'bom', 'fora_24h' => 7300]);
    $raj = prosp_rampa_decidir(2, 9, ['nivel' => 'bom', 'tempestade' => 9]);
    $meia = prosp_rampa_decidir(1, 9, ['nivel' => 'bom', 'fora_24h' => 2000]);
    return ($ok['acao'] === 'subiu' && $fora['acao'] === 'desceu' && str_contains($fora['motivo'], 'fora do ar')
        && $raj['acao'] === 'desceu' && str_contains($raj['motivo'], 'rajada') && $meia['acao'] === 'manteve')
        ?: json_encode([$ok, $fora, $raj, $meia]);
});
teste('whatsapp: logo depois de religar o lote de envio é pequeno (não despeja a fila)', function () {
    $antes = get_config('wa_ponte_eventos', '[]');
    set_config('wa_ponte_eventos', json_encode([['em' => time() - 60, 'tipo' => 'conectou', 'inst' => 'gds', 'seg' => 4]]));
    $a = wa_ponte_lote_envio();
    set_config('wa_ponte_eventos', json_encode([['em' => time() - 3600, 'tipo' => 'conectou', 'inst' => 'gds', 'seg' => 4]]));
    $b = wa_ponte_lote_envio();
    set_config('wa_ponte_eventos', $antes);
    return ($a === WA_AQUECER_LOTE && $b === 20) ?: json_encode([$a, $b]);
});
teste('whatsapp: saúde da fila responde mesmo sem mensagens', function () {
    $f = wa_ponte_fila_saude();
    return (isset($f['pendentes'], $f['enviando']) && array_key_exists('presa', $f)) ?: json_encode($f);
});
