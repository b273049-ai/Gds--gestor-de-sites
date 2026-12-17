<?php
// Missão Mestra (2026-12-15) — pesquisa de satisfação: desligada por padrão, liga só pelo admin,
// convite de uso único, nota 0–10, nada duplicado em 90 dias e nota baixa vira sinal de cancelamento.
require_once $RAIZ . '/includes/migracoes.php';
gds_garantir_schema();
require_once $RAIZ . '/includes/satisfacao.php';
global $pdo;

$GLOBALS['sat_emp'] = (int)$pdo->query("SELECT id FROM empresas WHERE slug='empresa-a-teste'")->fetchColumn();

teste('satisfação: tabela criada com RLS e desligada por padrão; rotina desligada não faz nada', function () use ($pdo) {
    $rls = $pdo->query("SELECT relrowsecurity FROM pg_class WHERE oid = to_regclass('public.satisfacao_respostas')")->fetchColumn();
    $antes = (int)$pdo->query("SELECT COUNT(*) FROM satisfacao_respostas")->fetchColumn();
    $r = sat_rotina();
    $depois = (int)$pdo->query("SELECT COUNT(*) FROM satisfacao_respostas")->fetchColumn();
    return (sat_pronto() && $rls && !sat_ligada() && $r === ['satisfacao' => 'desligada'] && $antes === $depois) ?: json_encode([$rls, sat_ligada(), $r, $antes, $depois]);
});
teste('satisfação: código inválido é recusado antes da consulta', function () {
    return (sat_convite('abc') === null && sat_convite("' OR 1=1 --") === null && sat_convite(str_repeat('0', 24)) === null
        && sat_responder('xyz', 10, '')['ok'] === false) ?: 'aceitou código inválido';
});
teste('satisfação: nota fora de 0–10 é recusada; resposta vale uma vez só', function () use ($pdo) {
    $t = sat_convite_criar($GLOBALS['sat_emp']);
    $r = [sat_responder($t, 11, '')['ok'], sat_responder($t, -1, '')['ok'], sat_responder($t, '7.5', '')['ok'], sat_responder($t, 'dez', '')['ok']];
    $ok = sat_responder($t, 9, "  ótimo   <b>site</b> ");
    $dup = sat_responder($t, 0, 'mudei de ideia');
    $l = $pdo->prepare("SELECT nota, comentario FROM satisfacao_respostas WHERE token=?"); $l->execute([$t]); $l = $l->fetch();
    $pdo->prepare("DELETE FROM satisfacao_respostas WHERE token=?")->execute([$t]);
    return ($r === [false, false, false, false] && $ok['ok'] && !$dup['ok'] && (int)$l['nota'] === 9 && $l['comentario'] === 'ótimo <b>site</b>')
        ?: json_encode([$r, $ok, $dup, $l]);
});
teste('satisfação: nota baixa (≤ 6) vira risco alto de cancelamento na Inteligência', function () use ($pdo) {
    require_once $GLOBALS['RAIZ'] . '/includes/inteligencia.php';
    $t = sat_convite_criar($GLOBALS['sat_emp']);
    sat_responder($t, 3, 'demora para responder');
    $achou = null;
    foreach (intel_saude_empresas() as $s) if ((int)$s['id'] === $GLOBALS['sat_emp']) $achou = $s;
    $detr = array_column(sat_detratores_recentes(), 'empresa_id');
    $pdo->prepare("DELETE FROM satisfacao_respostas WHERE token=?")->execute([$t]);
    return ($achou && $achou['risco'] === 'alto' && in_array('deu nota 3 na pesquisa de satisfação', $achou['ruim'], true) && in_array($GLOBALS['sat_emp'], array_map('intval', $detr), true))
        ?: json_encode($achou);
});
teste('satisfação: ligada, convida empresas com mais de 30 dias e não repete em 90 dias', function () use ($pdo) {
    $id = $GLOBALS['sat_emp'];
    $orig = $pdo->query("SELECT criado_em, whatsapp, status FROM empresas WHERE id=$id")->fetch();
    $pdo->prepare("UPDATE empresas SET criado_em = NOW() - INTERVAL '60 days', whatsapp = COALESCE(NULLIF(whatsapp,''), '11999990000') WHERE id=?")->execute([$id]);
    set_config('sat_ligada', '1');
    try {
        sat_rotina();
        $n1 = (int)$pdo->query("SELECT COUNT(*) FROM satisfacao_respostas WHERE empresa_id=$id")->fetchColumn();
        sat_rotina();
        $n2 = (int)$pdo->query("SELECT COUNT(*) FROM satisfacao_respostas WHERE empresa_id=$id")->fetchColumn();
    } finally {
        set_config('sat_ligada', '0');
        $pdo->prepare("UPDATE empresas SET criado_em=?, whatsapp=? WHERE id=?")->execute([$orig['criado_em'], $orig['whatsapp'], $id]);
        $pdo->exec("DELETE FROM satisfacao_respostas WHERE empresa_id=$id");
        $pdo->exec("DELETE FROM whatsapp_mensagens WHERE evento='satisfacao'");
    }
    return ($orig['status'] !== 'ativo' || ($n1 === 1 && $n2 === 1)) ?: "convites: $n1 depois $n2";
});
teste('satisfação: ligar/desligar fica registrado com quem decidiu (risco médio)', function () use ($pdo) {
    $a = sat_definir(true, 'Dono Teste'); $b = sat_definir(true, 'Dono Teste'); $c = sat_definir(false, 'Dono Teste');
    $m = $pdo->query("SELECT risco, decidido_por FROM cerebro_mudancas WHERE tipo='config_satisfacao' ORDER BY id DESC LIMIT 1")->fetch();
    return ($a && !$b && $c && !sat_ligada() && $m['risco'] === 'medio' && $m['decidido_por'] === 'Dono Teste') ?: json_encode([$a, $b, $c, $m]);
});
