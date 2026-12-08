<?php
// Atalho "Jarvis" do app: leva cada um para o Jarvis do seu papel (dono ou vendedor).
require_once __DIR__ . '/includes/auth.php';
gds_cabecalhos_painel();
if (empty($_SESSION['usuario_id'])) gds_lembrar_restaurar();
$destino = ['admin' => '/admin/jarvis.php', 'vendedor' => '/vendedor/jarvis.php'][$_SESSION['role'] ?? ''] ?? (empty($_SESSION['usuario_id']) ? '/login.php?app=1' : gds_painel_inicio($_SESSION['role'] ?? ''));
header('Location: ' . $destino, true, 302);
exit;
