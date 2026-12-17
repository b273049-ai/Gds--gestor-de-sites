<?php
// ============================================================
// TELEPROMPTER (Admin → Jarvis → Roteiros): lê a fala do roteiro rolando sozinha, para gravar.
// Só o admin. O texto sai do roteiro (jarvis_roteiro_teleprompter) e pode ser ajustado aqui.
// A gravação pela câmera acontece só no aparelho (nada é enviado ao servidor).
// ============================================================
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/jarvis.php';
require_once __DIR__ . '/../includes/jarvis_roteiros.php';
exigir_login('admin');

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$r = $id ? jarvis_roteiro($id) : null;

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $acao = (string)($_POST['acao'] ?? '');
    if (!$r) responder_json(['ok' => false, 'erro' => 'Roteiro não encontrado.'], 404);
    if ($acao === 'salvar_texto') responder_json(jarvis_roteiro_teleprompter_salvar($id, (string)($_POST['texto'] ?? '')));
    if ($acao === 'restaurar_texto') responder_json(jarvis_roteiro_teleprompter_salvar($id, ''));
    responder_json(['ok' => false, 'erro' => 'Ação desconhecida.'], 400);
}
if (!$r) { flash('erro', 'Roteiro não encontrado.'); header('Location: jarvis.php?aba=roteiros'); exit; }

$tp = jarvis_roteiro_teleprompter($r);
$titulo = (JARVIS_FORMATOS[$r['formato']] ?? $r['formato']) . ' · ' . $r['tema'];
$dados = ['id' => (int)$r['id'], 'texto' => $tp['texto'], 'ajustado' => $tp['ajustado'], 'formato' => $r['formato']];
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<?= painel_head('Teleprompter · Roteiro #' . (int)$r['id']) ?>
<link rel="stylesheet" href="/assets/css/teleprompter.css?v=2">
<script src="/assets/js/teleprompter.js?v=2" defer></script>
</head>
<body class="tp">
<header class="tp-topo">
    <a class="tp-voltar" href="jarvis.php?aba=roteiros#r<?= (int)$r['id'] ?>"><?= icone('chevron', 18) ?><span>Roteiros</span></a>
    <div class="tp-titulo"><h1>Roteiro #<?= (int)$r['id'] ?></h1><span><?= e(mb_strimwidth($titulo, 0, 90, '…')) ?></span></div>
    <div class="tp-topo-acoes">
        <button type="button" class="tp-bt js-tp-editar" aria-label="Ajustar texto"><?= icone('lapis', 18) ?><span>Ajustar texto</span></button>
        <button type="button" class="tp-bt js-tp-tela-cheia" aria-label="Tela cheia"><?= icone('painel', 18) ?></button>
    </div>
</header>

<main class="tp-palco" id="tpPalco" aria-label="Texto do teleprompter">
    <video class="tp-camera" id="tpCamera" playsinline muted hidden></video>
    <div class="tp-guia" aria-hidden="true"></div>
    <div class="tp-rolo" id="tpRolo"><div class="tp-texto" id="tpTexto"></div></div>
    <div class="tp-contagem" id="tpContagem" aria-live="assertive" hidden></div>
    <div class="tp-rec" id="tpRec" hidden><i aria-hidden="true"></i><span>00:00</span></div>
</main>

<footer class="tp-barra" id="tpBarra">
    <div class="tp-progresso" aria-hidden="true"><div id="tpProg"></div></div>
    <div class="tp-controles" role="toolbar" aria-label="Controles do teleprompter">
        <button type="button" class="tp-bt tp-play js-tp-play" aria-label="Começar a rolar (espaço)"><svg class="tp-i-play" width="22" height="22" viewBox="0 0 24 24" aria-hidden="true"><path d="M7 4.5v15l13-7.5z" fill="currentColor"/></svg><svg class="tp-i-pausa" width="22" height="22" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 4h4.5v16H6zM13.5 4H18v16h-4.5z" fill="currentColor"/></svg></button>
        <button type="button" class="tp-bt js-tp-inicio" aria-label="Voltar ao começo"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 12a9 9 0 1 0 3-6.7L3 8M3 3v5h5"/></svg></button>
        <div class="tp-grupo" role="group" aria-label="Velocidade">
            <button type="button" class="tp-bt js-tp-vel" data-d="-10" aria-label="Mais devagar">−</button>
            <output class="tp-valor" id="tpVel" aria-live="polite">140</output><small>pal./min</small>
            <button type="button" class="tp-bt js-tp-vel" data-d="10" aria-label="Mais rápido">+</button>
        </div>
        <div class="tp-grupo" role="group" aria-label="Tamanho da letra">
            <button type="button" class="tp-bt js-tp-fonte" data-d="-4" aria-label="Letra menor">A−</button>
            <button type="button" class="tp-bt js-tp-fonte" data-d="4" aria-label="Letra maior">A+</button>
        </div>
        <span class="tp-tempo" id="tpTempo" aria-live="off">—</span>
        <details class="tp-mais">
            <summary class="tp-bt" aria-label="Mais opções"><?= icone('ajustes', 18) ?><span>Opções</span></summary>
            <div class="tp-mais-caixa">
                <label class="tp-op"><input type="checkbox" id="tpEspelho"> Espelhar (vidro de teleprompter)</label>
                <label class="tp-op"><input type="checkbox" id="tpMarcas" checked> Mostrar marcações (tempo, o que mostrar)</label>
                <label class="tp-op"><input type="checkbox" id="tpConta" checked> Contagem 3, 2, 1 antes de rolar</label>
                <label class="tp-op">Linha de leitura
                    <select id="tpGuia"><option value="18">Bem no alto (perto da câmera)</option><option value="30">No alto</option><option value="45">No meio</option></select></label>
                <label class="tp-op">Largura do texto
                    <select id="tpLargura"><option value="100">Tela toda</option><option value="80">Média</option><option value="60">Estreita</option></select></label>
                <p class="tp-dica">Atalhos: espaço começa e pausa · ↑ ↓ velocidade · + − letra · Home volta ao começo. Arraste o texto para ajustar a posição.</p>
            </div>
        </details>
        <button type="button" class="tp-bt tp-cam js-tp-camera" aria-label="Ligar a câmera para gravar"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M15 10l5-3v10l-5-3M3 7h12v10H3z"/></svg><span>Câmera</span></button>
        <button type="button" class="tp-bt tp-gravar js-tp-gravar" hidden><i aria-hidden="true"></i><span>Gravar</span></button>
    </div>
    <p class="tp-aviso" id="tpAviso" role="status" hidden></p>
</footer>

<dialog class="dialogo tp-dialogo" id="tpEditar" aria-labelledby="tpEditarT">
    <div class="dialogo-topo"><strong id="tpEditarT">Ajustar texto do teleprompter</strong></div>
    <p class="tp-dica">Escreva do jeito que você fala. Linhas que começam com <code>##</code> são marcações e não entram na leitura. Trechos entre [colchetes] aparecem em destaque para você completar.</p>
    <label class="sr-only" for="tpEditarTexto">Texto</label>
    <textarea id="tpEditarTexto" rows="14" maxlength="20000"></textarea>
    <p class="tp-dica" id="tpEditarMsg" role="status"></p>
    <div class="dialogo-rodape">
        <button type="button" class="btn btn-ghost btn-sm js-tp-restaurar">Voltar ao texto do roteiro</button>
        <span style="flex:1"></span>
        <button type="button" class="btn btn-ghost btn-sm js-tp-fechar">Cancelar</button>
        <button type="button" class="btn btn-sm js-tp-salvar">Salvar texto</button>
    </div>
</dialog>

<dialog class="dialogo tp-dialogo" id="tpVideo" aria-labelledby="tpVideoT">
    <div class="dialogo-topo"><strong id="tpVideoT">Gravação pronta</strong></div>
    <video id="tpVideoPrevia" controls playsinline></video>
    <p class="tp-dica">O vídeo fica só neste aparelho: baixe ou compartilhe antes de sair da página.</p>
    <p class="tp-dica tp-dica-alerta" id="tpVideoAviso" hidden>Este navegador gravou em WebM. Se o Instagram ou o TikTok recusarem, exporte o vídeo em MP4 no CapCut ou no editor da galeria.</p>
    <div class="dialogo-rodape">
        <button type="button" class="btn btn-ghost btn-sm js-tp-video-fechar">Gravar de novo</button>
        <span style="flex:1"></span>
        <button type="button" class="btn btn-sm" id="tpCompartilhar" hidden>Compartilhar</button>
        <a class="btn btn-sm" id="tpBaixar" href="#" download>Baixar vídeo</a>
    </div>
</dialog>

<script type="application/json" id="tpDados"><?= json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
</body>
</html>
