<?php
// Simulador do Mercado Pago para os testes (nunca fala com o Mercado Pago de verdade).
// Uso: GDS_MOCK_MP_DIR=/pasta php -S 127.0.0.1:8096 tests/ambiente/mock_mp.php
// Pagamentos: o teste grava /pasta/pay_<id>.json com o JSON que a API devolveria.
$dir = getenv('GDS_MOCK_MP_DIR') ?: sys_get_temp_dir() . '/gds_mock_mp';
$caminho = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
header('Content-Type: application/json');
if (preg_match('#^/v1/payments/(\d+)$#', $caminho, $m)) {
    $arq = "$dir/pay_{$m[1]}.json";
    if (!is_file($arq)) { http_response_code(404); echo '{"message":"not found"}'; return true; }
    echo file_get_contents($arq); return true;
}
if ($caminho === '/v1/payments/search') {
    $ref = (string)($_GET['external_reference'] ?? '');
    foreach (glob("$dir/pay_*.json") ?: [] as $arq) {
        $p = json_decode(file_get_contents($arq), true);
        if (($p['external_reference'] ?? '') === $ref && ($p['status'] ?? '') === ($_GET['status'] ?? 'approved')) { echo json_encode(['results' => [$p]]); return true; }
    }
    echo '{"results":[]}'; return true;
}
if ($caminho === '/checkout/preferences' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $corpo = json_decode(file_get_contents('php://input'), true) ?: [];
    $id = 'pref-' . bin2hex(random_bytes(4));
    file_put_contents("$dir/pref_" . preg_replace('/[^a-z0-9-]/i', '', (string)($corpo['external_reference'] ?? 'x')) . '.json', json_encode($corpo));
    echo json_encode(['id' => $id, 'init_point' => 'https://mock.mercadopago.local/checkout/' . $id]); return true;
}
http_response_code(404); echo '{"message":"rota do simulador inexistente"}'; return true;
