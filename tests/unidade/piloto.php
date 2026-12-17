<?php
// Fase E — piloto da prospecção pelo WhatsApp: rampa 30/60/120/200, janela 8h–20h, mensagens atrasadas e pausa
// depois da resposta manual do dono. Nada é enviado: só a fila (whatsapp_mensagens) do banco de teste é usada.
require_once $RAIZ . '/includes/migracoes.php';
gds_garantir_schema();
require_once $RAIZ . '/includes/prospeccao_piloto.php';
global $pdo;

$cfgAntes = [];
foreach (['prosp_janela_ini', 'prosp_janela_fim', 'prosp_rampa_estagio', 'prosp_rampa_em', 'prosp_auto_perfil', 'prosp_auto_horario', 'prosp_auto_aquecido'] as $k) $cfgAntes[$k] = get_config($k, '');

// ---------- Rampa (decisão pura) ----------
teste('rampa: começa em 30 e sobe para 60 com número saudável depois de 3 dias', function () {
    $d = prosp_rampa_decidir(0, 3, ['nivel' => 'bom', 'quedas_24h' => 0, 'falhas_24h' => 0, 'enviados_24h' => 30]);
    return (PROSP_RAMPA[0] === 30 && $d['acao'] === 'subiu' && PROSP_RAMPA[$d['estagio']] === 60) ?: json_encode($d);
});
teste('rampa: sequência é 30 → 60 → 120 → 200 e para no teto', function () {
    $e = 0; $seq = [PROSP_RAMPA[0]];
    for ($i = 0; $i < 5; $i++) { $e = prosp_rampa_decidir($e, 5, ['nivel' => 'bom', 'enviados_24h' => 50])['estagio']; $seq[] = PROSP_RAMPA[$e]; }
    return $seq === [30, 60, 120, 200, 200, 200] ?: json_encode($seq);
});
teste('rampa: não sobe antes de 3 dias nem com poucos dados ou atenção', function () {
    $a = prosp_rampa_decidir(1, 2, ['nivel' => 'bom']);
    $b = prosp_rampa_decidir(1, 9, ['nivel' => 'pouco']);
    $c = prosp_rampa_decidir(1, 9, ['nivel' => 'atencao']);
    $d = prosp_rampa_decidir(1, 9, ['nivel' => 'bom', 'quedas_24h' => 3]);
    return ($a['estagio'] === 1 && $b['estagio'] === 1 && $c['estagio'] === 1 && $d['estagio'] === 1) ?: json_encode([$a, $b, $c, $d]);
});
teste('rampa: desce um degrau com risco (recusas, quedas do conector ou falhas de envio)', function () {
    $a = prosp_rampa_decidir(2, 9, ['nivel' => 'ruim']);
    $b = prosp_rampa_decidir(2, 0, ['nivel' => 'bom', 'quedas_24h' => 6]);
    $c = prosp_rampa_decidir(3, 9, ['nivel' => 'bom', 'falhas_24h' => 4, 'enviados_24h' => 20]);
    $d = prosp_rampa_decidir(0, 9, ['nivel' => 'ruim']);
    return ($a['estagio'] === 1 && $b['estagio'] === 1 && $c['estagio'] === 2 && $d['estagio'] === 0 && $a['acao'] === 'desceu') ?: json_encode([$a, $b, $c, $d]);
});

// ---------- Janela comercial ----------
teste('janela: padrão 8h–20h (7h59 fechada, 8h aberta, 19h59 aberta, 20h fechada)', function () {
    set_config('prosp_janela_ini', '8'); set_config('prosp_janela_fim', '20');
    $d = strtotime('2026-12-16'); // quarta-feira
    $r = [prosp_janela_aberta($d + 7 * 3600 + 59 * 60), prosp_janela_aberta($d + 8 * 3600), prosp_janela_aberta($d + 19 * 3600 + 59 * 60), prosp_janela_aberta($d + 20 * 3600)];
    return $r === [false, true, true, false] ?: json_encode($r);
});
teste('janela: perfil Agressivo não roda mais 24 h e mantém o freio de recusas', function () {
    set_config('prosp_auto_perfil', 'agressivo');
    $c = prosp_piloto_cfg();
    $madrugada = strtotime('2026-12-16 02:30:00'); $noite = strtotime('2026-12-16 22:00:00'); $tarde = strtotime('2026-12-16 15:00:00');
    $r = [$c['horario'] !== '24h', $c['freio_recusa'], prosp_piloto_na_janela($c, $madrugada), prosp_piloto_na_janela($c, $noite), prosp_piloto_na_janela($c, $tarde)];
    return $r === [true, true, false, false, true] ?: json_encode($r);
});
teste('janela: configuração antiga "24h" do Personalizado vira a janela comercial', function () {
    set_config('prosp_auto_perfil', 'personalizado'); set_config('prosp_auto_horario', '24h');
    $c = prosp_piloto_cfg();
    return ($c['horario'] === 'dia' && !prosp_piloto_na_janela(array_merge($c, ['dias' => [1, 2, 3, 4, 5, 6, 7]]), strtotime('2026-12-16 23:00:00'))) ?: json_encode($c['horario']);
});
teste('janela: próxima abertura é hoje às 8h antes das 8h e amanhã às 8h depois das 20h', function () {
    $a = prosp_janela_proxima_abertura(strtotime('2026-12-16 05:00:00'));
    $b = prosp_janela_proxima_abertura(strtotime('2026-12-16 21:00:00'));
    return (date('Y-m-d H:i', $a) === '2026-12-16 08:00' && date('Y-m-d H:i', $b) === '2026-12-17 08:00') ?: date('c', $a) . ' ' . date('c', $b);
});

// ---------- Limite do dia respeita o teto da rampa ----------
teste('limite: perfil com máximo 200 e número "aquecido" fica preso a 30 no primeiro degrau', function () {
    set_config('prosp_auto_perfil', 'agressivo'); set_config('prosp_auto_aquecido', '1');
    set_config('prosp_rampa_estagio', '0');
    $l0 = prosp_piloto_limite_hoje();
    set_config('prosp_rampa_estagio', '3');
    $l3 = prosp_piloto_limite_hoje();
    return ($l0 === 30 && $l3 === 200) ?: "$l0 / $l3";
});

// ---------- Fila: mensagens atrasadas e fora da janela ----------
$pid = (int)$pdo->query("INSERT INTO prospects (nome, whatsapp, cidade) VALUES ('Lead Teste Piloto', '5511999990001', 'Teste') RETURNING id")->fetchColumn();
$msg = function ($evento, $minAtras) use ($pdo, $pid) {
    $st = $pdo->prepare("INSERT INTO whatsapp_mensagens (empresa_id, telefone, texto, evento, para, ref_tipo, ref_id, status, canal, criado_em)
        VALUES (NULL, '5511999990001', 'teste', ?, 'lead', 'prospect', ?, 'pendente', 'plataforma', NOW() - make_interval(mins => ?)) RETURNING id");
    $st->execute([$evento, $pid, $minAtras]); return (int)$st->fetchColumn();
};
$linhaMsg = fn($id) => $pdo->query("SELECT status, enviar_apos FROM whatsapp_mensagens WHERE id=" . (int)$id)->fetch();

teste('fila: cadência parada há mais de 2 h expira; a recente continua', function () use ($msg, $linhaMsg, $pdo, $pid) {
    $velha = $msg('prosp_cadencia', 180); $nova = $msg('prosp_cadencia', 5);
    $pdo->prepare("UPDATE prospects SET envio_msg_id=? WHERE id=?")->execute([$velha, $pid]);
    prosp_fila_higiene();
    $lv = $linhaMsg($velha); $ln = $linhaMsg($nova);
    $envio = $pdo->query("SELECT envio_msg_id FROM prospects WHERE id=$pid")->fetchColumn();
    return ($lv['status'] === 'expirado' && $ln['status'] === 'pendente' && $envio === null) ?: json_encode([$lv, $ln, $envio]);
});
teste('fila: resposta da IA parada há mais de 12 h expira; a de 3 h continua', function () use ($msg, $linhaMsg) {
    $velha = $msg('prosp_ia', 13 * 60); $nova = $msg('prosp_ia', 180);
    prosp_fila_higiene();
    return ($linhaMsg($velha)['status'] === 'expirado' && $linhaMsg($nova)['status'] === 'pendente') ?: 'falhou';
});
teste('fila: fora da janela, automáticas são reagendadas e a mensagem manual do dono não é tocada', function () use ($msg, $linhaMsg) {
    // Janela que com certeza NÃO contém a hora atual
    $h = (int)date('G');
    if ($h >= 10 || $h < 6) { set_config('prosp_janela_ini', '6'); set_config('prosp_janela_fim', '10'); }
    else { set_config('prosp_janela_ini', '12'); set_config('prosp_janela_fim', '16'); }
    $cad = $msg('prosp_cadencia', 1); $ia = $msg('prosp_ia', 1); $hum = $msg('prosp_humano', 1);
    $r = prosp_fila_higiene();
    $abre = prosp_janela_proxima_abertura();
    $lc = $linhaMsg($cad); $li = $linhaMsg($ia); $lh = $linhaMsg($hum);
    $ok = $lc['status'] === 'pendente' && $lc['enviar_apos'] !== null && strtotime($lc['enviar_apos']) >= $abre
        && $li['enviar_apos'] !== null && $lh['enviar_apos'] === null && $r['reagendadas'] >= 2;
    return $ok ?: json_encode([$lc, $li, $lh, $r, date('c', $abre)]);
});
teste('fila: a ponte não entrega mensagem com envio reagendado para depois', function () use ($pdo) {
    $n = (int)$pdo->query("SELECT COUNT(*) FROM whatsapp_mensagens m WHERE m.ref_tipo='prospect' AND m.status='pendente' AND m.tentativas < 3
        AND m.criado_em > NOW() - INTERVAL '1 day' AND (m.enviar_apos IS NULL OR m.enviar_apos <= NOW()) AND m.evento IN ('prosp_cadencia','prosp_ia') AND m.texto='teste'")->fetchColumn();
    // a única automática "liberada" seria a que expirou (não é pendente); as outras ficaram para a abertura
    return $n === 0 ?: "$n automáticas ainda liberadas fora da janela";
});

// ---------- Pausa depois da resposta manual ----------
teste('pausa: depois que o dono responde pelo celular, a automação fica quieta por 24 h', function () use ($pdo, $pid) {
    $antes = prosp_humano_assumiu($pid);
    $pdo->prepare("INSERT INTO prospect_conversa (prospect_id, direcao, autor, texto) VALUES (?, 'out', 'auto', 'cadência')")->execute([$pid]);
    $soAuto = prosp_humano_assumiu($pid);
    $pdo->prepare("INSERT INTO prospect_conversa (prospect_id, direcao, autor, texto) VALUES (?, 'out', 'celular', 'oi, sou eu')")->execute([$pid]);
    $depois = prosp_humano_assumiu($pid);
    $pdo->prepare("UPDATE prospect_conversa SET criado_em = NOW() - INTERVAL '25 hours' WHERE prospect_id=? AND autor='celular'")->execute([$pid]);
    $venceu = prosp_humano_assumiu($pid);
    return [$antes, $soAuto, $depois, $venceu] === [false, false, true, false] ?: json_encode([$antes, $soAuto, $depois, $venceu]);
});
teste('pausa: resposta pelo painel (autor humano) também pausa', function () use ($pdo, $pid) {
    $pdo->prepare("INSERT INTO prospect_conversa (prospect_id, direcao, autor, texto) VALUES (?, 'out', 'humano', 'respondi pelo painel')")->execute([$pid]);
    return prosp_humano_assumiu($pid) ?: 'não pausou';
});

teste('painel: fila mostra pendente, agendada, expirada e falha de hoje, e conector desligado sem sinal', function () use ($pdo, $pid) {
    $antes = prosp_painel_fila();
    $ins = $pdo->prepare("INSERT INTO whatsapp_mensagens (telefone, texto, evento, ref_tipo, ref_id, status, enviar_apos, criado_em) VALUES ('5561900000000', 't', 'prosp_cadencia', 'prospect', ?, ?, ?, NOW())");
    $ins->execute([$pid, 'pendente', null]);
    $ins->execute([$pid, 'pendente', date('Y-m-d H:i:s', time() + 7200)]);
    $ins->execute([$pid, 'expirado', null]);
    $ins->execute([$pid, 'erro', null]);
    set_config('wa_ponte_visto', (string)(time() - 3600));
    $d = prosp_painel_fila();
    $ok = $d['pendentes'] === $antes['pendentes'] + 1 && $d['agendadas'] === $antes['agendadas'] + 1 && $d['expiradas_hoje'] === $antes['expiradas_hoje'] + 1
        && $d['falhas_hoje'] === $antes['falhas_hoje'] + 1 && $d['conector'] === 'offline';
    set_config('wa_ponte_visto', (string)time());
    return ($ok && prosp_painel_fila()['conector'] === 'online') ?: json_encode([$antes, $d]);
});

// Limpeza
$pdo->prepare("DELETE FROM whatsapp_mensagens WHERE ref_tipo='prospect' AND ref_id=?")->execute([$pid]);
$pdo->prepare("DELETE FROM prospects WHERE id=?")->execute([$pid]);
foreach ($cfgAntes as $k => $v) set_config($k, $v);

// ---------- Sessão 10, decisão 9: subir o volume depende do dono ----------
require_once $RAIZ . '/includes/cerebro.php';
teste('rampa: com indicadores bons a avaliação só PROPÕE subir (pergunta pendente); o teto não muda sem o dono', function () use ($pdo) {
    $pdo->exec("DELETE FROM cerebro_mudancas WHERE tipo='prosp_rampa'");
    set_config('prosp_rampa_estagio', '0'); set_config('prosp_rampa_em', (string)(time() - 5 * 86400));
    $ind = prosp_rampa_decidir(0, 5, ['nivel' => 'bom', 'enviados_24h' => 30]);
    if ($ind['acao'] !== 'subiu') return 'pré-condição: a decisão deveria ser subir';
    // simula a avaliação diária com a decisão "subiu" (mesmo caminho de prosp_rampa_avaliar)
    prosp_rampa_propor(0, 1, 'número saudável e conexão estável');
    prosp_rampa_propor(0, 1, 'de novo');   // não duplica
    $n = (int)$pdo->query("SELECT COUNT(*) FROM cerebro_mudancas WHERE tipo='prosp_rampa' AND status='pendente'")->fetchColumn();
    return ($n === 1 && get_config('prosp_rampa_estagio', '') === '0') ?: "pendentes=$n estagio=" . get_config('prosp_rampa_estagio', '');
});
teste('rampa: aprovar a pergunta aplica o degrau e reinicia a contagem de dias; valor fora da rampa é recusado', function () use ($pdo) {
    $id = (int)$pdo->query("SELECT id FROM cerebro_mudancas WHERE tipo='prosp_rampa' AND status='pendente' LIMIT 1")->fetchColumn();
    $r = cerebro_responder($id, true);
    $ok = $r['ok'] && get_config('prosp_rampa_estagio', '') === '1' && (int)get_config('prosp_rampa_em', '0') > time() - 60;
    return ($ok && !cerebro_aplicar_config('prosp_rampa_estagio', '9') && !cerebro_aplicar_config('prosp_rampa_estagio', '-1')) ?: json_encode([$r, get_config('prosp_rampa_estagio', '')]);
});
$pdo->exec("DELETE FROM cerebro_mudancas WHERE tipo='prosp_rampa'");
foreach ($cfgAntes as $k => $v) set_config($k, $v);
