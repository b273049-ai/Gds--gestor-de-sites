<?php
// Cookie de sessão endurecido: JS não consegue ler (HttpOnly), não vaza em
// requisições de outros sites (SameSite), e só trafega em HTTPS quando disponível.
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}
require_once __DIR__ . '/../config/db.php';

// Parâmetros GET que alteram dados (links tipo ?excluir=3). Todos exigem token CSRF.
const GDS_ACOES_GET = ['excluir', 'ativar', 'desativar', 'subir', 'descer', 'ocultar', 'mostrar', 'aprovar', 'reprovar', 'restaurar'];

// Exige que o usuário esteja logado. Se $role for passado, exige aquele papel específico.
// Também barra automaticamente qualquer POST (ou link de ação) sem token CSRF válido —
// assim nenhuma tela do painel fica vulnerável por esquecimento.
function exigir_login($role = null) {
    if (empty($_SESSION['usuario_id'])) gds_lembrar_restaurar();
    if (empty($_SESSION['usuario_id'])) {
        if (eh_requisicao_ajax()) { responder_json(['ok' => false, 'erro' => 'Sua sessão expirou. Entre novamente.'], 401); }
        header('Location: /login.php');
        exit;
    }
    if ($role !== null && ($_SESSION['role'] ?? null) !== $role) {
        if (eh_requisicao_ajax()) { responder_json(['ok' => false, 'erro' => 'Acesso negado.'], 403); }
        header('Location: /login.php?erro=acesso_negado');
        exit;
    }

    gds_cabecalhos_painel();
    gds_sessao_ainda_valida();
    gds_tratar_erros_painel();
    gds_config_precarregar();
    gds_garantir_schema();
    wa_rotina_em_segundo_plano();

    $ehPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
    $temAcaoGet = !$ehPost && count(array_intersect(array_keys($_GET), GDS_ACOES_GET)) > 0;
    if (($ehPost || $temAcaoGet) && !csrf_valido()) {
        if (eh_requisicao_ajax()) { responder_json(['ok' => false, 'erro' => 'Sessão expirada. Recarregue a página e tente de novo.'], 419); }
        flash('erro', 'Sessão expirada ou link inválido. Tente novamente.');
        header('Location: ' . strtok($_SERVER['REQUEST_URI'] ?? '/', '?') . (isset($_GET['empresa_id']) ? '?empresa_id=' . (int)$_GET['empresa_id'] : ''));
        exit;
    }
    // Alguém mudou alguma coisa no painel: o site em cache é refeito na próxima visita
    // (a empresa refaz só o dela; o admin, que mexe em qualquer empresa, refaz todos)
    // (o vendedor não mexe em site nenhum: não invalida o cache de ninguém)
    if (($ehPost || $temAcaoGet) && ($_SESSION['role'] ?? '') !== 'vendedor') gds_cache_invalidar(($_SESSION['role'] ?? '') === 'admin' ? 0 : (int)empresa_id_atual());
}

// Tela inicial de cada papel (login, "manter conectado" e o app abrem aqui)
function gds_painel_inicio($role) {
    return ['admin' => '/admin/index.php', 'vendedor' => '/vendedor/index.php'][$role] ?? '/empresa/index.php';
}

// Telas do painel não abrem dentro de iframe de ninguém (nem de um site da própria plataforma, que é
// a mesma origem) e uma janela aberta por um site não consegue ler a tela (COOP). O .htaccess manda
// X-Frame-Options SAMEORIGIN para tudo; frame-ancestors 'none' tem prioridade nos navegadores atuais.
function gds_cabecalhos_painel() {
    if (headers_sent()) return;
    header("Content-Security-Policy: frame-ancestors 'none'");
    header('Cross-Origin-Opener-Policy: same-origin');
    header('Cache-Control: no-store, private');
}

// Janela de tolerância quando o banco falha: 10 minutos desde a última validação bem-sucedida.
const GDS_SESSAO_TOLERANCIA_SEG = 600;
function gds_sessao_tolerancia_ok($validadaEm, $agora) {
    $validadaEm = (int)$validadaEm;
    return $validadaEm > 0 && $agora >= $validadaEm && ($agora - $validadaEm) <= GDS_SESSAO_TOLERANCIA_SEG;
}

// A sessão aberta continua valendo só enquanto o usuário existir, estiver ativo e com o mesmo papel/empresa.
// (Antes: suspender a empresa ou desativar o usuário só barrava o PRÓXIMO login.) Uma consulta por tela, pela chave primária.
function gds_sessao_ainda_valida() {
    global $pdo;
    try {
        $st = $pdo->prepare("SELECT u.ativo, u.role, u.empresa_id, e.status AS empresa_status FROM usuarios u LEFT JOIN empresas e ON e.id = u.empresa_id WHERE u.id = ?");
        $st->execute([(int)$_SESSION['usuario_id']]);
        $u = $st->fetch();
    } catch (PDOException $e) {
        // Banco instável: quem foi validado há pouco continua trabalhando (janela curta e documentada);
        // passado esse tempo sem conseguir conferir, a sessão não vale até o banco voltar (falha segura).
        if (gds_sessao_tolerancia_ok($_SESSION['gds_validada_em'] ?? 0, time())) return;
        error_log('GDS sessão: banco indisponível e validação vencida; acesso suspenso até o banco voltar');
        if (eh_requisicao_ajax()) responder_json(['ok' => false, 'erro' => 'Sistema temporariamente indisponível. Tente de novo em instantes.'], 503);
        http_response_code(503);
        header('Retry-After: 60');
        echo 'Sistema temporariamente indisponível. Tente de novo em instantes.';
        exit;
    }
    $valida = $u && pg_bool($u['ativo']) && $u['role'] === ($_SESSION['role'] ?? null)
        && (int)$u['empresa_id'] === (int)($_SESSION['empresa_id'] ?? 0)
        && ($u['role'] === 'admin' || !in_array($u['empresa_status'], ['suspenso', 'cancelado'], true));
    if ($valida) { $_SESSION['gds_validada_em'] = time(); return; }
    $uid = (int)$_SESSION['usuario_id'];
    $_SESSION = [];
    // o "manter conectado" cai junto: deste aparelho e, se o usuário saiu ou foi desativado, de todos
    gds_lembrar_esquecer(!$u || !pg_bool($u['ativo']) ? $uid : null);
    if (session_status() === PHP_SESSION_ACTIVE) { session_regenerate_id(true); }
    if (eh_requisicao_ajax()) responder_json(['ok' => false, 'erro' => 'Seu acesso foi encerrado. Entre novamente.'], 401);
    header('Location: /login.php?erro=acesso_negado');
    exit;
}

// ---------- "Manter conectado neste aparelho" (app de Android/celular; migração 55) ----------
// Cookie "seletor.validador" (HttpOnly, 30 dias). No banco: o seletor e o SHA-256 do validador.
// A cada uso o validador muda (cookie roubado e já usado deixa de valer); validador errado apaga o token.
const GDS_LEMBRAR_COOKIE = 'gds_lembrar';
const GDS_LEMBRAR_DIAS = 30;

function gds_lembrar_cookie($valor, $expira) {
    if (headers_sent()) return;
    setcookie(GDS_LEMBRAR_COOKIE, $valor, ['expires' => $expira, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax',
        'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off']);
}

function gds_lembrar_criar($usuarioId) {
    global $pdo;
    $sel = bin2hex(random_bytes(12)); $val = bin2hex(random_bytes(32));
    try {
        $pdo->prepare("INSERT INTO sessoes_lembradas (usuario_id, seletor, validador_hash, aparelho, expira_em) VALUES (?,?,?,?, NOW() + INTERVAL '" . (int)GDS_LEMBRAR_DIAS . " days')")
            ->execute([(int)$usuarioId, $sel, hash('sha256', $val), mb_substr(strip_tags((string)($_SERVER['HTTP_USER_AGENT'] ?? '')), 0, 160)]);
        // no máximo 10 aparelhos por usuário (os mais antigos saem) e limpeza dos vencidos
        $pdo->prepare("DELETE FROM sessoes_lembradas WHERE usuario_id=? AND id NOT IN (SELECT id FROM sessoes_lembradas WHERE usuario_id=? ORDER BY id DESC LIMIT 10)")->execute([(int)$usuarioId, (int)$usuarioId]);
        $pdo->exec("DELETE FROM sessoes_lembradas WHERE expira_em < NOW()");
    } catch (PDOException $e) { return false; } // tabela ainda não criada: entra só com a sessão normal
    gds_lembrar_cookie($sel . '.' . $val, time() + GDS_LEMBRAR_DIAS * 86400);
    return true;
}

// Sem sessão aberta e com o cookie válido: abre a sessão de novo (mesmas checagens do login e de gds_sessao_ainda_valida)
function gds_lembrar_restaurar() {
    global $pdo;
    if (!empty($_SESSION['usuario_id'])) return false;
    $c = (string)($_COOKIE[GDS_LEMBRAR_COOKIE] ?? '');
    if ($c === '') return false;
    if (!preg_match('/^([a-f0-9]{24})\.([a-f0-9]{64})$/', $c, $m)) { gds_lembrar_cookie('', time() - 3600); return false; }
    try {
        $st = $pdo->prepare("SELECT t.id AS token_id, t.validador_hash, u.id, u.nome, u.role, u.empresa_id, u.ativo, e.status AS empresa_status
            FROM sessoes_lembradas t JOIN usuarios u ON u.id = t.usuario_id LEFT JOIN empresas e ON e.id = u.empresa_id
            WHERE t.seletor = ? AND t.expira_em > NOW()");
        $st->execute([$m[1]]);
        $r = $st->fetch();
        if (!$r || !hash_equals($r['validador_hash'], hash('sha256', $m[2]))) {
            if ($r) $pdo->prepare("DELETE FROM sessoes_lembradas WHERE id=?")->execute([$r['token_id']]); // possível cópia do cookie
            gds_lembrar_cookie('', time() - 3600);
            return false;
        }
        $ok = pg_bool($r['ativo']) && ($r['role'] === 'admin' || !in_array($r['empresa_status'], ['suspenso', 'cancelado'], true));
        if (!$ok) { $pdo->prepare("DELETE FROM sessoes_lembradas WHERE id=?")->execute([$r['token_id']]); gds_lembrar_cookie('', time() - 3600); return false; }
        $novo = bin2hex(random_bytes(32));
        $pdo->prepare("UPDATE sessoes_lembradas SET validador_hash=?, usado_em=NOW(), expira_em=NOW() + INTERVAL '" . (int)GDS_LEMBRAR_DIAS . " days' WHERE id=?")
            ->execute([hash('sha256', $novo), $r['token_id']]);
    } catch (PDOException $e) { return false; }
    session_regenerate_id(true);
    $_SESSION['usuario_id'] = $r['id']; $_SESSION['nome'] = $r['nome']; $_SESSION['role'] = $r['role']; $_SESSION['empresa_id'] = $r['empresa_id'];
    gds_lembrar_cookie($m[1] . '.' . $novo, time() + GDS_LEMBRAR_DIAS * 86400);
    return true;
}

// Apaga o token deste aparelho; com $usuarioId > 0, todos os aparelhos do usuário (troca de senha)
function gds_lembrar_esquecer($usuarioId = null) {
    global $pdo;
    try {
        if ($usuarioId) $pdo->prepare("DELETE FROM sessoes_lembradas WHERE usuario_id=?")->execute([(int)$usuarioId]);
        $c = (string)($_COOKIE[GDS_LEMBRAR_COOKIE] ?? '');
        if (preg_match('/^([a-f0-9]{24})\./', $c, $m)) $pdo->prepare("DELETE FROM sessoes_lembradas WHERE seletor=?")->execute([$m[1]]);
    } catch (PDOException $e) {}
    if (isset($_COOKIE[GDS_LEMBRAR_COOKIE])) gds_lembrar_cookie('', time() - 3600);
}

// Só apaga os aparelhos lembrados de um usuário (sem mexer no cookie de quem está usando esta tela)
function gds_lembrar_esquecer_usuario($usuarioId) {
    global $pdo;
    try { $pdo->prepare("DELETE FROM sessoes_lembradas WHERE usuario_id=?")->execute([(int)$usuarioId]); } catch (PDOException $e) {}
}

// Erro inesperado numa tela do painel: em vez de página em branco, mostra o que houve
// (com o detalhe técnico para o administrador) e um link para o Diagnóstico.
function gds_tratar_erros_painel() {
    if (eh_requisicao_ajax()) return; // telas com fetch têm o próprio tratamento JSON
    set_exception_handler(function (Throwable $e) {
        error_log('GDS painel: ' . $e->getMessage() . ' em ' . $e->getFile() . ':' . $e->getLine());
        if (!headers_sent()) http_response_code(500);
        $admin = is_admin();
        $detalhe = $admin || (defined('APP_DEBUG') && APP_DEBUG) ? $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')' : '';
        echo '<!DOCTYPE html><html lang="pt-br"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Algo deu errado</title>'
           . '<style>body{font-family:system-ui,sans-serif;background:#0b0e1f;color:#eef0fa;display:flex;min-height:100vh;align-items:center;justify-content:center;margin:0;padding:20px}'
           . '.c{max-width:620px;background:#12162e;border:1px solid #262b52;border-radius:16px;padding:28px}code{display:block;white-space:pre-wrap;background:#0b0e1f;padding:12px;border-radius:8px;margin:12px 0;font-size:13px;color:#ffb4b4}a{color:#8ab4ff}</style></head>'
           . '<body><div class="c"><h2 style="margin-top:0">Não foi possível abrir esta tela</h2><p>Tente de novo em instantes.</p>'
           . ($detalhe ? '<code>' . htmlspecialchars($detalhe, ENT_QUOTES, 'UTF-8') . '</code><p>Abra o <a href="/admin/diagnostico.php">Diagnóstico</a> para ver o que falta (banco desatualizado, arquivo faltando…).</p>' : '')
           . '<p><a href="javascript:history.back()">← Voltar</a></p></div></body></html>';
    });
}

function usuario_logado() {
    return $_SESSION['usuario_id'] ?? null;
}

function is_admin() {
    return ($_SESSION['role'] ?? null) === 'admin';
}

function empresa_id_atual() {
    // Regra de ouro: TODA query do painel empresa deve filtrar por este id.
    // Isso garante que uma empresa NUNCA veja dados de outra.
    return $_SESSION['empresa_id'] ?? null;
}

if (!function_exists('e')) {
    function e($str) {
        // Escapa saída para evitar XSS
        return htmlspecialchars((string)($str ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

// ============================================================
// PROTEÇÃO CSRF — um token por sessão, validado em todo POST do
// painel (campo csrf_token, cabeçalho X-CSRF-Token ou ?csrf= em links de ação).
// ============================================================
function csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_campo() {
    return '<input type="hidden" name="csrf_token" value="' . csrf_token() . '">';
}

// Para links de ação: href="?excluir=3" + csrf_qs() (vira &csrf=TOKEN)
function csrf_qs() {
    return '&csrf=' . csrf_token();
}

function csrf_valido() {
    if (empty($_SESSION['csrf_token'])) return false;
    $enviado = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_GET['csrf'] ?? ''));
    return is_string($enviado) && $enviado !== '' && hash_equals($_SESSION['csrf_token'], $enviado);
}

function eh_requisicao_ajax() {
    return (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest')
        || str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json');
}

function responder_json($dados, $status = 200) {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($dados, JSON_UNESCAPED_UNICODE);
    exit;
}

// ============================================================
// MENSAGENS "FLASH" (aparecem uma vez depois de um redirect)
// ============================================================
function flash($tipo, $mensagem) {
    $_SESSION['flash'][] = ['tipo' => $tipo, 'msg' => $mensagem];
}

function flash_render() {
    $html = '';
    if (!empty($_SESSION['wa_manual']['link'])) {
        $html .= '<div class="alert alert-info alerta-wa"><span>Mensagem pronta para o cliente:</span> <em>' . e(mb_strimwidth($_SESSION['wa_manual']['texto'], 0, 140, '…')) . '</em>'
               . ' <a class="btn btn-sm btn-wa" target="_blank" rel="noopener" href="' . e($_SESSION['wa_manual']['link']) . '">' . icone('chat', 14) . ' Enviar pelo WhatsApp</a>'
               . '<small>Quer que isso seja enviado sozinho? Ative em <a href="/empresa/whatsapp.php">WhatsApp automático</a>.</small></div>';
        unset($_SESSION['wa_manual']);
    }
    foreach ($_SESSION['flash'] ?? [] as $f) {
        $html .= alerta($f['tipo'], $f['msg']);
    }
    unset($_SESSION['flash']);
    return $html;
}

function alerta($tipo, $mensagem) {
    $classes = ['sucesso' => 'alert-sucesso', 'erro' => 'alert-erro', 'info' => 'alert-info', 'aviso' => 'alert-aviso'];
    return '<div class="alert ' . ($classes[$tipo] ?? 'alert-info') . '">' . e($mensagem) . '</div>';
}

// ============================================================
// UTILITÁRIOS
// ============================================================

// "Clínica São José" -> "clinica-sao-jose" (sem acento, sem traço sobrando nas pontas)
function slugify($texto) {
    $texto = trim((string)$texto);
    if (function_exists('iconv')) {
        $conv = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $texto);
        if ($conv !== false) $texto = $conv;
    }
    $texto = strtolower($texto);
    $texto = preg_replace('/[^a-z0-9]+/', '-', $texto);
    $texto = trim($texto, '-');
    return $texto !== '' ? $texto : 'empresa';
}

// Garante que o slug ainda não existe na tabela (acrescenta -2, -3...)
function slug_unico($tabela, $base, $ignorarId = null) {
    global $pdo;
    // Nomes de pastas reais da plataforma não podem virar endereço de site (nunca abririam)
    $reservados = ['admin', 'empresa', 'vendedor', 'jarvis', 'app', 'site', 'assets', 'includes', 'config', 'sql', 'login', 'logout', 'install', 'index'];
    $slug = in_array($base, $reservados, true) ? $base . '-site' : $base;
    $base = $slug; $n = 2;
    while (true) {
        $sql = "SELECT 1 FROM $tabela WHERE slug=?" . ($ignorarId ? " AND id<>?" : "");
        $st = $pdo->prepare($sql);
        $st->execute($ignorarId ? [$slug, $ignorarId] : [$slug]);
        if (!$st->fetch()) return $slug;
        $slug = $base . '-' . $n++;
    }
}

function so_digitos($s) {
    return preg_replace('/\D/', '', (string)$s);
}

function valor_decimal($s, $padrao = 0) {
    $s = trim((string)$s);
    if ($s === '') return $padrao;
    // Aceita "1.234,56" e "1234.56"
    if (str_contains($s, ',')) { $s = str_replace('.', '', $s); $s = str_replace(',', '.', $s); }
    return is_numeric($s) ? (float)$s : $padrao;
}

function url_valida_ou_vazia($url) {
    $url = trim((string)$url);
    if ($url === '') return '';
    return preg_match('#^https?://#i', $url) && filter_var($url, FILTER_VALIDATE_URL) ? $url : '';
}

function cor_hex_valida($cor, $padrao) {
    return preg_match('/^#[0-9a-fA-F]{6}$/', (string)$cor) ? $cor : $padrao;
}

// A empresa logada tem acesso ao Estúdio IA? (plano com IA + liberado pelo admin)
function empresa_pode_usar_estudio($empresaId) {
    global $pdo;
    if (get_config('ia_estudio_empresas', '0') !== '1') return false;
    try {
        $st = $pdo->prepare("SELECT p.permite_ia FROM empresas e LEFT JOIN planos p ON p.id = e.plano_id WHERE e.id=?");
        $st->execute([$empresaId]);
        $row = $st->fetch();
        return $row && pg_bool($row['permite_ia']);
    } catch (PDOException $e) {
        return false;
    }
}

require_once __DIR__ . '/cache_pagina.php';
require_once __DIR__ . '/ui.php';
require_once __DIR__ . '/ia_helper.php';
require_once __DIR__ . '/migracoes.php';
require_once __DIR__ . '/atendimento.php';
require_once __DIR__ . '/whatsapp.php';
require_once __DIR__ . '/dominio.php';
require_once __DIR__ . '/modulos.php';
require_once __DIR__ . '/fotos.php';

// Link wa.me a partir de um telefone brasileiro (acrescenta o 55 quando vier só DDD + número)
function link_whatsapp($telefone, $mensagem = '') {
    $d = so_digitos($telefone);
    if ($d === '') return '';
    if (strlen($d) <= 11) $d = '55' . $d;
    return 'https://wa.me/' . $d . ($mensagem !== '' ? '?text=' . rawurlencode($mensagem) : '');
}
