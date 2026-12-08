<?php
// ============================================================
// INTELIGÊNCIA COMERCIAL (Admin → Inteligência Comercial)
// Painel de presença digital · Lead Score IA · Analisador de Sites · Pesquisa profunda ·
// Gerador de propostas (link público site/proposta.php) · Biblioteca de prompts · Arena de IA.
// Regras em includes/comercial.php; os leads são os mesmos da Prospecção (tabela prospects).
// ============================================================
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/comercial.php';
exigir_login('admin');
gds_garantir_schema();
$pronto = (bool)$pdo->query("SELECT to_regclass('public.comercial_propostas') IS NOT NULL")->fetchColumn();
$lead = function ($id) use ($pdo) { $st = $pdo->prepare("SELECT * FROM prospects WHERE id=?"); $st->execute([(int)$id]); return $st->fetch() ?: null; };

// ---------- ações por JSON ----------
if ($pronto && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['acao'])) {
    $acao = (string)$_POST['acao'];
    try {
        if (in_array($acao, ['score', 'analisar', 'pesquisa', 'proposta', 'prompt_rodar', 'arena'], true)) { session_write_close(); @set_time_limit(120); }
        switch ($acao) {
            case 'score':
                $p = $lead($_POST['id'] ?? 0);
                if (!$p) responder_json(['ok' => false, 'erro' => 'Lead não encontrado.'], 404);
                responder_json(com_score_ia($p));
            case 'analisar':
                $p = $lead($_POST['id'] ?? 0);
                $url = trim((string)($_POST['url'] ?? '')) ?: (string)($p['site'] ?? '');
                if ($url === '') responder_json(['ok' => false, 'erro' => 'Este lead não tem site cadastrado. Cole o endereço.']);
                $an = com_analisar_site($url);
                if (!$an['ok']) responder_json($an);
                $arg = com_argumento_site($p ?: ['nome' => parse_url($an['url'], PHP_URL_HOST), 'categoria' => ''], $an);
                $an['argumento'] = $arg['texto'];
                if (!empty($arg['aviso'])) $an['aviso_ia'] = $arg['aviso'];
                if ($p) com_salvar_analise($p['id'], $an);
                responder_json($an);
            case 'pesquisa':
                $p = $lead($_POST['id'] ?? 0);
                if (!$p) responder_json(['ok' => false, 'erro' => 'Escolha um lead.'], 404);
                responder_json(com_pesquisa($p));
            case 'proposta':
                $p = $lead($_POST['id'] ?? 0);
                if (!$p) responder_json(['ok' => false, 'erro' => 'Escolha um lead.'], 404);
                responder_json(com_gerar_proposta($p, (int)($_POST['plano'] ?? 0), mb_substr(trim((string)($_POST['obs'] ?? '')), 0, 600)));
            case 'prompt_rodar':
                $texto = trim((string)($_POST['texto'] ?? ''));
                if ($texto === '') responder_json(['ok' => false, 'erro' => 'O prompt está vazio.']);
                $p = $lead($_POST['id'] ?? 0);
                $final = com_preencher_prompt(mb_substr($texto, 0, 6000), $p);
                if (ctype_digit((string)($_POST['pid'] ?? ''))) $pdo->prepare("UPDATE comercial_prompts SET usos = COALESCE(usos,0) + 1 WHERE id=?")->execute([(int)$_POST['pid']]);
                $r = chamar_ia($final, 1200, 60, 0.7, null, ['esforco' => 'low']);
                responder_json($r['ok'] ? ['ok' => true, 'texto' => trim($r['texto']), 'enviado' => $final] : $r);
            case 'arena':
                $texto = trim((string)($_POST['texto'] ?? ''));
                if ($texto === '') responder_json(['ok' => false, 'erro' => 'Escreva o pedido.']);
                if (!com_ias_disponiveis()) responder_json(['ok' => false, 'erro' => 'Nenhuma IA configurada. Cole a chave em Admin → Configurações.']);
                $p = $lead($_POST['id'] ?? 0);
                responder_json(['ok' => true, 'respostas' => com_arena(com_preencher_prompt(mb_substr($texto, 0, 6000), $p))]);
            case 'voto':
                com_arena_voto((string)($_POST['provedor'] ?? ''));
                responder_json(['ok' => true]);
            case 'prompt_salvar':
                $t = mb_substr(trim((string)($_POST['titulo'] ?? '')), 0, 120);
                $c = mb_substr(trim((string)($_POST['categoria'] ?? 'Geral')), 0, 40) ?: 'Geral';
                $x = mb_substr(trim((string)($_POST['texto'] ?? '')), 0, 6000);
                if ($t === '' || $x === '') { flash('erro', 'Preencha o título e o texto do prompt.'); header('Location: comercial.php?aba=prompts'); exit; }
                $pdo->prepare("INSERT INTO comercial_prompts (titulo, categoria, texto) VALUES (?,?,?)")->execute([$t, $c, $x]);
                flash('sucesso', 'Prompt salvo na biblioteca.');
                header('Location: comercial.php?aba=prompts'); exit;
            case 'prompt_apagar':
                $pdo->prepare("DELETE FROM comercial_prompts WHERE id=?")->execute([(int)($_POST['pid'] ?? 0)]);
                flash('sucesso', 'Prompt apagado.');
                header('Location: comercial.php?aba=prompts'); exit;
        }
        responder_json(['ok' => false, 'erro' => 'Ação desconhecida.'], 400);
    } catch (Throwable $e) {
        error_log('GDS comercial: ' . $e->getMessage());
        responder_json(['ok' => false, 'erro' => 'Falha no servidor. Tente de novo.'], 500);
    }
}

$abas = ['painel' => ['📊', 'Painel'], 'score' => ['🎯', 'Lead Score IA'], 'sites' => ['🔎', 'Analisador de sites'], 'pesquisa' => ['🧠', 'Pesquisa profunda'],
    'propostas' => ['📄', 'Propostas'], 'prompts' => ['📚', 'Prompts'], 'arena' => ['⚔️', 'Arena de IA']];
$aba = isset($abas[$_GET['aba'] ?? '']) ? $_GET['aba'] : 'painel';
$selId = (int)($_GET['id'] ?? 0);
$fmtNota = fn($n) => (float)$n > 0 ? number_format((float)$n, 1, ',', '') : '—';
$leadsOpc = $pronto ? $pdo->query("SELECT id, nome, cidade, COALESCE(tem_site,false) OR COALESCE(site,'') <> '' AS com_site FROM prospects
    WHERE COALESCE(status,'novo') <> 'descartado' ORDER BY COALESCE(score_ia, pontuacao, 0) DESC, nome LIMIT 500")->fetchAll() : [];
$selectLeads = function ($id, $soComSite = false, $vazio = 'Escolha um lead…') use ($leadsOpc, $selId) {
    $h = '<select id="' . $id . '" class="cm-sel" aria-label="' . e(rtrim($vazio, '…')) . '"><option value="">' . e($vazio) . '</option>';
    foreach ($leadsOpc as $l) {
        if ($soComSite && !pg_bool($l['com_site'])) continue;
        $h .= '<option value="' . (int)$l['id'] . '"' . ((int)$l['id'] === $selId ? ' selected' : '') . '>' . e($l['nome'] . ($l['cidade'] ? ' — ' . $l['cidade'] : '')) . '</option>';
    }
    return $h . '</select>';
};
?>
<!DOCTYPE html>
<html lang="pt-br">
<head><?= painel_head('Inteligência Comercial') ?>
<style>
.cm-abas { display: flex; gap: 6px; flex-wrap: wrap; margin-bottom: 18px; }
.cm-abas a { padding: 9px 14px; border-radius: 999px; border: 1px solid var(--border); background: var(--surface); color: var(--text); text-decoration: none; font-weight: 600; font-size: 14px; min-height: 40px; display: inline-flex; align-items: center; gap: 6px; }
.cm-abas a[aria-current] { border-color: var(--primary); background: var(--info-bg); box-shadow: 0 0 0 1px var(--primary) inset; }
.cm-abas a:focus-visible, .cm-card :focus-visible { outline: 3px solid var(--primary); outline-offset: 2px; }
.cm-grade { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 16px; align-items: start; }
.cm-card { background: var(--surface); border: 1px solid var(--border); border-radius: 16px; padding: 20px; display: grid; gap: 12px; min-width: 0; }
.cm-card h2 { margin: 0; font-size: 18px; } .cm-card h3 { margin: 0; font-size: 15px; }
.cm-card p { margin: 0; color: var(--text-dim); line-height: 1.5; }
.cm-largo { grid-column: 1 / -1; }
.cm-presenca { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
.cm-num { border-radius: 14px; padding: 16px; border: 1px solid var(--border); background: var(--surface-2); display: grid; gap: 2px; }
.cm-num strong { font-size: 34px; line-height: 1.1; font-variant-numeric: tabular-nums; }
.cm-num span { font-size: 13px; color: var(--text-dim); }
.cm-num.sem { border-color: rgba(242, 109, 109, .45); background: var(--danger-bg); } .cm-num.sem strong { color: #ff9d9d; }
.cm-num.com { border-color: rgba(62, 207, 142, .4); background: var(--ok-bg); } .cm-num.com strong { color: #8ff0c2; }
.cm-barra { height: 12px; border-radius: 8px; background: var(--ok); overflow: hidden; display: flex; }
.cm-barra i { display: block; height: 100%; background: var(--danger); }
.cm-insight { border-radius: 14px; padding: 16px; background: linear-gradient(135deg, rgba(91,124,255,.16), rgba(168,85,247,.12)); border: 1px solid rgba(91,124,255,.35); }
.cm-insight b { display: block; margin-bottom: 4px; } .cm-insight p { color: var(--text); }
.cm-kpis { display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); gap: 10px; }
.cm-kpis > div { background: var(--surface-2); border: 1px solid var(--border); border-radius: 12px; padding: 12px; display: grid; gap: 2px; }
.cm-kpis strong { font-size: 22px; font-variant-numeric: tabular-nums; } .cm-kpis span { font-size: 12px; color: var(--text-dim); }
.cm-tab { width: 100%; border-collapse: collapse; font-size: 14px; } .cm-rolar { overflow-x: auto; min-width: 0; position: relative; } .cm-card > * { min-width: 0; }
.cm-tab th, .cm-tab td { text-align: left; padding: 9px 8px; border-bottom: 1px solid var(--border); vertical-align: top; }
.cm-tab th { font-size: 12px; color: var(--text-dim); font-weight: 600; } .cm-tab td small { display: block; color: var(--text-dim); }
.cm-score { display: inline-grid; place-items: center; min-width: 42px; height: 30px; padding: 0 8px; border-radius: 8px; font-weight: 700; font-variant-numeric: tabular-nums; background: var(--surface-3); }
.cm-score.q { background: rgba(62,207,142,.18); color: #8ff0c2; } .cm-score.m { background: rgba(245,185,76,.16); color: #ffd98f; } .cm-score.f { background: var(--danger-bg); color: #ff9d9d; }
.cm-segs { display: grid; gap: 8px; } .cm-segs div { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 4px 10px; font-size: 13.5px; }
.cm-segs .t { grid-column: 1 / -1; height: 7px; border-radius: 5px; background: var(--surface-3); overflow: hidden; } .cm-segs .t i { display: block; height: 100%; background: var(--danger); }
.cm-funil { display: flex; gap: 6px; flex-wrap: wrap; } .cm-funil span { padding: 6px 10px; border-radius: 10px; background: var(--surface-2); border: 1px solid var(--border); font-size: 13px; } .cm-funil b { font-variant-numeric: tabular-nums; }
.cm-linha { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; }
.cm-sel, .cm-in, .cm-txt { background: var(--bg); color: var(--text); border: 1px solid var(--border); border-radius: 10px; padding: 10px 12px; font: inherit; font-size: 14px; min-height: 44px; min-width: 0; }
.cm-sel { flex: 1 1 240px; } .cm-in { flex: 1 1 260px; } .cm-txt { width: 100%; min-height: 120px; resize: vertical; line-height: 1.45; }
.cm-sel:focus, .cm-in:focus, .cm-txt:focus { border-color: var(--primary); outline: none; box-shadow: 0 0 0 3px rgba(91,124,255,.25); }
.cm-res { display: grid; gap: 10px; } .cm-res:empty { display: none; }
.cm-check { list-style: none; margin: 0; padding: 0; display: grid; gap: 6px; }
.cm-check li { display: grid; grid-template-columns: 26px 1fr; gap: 8px; padding: 10px 12px; border-radius: 10px; background: var(--surface-2); border: 1px solid var(--border); font-size: 14px; }
.cm-check li b { display: block; } .cm-check li span { color: var(--text-dim); font-size: 13px; }
.cm-check li.ok::before { content: "✓"; color: #8ff0c2; font-weight: 700; } .cm-check li.nao::before { content: "✕"; color: #ff9d9d; font-weight: 700; }
.cm-medidor { display: flex; align-items: center; gap: 14px; } .cm-medidor strong { font-size: 44px; line-height: 1; font-variant-numeric: tabular-nums; }
.cm-texto { white-space: pre-wrap; background: var(--surface-2); border: 1px solid var(--border); border-radius: 12px; padding: 14px; line-height: 1.55; font-size: 14.5px; overflow-wrap: anywhere; }
.cm-lista { margin: 0; padding-left: 18px; display: grid; gap: 4px; color: var(--text); line-height: 1.45; }
.cm-chips { display: flex; gap: 6px; flex-wrap: wrap; } .cm-chips button[aria-pressed="true"] { background: var(--primary-btn); border-color: var(--primary-btn); color: #fff; }
.cm-prompt { display: grid; gap: 6px; padding: 14px; border-radius: 12px; background: var(--surface-2); border: 1px solid var(--border); }
.cm-prompt p { font-size: 13.5px; }
.cm-arena { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 12px; }
.cm-arena .cm-card { background: var(--surface-2); } .cm-arena header { display: flex; justify-content: space-between; gap: 8px; align-items: baseline; }
.cm-carregando { color: var(--text-dim); font-size: 14px; } .cm-erro { color: #ff9d9d; font-size: 14px; }
.cm-tag { display: inline-block; font-size: 11.5px; padding: 2px 8px; border-radius: 999px; background: var(--surface-3); color: var(--text); font-weight: 600; }
@media (max-width: 640px) { .cm-presenca { grid-template-columns: 1fr 1fr; } .cm-num strong { font-size: 28px; } .cm-card { padding: 16px; } }
@media (prefers-reduced-motion: no-preference) { .cm-res.novo > * { animation: cmEntra .3s ease both; } @keyframes cmEntra { from { opacity: 0; transform: translateY(6px); } } }
</style>
</head>
<body>
<div class="layout">
<?php include '_sidebar.php'; ?>
<main class="content">
    <div class="page-header"><div><h1>🚀 Inteligência Comercial</h1>
        <p class="subtitulo">Onde estão as vendas: quem não aparece no Google, quem está pronto para fechar e o que falar com cada um.</p></div>
        <div class="acoes"><a class="btn btn-ghost" href="/admin/prospeccao.php">Buscar leads</a><a class="btn btn-ghost" href="/admin/ligacoes.php">Ligações</a></div></div>
    <?= flash_render() ?>
    <nav class="cm-abas" aria-label="Ferramentas comerciais">
        <?php foreach ($abas as $k => [$ic, $rot]): ?><a href="comercial.php?aba=<?= $k ?>"<?= $k === $aba ? ' aria-current="page"' : '' ?>><span aria-hidden="true"><?= $ic ?></span><?= e($rot) ?></a><?php endforeach; ?>
    </nav>
<?php if (!$pronto): ?>
    <div class="vazio-box"><h2>Preparando…</h2><p>O banco está sendo atualizado. Recarregue a página em alguns segundos.</p></div>
<?php elseif ($aba === 'painel'): $pn = com_painel(); ?>
    <?php if (!$pn['total']): ?>
    <div class="vazio-box"><h2>Nenhum lead ainda</h2><p>Busque empresas no Google Maps em <a href="/admin/prospeccao.php">Prospecção</a>; o painel se monta sozinho com elas.</p></div>
    <?php else: ?>
    <div class="cm-grade">
        <section class="cm-card" aria-labelledby="t-presenca">
            <h2 id="t-presenca">Presença digital no Google</h2>
            <div class="cm-presenca">
                <div class="cm-num sem"><strong><?= $pn['sem_site'] ?></strong><span>sem site · <?= $pn['pct_sem'] ?>%</span></div>
                <div class="cm-num com"><strong><?= $pn['com_site'] ?></strong><span>com site · <?= $pn['pct_com'] ?>%</span></div>
            </div>
            <div class="cm-barra" role="img" aria-label="<?= $pn['pct_sem'] ?>% sem site, <?= $pn['pct_com'] ?>% com site"><i style="width:<?= $pn['pct_sem'] ?>%"></i></div>
            <p>De <?= $pn['total'] ?> empresas encontradas (sem contar as descartadas).</p>
        </section>
        <section class="cm-card cm-insight" aria-labelledby="t-insight">
            <b id="t-insight">💡 Insight estratégico</b>
            <p><?= e($pn['insight']) ?></p>
        </section>
        <section class="cm-card" aria-labelledby="t-num">
            <h2 id="t-num">Números do funil</h2>
            <div class="cm-kpis">
                <div><strong><?= $fmtNota($pn['nota_media']) ?></strong><span>nota média no Google</span></div>
                <div><strong><?= $pn['quentes_ia'] ?></strong><span>leads quentes (Score IA 70+)</span></div>
                <div><strong><?= $pn['clientes'] ?></strong><span>viraram clientes</span></div>
            </div>
            <div class="cm-funil"><?php foreach (COM_STATUS as $k => $rot): ?><span><?= e($rot) ?> <b><?= (int)($pn['funil'][$k] ?? 0) ?></b></span><?php endforeach; ?></div>
        </section>
        <section class="cm-card cm-largo" aria-labelledby="t-top">
            <h2 id="t-top">Top oportunidades imediatas — sem site</h2>
            <p>Bem avaliadas e com movimento, mas invisíveis para quem procura no Google. Abra a pesquisa ou já gere a proposta.</p>
            <?php if (!$pn['top']): ?><p>Nenhuma empresa sem site no funil agora.</p><?php else: ?>
            <div class="cm-rolar"><table class="cm-tab"><thead><tr><th scope="col">Empresa</th><th scope="col">Google</th><th scope="col">Pontuação</th><th scope="col">Ações</th></tr></thead><tbody>
            <?php foreach ($pn['top'] as $t): $sc = $t['score_ia'] !== null ? (int)$t['score_ia'] : (int)$t['pontuacao']; ?>
                <tr><td><strong><?= e($t['nome']) ?></strong><small><?= e(trim(($t['categoria'] ?: '') . ' · ' . trim(($t['bairro'] ? $t['bairro'] . ', ' : '') . ($t['cidade'] ?? '')), ' ·')) ?></small></td>
                    <td><?= $fmtNota($t['nota']) ?> ★<small><?= (int)$t['avaliacoes'] ?> avaliações</small></td>
                    <td><span class="cm-score <?= $sc >= 70 ? 'q' : ($sc >= 40 ? 'm' : 'f') ?>"><?= $sc ?></span><small><?= $t['score_ia'] !== null ? 'Score IA' : 'automática' ?></small></td>
                    <td><div class="cm-linha"><a class="btn btn-sm btn-ghost" href="comercial.php?aba=pesquisa&amp;id=<?= (int)$t['id'] ?>">Pesquisar</a><a class="btn btn-sm" href="comercial.php?aba=propostas&amp;id=<?= (int)$t['id'] ?>">Proposta</a></div></td></tr>
            <?php endforeach; ?></tbody></table></div><?php endif; ?>
        </section>
        <section class="cm-card" aria-labelledby="t-seg">
            <h2 id="t-seg">Ramos com mais empresas sem site</h2>
            <div class="cm-segs"><?php foreach ($pn['por_seg'] as $s): $pc = $s['n'] ? round($s['sem'] / $s['n'] * 100) : 0; ?>
                <div><span><?= e($s['seg']) ?></span><span><?= (int)$s['sem'] ?>/<?= (int)$s['n'] ?> sem site</span><span class="t" aria-hidden="true"><i style="width:<?= $pc ?>%"></i></span></div>
            <?php endforeach; ?></div>
        </section>
    </div>
    <?php endif; ?>

<?php elseif ($aba === 'score'):
    $lista = $pdo->query("SELECT id, nome, categoria, cidade, nota, avaliacoes, site, tem_site, pontuacao, score_ia, score_ia_motivo, status FROM prospects
        WHERE COALESCE(status,'novo') NOT IN ('descartado','cliente') ORDER BY score_ia DESC NULLS LAST, pontuacao DESC NULLS LAST LIMIT 80")->fetchAll(); ?>
    <section class="cm-card">
        <h2>Lead Score IA</h2>
        <p>A IA lê os dados reais de cada lead (nota e avaliações do Google, site, WhatsApp, ramo e o que os clientes escrevem) e dá uma nota de 0 a 100 para a chance de fechar, com o motivo e o próximo passo.</p>
        <div class="cm-linha"><button class="btn btn-ia" type="button" id="cmScoreLote">Dar nota aos 10 primeiros sem nota</button><span class="cm-carregando" id="cmLoteInfo" aria-live="polite"></span></div>
        <?php if (!$lista): ?><p>Nenhum lead em aberto. Busque empresas em <a href="/admin/prospeccao.php">Prospecção</a>.</p><?php else: ?>
        <div class="cm-rolar"><table class="cm-tab"><thead><tr><th scope="col">Lead</th><th scope="col">Google</th><th scope="col">Site</th><th scope="col">Score IA</th><th scope="col">Motivo e próximo passo</th><th scope="col"><span class="sr-only">Ação</span></th></tr></thead><tbody>
        <?php foreach ($lista as $l): $m = json_decode((string)$l['score_ia_motivo'], true) ?: []; $s = $l['score_ia']; ?>
            <tr data-lead="<?= (int)$l['id'] ?>" data-sem="<?= $s === null ? 1 : 0 ?>">
                <td><strong><?= e($l['nome']) ?></strong><small><?= e(trim(($l['categoria'] ?: '') . ' · ' . ($l['cidade'] ?? ''), ' ·')) ?></small></td>
                <td><?= $fmtNota($l['nota']) ?> ★<small><?= (int)$l['avaliacoes'] ?> aval.</small></td>
                <td><?= com_tem_site($l) ? 'Tem' : '<strong>Não tem</strong>' ?></td>
                <td class="js-nota"><?php if ($s !== null): ?><span class="cm-score <?= $s >= 70 ? 'q' : ($s >= 40 ? 'm' : 'f') ?>"><?= (int)$s ?></span><?php else: ?><small>sem nota<br>(auto: <?= (int)$l['pontuacao'] ?>)</small><?php endif; ?></td>
                <td class="js-motivo"><?= e($m['motivo'] ?? '') ?><?php if (!empty($m['proximo_passo'])): ?><small>➜ <?= e($m['proximo_passo']) ?></small><?php endif; ?></td>
                <td><button class="btn btn-sm btn-ghost js-score" type="button">Dar nota</button></td></tr>
        <?php endforeach; ?></tbody></table></div><?php endif; ?>
    </section>

<?php elseif ($aba === 'sites'):
    $analisados = $pdo->query("SELECT id, nome, site, analise_site, analise_site_em FROM prospects WHERE analise_site IS NOT NULL ORDER BY analise_site_em DESC LIMIT 20")->fetchAll(); ?>
    <div class="cm-grade">
    <section class="cm-card cm-largo">
        <h2>Analisador de sites</h2>
        <p>Abre o site do lead como um celular e confere o que faz perder cliente: cadeado, versão de celular, velocidade, WhatsApp, agendamento/pedido, Google e se parece abandonado. No fim, a IA escreve o argumento de venda com os problemas reais.</p>
        <div class="cm-linha"><?= $selectLeads('cmSiteLead', true, 'Lead com site (opcional)…') ?><input class="cm-in" id="cmSiteUrl" type="url" inputmode="url" placeholder="ou cole o endereço: www.exemplo.com.br" aria-label="Endereço do site"><button class="btn btn-ia" type="button" id="cmAnalisar">Analisar site</button></div>
        <div class="cm-res" id="cmSiteRes" aria-live="polite"></div>
    </section>
    <?php if ($analisados): ?>
    <section class="cm-card cm-largo"><h2>Já analisados</h2>
        <div class="cm-rolar"><table class="cm-tab"><thead><tr><th scope="col">Lead</th><th scope="col">Nota do site</th><th scope="col">Principais problemas</th><th scope="col">Quando</th></tr></thead><tbody>
        <?php foreach ($analisados as $a): $an = json_decode((string)$a['analise_site'], true) ?: []; $n = (int)($an['nota'] ?? 0); $falhas = array_filter($an['itens'] ?? [], fn($i) => empty($i['ok'])); ?>
            <tr><td><strong><?= e($a['nome']) ?></strong><small><?= e($an['url'] ?? $a['site']) ?></small></td><td><span class="cm-score <?= $n >= 70 ? 'q' : ($n >= 40 ? 'm' : 'f') ?>"><?= $n ?></span></td>
                <td><?= e(implode(' · ', array_slice(array_column($falhas, 'rotulo'), 0, 3)) ?: 'Nenhum') ?></td><td><small><?= e(date('d/m H:i', strtotime($a['analise_site_em']))) ?></small></td></tr>
        <?php endforeach; ?></tbody></table></div></section>
    <?php endif; ?>
    </div>

<?php elseif ($aba === 'pesquisa'): $sel = $selId ? $lead($selId) : null; $doss = $sel ? (json_decode((string)$sel['pesquisa_ia'], true) ?: null) : null; ?>
    <section class="cm-card">
        <h2>Pesquisa profunda</h2>
        <p>Dossiê do lead para entrar na conversa sabendo do negócio: o que os clientes elogiam e reclamam no Google, onde o site/sistema ajuda, a primeira mensagem e as respostas para as objeções. Só usa dados reais; o que não existe aparece como "não informado".</p>
        <div class="cm-linha"><?= $selectLeads('cmPesqLead') ?><button class="btn btn-ia" type="button" id="cmPesquisar">Fazer pesquisa</button></div>
        <div class="cm-res" id="cmPesqRes" aria-live="polite"></div>
        <?php if ($doss): ?><script type="application/json" id="cmPesqSalva"><?= json_encode($doss + ['_em' => $sel['pesquisa_ia_em']], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script><?php endif; ?>
    </section>

<?php elseif ($aba === 'propostas'): $planos = com_planos(); $props = com_propostas(); ?>
    <div class="cm-grade">
    <section class="cm-card">
        <h2>Gerador de propostas</h2>
        <p>A IA monta a proposta com o diagnóstico real do lead e o preço de um plano cadastrado. Você recebe um link para mandar no WhatsApp; aqui aparece quando ele abre e quando aceita.</p>
        <?php if (!$planos): ?><p class="cm-erro">Cadastre um plano em <a href="/admin/planos.php">Planos</a> antes.</p><?php else: ?>
        <?= $selectLeads('cmPropLead') ?>
        <fieldset style="border:0;padding:0;margin:0;display:grid;gap:6px"><legend style="font-size:13px;color:var(--text-dim);margin-bottom:6px">Plano</legend>
            <div class="cm-chips" id="cmPropPlano"><?php foreach ($planos as $i => $pl): ?><button type="button" class="btn btn-sm btn-ghost" aria-pressed="<?= $i ? 'false' : 'true' ?>" data-plano="<?= (int)$pl['id'] ?>"><?= e($pl['nome']) ?> · R$ <?= number_format((float)$pl['valor'], 2, ',', '.') ?>/<?= $pl['ciclo'] === 'anual' ? 'ano' : 'mês' ?></button><?php endforeach; ?></div></fieldset>
        <label for="cmPropObs" style="font-size:13px;color:var(--text-dim)">Observação para a IA (opcional)</label>
        <textarea class="cm-txt" id="cmPropObs" maxlength="600" placeholder="Ex.: primeiro mês com desconto; ele quer cardápio com fotos"></textarea>
        <button class="btn btn-ia" type="button" id="cmGerarProp">Gerar proposta</button>
        <div class="cm-res" id="cmPropRes" aria-live="polite"></div>
        <?php endif; ?>
    </section>
    <section class="cm-card"><h2>Propostas enviadas</h2>
        <?php if (!$props): ?><p>Nenhuma proposta ainda.</p><?php else: ?>
        <div class="cm-rolar"><table class="cm-tab"><thead><tr><th scope="col">Proposta</th><th scope="col">Situação</th><th scope="col"><span class="sr-only">Link</span></th></tr></thead><tbody>
        <?php foreach ($props as $pr): ?>
            <tr><td><strong><?= e($pr['lead_nome'] ?: $pr['titulo']) ?></strong><small>R$ <?= number_format((float)$pr['valor'], 2, ',', '.') ?> · <?= e(date('d/m', strtotime($pr['criado_em']))) ?></small></td>
                <td><?php if ($pr['aceita_em']): ?><span class="badge badge-ativo">Aceita <?= e(date('d/m H:i', strtotime($pr['aceita_em']))) ?></span><?php elseif ($pr['vista_em']): ?><span class="badge badge-pendente">Aberta <?= (int)$pr['vistas'] ?>×</span><small>última: <?= e(date('d/m H:i', strtotime($pr['vista_em']))) ?></small><?php else: ?><span class="badge badge-site">Não aberta</span><?php endif; ?></td>
                <td><button class="btn btn-sm btn-ghost js-copiar" type="button" data-link="<?= e(com_link_proposta($pr['token'])) ?>">Copiar link</button></td></tr>
        <?php endforeach; ?></tbody></table></div><?php endif; ?>
    </section>
    </div>

<?php elseif ($aba === 'prompts'): $prs = com_prompts(); $cats = array_values(array_unique(array_merge(['Abordagem', 'Objeções', 'Ligação', 'Marketing', 'Pesquisa'], array_column($prs, 'categoria')))); ?>
    <div class="cm-grade">
    <section class="cm-card cm-largo">
        <h2>Biblioteca de prompts</h2>
        <p>Pedidos prontos para a IA. Escolha um lead e os campos <code>{nome}</code>, <code>{categoria}</code>, <code>{cidade}</code>, <code>{nota}</code> e <code>{avaliacoes}</code> são preenchidos sozinhos.</p>
        <div class="cm-linha"><?= $selectLeads('cmPromptLead', false, 'Lead para preencher (opcional)…') ?></div>
        <div class="cm-grade">
        <?php foreach ($prs as $pr): ?>
            <article class="cm-prompt" data-texto="<?= e($pr['texto']) ?>" data-pid="<?= e((string)$pr['id']) ?>">
                <div class="cm-linha" style="justify-content:space-between"><h3><?= e($pr['titulo']) ?></h3><span class="cm-tag"><?= e($pr['categoria']) ?></span></div>
                <p><?= e(mb_strimwidth($pr['texto'], 0, 180, '…')) ?></p>
                <div class="cm-linha"><button class="btn btn-sm btn-ia js-rodar" type="button">Usar com IA</button><button class="btn btn-sm btn-ghost js-arena" type="button">Levar para a Arena</button>
                <?php if (empty($pr['padrao'])): ?><form method="post" onsubmit="return confirm('Apagar este prompt?')"><?= csrf_campo() ?><input type="hidden" name="acao" value="prompt_apagar"><input type="hidden" name="pid" value="<?= (int)$pr['id'] ?>"><button class="btn btn-sm btn-perigo" type="submit">Apagar</button></form><?php endif; ?></div>
                <div class="cm-res"></div>
            </article>
        <?php endforeach; ?>
        </div>
    </section>
    <section class="cm-card cm-largo">
        <h2>Novo prompt</h2>
        <form method="post" style="display:grid;gap:10px"><?= csrf_campo() ?><input type="hidden" name="acao" value="prompt_salvar"><input type="hidden" name="categoria" id="cmCat" value="<?= e($cats[0]) ?>">
            <label for="cmPTit" style="font-size:13px;color:var(--text-dim)">Título</label><input class="cm-in" id="cmPTit" name="titulo" maxlength="120" required>
            <span style="font-size:13px;color:var(--text-dim)">Categoria</span>
            <div class="cm-chips" id="cmCats"><?php foreach ($cats as $i => $c): ?><button type="button" class="btn btn-sm btn-ghost" aria-pressed="<?= $i ? 'false' : 'true' ?>" data-cat="<?= e($c) ?>"><?= e($c) ?></button><?php endforeach; ?></div>
            <label for="cmPTxt" style="font-size:13px;color:var(--text-dim)">Texto do prompt</label>
            <textarea class="cm-txt" id="cmPTxt" name="texto" maxlength="6000" required placeholder="Ex.: Escreva uma mensagem para {nome}, {categoria} em {cidade}…"></textarea>
            <div class="cm-chips" aria-label="Inserir campo"><?php foreach (['{nome}', '{categoria}', '{cidade}', '{bairro}', '{nota}', '{avaliacoes}'] as $v): ?><button type="button" class="btn btn-sm btn-ghost js-var" data-var="<?= $v ?>">+ <?= $v ?></button><?php endforeach; ?></div>
            <button class="btn" type="submit">Salvar prompt</button>
        </form>
    </section>
    </div>

<?php elseif ($aba === 'arena'): $ias = com_ias_disponiveis(); $votos = json_decode((string)get_config('com_arena_votos', '{}'), true) ?: []; ?>
    <section class="cm-card">
        <h2>Arena de IA <span class="cm-tag">BETA</span></h2>
        <p>O mesmo pedido para cada IA configurada, lado a lado, com o tempo de resposta. Vote na melhor: o placar mostra qual escreve melhor para vender.</p>
        <?php if (!$ias): ?><p class="cm-erro">Nenhuma IA configurada. Cole a chave do Gemini, Claude ou OpenAI em <a href="/admin/configuracoes.php">Configurações</a>.</p><?php else: ?>
        <p>IAs na arena: <strong><?= e(implode(', ', array_map('ia_nome_provedor', $ias))) ?></strong><?php if ($votos): arsort($votos); ?> · Placar: <?= e(implode(' · ', array_map(fn($k, $v) => ia_nome_provedor($k) . ' ' . $v, array_keys($votos), $votos))) ?><?php endif; ?></p>
        <div class="cm-linha"><?= $selectLeads('cmArenaLead', false, 'Lead para preencher (opcional)…') ?></div>
        <label class="sr-only" for="cmArenaTxt">Pedido</label>
        <textarea class="cm-txt" id="cmArenaTxt" placeholder="Ex.: Escreva a primeira mensagem de WhatsApp para {nome}, {categoria} em {cidade}."></textarea>
        <div class="cm-linha"><button class="btn btn-ia" type="button" id="cmArenaIr">Comparar respostas</button>
            <a class="btn btn-ghost" href="https://aistudio.google.com/" target="_blank" rel="noopener">Abrir o Google AI Studio ↗</a></div>
        <div class="cm-res cm-arena" id="cmArenaRes" aria-live="polite"></div>
        <?php endif; ?>
    </section>
<?php endif; ?>
</main>
</div>
<script>
(function () {
  'use strict';
  var CSRF = document.querySelector('meta[name="csrf-token"]').content;
  var $ = function (id) { return document.getElementById(id); };
  function api(dados) {
    var fd = new FormData(); fd.append('csrf_token', CSRF);
    Object.keys(dados).forEach(function (k) { fd.append(k, dados[k]); });
    // resultados que chegam depois de um clique entram com animação (o que já estava salvo aparece direto)
    [].forEach.call(document.querySelectorAll('.cm-res'), function (b) { b.classList.add('novo'); });
    return fetch('comercial.php', { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
      .then(function (r) { return r.json(); }).catch(function () { return { ok: false, erro: 'Sem conexão ou a IA demorou demais. Tente de novo.' }; });
  }
  function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; }
  function classe(n) { return n >= 70 ? 'q' : (n >= 40 ? 'm' : 'f'); }
  function ocupado(bt, sim, txt) { if (!bt) return; if (sim) { bt.dataset.rot = bt.textContent; bt.textContent = txt || 'Trabalhando…'; bt.disabled = true; } else { bt.textContent = bt.dataset.rot || bt.textContent; bt.disabled = false; } }
  function lista(arr) { return arr && arr.length ? '<ul class="cm-lista">' + arr.map(function (x) { return '<li>' + esc(x) + '</li>'; }).join('') + '</ul>' : '<p>Não informado.</p>'; }
  function copiar(txt, bt) { (navigator.clipboard ? navigator.clipboard.writeText(txt) : Promise.reject()).then(function () { if (bt) { var t = bt.textContent; bt.textContent = 'Copiado ✓'; setTimeout(function () { bt.textContent = t; }, 1500); } }, function () { prompt('Copie:', txt); }); }
  function grupo(sel) { [].forEach.call(document.querySelectorAll(sel), function (box) { box.addEventListener('click', function (ev) { var b = ev.target.closest('button'); if (!b) return; [].forEach.call(box.querySelectorAll('button'), function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); }); if (b.dataset.cat && $('cmCat')) $('cmCat').value = b.dataset.cat; }); }); }
  grupo('#cmPropPlano'); grupo('#cmCats');
  [].forEach.call(document.querySelectorAll('.js-copiar'), function (b) { b.addEventListener('click', function () { copiar(b.dataset.link, b); }); });

  // ---- Lead Score ----
  function pontuar(tr) {
    var bt = tr.querySelector('.js-score'); ocupado(bt, true, 'Lendo…');
    return api({ acao: 'score', id: tr.dataset.lead }).then(function (r) {
      ocupado(bt, false);
      if (!r.ok) { tr.querySelector('.js-motivo').innerHTML = '<span class="cm-erro">' + esc(r.erro) + '</span>'; return false; }
      tr.dataset.sem = '0';
      tr.querySelector('.js-nota').innerHTML = '<span class="cm-score ' + classe(r.nota) + '">' + r.nota + '</span>';
      tr.querySelector('.js-motivo').innerHTML = esc(r.motivo) + (r.proximo_passo ? '<small>➜ ' + esc(r.proximo_passo) + '</small>' : '');
      return true;
    });
  }
  [].forEach.call(document.querySelectorAll('.js-score'), function (b) { b.addEventListener('click', function () { pontuar(b.closest('tr')); }); });
  if ($('cmScoreLote')) $('cmScoreLote').addEventListener('click', function () {
    var bt = this, fila = [].slice.call(document.querySelectorAll('tr[data-sem="1"]')).slice(0, 10), feitos = 0;
    if (!fila.length) { $('cmLoteInfo').textContent = 'Todos já têm nota.'; return; }
    ocupado(bt, true, 'Dando notas…');
    (function prox() {
      if (!fila.length) { ocupado(bt, false); $('cmLoteInfo').textContent = feitos + ' lead(s) com nota nova.'; return; }
      $('cmLoteInfo').textContent = 'Faltam ' + fila.length + '…';
      pontuar(fila.shift()).then(function (ok) { if (ok) feitos++; prox(); });
    })();
  });

  // ---- Analisador ----
  if ($('cmAnalisar')) $('cmAnalisar').addEventListener('click', function () {
    var bt = this, id = $('cmSiteLead').value, url = $('cmSiteUrl').value.trim(), box = $('cmSiteRes');
    if (!id && !url) { box.innerHTML = '<p class="cm-erro">Escolha um lead com site ou cole o endereço.</p>'; return; }
    ocupado(bt, true, 'Abrindo o site…'); box.innerHTML = '<p class="cm-carregando">Abrindo o site e medindo… pode levar até 30 segundos.</p>';
    api({ acao: 'analisar', id: id, url: url }).then(function (r) {
      ocupado(bt, false);
      if (!r.ok) { box.innerHTML = '<p class="cm-erro">' + esc(r.erro) + '</p>'; return; }
      var h = '<div class="cm-medidor"><strong class="cm-score ' + classe(r.nota) + '" style="font-size:34px;height:auto;padding:8px 14px">' + r.nota + '</strong><div><b>Nota do site</b><p>' + esc(r.url) + (r.plataforma ? ' · feito em ' + esc(r.plataforma) : '') + '</p></div></div>';
      h += '<ul class="cm-check">' + r.itens.map(function (i) { return '<li class="' + (i.ok ? 'ok' : 'nao') + '"><div><b>' + esc(i.rotulo) + '</b><span>' + esc(i.detalhe) + '</span></div></li>'; }).join('') + '</ul>';
      if (r.argumento) h += '<h3>Argumento de venda</h3><div class="cm-texto">' + esc(r.argumento) + '</div><div class="cm-linha"><button class="btn btn-sm btn-ghost" type="button" id="cmCopArg">Copiar argumento</button></div>';
      else if (r.aviso_ia) h += '<p class="cm-carregando">Sem argumento da IA agora (' + esc(r.aviso_ia) + '). Use os itens marcados com ✕ na conversa.</p>';
      box.innerHTML = h;
      if ($('cmCopArg')) $('cmCopArg').addEventListener('click', function () { copiar(r.argumento, this); });
    });
  });

  // ---- Pesquisa ----
  function dossie(d) {
    var h = '<div class="cm-texto" style="white-space:normal"><b>Resumo</b><p>' + esc(d.resumo || 'Não informado.') + '</p></div>';
    h += '<div class="cm-grade"><div class="cm-card"><h3>👍 O que elogiam</h3>' + lista(d.pontos_fortes) + '</div><div class="cm-card"><h3>👎 O que reclamam</h3>' + lista(d.reclamacoes) + '</div><div class="cm-card"><h3>🎯 Onde ajudamos</h3>' + lista(d.oportunidades) + '</div></div>';
    if (d.abordagem) h += '<h3>Primeira mensagem</h3><div class="cm-texto">' + esc(d.abordagem) + '</div><div class="cm-linha"><button class="btn btn-sm btn-ghost js-cop" type="button">Copiar mensagem</button>' + (d.melhor_horario ? '<span class="cm-carregando">🕒 ' + esc(d.melhor_horario) + '</span>' : '') + '</div>';
    if (d.objecoes && d.objecoes.length) h += '<h3>Objeções e respostas</h3>' + d.objecoes.map(function (o) { return '<details class="cm-prompt"><summary><b>' + esc(o.objecao) + '</b></summary><p>' + esc(o.resposta) + '</p></details>'; }).join('');
    if (d._em) h += '<p class="cm-carregando">Pesquisa feita em ' + esc(String(d._em).slice(0, 16).replace('T', ' ')) + '.</p>';
    var box = $('cmPesqRes'); box.innerHTML = h;
    var c = box.querySelector('.js-cop'); if (c) c.addEventListener('click', function () { copiar(d.abordagem, c); });
  }
  if ($('cmPesqSalva')) { try { dossie(JSON.parse($('cmPesqSalva').textContent)); } catch (e) {} }
  if ($('cmPesquisar')) $('cmPesquisar').addEventListener('click', function () {
    var bt = this, id = $('cmPesqLead').value;
    if (!id) { $('cmPesqRes').innerHTML = '<p class="cm-erro">Escolha um lead.</p>'; return; }
    ocupado(bt, true, 'Pesquisando…'); $('cmPesqRes').innerHTML = '<p class="cm-carregando">Lendo as avaliações e montando o dossiê…</p>';
    api({ acao: 'pesquisa', id: id }).then(function (r) { ocupado(bt, false); if (!r.ok) { $('cmPesqRes').innerHTML = '<p class="cm-erro">' + esc(r.erro) + '</p>'; return; } dossie(r); });
  });

  // ---- Propostas ----
  if ($('cmGerarProp')) $('cmGerarProp').addEventListener('click', function () {
    var bt = this, id = $('cmPropLead').value, pl = document.querySelector('#cmPropPlano [aria-pressed="true"]'), box = $('cmPropRes');
    if (!id) { box.innerHTML = '<p class="cm-erro">Escolha um lead.</p>'; return; }
    ocupado(bt, true, 'Escrevendo a proposta…'); box.innerHTML = '<p class="cm-carregando">Escrevendo a proposta com os dados do lead…</p>';
    api({ acao: 'proposta', id: id, plano: pl ? pl.dataset.plano : 0, obs: $('cmPropObs').value }).then(function (r) {
      ocupado(bt, false);
      if (!r.ok) { box.innerHTML = '<p class="cm-erro">' + esc(r.erro) + '</p>'; return; }
      box.innerHTML = '<p><b>' + esc(r.titulo) + '</b></p><div class="cm-texto">' + esc(r.link) + '</div><div class="cm-linha"><a class="btn btn-sm" href="' + esc(r.link) + '" target="_blank" rel="noopener">Ver proposta ↗</a><button class="btn btn-sm btn-ghost" type="button" id="cmCopProp">Copiar link</button></div><p class="cm-carregando">Recarregue a página para ver na lista.</p>';
      $('cmCopProp').addEventListener('click', function () { copiar(r.link, this); });
    });
  });

  // ---- Prompts ----
  [].forEach.call(document.querySelectorAll('.js-var'), function (b) { b.addEventListener('click', function () { var t = $('cmPTxt'), i = t.selectionStart || t.value.length; t.value = t.value.slice(0, i) + b.dataset.var + t.value.slice(t.selectionEnd || i); t.focus(); }); });
  [].forEach.call(document.querySelectorAll('.js-rodar'), function (b) { b.addEventListener('click', function () {
    var card = b.closest('.cm-prompt'), box = card.querySelector('.cm-res');
    ocupado(b, true, 'Escrevendo…'); box.innerHTML = '<p class="cm-carregando">A IA está escrevendo…</p>';
    api({ acao: 'prompt_rodar', texto: card.dataset.texto, pid: card.dataset.pid, id: $('cmPromptLead') ? $('cmPromptLead').value : '' }).then(function (r) {
      ocupado(b, false);
      if (!r.ok) { box.innerHTML = '<p class="cm-erro">' + esc(r.erro) + '</p>'; return; }
      box.innerHTML = '<div class="cm-texto">' + esc(r.texto) + '</div><div class="cm-linha"><button class="btn btn-sm btn-ghost" type="button">Copiar</button></div>';
      box.querySelector('button').addEventListener('click', function () { copiar(r.texto, this); });
    });
  }); });
  [].forEach.call(document.querySelectorAll('.js-arena'), function (b) { b.addEventListener('click', function () {
    try { sessionStorage.setItem('cmArena', b.closest('.cm-prompt').dataset.texto); } catch (e) {}
    location.href = 'comercial.php?aba=arena' + ($('cmPromptLead') && $('cmPromptLead').value ? '&id=' + $('cmPromptLead').value : '');
  }); });

  // ---- Arena ----
  if ($('cmArenaTxt')) { try { var guardado = sessionStorage.getItem('cmArena'); if (guardado) { $('cmArenaTxt').value = guardado; sessionStorage.removeItem('cmArena'); } } catch (e) {} }
  if ($('cmArenaIr')) $('cmArenaIr').addEventListener('click', function () {
    var bt = this, box = $('cmArenaRes'), txt = $('cmArenaTxt').value.trim();
    if (!txt) { box.innerHTML = '<p class="cm-erro">Escreva o pedido.</p>'; return; }
    ocupado(bt, true, 'Perguntando às IAs…'); box.innerHTML = '<p class="cm-carregando">Mandando o mesmo pedido para cada IA…</p>';
    api({ acao: 'arena', texto: txt, id: $('cmArenaLead').value }).then(function (r) {
      ocupado(bt, false);
      if (!r.ok) { box.innerHTML = '<p class="cm-erro">' + esc(r.erro) + '</p>'; return; }
      box.innerHTML = r.respostas.map(function (x) {
        return '<article class="cm-card"><header><h3>' + esc(x.nome) + '</h3><span class="cm-tag">' + (x.ms / 1000).toFixed(1).replace('.', ',') + ' s</span></header>'
          + (x.ok ? '<div class="cm-texto">' + esc(x.texto) + '</div><div class="cm-linha"><button class="btn btn-sm js-voto" type="button" data-prov="' + esc(x.provedor) + '">👍 Esta é a melhor</button><button class="btn btn-sm btn-ghost js-copia" type="button">Copiar</button></div>' : '<p class="cm-erro">' + esc(x.erro) + '</p>') + '</article>';
      }).join('');
      [].forEach.call(box.querySelectorAll('.js-voto'), function (v) { v.addEventListener('click', function () { api({ acao: 'voto', provedor: v.dataset.prov }); [].forEach.call(box.querySelectorAll('.js-voto'), function (o) { o.disabled = true; }); v.textContent = 'Voto registrado ✓'; }); });
      [].forEach.call(box.querySelectorAll('.js-copia'), function (c) { c.addEventListener('click', function () { copiar(c.closest('.cm-card').querySelector('.cm-texto').textContent, c); }); });
    });
  });
})();
</script>
</body>
</html>
