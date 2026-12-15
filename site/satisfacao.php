<?php
// ============================================================
// PESQUISA DE SATISFAÇÃO: /site/satisfacao.php?t=CÓDIGO   (demonstração: ?demo=1, não grava nada)
// O dono da empresa cliente do GDS responde de 0 a 10 + comentário. O código secreto (24 hex) é a autenticação,
// vale para uma resposta só. Página do GDS (sem conteúdo da empresa além do nome, escapado).
// ============================================================
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/migracoes.php';
require_once __DIR__ . '/../includes/satisfacao.php';
gds_garantir_schema();
if (!function_exists('e')) { function e($s) { return htmlspecialchars((string)($s ?? ''), ENT_QUOTES, 'UTF-8'); } }
header('X-Robots-Tag: noindex');
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');   // o código vai na URL: não vaza para links externos
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");

$demo = isset($_GET['demo']);
$t = (string)($_GET['t'] ?? '');
$conv = $demo ? ['nome' => 'Barbearia Exemplo', 'respondido_em' => null] : (sat_pronto() ? sat_convite($t) : null);
if (!$conv) { http_response_code(404); echo '<!DOCTYPE html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Link inválido</title><p style="font-family:system-ui;padding:40px;text-align:center">Este link de pesquisa não existe ou expirou.</p>'; exit; }
$marca = get_config('mkt_marca', '') ?: 'GDS Sites';
$erro = ''; $ok = false;
$ja = !empty($conv['respondido_em']);
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$ja) {
    if (!empty($_POST['site_url_confirm'])) { $ok = true; }   // robô: finge sucesso e não grava
    elseif ($demo) { $ok = isset($_POST['nota']) && is_numeric($_POST['nota']); if (!$ok) $erro = 'Escolha uma nota de 0 a 10.'; }
    else {
        $r = sat_responder($t, $_POST['nota'] ?? '', (string)($_POST['comentario'] ?? ''));
        $ok = $r['ok']; if (!$ok) $erro = $r['erro'];
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Sua opinião sobre o <?= e($marca) ?></title>
<style>
:root { --cor: #2563eb; --bg: #f6f7fb; --card: #fff; --txt: #161827; --dim: #555a6e; --borda: #dfe2ec; }
@media (prefers-color-scheme: dark) { :root { --cor: #60a5fa; --bg: #0c0e1a; --card: #151830; --txt: #eef0fa; --dim: #a7abc3; --borda: #272b4b; } }
* { box-sizing: border-box; }
body { margin: 0; background: var(--bg); color: var(--txt); font: 16px/1.55 system-ui, -apple-system, "Segoe UI", sans-serif; }
main { max-width: 560px; margin: 0 auto; padding: 28px 16px 48px; }
h1 { font-size: clamp(24px, 6.5vw, 32px); line-height: 1.15; margin: 8px 0 10px; letter-spacing: -.02em; }
.sub { color: var(--dim); margin: 0 0 20px; }
.demo { background: #fef3c7; color: #713f12; border: 1px solid #f59e0b; padding: 10px 14px; border-radius: 12px; margin-bottom: 14px; font-size: 14px; }
form { background: var(--card); border: 1px solid var(--borda); border-radius: 18px; padding: 18px; display: grid; gap: 12px; }
fieldset { border: 0; padding: 0; margin: 0; }
legend { font-weight: 700; margin-bottom: 10px; }
.notas { display: grid; grid-template-columns: repeat(6, 1fr); gap: 8px; }
@media (min-width: 480px) { .notas { grid-template-columns: repeat(11, 1fr); } }
.notas label { position: relative; }
.notas input { position: absolute; opacity: 0; inset: 0; }
.notas span { display: grid; place-items: center; min-height: 44px; border: 1px solid var(--borda); border-radius: 10px; font-weight: 700; background: var(--bg); cursor: pointer; }
.notas input:checked + span { background: var(--cor); color: #fff; border-color: var(--cor); }
.notas input:focus-visible + span { outline: 3px solid var(--cor); outline-offset: 2px; }
.escala { display: flex; justify-content: space-between; color: var(--dim); font-size: 13px; margin-top: 6px; }
label.c { font-weight: 600; font-size: 14px; }
textarea { width: 100%; min-height: 96px; padding: 12px 14px; border-radius: 12px; border: 1px solid var(--borda); background: var(--bg); color: var(--txt); font: inherit; }
button { min-height: 48px; padding: 12px; border: 0; border-radius: 12px; background: var(--cor); color: #fff; font: 800 16px system-ui, sans-serif; cursor: pointer; }
@media (prefers-color-scheme: dark) { button, .notas input:checked + span { color: #0c0e1a; } }
.ok, .erro { padding: 16px; border-radius: 14px; } .ok { background: rgba(34,197,94,.12); border: 1px solid rgba(34,197,94,.45); } .erro { background: rgba(239,68,68,.1); border: 1px solid rgba(239,68,68,.4); }
.hp { position: absolute; left: -9999px; }
</style>
</head>
<body>
<main>
    <?php if ($demo): ?><p class="demo" role="note"><strong>Demonstração.</strong> Nada do que for respondido aqui é gravado. A pesquisa só chega aos clientes depois que o admin ligar em Relatórios.</p><?php endif; ?>
    <h1>De 0 a 10, quanto você recomendaria o <?= e($marca) ?> para outro negócio?</h1>
    <p class="sub">Pergunta rápida para a <?= e($conv['nome']) ?>. Sua resposta vai direto para a equipe e nos ajuda a melhorar o seu site.</p>
    <?php if ($ok): ?>
        <div class="ok" role="status"><b>Obrigado! 🙌</b><br>Recebemos a sua resposta<?= $demo ? ' (demonstração: não foi gravada)' : '' ?>.</div>
    <?php elseif ($ja): ?>
        <div class="ok" role="status">Esta pesquisa já foi respondida. Obrigado!</div>
    <?php else: ?>
        <?php if ($erro): ?><p class="erro" role="alert"><?= e($erro) ?></p><?php endif; ?>
        <form method="post">
            <fieldset>
                <legend>Sua nota</legend>
                <div class="notas">
                    <?php for ($i = 0; $i <= 10; $i++): ?><label><input type="radio" name="nota" value="<?= $i ?>" required <?= (string)($_POST['nota'] ?? '') === (string)$i ? 'checked' : '' ?>><span><?= $i ?></span></label><?php endfor; ?>
                </div>
                <div class="escala" aria-hidden="true"><span>Não recomendaria</span><span>Com certeza</span></div>
            </fieldset>
            <label class="c" for="comentario">O que podemos melhorar? (opcional)</label>
            <textarea id="comentario" name="comentario" maxlength="500"><?= e($_POST['comentario'] ?? '') ?></textarea>
            <input class="hp" name="site_url_confirm" tabindex="-1" autocomplete="off" aria-hidden="true">
            <button type="submit">Enviar resposta</button>
        </form>
    <?php endif; ?>
</main>
</body>
</html>
