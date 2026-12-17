<?php
// Proposta comercial pública: /site/proposta.php?t=TOKEN (gerada em Admin → Inteligência Comercial → Propostas).
// Conta as aberturas (menos as do próprio admin), deixa o lead aceitar e avisa o dono no WhatsApp (prosp_alertar).
require_once __DIR__ . '/../config/db.php';
if (session_status() === PHP_SESSION_NONE) @session_start();
if (!function_exists('e')) { function e($s) { return htmlspecialchars((string)($s ?? ''), ENT_QUOTES, 'UTF-8'); } }

$token = preg_replace('/[^a-f0-9]/', '', (string)($_GET['t'] ?? $_POST['t'] ?? ''));
$pr = false;
if (strlen($token) >= 20) {
    try { $st = $pdo->prepare("SELECT * FROM comercial_propostas WHERE token=?"); $st->execute([$token]); $pr = $st->fetch(); } catch (PDOException $ex) { $pr = false; }
}
header('X-Robots-Tag: noindex, nofollow');
if (!$pr) { http_response_code(404); header('Content-Type: text/plain; charset=utf-8'); echo 'Proposta não encontrada.'; exit; }
$c = json_decode((string)$pr['conteudo'], true) ?: [];
$emp = $c['empresa'] ?? [];
$plano = $c['plano'] ?? ['nome' => '', 'valor' => (float)$pr['valor'], 'ciclo' => 'mensal'];
$ehAdmin = ($_SESSION['role'] ?? '') === 'admin';
$alerta = preg_replace('/\D/', '', (string)(get_config('mkt_whatsapp', '') ?: get_config('prosp_whatsapp_alerta', '')));

require_once __DIR__ . '/../includes/comercial.php';
$termos = trim((string)($pr['termos'] ?? '')) ?: com_termos($plano);
$erroAceite = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && ($_POST['aceitar'] ?? '') === '1' && !$pr['aceita_em']) {
    $nomeAc = mb_substr(trim(strip_tags((string)($_POST['nome'] ?? ''))), 0, 120);
    $docAc = preg_replace('/\D/', '', (string)($_POST['doc'] ?? ''));
    if (mb_strlen($nomeAc) < 5 || !preg_match('/\S+\s+\S+/u', $nomeAc)) $erroAceite = 'Escreva o seu nome completo para aceitar.';
    elseif (empty($_POST['concordo'])) $erroAceite = 'Marque que leu e concorda com os termos.';
    elseif ($docAc !== '' && !in_array(strlen($docAc), [11, 14], true)) $erroAceite = 'CPF ou CNPJ incompleto (deixe em branco se preferir).';
}
if ($erroAceite === '' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && ($_POST['aceitar'] ?? '') === '1' && !$pr['aceita_em']) {
    try {
        $pdo->prepare("UPDATE comercial_propostas SET aceita_em=NOW(), aceite_nome=?, aceite_doc=?, aceite_ip=?, aceite_agente=?, termos=? WHERE id=? AND aceita_em IS NULL")
            ->execute([$nomeAc, $docAc ?: null, mb_substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45), mb_substr(strip_tags((string)($_SERVER['HTTP_USER_AGENT'] ?? '')), 0, 200), $termos, $pr['id']]);
    } catch (PDOException $ex) { // migração 56 ainda não aplicada: registra só o aceite
        $pdo->prepare("UPDATE comercial_propostas SET aceita_em=NOW() WHERE id=? AND aceita_em IS NULL")->execute([$pr['id']]);
    }
    if ($pr['prospect_id']) {
        try { $pdo->prepare("UPDATE prospects SET status='negociando' WHERE id=? AND COALESCE(status,'novo') NOT IN ('cliente')")->execute([$pr['prospect_id']]); } catch (PDOException $ex) {}
    }
    try {
        require_once __DIR__ . '/../includes/whatsapp.php';
        require_once __DIR__ . '/../includes/prospeccao.php';
        prosp_alertar('✅ Proposta ACEITA por ' . $nomeAc . ': ' . ($emp['nome'] ?? $pr['titulo']) . ' — plano ' . $plano['nome'] . '.'
            . (!empty($c['rapida']) ? ' O site entra no ar agora, com o teste grátis.' : ' O Jarvis deixou o fechamento na sua fila de aprovação.'));
    } catch (Throwable $ex) { error_log('GDS proposta aceite: ' . $ex->getMessage()); }
    // Proposta rápida (sistema de fechamento): o site entra no ar sozinho, depois de responder ao visitante
    if (!empty($c['rapida']) && $pr['prospect_id']) {
        $propId = (int)$pr['id'];
        register_shutdown_function(function () use ($propId) {
            ignore_user_abort(true); @set_time_limit(120);
            if (function_exists('fastcgi_finish_request')) fastcgi_finish_request(); elseif (function_exists('litespeed_finish_request')) litespeed_finish_request();
            try { require_once __DIR__ . '/../includes/prospeccao_fechamento.php'; pf_ativar_teste($propId); }
            catch (Throwable $ex) { error_log('GDS ativar teste: ' . mb_substr($ex->getMessage(), 0, 200)); } // o cron tenta de novo (pf_teste_rotina)
        });
    }
    header('Location: proposta.php?t=' . $token . '&ok=1', true, 303); exit;
}
if (!$ehAdmin) {
    try { $pdo->prepare("UPDATE comercial_propostas SET vistas = COALESCE(vistas,0) + 1, vista_em = NOW() WHERE id=?")->execute([$pr['id']]); } catch (PDOException $ex) {}
}
$valor = 'R$ ' . number_format((float)$plano['valor'], 2, ',', '.');
$criacao = isset($c['criacao']) ? (float)$c['criacao'] : null;
$testeDias = (int)($c['teste_dias'] ?? 0);
$ciclo = ($plano['ciclo'] ?? '') === 'anual' ? 'por ano' : 'por mês';
$aceita = (bool)$pr['aceita_em'] || isset($_GET['ok']);
$waLink = $alerta ? 'https://wa.me/' . (strlen($alerta) <= 11 ? '55' : '') . $alerta . '?text=' . rawurlencode('Olá! Vi a proposta para ' . ($emp['nome'] ?? '') . ' e tenho uma dúvida.') : '';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= e(mb_strimwidth($pr['titulo'], 0, 66, '…')) ?></title>
<meta name="description" content="Proposta de site profissional com agendamento, pedidos e WhatsApp automático para <?= e($emp['nome'] ?? 'a sua empresa') ?>.">
<meta name="theme-color" content="#3b4bdb">
<style>
:root{--c:#3b4bdb;--c2:#7c3aed;--fg:#14161c;--mute:#4a5060;--bg:#f4f5fa;--card:#fff;--linha:#e2e5ee;--ok:#0f7a4a}
@media (prefers-color-scheme:dark){:root{--fg:#eef0f6;--mute:#b3b9c8;--bg:#0f1117;--card:#181b24;--linha:#2a2f3c;--ok:#5fe0a5;--c:#8b98ff}}
*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--fg);font:16px/1.6 system-ui,-apple-system,"Segoe UI",sans-serif}
.in{max-width:820px;margin:0 auto;padding:0 18px}
header{background:linear-gradient(135deg,#2a37b8,#6d28d9);color:#fff;padding:44px 0 72px}
header p{color:#e6e8ff;margin:0}header h1{font-size:clamp(26px,5.4vw,40px);line-height:1.15;margin:10px 0 12px;text-wrap:balance}
.selos{display:flex;flex-wrap:wrap;gap:8px;margin-top:16px}.selos span{background:rgba(255,255,255,.16);border:1px solid rgba(255,255,255,.28);border-radius:999px;padding:5px 12px;font-size:14px}
main{margin-top:-44px;padding-bottom:64px}
.card{background:var(--card);border:1px solid var(--linha);border-radius:18px;padding:24px;margin-bottom:16px;box-shadow:0 8px 30px rgba(20,22,40,.06)}
h2{font-size:20px;margin:0 0 10px}p{margin:0 0 10px;color:var(--mute)}
ul.ent{list-style:none;padding:0;margin:0;display:grid;gap:10px}ul.ent li{display:grid;grid-template-columns:26px 1fr;gap:8px;color:var(--fg)}
ul.ent li::before{content:"✓";display:grid;place-items:center;width:24px;height:24px;border-radius:50%;background:rgba(59,75,219,.12);color:var(--c);font-weight:700;font-size:14px}
ol.passos{margin:0;padding-left:22px;display:grid;gap:8px;color:var(--fg)}
.preco{display:grid;gap:4px;text-align:center;border:2px solid var(--c);}
.termos{color:var(--fg);font-size:15px;line-height:1.65}.assin{margin-top:12px;color:var(--ok);font-weight:600}
.aceite{display:grid;gap:6px;text-align:left;max-width:440px;margin:14px auto 4px;width:100%}
.aceite label{font-size:14px;font-weight:600;color:var(--fg)}
.aceite input:not([type=checkbox]){min-height:48px;padding:10px 14px;border-radius:12px;border:1px solid var(--linha);background:var(--bg);color:var(--fg);font:inherit}
.aceite input:focus-visible{outline:3px solid var(--c);outline-offset:2px}
.aceite .conc{display:flex;gap:10px;align-items:flex-start;font-weight:500;margin:6px 0 8px;min-height:44px;cursor:pointer}
.aceite .conc input{width:22px;height:22px;flex:none;margin-top:2px;accent-color:var(--c)}
.aceite .erro{color:#b42318;font-weight:600;margin:0}@media (prefers-color-scheme:dark){.aceite .erro{color:#ff8a80}}
.preco .teste{color:var(--fg);background:rgba(15,122,74,.08);border-radius:12px;padding:10px 12px;margin:10px 0 0}.preco a{color:var(--c);font-weight:600}
.preco strong{font-size:clamp(34px,8vw,48px);line-height:1.1;font-variant-numeric:tabular-nums}.preco small{color:var(--mute);font-size:15px}
.btn{display:inline-flex;align-items:center;justify-content:center;min-height:52px;padding:0 26px;border-radius:999px;border:0;background:var(--c);color:#fff;font:inherit;font-weight:700;font-size:17px;text-decoration:none;cursor:pointer;width:100%;margin-top:10px}
@media (prefers-color-scheme:dark){.btn{background:#4f5cf0}}
.btn.sec{background:transparent;color:var(--fg);border:1px solid var(--linha)}
.btn:focus-visible,a:focus-visible{outline:3px solid var(--c2);outline-offset:3px}
.ok{border-color:var(--ok);text-align:center}.ok strong{color:var(--ok);font-size:20px;display:block;margin-bottom:4px}
footer{text-align:center;color:var(--mute);font-size:14px;padding-bottom:30px}
@media (prefers-reduced-motion:no-preference){.card{animation:sobe .45s ease both}@keyframes sobe{from{transform:translateY(12px)}}}
</style></head>
<body>
<header><div class="in">
    <p>Proposta para <strong><?= e($emp['nome'] ?? '') ?></strong></p>
    <h1><?= e($pr['titulo']) ?></h1>
    <div class="selos">
        <?php if (!empty($emp['nota'])): ?><span>★ <?= e(number_format((float)$emp['nota'], 1, ',', '')) ?> no Google · <?= (int)($emp['avaliacoes'] ?? 0) ?> avaliações</span><?php endif; ?>
        <?php if (!empty($emp['categoria'])): ?><span><?= e($emp['categoria']) ?><?= !empty($emp['cidade']) ? ' · ' . e($emp['cidade']) : '' ?></span><?php endif; ?>
        <span><?= !empty($emp['tem_site']) ? 'Site atual' . (isset($c['nota_site']) && $c['nota_site'] !== null ? ': nota ' . (int)$c['nota_site'] . '/100' : '') : 'Ainda sem site próprio' ?></span>
    </div>
</div></header>
<main><div class="in">
<?php if ($aceita): ?>
    <section class="card ok" aria-live="polite"><strong>Proposta aceita! 🎉</strong><p><?= !empty($c['rapida']) ? 'O seu site está entrando no ar agora. Em alguns minutos o endereço e o acesso ao painel chegam no seu WhatsApp.' . ($testeDias > 0 ? ' São ' . $testeDias . ' dias para usar sem pagar.' : '') : 'Recebemos o seu aceite e vamos chamar você no WhatsApp para começar.' ?></p></section>
<?php endif; ?>
<?php if (!empty($c['diagnostico'])): ?><section class="card"><h2>O que vimos hoje</h2><p><?= nl2br(e($c['diagnostico'])) ?></p></section><?php endif; ?>
<?php if (!empty($c['solucao'])): ?><section class="card"><h2>O que vamos fazer</h2><p><?= nl2br(e($c['solucao'])) ?></p>
    <?php if (!empty($c['entregas'])): ?><ul class="ent"><?php foreach ($c['entregas'] as $x): ?><li><?= e($x) ?></li><?php endforeach; ?></ul><?php endif; ?></section><?php endif; ?>
<?php if (!empty($c['como_funciona'])): ?><section class="card"><h2>Como funciona</h2><ol class="passos"><?php foreach ($c['como_funciona'] as $x): ?><li><?= e($x) ?></li><?php endforeach; ?></ol></section><?php endif; ?>
<section class="card" aria-labelledby="t-termos"><h2 id="t-termos">Termos do serviço</h2><div class="termos"><?= nl2br(e($termos)) ?></div>
    <?php if (!empty($pr['aceita_em']) && !empty($pr['aceite_nome'])): ?><p class="assin">Aceito por <?= e($pr['aceite_nome']) ?> em <?= e(date('d/m/Y', strtotime($pr['aceita_em'])) . ' às ' . date('H:i', strtotime($pr['aceita_em']))) ?>.</p><?php endif; ?></section>
<section class="card preco" aria-labelledby="t-inv">
    <h2 id="t-inv">Investimento<?= trim((string)($plano['nome'] ?? '')) !== '' ? ' — plano ' . e($plano['nome']) : '' ?></h2>
    <?php if ($criacao !== null && $criacao > 0): ?><small>Criação do site</small><strong><?= e('R$ ' . number_format($criacao, 2, ',', '.')) ?></strong><small>uma vez · depois <b><?= e($valor) ?></b> <?= e($ciclo) ?></small>
    <?php else: ?><strong><?= e($valor) ?></strong><small><?= e($ciclo) ?></small><?php endif; ?>
    <?php if ($testeDias > 0): ?><p class="teste"><b><?= $testeDias ?> dias grátis com o site no ar.</b> Gostou? Paga pelo link. Não gostou? É só avisar e ele sai do ar, sem custo.</p><?php endif; ?>
    <?php if (!empty($c['previa'])): ?><p><a href="<?= e($c['previa']) ?>" target="_blank" rel="noopener">Ver de novo a demonstração do seu site</a></p><?php endif; ?>
    <?php if (!empty($c['proximo_passo'])): ?><p style="margin-top:8px"><?= e($c['proximo_passo']) ?></p><?php endif; ?>
    <?php if (!$aceita): ?>
    <form method="post" class="aceite" id="aceite"><input type="hidden" name="t" value="<?= e($token) ?>"><input type="hidden" name="aceitar" value="1">
        <?php if ($erroAceite): ?><p class="erro" role="alert"><?= e($erroAceite) ?></p><?php endif; ?>
        <label for="ac-nome">Seu nome completo</label><input id="ac-nome" name="nome" required minlength="5" maxlength="120" autocomplete="name" value="<?= e($_POST['nome'] ?? '') ?>">
        <label for="ac-doc">CPF ou CNPJ (opcional)</label><input id="ac-doc" name="doc" inputmode="numeric" maxlength="18" autocomplete="off" value="<?= e($_POST['doc'] ?? '') ?>">
        <label class="conc"><input type="checkbox" name="concordo" value="1" required> Li e concordo com os termos do serviço</label>
        <button class="btn" type="submit">Aceitar a proposta</button></form>
    <?php endif; ?>
    <?php if ($waLink): ?><a class="btn sec" href="<?= e($waLink) ?>" target="_blank" rel="noopener">Tirar uma dúvida no WhatsApp</a><?php endif; ?>
</section>
</div></main>
<footer>Proposta feita em <?= e(date('d/m/Y', strtotime($pr['criado_em']))) ?> · GDS Gestor de Sites</footer>
</body></html>
