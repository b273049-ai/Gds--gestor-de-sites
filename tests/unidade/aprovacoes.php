<?php
// Missão Mestra (2026-12-15) — classificação de risco única e registro completo de cada aprovação:
// solicitante, ação, motivo, risco, dados (antes/depois), data, quem decidiu, quando e o resultado.
require_once $RAIZ . '/includes/migracoes.php';
gds_garantir_schema();
require_once $RAIZ . '/includes/cerebro.php';
global $pdo;

teste('risco: tabela única; tipo desconhecido é "alto" (igual ao Jarvis); dinheiro é crítico', function () {
    require_once $GLOBALS['RAIZ'] . '/includes/jarvis_poderes.php';
    $r = [gds_risco('prosp_ab_vencedora'), gds_risco('prosp_rampa'), gds_risco('baixa_manual'), gds_risco('estorno'), gds_risco('algo_novo'), gds_risco('mensagem')];
    return ($r === ['baixo', 'alto', 'critico', 'critico', 'alto', 'medio'] && jp_risco(['tipo' => 'algo_novo']) === gds_risco('algo_novo')) ?: json_encode($r);
});
teste('risco: auditoria do Jarvis grava o risco calculado pelo Jarvis, não o genérico', function () use ($pdo) {
    $id = cerebro_mudanca('jarvis_acao', 'teste', [], [], 'aplicada', 'jarvis', 'critico');
    $r = $pdo->query("SELECT risco FROM cerebro_mudancas WHERE id=$id")->fetchColumn();
    return $r === 'critico' ?: "gravou $r";
});
teste('aprovação: grava risco ao pedir e quem/quando/resultado ao decidir, sem perder quem pediu', function () use ($pdo) {
    $antes = get_config('prosp_ab_vencedora', '');
    $id = cerebro_mudanca('prosp_ab_vencedora', 'Usar a versão B para todos? Motivo: responde mais.', ['prosp_ab_vencedora' => $antes], ['prosp_ab_vencedora' => 'b'], 'pendente', 'sistema');
    $r = cerebro_responder($id, true, 'Dono Teste');
    $m = $pdo->query("SELECT origem, risco, status, decidido_por, decidido_em, resultado FROM cerebro_mudancas WHERE id=$id")->fetch();
    set_config('prosp_ab_vencedora', $antes);
    return ($r['ok'] && $m['origem'] === 'sistema' && $m['risco'] === 'baixo' && $m['status'] === 'aplicada' && $m['decidido_por'] === 'Dono Teste'
        && $m['decidido_em'] && str_starts_with((string)$m['resultado'], 'Aplicado')) ?: json_encode($m);
});
teste('aprovação: recusar registra o resultado e não aplica; responder duas vezes é recusado', function () use ($pdo) {
    $antes = get_config('prosp_ab_vencedora', '');
    $id = cerebro_mudanca('prosp_ab_vencedora', 'Teste recusa', ['prosp_ab_vencedora' => $antes], ['prosp_ab_vencedora' => 'zz'], 'pendente', 'sistema');
    $r1 = cerebro_responder($id, false, 'Dono Teste');
    $r2 = cerebro_responder($id, true, 'Dono Teste');
    $m = $pdo->query("SELECT status, resultado FROM cerebro_mudancas WHERE id=$id")->fetch();
    return ($r1['ok'] && !$r2['ok'] && $m['status'] === 'recusada' && str_starts_with((string)$m['resultado'], 'Recusado') && get_config('prosp_ab_vencedora', '') === $antes) ?: json_encode([$r1, $r2, $m]);
});
teste('aprovação: chave fora da lista permitida não é aplicada nem marcada como aprovada', function () use ($pdo) {
    $id = cerebro_mudanca('preco', 'Baixar o preço?', ['preco' => '149.90'], ['preco' => '9.90'], 'pendente', 'sistema');
    $r = cerebro_responder($id, true, 'Dono Teste');
    $m = $pdo->query("SELECT status, risco FROM cerebro_mudancas WHERE id=$id")->fetch();
    $pdo->exec("UPDATE cerebro_mudancas SET status='recusada' WHERE id=$id");
    return (!$r['ok'] && $m['status'] === 'pendente' && $m['risco'] === 'critico') ?: json_encode([$r, $m]);
});
