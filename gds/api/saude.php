<?php
// ============================================================
// SAÚDE PÚBLICA MÍNIMA — para um monitor externo gratuito (UptimeRobot, Healthchecks.io, cron-job.org…)
// O cron e o conector não conseguem avisar que o SITE INTEIRO caiu. Um serviço de fora consulta esta URL a cada
// 5 minutos e manda e-mail ao dono quando a resposta não for 200.
//   200 {"ok":true,...}  → banco respondendo e cron rodou nos últimos 20 minutos
//   503 {"ok":false,...} → banco fora ou cron atrasado
// Só diz "ok/falha" de cada item: nada de horário exato, versão, erro técnico, empresa ou contagem.
// ============================================================
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');
header('X-Robots-Tag: noindex');
header('X-Content-Type-Options: nosniff');

$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($metodo !== 'GET' && $metodo !== 'HEAD') { http_response_code(405); header('Allow: GET, HEAD'); echo '{"ok":false}'; exit; }

$banco = false; $cron = 'desconhecido';
try {
    require_once __DIR__ . '/../config/db.php';
    global $pdo;
    $banco = (int)$pdo->query('SELECT 1')->fetchColumn() === 1;
    $u = json_decode((string)get_config('cron_ultimo', ''), true);
    if (is_array($u) && !empty($u['quando'])) $cron = time() - (int)$u['quando'] <= 20 * 60 ? 'em_dia' : 'atrasado';
} catch (Throwable $e) {
    error_log('GDS saúde: banco indisponível');
    $banco = false;
}
// Instalação nova (o cron nunca rodou) não é falha: só banco fora ou cron atrasado derrubam
$ok = $banco && $cron !== 'atrasado';
http_response_code($ok ? 200 : 503);
if ($metodo === 'HEAD') exit;
echo json_encode(['ok' => $ok, 'banco' => $banco ? 'ok' : 'falha', 'cron' => $cron]);
