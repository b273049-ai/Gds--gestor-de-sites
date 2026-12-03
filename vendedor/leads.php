<?php
// ============================================================
// ÁREA DO VENDEDOR — Meus leads.
// Buscar negócios sem site (quem o vendedor achar fica reservado para ele), chamar no
// WhatsApp com a mensagem pronta (no nome do vendedor), mandar a prévia do site,
// acompanhar a situação e registrar a venda (taxa mínima e plano mínimo conferidos aqui).
// Todo lead é conferido como do vendedor logado (WHERE id=? AND vendedor_id=?).
// ============================================================
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/vendedores.php';
exigir_login('vendedor');
gds_garantir_schema();

$vid = vend_id();
$pronto = vend_pronto();
$cfg = vend_config();
$voltar = function ($ancora = '') {
    $f = preg_replace('/[^a-z]/', '', (string)($_POST['f'] ?? ''));
    header('Location: leads.php' . ($f ? '?f=' . $f : '') . $ancora, true, 303); exit;
};

if ($pronto && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $acao = (string)($_POST['acao'] ?? '');
    $id = (int)($_POST['id'] ?? 0);
    if ($acao === 'buscar') {
        @set_time_limit(90);
        $r = vend_buscar($vid, $_POST['termo'] ?? '', $_POST['cidade'] ?? '');
        if (!$r['ok']) flash('erro', $r['erro']);
        else {
            set_config('vend_ultima_cidade_' . $vid, mb_substr(trim(strip_tags((string)($_POST['cidade'] ?? ''))), 0, 80));
            flash($r['novos'] ? 'sucesso' : 'aviso', $r['novos']
                ? "Achei {$r['encontrados']} negócio(s) e {$r['novos']} sem site ficaram reservados para você. Buscas restantes hoje: {$r['restam']}."
                : "Achei {$r['encontrados']} negócio(s), mas nenhum novo sem site" . ($r['de_outros'] ? " ({$r['de_outros']} já são de outros vendedores)" : '') . '. Tente outro tipo de negócio ou outro bairro.');
        }
        $voltar();
    }
    $p = vend_lead($vid, $id);
    if (!$p) { flash('erro', 'Lead não encontrado na sua lista.'); $voltar(); }
    switch ($acao) {
        case 'chamar':      // registra o contato e abre o WhatsApp com a mensagem pronta
        case 'previa_whats':
            $passo = $acao === 'previa_whats' ? 'previa' : min(3, (int)$p['passo'] + 1);
            $txt = vend_mensagem($p, $passo, $_SESSION['nome'] ?? '');
            $link = vend_link_whatsapp($p, $txt);
            if ($link === '') { flash('erro', 'Este lead não tem telefone.'); $voltar('#l' . $id); }
            if ($acao === 'chamar') prosp_registrar_envio($p['id']);
            else $pdo->prepare("UPDATE prospects SET status = CASE WHEN status IN ('novo','contatado') THEN 'respondeu' ELSE status END, atualizado_em=NOW() WHERE id=? AND vendedor_id=?")->execute([$p['id'], $vid]);
            header('Location: ' . $link, true, 303); exit;
        case 'ver_previa':
            header('Location: ' . prosp_link_previa($p), true, 303); exit;
        case 'status':
            $st = array_key_exists($_POST['status'] ?? '', VEND_STATUS_LEAD) && $_POST['status'] !== 'fechado' ? $_POST['status'] : null;
            if ($st) $pdo->prepare("UPDATE prospects SET status=?, proximo_contato = CASE WHEN ? IN ('descartado','negociando') THEN NULL ELSE proximo_contato END, atualizado_em=NOW() WHERE id=? AND vendedor_id=?")
                ->execute([$st, $st, $p['id'], $vid]);
            flash('sucesso', 'Situação atualizada.');
            $voltar('#l' . $id);
        case 'adiar':
            $pdo->prepare("UPDATE prospects SET proximo_contato = CURRENT_DATE + ?, atualizado_em=NOW() WHERE id=? AND vendedor_id=?")->execute([max(1, min(30, (int)($_POST['dias'] ?? 2))), $p['id'], $vid]);
            flash('sucesso', 'Combinado: ele volta para a sua lista de hoje no dia marcado.');
            $voltar('#l' . $id);
        case 'obs':
            $pdo->prepare("UPDATE prospects SET observacoes=?, atualizado_em=NOW() WHERE id=? AND vendedor_id=?")->execute([mb_substr(trim((string)($_POST['observacoes'] ?? '')), 0, 2000), $p['id'], $vid]);
            flash('sucesso', 'Anotação salva.');
            $voltar('#l' . $id);
        case 'fechar':
            @set_time_limit(120);
            $r = vend_fechar($vid, $p['id'], valor_decimal($_POST['valor_criacao'] ?? '0'), (int)($_POST['plano_id'] ?? 0), (string)($_POST['email'] ?? ''));
            if (!$r['ok']) { flash('erro', $r['erro']); $voltar('#l' . $id); }
            // login do cliente: mostrado uma única vez para o vendedor entregar ao cliente
            $_SESSION['vend_venda_nova'] = ['nome' => $p['nome'], 'url' => $r['url'], 'email' => $r['email'] ?? '', 'senha' => $r['senha'] ?? '',
                'comissao' => $r['comissao'], 'valor' => $r['valor_criacao'], 'plano' => $r['plano'], 'valor_plano' => $r['valor_plano']];
            header('Location: leads.php?f=fechado', true, 303); exit;
        default:
            http_response_code(400); exit('Ação desconhecida.');
    }
}

$filtros = ['hoje' => 'Para hoje', 'ativos' => 'Todos ativos', 'negociando' => 'Negociando', 'respondeu' => 'Responderam', 'fechado' => 'Fechados', 'descartado' => 'Descartados'];
$f = array_key_exists($_GET['f'] ?? '', $filtros) ? $_GET['f'] : 'ativos';
$leads = $pronto ? vend_leads($vid, $f, 200) : [];

// Rota de visitas: os leads de hoje com endereço, em ordem, no Google Maps (até 10 paradas)
$rota = '';
if ($pronto) {
    $paradas = [];
    foreach (vend_leads($vid, 'hoje', 40) as $l) {
        if ((float)($l['lat'] ?? 0) && (float)($l['lng'] ?? 0)) $paradas[] = round((float)$l['lat'], 6) . ',' . round((float)$l['lng'], 6);
        elseif (trim((string)($l['endereco'] ?? '')) !== '') $paradas[] = mb_substr(trim($l['endereco'] . ' ' . ($l['cidade'] ?? '')), 0, 150);
        if (count($paradas) >= 10) break;
    }
    if ($paradas) {
        $destino = array_pop($paradas);
        $rota = 'https://www.google.com/maps/dir/?api=1&travelmode=driving&destination=' . rawurlencode($destino) . ($paradas ? '&waypoints=' . rawurlencode(implode('|', $paradas)) : '');
    }
}
$planos = $pronto ? vend_planos() : [];
$vendaNova = $_SESSION['vend_venda_nova'] ?? null; unset($_SESSION['vend_venda_nova']);
$cidade = $pronto ? get_config('vend_ultima_cidade_' . $vid, '') : '';
$restam = max(0, $cfg['buscas_dia'] - ($pronto ? vend_buscas_hoje($vid) : 0));
$sugestoes = ['Barbearia', 'Salão de beleza', 'Pet shop', 'Hamburgueria', 'Pizzaria', 'Açaí', 'Estética', 'Oficina mecânica', 'Dentista', 'Academia', 'Manicure', 'Lava-rápido'];
?>
<!DOCTYPE html>
<html lang="pt-br">
<head><?= painel_head('Meus leads · Área do vendedor') ?>
<style>
.vl-busca { display: grid; gap: 12px; }
.vl-busca .linha { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 220px), 1fr)); gap: 12px; align-items: end; }
.vl-busca label { display: grid; gap: 6px; font-size: 13px; color: var(--text-dim); }
.vl-busca input { min-height: 44px; }
.vl-chips, .vl-filtros { display: flex; gap: 8px; flex-wrap: wrap; }
.vl-chips button, .vl-filtros a { min-height: 40px; padding: 8px 14px; border-radius: 999px; border: 1px solid var(--border); background: var(--surface); color: var(--text); font: inherit; font-size: 14px; cursor: pointer; text-decoration: none; display: inline-flex; align-items: center; }
.vl-filtros a[aria-current] { border-color: var(--primary); box-shadow: 0 0 0 1px var(--primary) inset; font-weight: 600; }
.vl-filtros { margin: 18px 0 14px; } @media (max-width: 700px) { .vl-filtros { flex-wrap: nowrap; overflow-x: auto; padding-bottom: 4px; } .vl-filtros a { flex: none; } }
.vl-lista { display: grid; gap: 12px; }
.vl-lead { background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius); padding: 16px; display: grid; gap: 12px; min-width: 0; scroll-margin-top: 80px; }
.vl-lead:target { border-color: var(--primary); box-shadow: 0 0 0 2px rgba(99,102,241,.25); }
.vl-topo { display: flex; justify-content: space-between; gap: 10px; align-items: flex-start; flex-wrap: wrap; }
.vl-topo h3 { margin: 0; font-size: 16px; } .vl-topo small { color: var(--text-dim); display: block; margin-top: 2px; }
.vl-tags { display: flex; gap: 6px; flex-wrap: wrap; }
.vl-tag { font-size: 12px; padding: 3px 9px; border-radius: 999px; border: 1px solid var(--border); white-space: nowrap; }
.vl-tag.quente { color: #ea580c; border-color: rgba(234,88,12,.45); } .vl-tag.ok { color: #16a34a; border-color: rgba(22,163,74,.45); }
.vl-acoes { display: flex; gap: 8px; flex-wrap: wrap; } .vl-acoes form { margin: 0; }
.vl-acoes .btn { min-height: 44px; }
.vl-kit { margin-top: 8px; }
.vl-mais { border-top: 1px solid var(--border); padding-top: 10px; }
.vl-mais summary { cursor: pointer; font-weight: 600; min-height: 44px; display: flex; align-items: center; }
.vl-mais .conteudo { display: grid; gap: 14px; padding-top: 8px; }
.vl-status { display: flex; gap: 6px; flex-wrap: wrap; } .vl-status button { min-height: 40px; }
.vl-status button[aria-pressed="true"] { border-color: var(--primary); box-shadow: 0 0 0 1px var(--primary) inset; }
.vl-fechar { border: 1px solid rgba(34,197,94,.45); background: rgba(34,197,94,.05); border-radius: 12px; padding: 14px; display: grid; gap: 12px; }
.vl-fechar h4 { margin: 0; } .vl-fechar label { display: grid; gap: 6px; font-size: 13px; color: var(--text-dim); }
.vl-fechar input[type=number], .vl-fechar input[type=email] { min-height: 44px; max-width: 260px; }
.vl-planos { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 8px; }
.vl-planos label { border: 1px solid var(--border); border-radius: 10px; padding: 10px 12px; cursor: pointer; color: var(--text); display: flex; gap: 8px; align-items: center; min-height: 44px; }
.vl-planos label:has(input:checked) { border-color: #16a34a; box-shadow: 0 0 0 1px #16a34a inset; }
.vl-presets { display: flex; gap: 6px; flex-wrap: wrap; } .vl-presets button { min-height: 40px; }
.vl-nova { border: 2px solid #16a34a; border-radius: var(--radius); padding: 18px; margin-bottom: 18px; background: rgba(34,197,94,.06); }
.vl-nova h2 { margin: 0 0 6px; } .vl-nova dl { display: grid; grid-template-columns: auto 1fr; gap: 6px 12px; margin: 12px 0; } .vl-nova dt { color: var(--text-dim); } .vl-nova dd { margin: 0; font-weight: 600; overflow-wrap: anywhere; }
.vl-obs textarea { width: 100%; min-height: 70px; }
</style>
</head>
<body>
<div class="layout">
<?php include '_sidebar.php'; ?>
<main class="content">
    <div class="page-header"><div><h1>Meus leads</h1><p class="subtitulo">Negócios sem site reservados para você. Chame no WhatsApp, mande a prévia e registre a venda.</p></div>
        <?php if ($rota): ?><div><a class="btn btn-ghost" href="<?= e($rota) ?>" target="_blank" rel="noopener noreferrer"><?= icone('mapa') ?> Rota de visitas de hoje</a></div><?php endif; ?></div>
    <?= flash_render() ?>
<?php if (!$pronto): ?>
    <div class="vazio-box"><h2>Preparando…</h2><p>O banco está sendo atualizado. Recarregue em alguns segundos.</p></div>
<?php else: ?>
    <?php if ($vendaNova): ?>
    <section class="vl-nova" role="status">
        <h2>Venda registrada: <?= e($vendaNova['nome']) ?> 🎉</h2>
        <p>Criação de <?= e(vend_dinheiro($vendaNova['valor'])) ?> + plano <?= e($vendaNova['plano']) ?> (<?= e(vend_dinheiro($vendaNova['valor_plano'])) ?>/mês). Sua comissão de <b><?= e(vend_dinheiro($vendaNova['comissao'])) ?></b> é liberada quando o cliente pagar a criação.</p>
        <p>Entregue ao cliente o site e o acesso ao painel dele (anote agora: a senha aparece só desta vez):</p>
        <dl><dt>Site</dt><dd><a class="link" href="<?= e($vendaNova['url']) ?>" target="_blank" rel="noopener"><?= e($vendaNova['url']) ?></a></dd>
            <dt>Painel</dt><dd><?= e(prosp_url_base()) ?>/login.php</dd>
            <dt>E-mail</dt><dd><?= e($vendaNova['email']) ?></dd><dt>Senha</dt><dd><?= e($vendaNova['senha']) ?></dd></dl>
    </section>
    <?php endif; ?>

    <section class="vd-bloco card" id="buscar" aria-labelledby="buscaTit">
        <h2 id="buscaTit" style="margin:0 0 4px;font-size:17px">Buscar negócios sem site</h2>
        <p class="muted" style="margin:0 0 12px">Quem eu achar sem site e que ninguém chamou ainda fica reservado só para você. Buscas restantes hoje: <b><?= (int)$restam ?></b>.</p>
        <form method="post" class="vl-busca"><?= csrf_campo() ?><input type="hidden" name="acao" value="buscar">
            <div class="vl-chips" aria-label="Tipos de negócio">
                <?php foreach ($sugestoes as $s): ?><button type="button" class="vl-sug" data-termo="<?= e($s) ?>"><?= e($s) ?></button><?php endforeach; ?>
            </div>
            <div class="linha">
                <label for="vlTermo">Tipo de negócio<input type="text" id="vlTermo" name="termo" maxlength="60" required placeholder="Ex.: Barbearia"></label>
                <label for="vlCidade">Bairro e cidade<input type="text" id="vlCidade" name="cidade" maxlength="80" required placeholder="Ex.: Centro, Campinas" value="<?= e($cidade) ?>"></label>
                <button class="btn" type="submit"<?= $restam ? '' : ' disabled' ?>><?= icone('mapa') ?> Buscar</button>
            </div>
        </form>
    </section>

    <nav class="vl-filtros" aria-label="Filtrar leads">
        <?php foreach ($filtros as $k => $rot): ?><a href="leads.php?f=<?= $k ?>"<?= $k === $f ? ' aria-current="page"' : '' ?>><?= e($rot) ?></a><?php endforeach; ?>
    </nav>

    <?php if (!$leads): ?>
        <div class="vazio-box"><h2>Nada por aqui</h2><p><?= $f === 'hoje' || $f === 'ativos' ? 'Use a busca acima para achar negócios sem site na sua região.' : 'Nenhum lead nesta situação.' ?></p></div>
    <?php else: ?>
    <div class="vl-lista">
    <?php foreach ($leads as $l): $temTel = ($l['whatsapp'] ?: $l['telefone']) !== null && ($l['whatsapp'] ?: $l['telefone']) !== ''; $fechado = $l['status'] === 'fechado'; ?>
        <article class="vl-lead" id="l<?= (int)$l['id'] ?>">
            <div class="vl-topo">
                <div><h3><?= e($l['nome']) ?></h3>
                    <small><?= e(trim(($l['categoria'] ?: '') . ' · ' . ($l['bairro'] ?: $l['cidade']), ' ·')) ?><?= $l['nota'] ? ' · ' . e(number_format((float)$l['nota'], 1, ',', '')) . '★ (' . (int)$l['avaliacoes'] . ')' : '' ?></small></div>
                <div class="vl-tags">
                    <span class="vl-tag<?= in_array($l['status'], ['negociando', 'respondeu'], true) ? ' quente' : ($fechado ? ' ok' : '') ?>"><?= e(VEND_STATUS_LEAD[$l['status']] ?? $l['status']) ?></span>
                    <?php if ($l['previa_aberta_em']): ?><span class="vl-tag quente">Abriu a prévia <?= e(date('d/m', strtotime($l['previa_aberta_em']))) ?></span><?php endif; ?>
                    <?php if ($l['proximo_contato'] && !$fechado): ?><span class="vl-tag">Retorno <?= e(date('d/m', strtotime($l['proximo_contato']))) ?></span><?php endif; ?>
                </div>
            </div>
            <?php if (!$fechado): ?>
            <div class="vl-acoes">
                <?php if ($temTel): ?>
                <form method="post" target="_blank"><?= csrf_campo() ?><input type="hidden" name="acao" value="chamar"><input type="hidden" name="id" value="<?= (int)$l['id'] ?>"><input type="hidden" name="f" value="<?= e($f) ?>">
                    <button class="btn btn-wa" type="submit"><?= icone('chat') ?> <?= (int)$l['passo'] === 0 ? 'Chamar no WhatsApp' : 'Mandar a ' . min(3, (int)$l['passo'] + 1) . 'ª mensagem' ?></button></form>
                <form method="post" target="_blank"><?= csrf_campo() ?><input type="hidden" name="acao" value="previa_whats"><input type="hidden" name="id" value="<?= (int)$l['id'] ?>"><input type="hidden" name="f" value="<?= e($f) ?>">
                    <button class="btn btn-ghost" type="submit"><?= icone('enviar') ?> Mandar a prévia</button></form>
                <?php endif; ?>
                <form method="post" target="_blank"><?= csrf_campo() ?><input type="hidden" name="acao" value="ver_previa"><input type="hidden" name="id" value="<?= (int)$l['id'] ?>">
                    <button class="btn btn-ghost" type="submit"><?= icone('olho') ?> Ver a prévia</button></form>
                <?php if ($l['maps_url'] && preg_match('#^https://(www\.)?google\.com/maps#', $l['maps_url'])): ?><a class="btn btn-ghost" href="<?= e($l['maps_url']) ?>" target="_blank" rel="noopener noreferrer"><?= icone('mapa') ?> Google Maps</a><?php endif; ?>
            </div>
            <div class="vl-acoes vl-kit" aria-label="Ferramentas de venda">
                <a class="btn btn-ghost btn-sm" href="apresentar.php?id=<?= (int)$l['id'] ?>"><?= icone('estrela') ?> Apresentar</a>
                <a class="btn btn-ghost btn-sm" href="proposta.php?id=<?= (int)$l['id'] ?>"><?= icone('prancheta') ?> Proposta</a>
                <a class="btn btn-ghost btn-sm" href="kit.php?aba=mensagens&amp;lead=<?= (int)$l['id'] ?>"><?= icone('chat') ?> Mensagens prontas</a>
            </div>
            <details class="vl-mais">
                <summary>Situação, anotações e fechar a venda</summary>
                <div class="conteudo">
                    <form method="post" class="vl-status" aria-label="Situação do lead"><?= csrf_campo() ?><input type="hidden" name="acao" value="status"><input type="hidden" name="id" value="<?= (int)$l['id'] ?>"><input type="hidden" name="f" value="<?= e($f) ?>">
                        <?php foreach (['contatado' => 'Chamei', 'respondeu' => 'Respondeu', 'negociando' => 'Negociando', 'descartado' => 'Não quer'] as $sk => $sr): ?>
                        <button class="btn btn-sm btn-ghost" type="submit" name="status" value="<?= $sk ?>" aria-pressed="<?= $l['status'] === $sk ? 'true' : 'false' ?>"><?= e($sr) ?></button><?php endforeach; ?>
                    </form>
                    <form method="post" class="vl-status" aria-label="Lembrar de chamar de novo"><?= csrf_campo() ?><input type="hidden" name="acao" value="adiar"><input type="hidden" name="id" value="<?= (int)$l['id'] ?>"><input type="hidden" name="f" value="<?= e($f) ?>">
                        <span class="muted" style="align-self:center;font-size:13px">Chamar de novo em:</span>
                        <?php foreach ([1 => 'amanhã', 3 => '3 dias', 7 => '1 semana'] as $d => $dr): ?><button class="btn btn-sm btn-ghost" type="submit" name="dias" value="<?= $d ?>"><?= e($dr) ?></button><?php endforeach; ?>
                    </form>
                    <form method="post" class="vl-obs"><?= csrf_campo() ?><input type="hidden" name="acao" value="obs"><input type="hidden" name="id" value="<?= (int)$l['id'] ?>"><input type="hidden" name="f" value="<?= e($f) ?>">
                        <label for="obs<?= (int)$l['id'] ?>" class="muted" style="font-size:13px">Anotações</label>
                        <textarea id="obs<?= (int)$l['id'] ?>" name="observacoes" maxlength="2000"><?= e($l['observacoes']) ?></textarea>
                        <button class="btn btn-sm" type="submit">Salvar anotação</button>
                    </form>
                    <form method="post" class="vl-fechar" onsubmit="return confirm('Registrar a venda e criar o site e o acesso do cliente?')"><?= csrf_campo() ?><input type="hidden" name="acao" value="fechar"><input type="hidden" name="id" value="<?= (int)$l['id'] ?>"><input type="hidden" name="f" value="<?= e($f) ?>">
                        <h4>Fechei a venda 🎯</h4>
                        <label for="vc<?= (int)$l['id'] ?>">Valor da criação (mínimo <?= e(vend_dinheiro($cfg['taxa_minima'])) ?>)
                            <input type="number" id="vc<?= (int)$l['id'] ?>" name="valor_criacao" min="<?= e((string)$cfg['taxa_minima']) ?>" step="0.01" required value="<?= e((string)$cfg['taxa_minima']) ?>" inputmode="decimal"></label>
                        <div class="vl-presets" aria-label="Valores rápidos"><?php foreach ([$cfg['taxa_minima'], $cfg['taxa_minima'] + 200, $cfg['taxa_minima'] + 500, $cfg['taxa_minima'] + 1000] as $pv): ?><button class="btn btn-sm btn-ghost" type="button" data-valor="<?= e((string)$pv) ?>" data-campo="vc<?= (int)$l['id'] ?>"><?= e(vend_dinheiro($pv)) ?></button><?php endforeach; ?></div>
                        <fieldset style="border:0;padding:0;margin:0"><legend class="muted" style="font-size:13px;margin-bottom:6px">Plano mensal do cliente</legend>
                            <div class="vl-planos"><?php foreach ($planos as $i => $pl): ?><label><input type="radio" name="plano_id" value="<?= (int)$pl['id'] ?>" required<?= $i === 0 ? ' checked' : '' ?>> <?= e(vend_plano_nome($pl['nome'])) ?> · <?= e(vend_dinheiro($pl['valor'])) ?><?= $pl['ciclo'] === 'anual' ? '/ano' : '/mês' ?></label><?php endforeach; ?>
                            <?php if (!$planos): ?><p class="muted">Nenhum plano ativo a partir de <?= e(vend_dinheiro($cfg['plano_minimo'])) ?>. Avise o dono da plataforma.</p><?php endif; ?></div></fieldset>
                        <label for="ve<?= (int)$l['id'] ?>">E-mail do cliente para o acesso (opcional)<input type="email" id="ve<?= (int)$l['id'] ?>" name="email" maxlength="150" autocomplete="off"></label>
                        <button class="btn" type="submit"<?= $planos ? '' : ' disabled' ?>>Registrar a venda</button>
                    </form>
                </div>
            </details>
            <?php endif; ?>
        </article>
    <?php endforeach; ?>
    </div>
    <?php endif; ?>
<?php endif; ?>
</main>
</div>
<script>
document.querySelectorAll('.vl-sug').forEach(function (b) { b.addEventListener('click', function () { var t = document.getElementById('vlTermo'); t.value = b.dataset.termo; document.getElementById('vlCidade').focus(); }); });
document.querySelectorAll('[data-valor][data-campo]').forEach(function (b) { b.addEventListener('click', function () { document.getElementById(b.dataset.campo).value = b.dataset.valor; }); });
// Depois de abrir o WhatsApp em outra aba, a lista se atualiza (situação e próxima mensagem)
document.querySelectorAll('form[target=_blank]').forEach(function (f) { f.addEventListener('submit', function () { if (f.querySelector('[name=acao]').value !== 'ver_previa') setTimeout(function () { location.reload(); }, 1500); }); });
</script>
</body>
</html>
