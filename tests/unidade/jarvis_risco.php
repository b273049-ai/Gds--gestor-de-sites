<?php
// Fase G — matriz de risco das ações do Jarvis e trilha de auditoria (sem IA, sem envio).
require_once $RAIZ . '/includes/migracoes.php';
gds_garantir_schema();
require_once $RAIZ . '/includes/jarvis_poderes.php';

teste('jarvis risco: classificação baixo/médio/alto/crítico', function () {
    $c = [
        jp_risco(['tipo' => 'conversa_apagar']), jp_risco(['tipo' => 'mensagem']), jp_risco(['tipo' => 'empresa_plano']),
        jp_risco(['tipo' => 'empresa_status', 'status' => 'cancelado']), jp_risco(['tipo' => 'empresa_status', 'status' => 'ativo']),
        jp_risco(['tipo' => 'os', 'op' => 'pc', 'pc' => ['acao' => 'desligar']]), jp_risco(['tipo' => 'os', 'op' => 'zoom_mais']),
        jp_risco(['tipo' => 'memoria_apagar', 'ids' => 'todas']), jp_risco(['tipo' => 'aprovar', 'ids' => range(1, 8)]), jp_risco(['tipo' => 'desconhecida']),
    ];
    return $c === ['baixo', 'medio', 'alto', 'critico', 'alto', 'critico', 'baixo', 'critico', 'alto', 'alto'] ?: json_encode($c);
});
teste('jarvis risco: ação crítica pelo WhatsApp é recusada (pedido e execução)', function () {
    $_SESSION['role'] = 'admin';
    $GLOBALS['jarvis_canal_whatsapp'] = true;
    $p = jp_confirmar('Confirma CANCELAR X?', ['tipo' => 'empresa_status', 'id' => 999999, 'status' => 'cancelado']);
    $e = jp_executar(['tipo' => 'empresa_status', 'id' => 999999, 'status' => 'cancelado']);
    unset($GLOBALS['jarvis_canal_whatsapp']);
    return (empty($p['seguir']) && $p['risco'] === 'critico' && str_contains($e['texto'], 'painel')) ?: json_encode([$p, $e]);
});
teste('jarvis risco: confirmação de risco alto avisa e execução fica registrada na auditoria', function () {
    global $pdo;
    $_SESSION['role'] = 'admin';
    $p = jp_confirmar('Confirma mudar o plano?', ['tipo' => 'empresa_plano', 'id' => 0, 'plano_id' => 0]);
    $antes = (int)$pdo->query("SELECT COUNT(*) FROM cerebro_mudancas WHERE origem='jarvis' AND tipo='jarvis_acao'")->fetchColumn();
    jp_executar(['tipo' => 'conversa_apagar']);
    $depois = (int)$pdo->query("SELECT COUNT(*) FROM cerebro_mudancas WHERE origem='jarvis' AND tipo='jarvis_acao'")->fetchColumn();
    $ult = (string)$pdo->query("SELECT descricao FROM cerebro_mudancas WHERE origem='jarvis' ORDER BY id DESC LIMIT 1")->fetchColumn();
    return (str_starts_with($p['texto'], '⚠ Ação de risco alto') && !empty($p['seguir']) && $depois === $antes + 1 && str_contains($ult, 'risco baixo')) ?: json_encode([$p['texto'], $antes, $depois, $ult]);
});
