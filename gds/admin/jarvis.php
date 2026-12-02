<?php
// ============================================================
// JARVIS (Admin → Jarvis) — etapa 1: núcleo HUD, conversa (texto e voz do navegador),
// comandos do negócio sem IA, memória, histórico e ajustes. Regras em includes/jarvis.php.
// ============================================================
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/jarvis.php';
require_once __DIR__ . '/../includes/jarvis_radar.php';
require_once __DIR__ . '/../includes/jarvis_roteiros.php';
require_once __DIR__ . '/../includes/jarvis_acoes.php';
require_once __DIR__ . '/../includes/jarvis_resultados.php';
require_once __DIR__ . '/../includes/jarvis_concorrentes.php';
exigir_login('admin');
gds_garantir_schema();
$pronto = (bool)$pdo->query("SELECT to_regclass('public.jarvis_mensagens') IS NOT NULL")->fetchColumn();

if ($pronto && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['acao'])) {
    try {
        switch ($_POST['acao']) {
            case 'falar':
                session_write_close(); @set_time_limit(60);
                $r = jarvis_responder((string)($_POST['texto'] ?? ''), ($_POST['voz'] ?? '') === '1');
                if (!empty($r['cartoes'])) foreach ($r['cartoes'] as &$c) foreach ($c['itens'] as &$i) $i['link'] = jarvis_link_seguro($i['link'] ?? '');
                unset($c, $i);
                $r['uso_ia'] = jarvis_uso_hoje();
                responder_json($r);
            case 'numeros':
                $n = jarvis_numeros(); unset($n['_saude'], $n['_prev']);
                responder_json(['ok' => true] + $n);
            case 'radar_atualizar':
                session_write_close(); @set_time_limit(90);
                $c = jarvis_radar_coletar();
                responder_json($c + ['resumo' => jarvis_radar_resumo()]);
            case 'roteiro_criar':
                session_write_close(); @set_time_limit(120);
                $r = jarvis_roteiro_criar((string)($_POST['tema'] ?? ''), (string)($_POST['formato'] ?? 'reels'), (string)($_POST['duracao'] ?? '30-60'), !empty($_POST['usar_ia']), (int)($_POST['trend_id'] ?? 0) ?: null);
                if (session_status() !== PHP_SESSION_ACTIVE) session_start();
                flash($r['ok'] ? 'sucesso' : 'erro', $r['ok'] ? 'Roteiro #' . $r['id'] . ' criado ' . ($r['fonte'] === 'ia' ? 'com IA' : 'por modelo (sem IA)') . '.' : $r['erro']);
                header('Location: jarvis.php?aba=roteiros' . ($r['ok'] ? '#r' . $r['id'] : '')); exit;
            case 'roteiro_aprovar':
                $r = jarvis_roteiro_aprovar((int)($_POST['id'] ?? 0));
                flash($r['ok'] ? 'sucesso' : 'erro', $r['ok'] ? 'Aprovado! Entrou pronto no plano de marketing "Roteiros do Jarvis" para ' . date('d/m', strtotime($r['data'])) . ' às 19h.' : $r['erro']);
                header('Location: jarvis.php?aba=roteiros'); exit;
            case 'roteiro_recusar':
                jarvis_roteiro_recusar((int)($_POST['id'] ?? 0));
                flash('sucesso', 'Roteiro recusado. Vou levar isso em conta.');
                header('Location: jarvis.php?aba=roteiros'); exit;
            case 'roteiro_melhorar':
                session_write_close(); @set_time_limit(120);
                $r = jarvis_roteiro_melhorar((int)($_POST['id'] ?? 0));
                if (session_status() !== PHP_SESSION_ACTIVE) session_start();
                flash($r['ok'] ? 'sucesso' : 'erro', $r['ok'] ? 'Roteiro melhorado com IA.' : $r['erro']);
                header('Location: jarvis.php?aba=roteiros#r' . (int)($_POST['id'] ?? 0)); exit;
            case 'acoes_gerar':
                $n = jarvis_acoes_gerar();
                flash('sucesso', $n ? "$n nova(s) sugestão(ões)." : 'Nenhuma sugestão nova agora.');
                header('Location: jarvis.php?aba=aprovacoes'); exit;
            case 'acao_aprovar':
                $r = jarvis_acao_aprovar((int)($_POST['id'] ?? 0), isset($_POST['mensagem']) ? (string)$_POST['mensagem'] : null);
                flash($r['ok'] ? 'sucesso' : 'erro', $r['ok'] ? ($r['status'] === 'executada' ? 'Enviado no WhatsApp.' : 'Pronto! O WhatsApp da plataforma não está configurado: toque em "Abrir no WhatsApp" na lista de feitas.') : $r['erro']);
                header('Location: jarvis.php?aba=aprovacoes'); exit;
            case 'acao_recusar':
                jarvis_acao_recusar((int)($_POST['id'] ?? 0));
                flash('sucesso', 'Sugestão recusada.');
                header('Location: jarvis.php?aba=aprovacoes'); exit;
            case 'conc_adicionar':
                $r = jc_adicionar($_POST['nome'] ?? '', $_POST['site'] ?? '', $_POST['instagram'] ?? '');
                flash($r['ok'] ? 'sucesso' : 'erro', $r['ok'] ? 'Concorrente cadastrado. Faço a primeira leitura agora.' : $r['erro']);
                if ($r['ok']) { foreach (jc_lista() as $c) if ((int)$c['id'] === $r['id']) { @set_time_limit(60); jc_verificar($c); } }
                header('Location: jarvis.php?aba=concorrentes'); exit;
            case 'conc_verificar':
                session_write_close(); @set_time_limit(180);
                $rel = jarvis_concorrentes_verificar_todos();
                if (session_status() !== PHP_SESSION_ACTIVE) session_start();
                flash('sucesso', $rel ? count($rel) . ' concorrente(s) com mudança.' : 'Nenhuma mudança desde a última leitura.');
                header('Location: jarvis.php?aba=concorrentes'); exit;
            case 'conc_remover':
                jc_remover((int)($_POST['id'] ?? 0));
                flash('sucesso', 'Concorrente removido.');
                header('Location: jarvis.php?aba=concorrentes'); exit;
            case 'ajustes':
                jarvis_perfil_salvar($_POST);
                $yt = trim((string)($_POST['jarvis_youtube_key'] ?? ''));
                if (isset($_POST['limpar_youtube'])) set_config('jarvis_youtube_key', '');
                elseif ($yt !== '' && preg_match('/^[A-Za-z0-9_\-]{20,60}$/', $yt)) set_config('jarvis_youtube_key', $yt);
                flash('sucesso', 'Ajustes do assistente salvos.');
                header('Location: jarvis.php?aba=ajustes'); exit;
            case 'esquecer':
                $pdo->prepare("DELETE FROM jarvis_memoria WHERE id=?")->execute([(int)($_POST['id'] ?? 0)]);
                jarvis_registrar('memoria', 'Apagou um item da memória.');
                header('Location: jarvis.php?aba=memoria'); exit;
            case 'lembrar':
                jarvis_lembrar((string)($_POST['texto'] ?? ''), in_array($_POST['tipo'] ?? '', ['fato', 'preferencia', 'regra'], true) ? $_POST['tipo'] : 'fato');
                header('Location: jarvis.php?aba=memoria'); exit;
            case 'limpar_conversa':
                $pdo->exec("DELETE FROM jarvis_mensagens");
                jarvis_registrar('conversa', 'Conversa apagada pelo dono.');
                header('Location: jarvis.php'); exit;
        }
        responder_json(['ok' => false, 'erro' => 'Ação desconhecida.'], 400);
    } catch (Throwable $e) {
        error_log('GDS jarvis: ' . $e->getMessage());
        responder_json(['ok' => false, 'erro' => 'Falha no servidor. Tente de novo.'], 500);
    }
}

$aba = in_array($_GET['aba'] ?? '', ['conversa', 'aprovacoes', 'radar', 'roteiros', 'resultados', 'concorrentes', 'memoria', 'ajustes'], true) ? $_GET['aba'] : 'conversa';
$p = jarvis_perfil();
$n = $pronto ? jarvis_numeros() : [];
$conversa = $pronto ? jarvis_conversa(40) : [];
$iaOk = $pronto && jarvis_ia_disponivel();
$cfgJs = ['nome' => $p['nome'], 'tratamento' => $p['tratamento'], 'voz' => (bool)$p['voz'], 'voz_sempre' => (bool)$p['voz_sempre'], 'velocidade' => (float)$p['velocidade']];
$hud = $n ? [
    ['Recorrente', jarvis_dinheiro($n['mrr']), 'por mês'], ['Recebido', jarvis_dinheiro($n['receita_mes']), 'este mês'],
    ['Leads quentes', $n['leads_quentes'], 'para chamar'], ['Atrasado', jarvis_dinheiro($n['atrasadas_valor']), $n['atrasadas'] . ' cobrança(s)'],
    ['Em risco', $n['risco_alto'], 'cliente(s)'], ['Rascunhos', $n['rascunhos'], 'site(s) parados'],
] : [];
?>
<!DOCTYPE html>
<html lang="pt-br">
<head><?= painel_head($p['nome'] . ' · Assistente') ?>
<style>
.jv { --jv-c: #5ee7ff; --jv-c2: #3b82f6; --jv-fundo: #070b18; --jv-linha: rgba(94,231,255,.22); }
.jv-abas { display: flex; gap: 6px; flex-wrap: wrap; margin-bottom: 16px; }
.jv-abas a { padding: 9px 14px; border-radius: 999px; border: 1px solid var(--border); background: var(--surface); color: var(--text); text-decoration: none; font-weight: 600; font-size: 14px; min-height: 40px; display: inline-flex; align-items: center; }
.jv-abas a[aria-current] { border-color: var(--jv-c); box-shadow: 0 0 0 1px var(--jv-c) inset; background: rgba(94,231,255,.08); }
.jv-grade { display: grid; grid-template-columns: 340px minmax(0, 1fr); gap: 16px; align-items: start; }
@media (max-width: 1000px) { .jv-grade { grid-template-columns: minmax(0, 1fr); } }
.jv-nucleo, .jv-chat, .jv-bloco { background: radial-gradient(120% 80% at 50% 0%, rgba(59,130,246,.14), transparent 60%), var(--jv-fundo); border: 1px solid var(--jv-linha); border-radius: 18px; padding: 18px; min-width: 0; }
.jv-nucleo { display: grid; gap: 14px; justify-items: center; text-align: center; position: sticky; top: 12px; }
@media (max-width: 1000px) { .jv-nucleo { position: static; } }
.jv-anel { position: relative; width: 190px; aspect-ratio: 1; display: grid; place-items: center; }
.jv-anel i { position: absolute; inset: 0; border-radius: 50%; border: 2px solid transparent; }
.jv-anel .a1 { border-top-color: var(--jv-c); border-right-color: rgba(94,231,255,.35); }
.jv-anel .a2 { inset: 16px; border-bottom-color: var(--jv-c2); border-left-color: rgba(59,130,246,.35); }
.jv-anel .a3 { inset: 34px; border: 1px dashed rgba(94,231,255,.35); }
.jv-anel b { width: 74px; aspect-ratio: 1; border-radius: 50%; background: radial-gradient(circle, #e7fbff 0%, var(--jv-c) 35%, rgba(59,130,246,.35) 70%, transparent 72%); box-shadow: 0 0 40px rgba(94,231,255,.55); }
@media (prefers-reduced-motion: no-preference) {
  .jv-anel .a1 { animation: jvGira 9s linear infinite; } .jv-anel .a2 { animation: jvGira 14s linear infinite reverse; } .jv-anel .a3 { animation: jvGira 30s linear infinite; }
  .jv-anel b { animation: jvPulsa 3.2s ease-in-out infinite; }
  .jv-anel.ativo .a1 { animation-duration: 1.6s; } .jv-anel.ativo .a2 { animation-duration: 2.4s; } .jv-anel.ativo b { animation-duration: .7s; }
  @keyframes jvGira { to { transform: rotate(360deg); } } @keyframes jvPulsa { 50% { transform: scale(1.08); box-shadow: 0 0 70px rgba(94,231,255,.8); } }
}
.jv-nome { font: 700 22px/1.1 ui-monospace, SFMono-Regular, Menlo, monospace; letter-spacing: .18em; color: #e7fbff; margin: 0; }
.jv-estado { font-size: 13px; color: #a9c7d6; display: flex; gap: 8px; align-items: center; justify-content: center; flex-wrap: wrap; }
.jv-ponto { width: 8px; height: 8px; border-radius: 50%; background: #34d399; box-shadow: 0 0 10px #34d399; display: inline-block; }
.jv-hud { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; width: 100%; }
.jv-hud div { border: 1px solid var(--jv-linha); border-radius: 12px; padding: 10px; text-align: left; background: rgba(7,11,24,.6); }
.jv-hud small { display: block; font-size: 11px; color: #a9c7d6; text-transform: none; }
.jv-hud strong { display: block; font: 700 17px/1.2 ui-monospace, SFMono-Regular, Menlo, monospace; color: #e7fbff; font-variant-numeric: tabular-nums; overflow-wrap: anywhere; }
.jv-hud span { font-size: 11px; color: #8fb3c4; }
.jv-chat { display: grid; grid-template-columns: minmax(0, 1fr); grid-template-rows: minmax(0, 1fr) auto; height: min(78vh, 760px); gap: 12px; padding: 0; overflow: hidden; }
.jv-msgs { overflow-y: auto; padding: 18px; display: flex; flex-direction: column; gap: 10px; scroll-behavior: smooth; }
.jv-m { max-width: 86%; padding: 11px 14px; border-radius: 14px; font-size: 15px; line-height: 1.5; white-space: pre-wrap; overflow-wrap: anywhere; }
.jv-m.dono { align-self: flex-end; background: rgba(59,130,246,.22); border: 1px solid rgba(59,130,246,.45); color: #eef4ff; }
.jv-m.jarvis { align-self: flex-start; background: rgba(94,231,255,.07); border: 1px solid var(--jv-linha); color: #e7fbff; }
.jv-m .fonte { display: block; font-size: 11px; color: #8fb3c4; margin-top: 6px; }
.jv-card { margin-top: 10px; border-top: 1px solid var(--jv-linha); padding-top: 8px; }
.jv-card b { display: block; font-size: 12px; color: var(--jv-c); letter-spacing: .04em; margin-bottom: 4px; }
.jv-card ul { margin: 0; padding-left: 16px; display: grid; gap: 4px; white-space: normal; } .jv-card a { color: #bfeeff; }
.jv-entrada { border-top: 1px solid var(--jv-linha); padding: 12px; display: grid; gap: 10px; background: rgba(7,11,24,.85); }
.jv-chips { display: flex; gap: 6px; overflow-x: auto; padding-bottom: 2px; }
.jv-chips button { flex: none; border: 1px solid var(--jv-linha); background: transparent; color: #cfefff; border-radius: 999px; padding: 7px 12px; font: inherit; font-size: 13px; cursor: pointer; min-height: 36px; }
.jv-linha { display: flex; gap: 8px; }
.jv-linha input { flex: 1; min-width: 0; background: #0b1226; color: #eef4ff; border: 1px solid var(--jv-linha); border-radius: 12px; padding: 12px 14px; font: inherit; font-size: 15px; min-height: 48px; }
.jv-linha input:focus { outline: none; border-color: var(--jv-c); box-shadow: 0 0 0 3px rgba(94,231,255,.2); }
.jv-bt { min-width: 48px; min-height: 48px; border-radius: 12px; border: 1px solid var(--jv-linha); background: rgba(94,231,255,.1); color: #e7fbff; font: inherit; font-weight: 700; cursor: pointer; padding: 0 14px; }
.jv-bt.mic[aria-pressed="true"] { background: #ef4444; border-color: #ef4444; }
.jv-bt:focus-visible, .jv-chips button:focus-visible, .jv-abas a:focus-visible { outline: 3px solid var(--jv-c); outline-offset: 2px; }
.jv-bt:disabled { opacity: .5; }
.jv-bloco h2 { margin: 0 0 6px; font-size: 18px; color: #e7fbff; } .jv-bloco p { color: #a9c7d6; margin: 0 0 12px; }
.jv-form { display: grid; gap: 12px; max-width: 640px; } .jv-form label { display: grid; gap: 4px; font-size: 13px; color: #a9c7d6; }
.jv-form input[type=text], .jv-form input[type=number], .jv-form input[type=url], .jv-form textarea { background: #0b1226; color: #eef4ff; border: 1px solid var(--jv-linha); border-radius: 10px; padding: 10px 12px; font: inherit; min-height: 44px; }
.jv-opcoes { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 8px; }
.jv-opcoes label { border: 1px solid var(--jv-linha); border-radius: 12px; padding: 10px 12px; cursor: pointer; color: #e7fbff; display: grid; gap: 2px; }
.jv-opcoes label:has(input:checked) { border-color: var(--jv-c); box-shadow: 0 0 0 1px var(--jv-c) inset; background: rgba(94,231,255,.08); }
.jv-opcoes small { color: #a9c7d6; } .jv-opcoes input { accent-color: var(--jv-c); }
.jv-check { display: flex !important; gap: 8px; align-items: center; color: #e7fbff !important; font-size: 14px !important; }
.jv-lista { list-style: none; margin: 0; padding: 0; display: grid; gap: 6px; }
.jv-lista li { display: flex; justify-content: space-between; gap: 10px; align-items: flex-start; border: 1px solid var(--jv-linha); border-radius: 10px; padding: 10px 12px; color: #e7fbff; font-size: 14px; }
.jv-lista small { color: #8fb3c4; display: block; } .jv-lista form { flex: none; }
@media (max-width: 640px) {
  .jv-nucleo { grid-template-columns: 96px minmax(0, 1fr); justify-items: start; text-align: left; gap: 10px 14px; padding: 14px; }
  .jv-anel { width: 96px; grid-row: span 3; } .jv-anel .a2 { inset: 9px; } .jv-anel .a3 { inset: 19px; } .jv-anel b { width: 38px; }
  .jv-nome { font-size: 18px; align-self: end; } .jv-estado { justify-content: flex-start; font-size: 12px; }
  .jv-hud { grid-column: 1 / -1; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 6px; }
  .jv-hud div { padding: 8px; } .jv-hud strong { font-size: 14px; } .jv-hud span { display: none; }
  .jv-chat { height: 72vh; } .jv-m { max-width: 94%; }
}
.jv-dois { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 16px; }
</style>
</head>
<body>
<div class="layout">
<?php include '_sidebar.php'; ?>
<main class="content jv">
    <div class="page-header"><div><h1><?= e($p['nome']) ?></h1>
        <p class="subtitulo">Seu assistente: responde na hora pelos dados da plataforma e só usa IA quando precisa.</p></div></div>
    <?= flash_render() ?>
    <nav class="jv-abas" aria-label="Seções do assistente">
        <?php $nPend = $pronto ? count(jarvis_acoes_pendentes(100)) : 0; foreach (['conversa' => 'Conversa', 'aprovacoes' => 'Aprovações' . ($nPend ? " ($nPend)" : ''), 'radar' => 'Radar de tendências', 'roteiros' => 'Roteiros', 'resultados' => 'Resultados', 'concorrentes' => 'Concorrentes', 'memoria' => 'Memória e histórico', 'ajustes' => 'Ajustes'] as $k => $rot): ?><a href="jarvis.php?aba=<?= $k ?>"<?= $k === $aba ? ' aria-current="page"' : '' ?>><?= e($rot) ?></a><?php endforeach; ?>
    </nav>
<?php if (!$pronto): ?>
    <div class="vazio-box"><h2>Preparando…</h2><p>O banco está sendo atualizado. Recarregue em alguns segundos.</p></div>
<?php elseif ($aba === 'conversa'): ?>
    <div class="jv-grade">
        <section class="jv-nucleo" aria-label="Estado do assistente">
            <div class="jv-anel" id="jvAnel" aria-hidden="true"><i class="a1"></i><i class="a2"></i><i class="a3"></i><b></b></div>
            <p class="jv-nome"><?= e(mb_strtoupper($p['nome'])) ?></p>
            <div class="jv-estado"><span class="jv-ponto" aria-hidden="true"></span><span id="jvEstado">Online</span></div>
            <div class="jv-estado"><?= $iaOk ? 'IA disponível · ' . jarvis_uso_hoje() . '/' . (int)$p['limite_ia_dia'] . ' hoje' : 'IA em pausa · comandos sem IA ativos' ?></div>
            <div class="jv-hud" aria-label="Números de agora"><?php foreach ($hud as [$r, $v, $s]): ?><div><small><?= e($r) ?></small><strong><?= e((string)$v) ?></strong><span><?= e($s) ?></span></div><?php endforeach; ?></div>
        </section>
        <section class="jv-chat" aria-label="Conversa com <?= e($p['nome']) ?>">
            <div class="jv-msgs" id="jvMsgs" aria-live="polite"></div>
            <form class="jv-entrada" id="jvForm" autocomplete="off">
                <div class="jv-chips" aria-label="Pedidos rápidos">
                    <?php foreach (['Como estamos?', 'O que tem para aprovar?', 'Radar de hoje', 'O que funcionou?', 'Leads quentes', 'Quem cobrar?', 'Quanto entrou este mês?', 'Clientes em risco', 'Ajuda'] as $c): ?><button type="button" data-cmd="<?= e($c) ?>"><?= e($c) ?></button><?php endforeach; ?>
                </div>
                <div class="jv-linha">
                    <label class="sr-only" for="jvTexto">Fale com <?= e($p['nome']) ?></label>
                    <input id="jvTexto" maxlength="2000" placeholder="Fale com <?= e($p['nome']) ?>… (ex.: como estamos?)">
                    <button class="jv-bt mic" type="button" id="jvMic" aria-pressed="false" title="Falar"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="2" width="6" height="12" rx="3"/><path d="M5 10a7 7 0 0 0 14 0M12 17v5M8 22h8"/></svg><span class="sr-only">Falar por voz</span></button>
                    <button class="jv-bt" type="submit" id="jvEnviar">Enviar</button>
                </div>
            </form>
        </section>
    </div>
<?php elseif ($aba === 'aprovacoes'): $pend = jarvis_acoes_pendentes(50); $feitas = jarvis_acoes_feitas(20); $stRot = ['executada' => 'Enviada', 'manual' => 'Link pronto', 'recusada' => 'Recusada', 'erro' => 'Falhou', 'executando' => 'Enviando…']; ?>
    <div class="jv-dois">
    <section class="jv-bloco">
        <div style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;align-items:flex-start">
            <div><h2>Esperando o seu ok</h2><p>O <?= e($p['nome']) ?> prepara; nada é enviado sem você aprovar. Dá para editar a mensagem antes. Hoje: <?= jarvis_envios_hoje() ?>/<?= JARVIS_ENVIOS_DIA ?> envios.</p></div>
            <form method="post"><?= csrf_campo() ?><input type="hidden" name="acao" value="acoes_gerar"><button class="btn btn-sm btn-ghost" type="submit">Procurar agora</button></form>
        </div>
        <?php if (!$pend): ?><p>Nada esperando agora. 👌</p><?php else: ?>
        <div style="display:grid;gap:10px">
        <?php foreach ($pend as $a): ?>
            <article id="a<?= (int)$a['id'] ?>" style="border:1px solid var(--jv-linha);border-radius:12px;padding:12px;display:grid;gap:8px">
                <div style="color:#e7fbff;font-weight:600"><?= e(JARVIS_ACOES_TIPOS[$a['tipo']] ?? $a['tipo']) ?> · <?= e($a['titulo']) ?>
                    <small style="display:block;color:#8fb3c4;font-weight:400">Para: <?= e($a['alvo_nome']) ?><?= $a['telefone'] ? ' · WhatsApp ' . e(substr($a['telefone'], 0, 4) . '…' . substr($a['telefone'], -4)) : '' ?><?= $a['link'] ? ' · <a style="color:#bfeeff" href="' . e(jarvis_link_seguro($a['link'])) . '">ver no painel</a>' : '' ?></small></div>
                <form method="post" style="display:grid;gap:8px"><?= csrf_campo() ?><input type="hidden" name="acao" value="acao_aprovar"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
                    <label class="sr-only" for="msg<?= (int)$a['id'] ?>">Mensagem</label>
                    <textarea id="msg<?= (int)$a['id'] ?>" name="mensagem" rows="4" maxlength="1500" style="background:#0b1226;color:#eef4ff;border:1px solid var(--jv-linha);border-radius:10px;padding:10px;font:inherit;font-size:14px"><?= e($a['mensagem']) ?></textarea>
                    <div style="display:flex;gap:8px;flex-wrap:wrap"><button class="btn btn-sm" type="submit">Aprovar e enviar</button>
                        <button class="btn btn-sm btn-perigo" type="submit" formaction="jarvis.php" name="acao" value="acao_recusar" formnovalidate>Recusar</button></div>
                </form>
            </article>
        <?php endforeach; ?>
        </div><?php endif; ?>
    </section>
    <section class="jv-bloco"><h2>Decididas</h2><p>As últimas ações aprovadas ou recusadas.</p>
        <?php if (!$feitas): ?><p>Nenhuma ainda.</p><?php else: ?><ul class="jv-lista"><?php foreach ($feitas as $a): $wa = (string)$a['resultado']; ?>
            <li><div><?= e($a['titulo']) ?><small><?= e($stRot[$a['status']] ?? $a['status']) ?> · <?= $a['decidido_em'] ? e(date('d/m H:i', strtotime($a['decidido_em']))) : '' ?><?= $a['status'] === 'erro' ? ' · ' . e($wa) : '' ?></small></div>
            <?php if ($a['status'] === 'manual' && str_starts_with($wa, 'https://wa.me/')): ?><a class="btn btn-sm" href="<?= e($wa) ?>" target="_blank" rel="noopener noreferrer">Abrir no WhatsApp</a><?php endif; ?></li>
        <?php endforeach; ?></ul><?php endif; ?>
    </section>
    </div>
<?php elseif ($aba === 'radar'): $filtro = (string)($_GET['nicho'] ?? ''); $tr = jarvis_radar_hoje(80, $filtro); $nomesNichos = array_column(jarvis_nichos(), 'nome'); $fonteRot = ['trends' => 'Google Trends', 'noticias' => 'Google Notícias', 'hn' => 'Hacker News', 'youtube' => 'YouTube']; ?>
    <section class="jv-bloco">
        <div style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;align-items:flex-start">
            <div><h2>Radar de tendências</h2><p>Fontes gratuitas, ranking por regras (sem IA). Última coleta: <?= e(get_config('jarvis_radar_ultima', '') ?: 'nunca') ?><?= $p['radar'] ? ' · resumo automático às ' . e($p['radar_hora']) : ' · resumo automático desligado' ?>.</p></div>
            <button class="btn" type="button" id="jvRadarAtualizar">Atualizar agora</button>
        </div>
        <nav class="jv-abas" aria-label="Filtrar por nicho" style="margin:8px 0 14px">
            <a href="jarvis.php?aba=radar"<?= $filtro === '' ? ' aria-current="page"' : '' ?>>Tudo</a>
            <?php foreach ($nomesNichos as $nn): ?><a href="jarvis.php?aba=radar&amp;nicho=<?= e(rawurlencode($nn)) ?>"<?= $filtro === $nn ? ' aria-current="page"' : '' ?>><?= e($nn) ?></a><?php endforeach; ?>
        </nav>
        <p id="jvRadarMsg" aria-live="polite" style="min-height:1.2em"></p>
        <?php if (!$tr): ?><p>Nenhuma tendência coletada ainda. Toque em "Atualizar agora".</p><?php else: ?>
        <ul class="jv-lista">
        <?php foreach ($tr as $t): ?>
            <li><div><strong><?= preg_match('#^https?://#i', (string)$t['link']) ? '<a href="' . e($t['link']) . '" target="_blank" rel="noopener noreferrer" style="color:#e7fbff">' . e($t['titulo']) . '</a>' : e($t['titulo']) ?></strong>
                <small><?= e($fonteRot[$t['fonte']] ?? $t['fonte']) ?> · <?= e($t['regiao'] === 'BR' ? 'Brasil' : 'Mundo') ?><?= $t['nicho'] ? ' · ' . e($t['nicho']) : '' ?><?= $t['volume'] ? ' · volume ' . e(number_format((int)$t['volume'], 0, ',', '.')) : '' ?></small>
                <?php if ($t['ideia']): ?><small style="color:#bfeeff;margin-top:4px">💡 <?= e($t['ideia']) ?></small><?php endif; ?>
                <a class="btn btn-sm btn-ghost" style="margin-top:8px;display:inline-flex" href="jarvis.php?aba=roteiros&amp;trend=<?= (int)$t['id'] ?>&amp;tema=<?= e(rawurlencode(mb_substr($t['titulo'], 0, 160))) ?>#novo">Criar roteiro</a></div>
                <span class="jv-pontos" title="Pontos do ranking" style="font:700 14px ui-monospace,monospace;color:var(--jv-c);white-space:nowrap"><?= (int)$t['pontos'] ?></span></li>
        <?php endforeach; ?>
        </ul><?php endif; ?>
    </section>
<?php elseif ($aba === 'roteiros'): $lista = jarvis_roteiros(30); $temaPre = mb_substr(trim((string)($_GET['tema'] ?? '')), 0, 160); $trendPre = (int)($_GET['trend'] ?? 0); $statusRot = ['rascunho' => 'Aguardando você', 'aprovado' => 'Aprovado · no plano', 'recusado' => 'Recusado']; ?>
    <div class="jv-dois">
    <section class="jv-bloco" id="novo"><h2>Novo roteiro</h2><p>Por modelo (sem IA, na hora) ou com IA se estiver disponível. Você aprova e ele entra pronto no plano de marketing.</p>
        <form method="post" class="jv-form"><?= csrf_campo() ?><input type="hidden" name="acao" value="roteiro_criar"><input type="hidden" name="trend_id" value="<?= $trendPre ?>">
            <label>Tema<input type="text" name="tema" maxlength="160" required value="<?= e($temaPre) ?>" placeholder="Ex.: agendamento online para barbearias"></label>
            <span style="font-size:13px;color:#a9c7d6">Formato</span>
            <div class="jv-opcoes"><?php $fPref = jarvis_aprendizado()['formato_preferido'] ?: 'reels'; foreach (JARVIS_FORMATOS as $k => $r): ?><label><span><input type="radio" name="formato" value="<?= $k ?>"<?= $k === $fPref ? ' checked' : '' ?>> <?= e($r) ?><?= $k === $fPref && $fPref !== 'reels' ? ' (o que você mais aprova)' : '' ?></span></label><?php endforeach; ?></div>
            <span style="font-size:13px;color:#a9c7d6">Duração (Reels/TikTok)</span>
            <div class="jv-opcoes"><?php foreach (JARVIS_DURACOES as $k => $r): ?><label><span><input type="radio" name="duracao" value="<?= $k ?>"<?= $k === '30-60' ? ' checked' : '' ?>> <?= e($r) ?></span></label><?php endforeach; ?></div>
            <label class="jv-check"><input type="checkbox" name="usar_ia" value="1"<?= jarvis_ia_disponivel() ? ' checked' : ' disabled' ?>> Usar IA <?= jarvis_ia_disponivel() ? '(gasta 1 do limite de hoje)' : '(desligada ou limite de hoje acabou — vai por modelo)' ?></label>
            <button class="btn" type="submit">Criar roteiro</button>
        </form>
    </section>
    <section class="jv-bloco"><h2>Roteiros</h2><p>Os mais recentes primeiro.</p>
        <?php if (!$lista): ?><p>Nenhum roteiro ainda. Crie um aqui ou peça na conversa: "roteiro de reels sobre …".</p><?php else: ?>
        <div style="display:grid;gap:10px">
        <?php foreach ($lista as $r): $txt = jarvis_roteiro_texto($r); ?>
            <details class="jv-rot" id="r<?= (int)$r['id'] ?>" style="border:1px solid var(--jv-linha);border-radius:12px;padding:12px"<?= $r['status'] === 'rascunho' && $r === $lista[0] ? ' open' : '' ?>>
                <summary style="cursor:pointer;color:#e7fbff;font-weight:600">#<?= (int)$r['id'] ?> · <?= e(JARVIS_FORMATOS[$r['formato']] ?? $r['formato']) ?> · <?= e(mb_strimwidth($r['tema'], 0, 70, '…')) ?>
                    <small style="display:block;color:#8fb3c4;font-weight:400"><?= e($statusRot[$r['status']] ?? $r['status']) ?> · <?= $r['fonte'] === 'ia' ? 'com IA' : 'por modelo' ?> · <?= e(date('d/m H:i', strtotime($r['criado_em']))) ?></small></summary>
                <pre class="jv-rot-txt" style="white-space:pre-wrap;color:#e7fbff;font:14px/1.55 system-ui,sans-serif;margin:10px 0"><?= e($txt) ?></pre>
                <div style="display:flex;gap:8px;flex-wrap:wrap">
                    <button class="btn btn-sm btn-ghost js-copiar-rot" type="button">Copiar</button>
                    <?php if ($r['status'] === 'rascunho'): ?>
                    <form method="post"><?= csrf_campo() ?><input type="hidden" name="acao" value="roteiro_aprovar"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn btn-sm" type="submit">Aprovar e pôr no plano</button></form>
                    <?php if (jarvis_ia_disponivel()): ?><form method="post"><?= csrf_campo() ?><input type="hidden" name="acao" value="roteiro_melhorar"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn btn-sm btn-ghost" type="submit">Melhorar com IA</button></form><?php endif; ?>
                    <form method="post"><?= csrf_campo() ?><input type="hidden" name="acao" value="roteiro_recusar"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn btn-sm btn-perigo" type="submit">Recusar</button></form>
                    <?php elseif ($r['status'] === 'aprovado'): ?><a class="btn btn-sm btn-ghost" href="marketing.php">Ver no Marketing</a><?php endif; ?>
                </div>
            </details>
        <?php endforeach; ?>
        </div><?php endif; ?>
    </section>
    </div>
<?php elseif ($aba === 'resultados'): $rr = jarvis_resumo_resultados(30); $plc = jarvis_placar(20); $vd = $rr['vendas']; $ap = $rr['aprendizado']; ?>
    <div class="jv-dois">
    <section class="jv-bloco"><h2>Relatório da semana</h2><p>Também chega no domingo, no horário do radar<?= $p['relatorio'] ? '' : ' (desligado em Ajustes)' ?>.</p>
        <pre style="white-space:pre-wrap;color:#e7fbff;font:14px/1.55 system-ui,sans-serif;margin:0"><?= e(jarvis_relatorio_texto(7)) ?></pre></section>
    <section class="jv-bloco"><h2>Vendas que o <?= e($p['nome']) ?> ajudou (90 dias)</h2>
        <div class="jv-hud" style="grid-template-columns:repeat(2,minmax(0,1fr))">
            <div><small>Leads chamados</small><strong><?= (int)$vd['leads_chamados'] ?></strong><span>aprovados por você</span></div>
            <div><small>Viraram cliente</small><strong><?= count($vd['clientes']) ?></strong><span><?= e(implode(', ', array_slice($vd['clientes'], 0, 2))) ?: '—' ?></span></div>
            <div><small>Cobranças enviadas</small><strong><?= (int)$vd['cobrancas_enviadas'] ?></strong><span>lembretes</span></div>
            <div><small>Recuperado</small><strong><?= e(intel_dinheiro($vd['recuperado'])) ?></strong><span><?= (int)$vd['cobrancas_pagas'] ?> paga(s) depois</span></div>
        </div>
        <h2 style="margin-top:16px">O que eu aprendi</h2>
        <?php if (!$ap['nichos'] && !$ap['formatos']): ?><p>Ainda nada: aprove ou recuse roteiros e eu aprendo o que você prefere.</p><?php else: ?>
        <ul class="jv-lista"><?php foreach ($ap['nichos'] as $nn => $v): ?><li><div><?= e($nn) ?><small>nicho · <?= $v > 0 ? 'sobe ' . e((string)jarvis_aprendizado_bonus($nn)) . ' pontos no radar' : 'desce ' . e((string)abs(jarvis_aprendizado_bonus($nn))) . ' pontos no radar' ?></small></div><strong style="color:var(--jv-c)"><?= $v > 0 ? '+' . $v : $v ?></strong></li><?php endforeach; ?>
        <?php foreach ($ap['formatos'] as $ff => $v): ?><li><div><?= e(JARVIS_FORMATOS[$ff] ?? $ff) ?><small>formato</small></div><strong style="color:var(--jv-c)"><?= $v > 0 ? '+' . $v : $v ?></strong></li><?php endforeach; ?></ul><?php endif; ?>
    </section>
    </div>
    <section class="jv-bloco" style="margin-top:16px"><h2>Placar das trends</h2><p>Da tendência ao resultado: roteiro, post no plano e desempenho real no Instagram (quando a conta está conectada).</p>
        <?php if (!$plc): ?><p>Nenhum roteiro ainda.</p><?php else: ?><div class="cm-rolar" style="overflow-x:auto;position:relative"><table style="width:100%;border-collapse:collapse;font-size:14px;color:#e7fbff">
            <thead><tr><th scope="col" style="text-align:left;padding:8px;color:#a9c7d6">Roteiro</th><th scope="col" style="text-align:left;padding:8px;color:#a9c7d6">Origem</th><th scope="col" style="text-align:left;padding:8px;color:#a9c7d6">Situação</th><th scope="col" style="text-align:left;padding:8px;color:#a9c7d6">Resultado</th></tr></thead><tbody>
            <?php foreach ($plc as $x): $met = json_decode((string)$x['metricas'], true) ?: []; ?>
                <tr style="border-top:1px solid var(--jv-linha)"><td style="padding:8px"><?= e(mb_strimwidth($x['tema'], 0, 60, '…')) ?><small style="display:block;color:#8fb3c4"><?= e(JARVIS_FORMATOS[$x['formato']] ?? $x['formato']) ?></small></td>
                <td style="padding:8px"><?= $x['trend_fonte'] ? 'Radar' . ($x['nicho'] ? ' · ' . e($x['nicho']) : '') : 'Pedido seu' ?></td>
                <td style="padding:8px"><?= e(['rascunho' => 'Aguardando', 'aprovado' => 'Aprovado', 'recusado' => 'Recusado'][$x['status']] ?? $x['status']) ?><?= $x['post_data'] ? '<small style="display:block;color:#8fb3c4">post ' . e(date('d/m', strtotime($x['post_data']))) . ' · ' . e($x['post_status']) . '</small>' : '' ?></td>
                <td style="padding:8px"><?= $x['nota_real'] !== null ? 'nota ' . e(number_format((float)$x['nota_real'], 1, ',', '')) . (!empty($met['reach']) ? ' · alcance ' . e(number_format((int)$met['reach'], 0, ',', '.')) : '') : '—' ?></td></tr>
            <?php endforeach; ?></tbody></table></div><?php endif; ?>
    </section>
<?php elseif ($aba === 'concorrentes'): $cl = jc_lista(); ?>
    <div class="jv-dois">
    <section class="jv-bloco"><h2>Acompanhar um concorrente</h2><p>Todo dia, depois do horário do radar, eu abro o site e procuro notícias com o nome dele, e aviso o que mudou (título, seções, preços, texto, notícias). Sem IA, sem custo.</p>
        <form method="post" class="jv-form"><?= csrf_campo() ?><input type="hidden" name="acao" value="conc_adicionar">
            <label>Nome<input type="text" name="nome" maxlength="120" required placeholder="Ex.: Agência Concorrente"></label>
            <label>Site (opcional)<input type="url" name="site" maxlength="300" placeholder="https://concorrente.com.br"></label>
            <label>Instagram (opcional, só para o link)<input type="text" name="instagram" maxlength="60" placeholder="@concorrente"></label>
            <button class="btn" type="submit">Acompanhar</button></form>
        <p style="margin-top:10px;font-size:13px">O Instagram de outras contas não tem leitura gratuita oficial; fica como atalho.</p>
    </section>
    <section class="jv-bloco">
        <div style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;align-items:flex-start"><div><h2>Concorrentes (<?= count($cl) ?>)</h2><p>Última leitura e o que mudou.</p></div>
            <?php if ($cl): ?><form method="post"><?= csrf_campo() ?><input type="hidden" name="acao" value="conc_verificar"><button class="btn btn-sm btn-ghost" type="submit">Verificar agora</button></form><?php endif; ?></div>
        <?php if (!$cl): ?><p>Nenhum ainda.</p><?php else: ?><ul class="jv-lista"><?php foreach ($cl as $c): $mud = json_decode((string)$c['mudancas'], true) ?: []; $ret = json_decode((string)$c['retrato'], true) ?: []; ?>
            <li><div><strong><?= e($c['nome']) ?></strong>
                <small><?= preg_match('#^https?://#i', (string)$c['site']) ? '<a style="color:#bfeeff" href="' . e($c['site']) . '" target="_blank" rel="noopener noreferrer">site</a> · ' : '' ?><?= $c['instagram'] ? '<a style="color:#bfeeff" href="https://www.instagram.com/' . e(rawurlencode($c['instagram'])) . '/" target="_blank" rel="noopener noreferrer">@' . e($c['instagram']) . '</a> · ' : '' ?>lido <?= $c['verificado_em'] ? e(date('d/m H:i', strtotime($c['verificado_em']))) : 'ainda não' ?><?= $c['site'] && $c['verificado_em'] && empty($ret['site']) ? ' · o site não abriu' : '' ?></small>
                <?php if ($mud): ?><small style="color:#bfeeff;margin-top:4px">Mudou em <?= e(date('d/m', strtotime($c['mudou_em']))) ?>: <?= e(implode(' · ', array_slice($mud, 0, 4))) ?></small><?php elseif (!empty($ret['site']['titulo'])): ?><small>"<?= e(mb_strimwidth($ret['site']['titulo'], 0, 80, '…')) ?>"<?= !empty($ret['site']['precos']) ? ' · preços: ' . e(implode(', ', array_slice($ret['site']['precos'], 0, 4))) : '' ?></small><?php endif; ?></div>
                <form method="post" onsubmit="return confirm('Parar de acompanhar?')"><?= csrf_campo() ?><input type="hidden" name="acao" value="conc_remover"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><button class="btn btn-sm btn-perigo" type="submit">Remover</button></form></li>
        <?php endforeach; ?></ul><?php endif; ?>
    </section>
    </div>
<?php elseif ($aba === 'memoria'): $mem = jarvis_memorias(100); $hist = $pdo->query("SELECT acao, detalhe, status, criado_em FROM jarvis_historico ORDER BY id DESC LIMIT 60")->fetchAll(); ?>
    <div class="jv-dois">
        <section class="jv-bloco"><h2>Memória</h2><p>O que <?= e($p['nome']) ?> sabe sobre você e o negócio. Também dá para dizer "lembre-se que …" na conversa.</p>
            <form method="post" class="jv-form" style="margin-bottom:12px"><?= csrf_campo() ?><input type="hidden" name="acao" value="lembrar">
                <label>Novo item<textarea name="texto" rows="2" maxlength="500" required placeholder="Ex.: Meu público são donos de barbearia e pet shop"></textarea></label>
                <div class="jv-opcoes"><?php foreach (['fato' => 'Fato', 'preferencia' => 'Preferência', 'regra' => 'Regra'] as $k => $r): ?><label><span><input type="radio" name="tipo" value="<?= $k ?>"<?= $k === 'fato' ? ' checked' : '' ?>> <?= $r ?></span></label><?php endforeach; ?></div>
                <button class="btn" type="submit">Guardar</button></form>
            <?php if (!$mem): ?><p>Nada guardado ainda.</p><?php else: ?><ul class="jv-lista"><?php foreach ($mem as $m): ?>
                <li><div><?= e($m['texto']) ?><small><?= e($m['tipo']) ?> · <?= e(date('d/m H:i', strtotime($m['criado_em']))) ?></small></div>
                <form method="post" onsubmit="return confirm('Esquecer este item?')"><?= csrf_campo() ?><input type="hidden" name="acao" value="esquecer"><input type="hidden" name="id" value="<?= (int)$m['id'] ?>"><button class="btn btn-sm btn-perigo" type="submit">Esquecer</button></form></li>
            <?php endforeach; ?></ul><?php endif; ?>
        </section>
        <section class="jv-bloco"><h2>Histórico</h2><p>Tudo o que <?= e($p['nome']) ?> fez, com data.</p>
            <?php if (!$hist): ?><p>Nenhuma ação ainda.</p><?php else: ?><ul class="jv-lista"><?php foreach ($hist as $h): ?>
                <li><div><?= e($h['detalhe']) ?><small><?= e($h['acao']) ?> · <?= e($h['status']) ?> · <?= e(date('d/m H:i', strtotime($h['criado_em']))) ?></small></div></li>
            <?php endforeach; ?></ul><?php endif; ?>
            <form method="post" style="margin-top:12px" onsubmit="return confirm('Apagar toda a conversa? A memória e o histórico continuam.')"><?= csrf_campo() ?><input type="hidden" name="acao" value="limpar_conversa"><button class="btn btn-sm btn-ghost" type="submit">Apagar a conversa</button></form>
        </section>
    </div>
<?php else: ?>
    <section class="jv-bloco"><h2>Ajustes do assistente</h2><p>Tudo aqui é seu: o nome dele, como ele te chama, o jeito de falar, a voz e quanto de IA ele pode usar.</p>
        <form method="post" class="jv-form"><?= csrf_campo() ?><input type="hidden" name="acao" value="ajustes">
            <label>Nome do assistente<input type="text" name="nome" maxlength="30" value="<?= e($p['nome']) ?>" required></label>
            <label>Como ele chama você<input type="text" name="tratamento" maxlength="40" value="<?= e($p['tratamento']) ?>" required placeholder="Ex.: senhor, chefe, seu nome"></label>
            <label>Para quem é o seu conteúdo (público dos roteiros)<input type="text" name="publico" maxlength="80" value="<?= e($p['publico']) ?>" placeholder="Ex.: donos de barbearia e salão"></label>
            <span style="font-size:13px;color:#a9c7d6">Jeito de falar</span>
            <div class="jv-opcoes"><?php foreach (JARVIS_PERSONALIDADES as $k => $x): ?><label><span><input type="radio" name="personalidade" value="<?= $k ?>"<?= $k === $p['personalidade'] ? ' checked' : '' ?>> <?= e($x['rotulo']) ?></span><small><?= e($x['desc']) ?></small></label><?php endforeach; ?></div>
            <label class="jv-check"><input type="checkbox" name="voz" value="1"<?= $p['voz'] ? ' checked' : '' ?>> Responder em voz quando eu falar com ele</label>
            <label class="jv-check"><input type="checkbox" name="voz_sempre" value="1"<?= $p['voz_sempre'] ? ' checked' : '' ?>> Falar todas as respostas (mesmo as digitadas)</label>
            <label>Velocidade da voz: <output id="jvVelOut"><?= e(number_format($p['velocidade'], 1, ',', '')) ?></output><input type="range" name="velocidade" min="0.7" max="1.4" step="0.1" value="<?= e((string)$p['velocidade']) ?>" oninput="document.getElementById('jvVelOut').textContent=String(this.value).replace('.',',')"></label>
            <span style="font-size:13px;color:#a9c7d6">Inteligência artificial</span>
            <div class="jv-opcoes">
                <label><span><input type="radio" name="ia" value="auto"<?= $p['ia'] === 'auto' ? ' checked' : '' ?>> Só quando precisar</span><small>Comandos sem IA primeiro; IA para o resto.</small></label>
                <label><span><input type="radio" name="ia" value="nunca"<?= $p['ia'] === 'nunca' ? ' checked' : '' ?>> Nunca</span><small>Zero token: só comandos e regras.</small></label>
            </div>
            <label>Limite de chamadas de IA por dia<input type="number" name="limite_ia_dia" min="0" max="500" value="<?= (int)$p['limite_ia_dia'] ?>"></label>
            <p style="font-size:13px">IA configurada na plataforma: <strong><?= ia_configurada() ? 'sim' : 'não' ?></strong> (Admin → Configurações). Hoje: <?= jarvis_uso_hoje() ?> chamada(s).</p>
            <span style="font-size:13px;color:#a9c7d6;margin-top:8px">Radar de tendências</span>
            <label class="jv-check"><input type="checkbox" name="radar" value="1"<?= $p['radar'] ? ' checked' : '' ?>> Montar o radar todo dia</label>
            <label>Horário do resumo da manhã<input type="time" name="radar_hora" value="<?= e($p['radar_hora']) ?>" required></label>
            <label class="jv-check"><input type="checkbox" name="whatsapp_comando" value="1"<?= $p['whatsapp_comando'] ? ' checked' : '' ?>> Falar com o <?= e($p['nome']) ?> pelo WhatsApp (texto e áudio) — só os seus números de alerta</label>
            <label class="jv-check"><input type="checkbox" name="relatorio" value="1"<?= $p['relatorio'] ? ' checked' : '' ?>> Relatório semanal aos domingos (mesmo horário)</label>
            <label class="jv-check"><input type="checkbox" name="radar_whatsapp" value="1"<?= $p['radar_whatsapp'] ? ' checked' : '' ?>> Mandar o resumo no meu WhatsApp (o número de alertas da Prospecção/Marketing)</label>
            <?php $ytSalvo = (string)get_config('jarvis_youtube_key', ''); ?>
            <label>Chave do YouTube (opcional, gratuita — liga a fonte "YouTube em alta")<input type="password" name="jarvis_youtube_key" autocomplete="off" placeholder="<?= e($ytSalvo !== '' ? 'Salva: ' . substr($ytSalvo, 0, 4) . '••••••••' . substr($ytSalvo, -4) . ' — cole outra para trocar' : 'Cole a chave do Google Cloud (YouTube Data API v3)') ?>"></label>
            <?php if ($ytSalvo !== ''): ?><label class="jv-check"><input type="checkbox" name="limpar_youtube" value="1"> Remover a chave do YouTube</label><?php endif; ?>
            <span style="font-size:13px;color:#a9c7d6">Nichos que o radar vigia (até 6). Toque nas palavras ou acrescente as suas.</span>
            <?php $nichosForm = jarvis_nichos(); if (count($nichosForm) < 6) $nichosForm[] = ['nome' => '', 'palavras' => '']; foreach ($nichosForm as $i => $ni): ?>
            <div style="border:1px solid var(--jv-linha);border-radius:12px;padding:12px;display:grid;gap:8px">
                <label>Nicho <?= $i + 1 ?><?= $ni['nome'] === '' ? ' (novo — opcional)' : '' ?><input type="text" name="nicho_nome[]" maxlength="40" value="<?= e($ni['nome']) ?>" placeholder="Ex.: Moda feminina"></label>
                <input type="hidden" name="nicho_palavras[]" data-editor-chips data-novo="1" data-opcoes="<?= e(implode('|', array_filter(array_map('trim', explode(',', (string)$ni['palavras']))))) ?>" value="<?= e((string)$ni['palavras']) ?>">
            </div>
            <?php endforeach; ?>
            <button class="btn" type="submit">Salvar ajustes</button>
        </form>
    </section>
<?php endif; ?>
</main>
</div>
<?php if ($pronto && $aba === 'roteiros'): ?>
<script>
[].forEach.call(document.querySelectorAll('.js-copiar-rot'), function (b) {
  b.addEventListener('click', function () {
    var t = b.closest('details').querySelector('.jv-rot-txt').textContent;
    (navigator.clipboard ? navigator.clipboard.writeText(t) : Promise.reject()).then(function () { b.textContent = 'Copiado ✓'; setTimeout(function () { b.textContent = 'Copiar'; }, 1500); }, function () { prompt('Copie:', t); });
  });
});
</script>
<?php endif; ?>
<?php if ($pronto && $aba === 'radar'): ?>
<script>
document.getElementById('jvRadarAtualizar').addEventListener('click', function () {
  var b = this, msg = document.getElementById('jvRadarMsg'); b.disabled = true; msg.textContent = 'Coletando nas fontes gratuitas… (até 1 minuto)';
  var fd = new FormData(); fd.append('csrf_token', document.querySelector('meta[name="csrf-token"]').content); fd.append('acao', 'radar_atualizar');
  fetch('jarvis.php', { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
    .then(function (r) { return r.json(); }).catch(function () { return { ok: false }; })
    .then(function (r) { if (r.ok) { msg.textContent = r.itens + ' tendência(s) coletada(s). Atualizando…'; location.reload(); } else { b.disabled = false; msg.textContent = 'Não consegui coletar agora. Tente de novo.'; } });
});
</script>
<?php endif; ?>
<?php if ($pronto && $aba === 'conversa'): ?>
<script type="application/json" id="jvCfg"><?= json_encode($cfgJs, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script type="application/json" id="jvHist"><?= json_encode(array_map(fn($m) => ['papel' => $m['papel'], 'texto' => $m['texto'], 'fonte' => $m['fonte'], 'cartoes' => array_map(fn($c) => ['titulo' => (string)($c['titulo'] ?? ''), 'itens' => array_map(fn($i) => ['texto' => (string)($i['texto'] ?? ''), 'link' => jarvis_link_seguro($i['link'] ?? '')], (array)($c['itens'] ?? []))], (array)(json_decode((string)$m['dados'], true) ?: []))], $conversa), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script>
(function () {
  'use strict';
  var $ = function (id) { return document.getElementById(id); };
  var CSRF = document.querySelector('meta[name="csrf-token"]').content;
  var CFG = JSON.parse($('jvCfg').textContent), msgs = $('jvMsgs'), anel = $('jvAnel'), ocupado = false;

  // Mensagens: tudo como TEXTO (textContent); links só os que o servidor validou (telas do admin)
  function addMsg(papel, texto, fonte, cartoes) {
    var d = document.createElement('div'); d.className = 'jv-m ' + papel; d.textContent = texto;
    (cartoes || []).forEach(function (c) {
      if (!c.itens || !c.itens.length) return;
      var box = document.createElement('div'); box.className = 'jv-card';
      var b = document.createElement('b'); b.textContent = c.titulo || ''; box.appendChild(b);
      var ul = document.createElement('ul');
      c.itens.forEach(function (i) {
        var li = document.createElement('li');
        if (i.link) { var a = document.createElement('a'); a.href = i.link; a.textContent = i.texto; li.appendChild(a); } else li.textContent = i.texto;
        ul.appendChild(li);
      });
      box.appendChild(ul); d.appendChild(box);
    });
    if (papel === 'jarvis' && fonte) { var f = document.createElement('span'); f.className = 'fonte'; f.textContent = fonte === 'ia' ? 'respondido com IA' : 'sem IA · dados da plataforma'; d.appendChild(f); }
    msgs.appendChild(d); msgs.scrollTop = msgs.scrollHeight;
  }
  JSON.parse($('jvHist').textContent).forEach(function (m) { addMsg(m.papel === 'dono' ? 'dono' : 'jarvis', m.texto, m.papel === 'jarvis' ? m.fonte : '', m.cartoes); });
  if (!msgs.children.length) addMsg('jarvis', 'Olá, ' + CFG.tratamento + '. Sou ' + CFG.nome + '. Pergunte "como estamos?" ou diga "ajuda".', 'regra');

  // ---- voz de resposta (navegador, sem custo) ----
  var vozes = [];
  function carregarVozes() { try { vozes = speechSynthesis.getVoices().filter(function (v) { return /^pt(-|_)?BR/i.test(v.lang); }); } catch (e) {} }
  if ('speechSynthesis' in window) { carregarVozes(); speechSynthesis.onvoiceschanged = carregarVozes; }
  function falar(texto) {
    if (!texto || !('speechSynthesis' in window)) return;
    try {
      speechSynthesis.cancel();
      var u = new SpeechSynthesisUtterance(texto.replace(/[•*#_]/g, ' ').slice(0, 900));
      u.lang = 'pt-BR'; u.rate = CFG.velocidade || 1; if (vozes[0]) u.voice = vozes[0];
      u.onstart = function () { anel.classList.add('ativo'); }; u.onend = u.onerror = function () { anel.classList.remove('ativo'); };
      speechSynthesis.speak(u);
    } catch (e) {}
  }

  function enviar(texto, porVoz) {
    texto = (texto || '').trim(); if (!texto || ocupado) return;
    ocupado = true; $('jvEnviar').disabled = true; anel.classList.add('ativo'); $('jvEstado').textContent = 'Pensando…';
    addMsg('dono', texto); $('jvTexto').value = '';
    var fd = new FormData(); fd.append('csrf_token', CSRF); fd.append('acao', 'falar'); fd.append('texto', texto); fd.append('voz', porVoz ? '1' : '0');
    fetch('jarvis.php', { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
      .then(function (r) { return r.json(); }).catch(function () { return { ok: false, erro: 'Sem conexão. Tente de novo.' }; })
      .then(function (r) {
        ocupado = false; $('jvEnviar').disabled = false; anel.classList.remove('ativo'); $('jvEstado').textContent = 'Online';
        if (!r.ok) { addMsg('jarvis', r.erro || 'Algo deu errado.', ''); return; }
        addMsg('jarvis', r.texto, r.fonte, r.cartoes);
        if (r.falar) falar(r.falar);
      });
  }
  $('jvForm').addEventListener('submit', function (e) { e.preventDefault(); enviar($('jvTexto').value, false); });
  [].forEach.call(document.querySelectorAll('[data-cmd]'), function (b) { b.addEventListener('click', function () { enviar(b.getAttribute('data-cmd'), false); }); });

  // ---- voz de entrada (reconhecimento de fala do navegador; Chrome/Edge/Android) ----
  var Rec = window.SpeechRecognition || window.webkitSpeechRecognition, rec = null, ouvindo = false;
  if (!Rec) { $('jvMic').disabled = true; $('jvMic').title = 'Este navegador não reconhece voz (use o Chrome)'; }
  else {
    rec = new Rec(); rec.lang = 'pt-BR'; rec.interimResults = true; rec.maxAlternatives = 1;
    rec.onresult = function (e) {
      var t = ''; for (var i = e.resultIndex; i < e.results.length; i++) t += e.results[i][0].transcript;
      $('jvTexto').value = t;
      if (e.results[e.results.length - 1].isFinal) { parar(); enviar(t, true); }
    };
    rec.onend = function () { parar(); };
    rec.onerror = function (e) { parar(); if (e.error === 'not-allowed') addMsg('jarvis', 'Preciso de permissão para usar o microfone (cadeado na barra de endereço).', ''); };
  }
  function parar() { ouvindo = false; $('jvMic').setAttribute('aria-pressed', 'false'); $('jvEstado').textContent = 'Online'; anel.classList.remove('ativo'); }
  $('jvMic').addEventListener('click', function () {
    if (!rec) return;
    if (ouvindo) { rec.stop(); return; }
    try { if ('speechSynthesis' in window) speechSynthesis.cancel(); rec.start(); ouvindo = true; $('jvMic').setAttribute('aria-pressed', 'true'); $('jvEstado').textContent = 'Ouvindo…'; anel.classList.add('ativo'); } catch (e) { parar(); }
  });
})();
</script>
<?php endif; ?>
</body>
</html>
