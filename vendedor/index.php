<?php
// ============================================================
// ÁREA DO VENDEDOR — Início e ganhos.
// Só os números do vendedor logado: comissão do mês, liberada, esperando o cliente
// pagar e já recebida; simulador de ganhos; tabela de preços; vendas dele.
// ============================================================
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/vendedor_kit.php';
exigir_login('vendedor');
gds_garantir_schema();

$vid = vend_id();
$pronto = vend_pronto();
$n = vend_numeros($vid);
$cfg = vend_config();
$pct = $n['pct'];
$planos = $pronto ? vend_planos() : [];
$vendas = $pronto ? vend_vendas($vid, 30) : [];
$hoje = $pronto ? vend_leads($vid, 'hoje', 5) : [];
$pctTxt = rtrim(rtrim(number_format($pct, 2, ',', ''), '0'), ',') . '%';
$primeiro = explode(' ', trim($_SESSION['nome'] ?? ''))[0];
$meta = vk_meta($vid);
$metaPct = $meta['vendas'] ? min(100, (int)round($n['vendas_mes'] * 100 / $meta['vendas'])) : 0;
?>
<!DOCTYPE html>
<html lang="pt-br">
<head><?= painel_head('Início · Área do vendedor') ?>
<style>
.vd-dois { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 340px), 1fr)); gap: 16px; margin-bottom: 20px; }
.vd-bloco { background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius); padding: 18px 20px; min-width: 0; }
.vd-bloco h2 { font-size: 17px; margin: 0 0 4px; } .vd-bloco > p { color: var(--text-dim); margin: 0 0 14px; font-size: 14px; }
.vd-sim { display: grid; gap: 12px; }
.vd-passo { display: flex; align-items: center; gap: 8px; }
.vd-passo button { width: 44px; height: 44px; border-radius: 10px; border: 1px solid var(--border); background: var(--surface); color: var(--text); font-size: 20px; cursor: pointer; }
.vd-passo input { width: 110px; min-height: 44px; text-align: center; font-size: 18px; font-weight: 700; }
.vd-sim label { font-size: 13px; color: var(--text-dim); display: grid; gap: 6px; }
.vd-resultado { border-radius: 14px; padding: 16px; background: linear-gradient(135deg, rgba(34,197,94,.14), rgba(59,130,246,.12)); border: 1px solid rgba(34,197,94,.35); }
.vd-resultado strong { display: block; font-size: 30px; letter-spacing: -.02em; font-variant-numeric: tabular-nums; }
.vd-resultado span { color: var(--text-dim); font-size: 14px; }
.vd-precos { list-style: none; margin: 0; padding: 0; display: grid; gap: 8px; }
.vd-precos li { display: flex; justify-content: space-between; gap: 12px; padding: 10px 12px; border: 1px solid var(--border); border-radius: 10px; font-size: 14px; }
.vd-precos li b { white-space: nowrap; } .vd-precos li.destaque { border-color: rgba(34,197,94,.5); background: rgba(34,197,94,.06); }
.vd-lista { list-style: none; margin: 0; padding: 0; display: grid; gap: 8px; }
.vd-lista a { display: flex; justify-content: space-between; gap: 10px; padding: 10px 12px; border: 1px solid var(--border); border-radius: 10px; color: var(--text); text-decoration: none; min-height: 44px; align-items: center; }
.vd-lista a:hover { border-color: var(--primary); } .vd-lista small { color: var(--text-dim); }
.vd-st { font-size: 12px; padding: 3px 8px; border-radius: 999px; white-space: nowrap; border: 1px solid var(--border); }
.vd-st.pago { color: #16a34a; border-color: rgba(22,163,74,.4); } .vd-st.comissao_paga { color: var(--text-dim); } .vd-st.aguardando { color: #d97706; border-color: rgba(217,119,6,.4); }
.vd-acoes { display: flex; gap: 8px; flex-wrap: wrap; }
.vd-dica-txt { font-size: 17px !important; color: var(--text) !important; line-height: 1.5; }
.vd-barra { height: 12px; background: var(--bg); border-radius: 999px; overflow: hidden; border: 1px solid var(--border); margin: 0 0 14px; } .vd-barra i { display: block; height: 100%; background: linear-gradient(90deg, #22c55e, #3b82f6); }
</style>
</head>
<body>
<div class="layout">
<?php include '_sidebar.php'; ?>
<main class="content">
    <div class="page-header">
        <div><h1>Olá, <?= e($primeiro) ?></h1><p class="subtitulo">Seus resultados e quanto você ganha. Você fica com <?= e($pctTxt) ?> da taxa de criação de cada site que vender.</p></div>
        <div class="vd-acoes"><a href="leads.php#buscar" class="btn"><?= icone('mais') ?> Buscar clientes</a><a href="jarvis.php" class="btn btn-ghost"><?= icone('estrela') ?> Falar com o Jarvis</a></div>
    </div>
    <?= flash_render() ?>
    <?php if (!$pronto): ?><div class="vazio-box"><h2>Preparando…</h2><p>O banco está sendo atualizado. Recarregue em alguns segundos.</p></div><?php else: ?>

    <div class="cards" id="ganhos">
        <div class="card"><div class="label"><?= icone('dinheiro', 16) ?> Comissão do mês</div><div class="value"><?= e(vend_dinheiro($n['comissao_mes'])) ?></div><div class="sub"><?= (int)$n['vendas_mes'] ?> venda(s) · <?= e(vend_dinheiro($n['criacao_mes'])) ?> vendidos</div></div>
        <div class="card"><div class="label"><?= icone('cartao', 16) ?> Liberada para receber</div><div class="value"><?= e(vend_dinheiro($n['a_receber'])) ?></div><div class="sub">o cliente já pagou a criação</div></div>
        <div class="card"><div class="label"><?= icone('historico', 16) ?> Esperando o cliente pagar</div><div class="value"><?= e(vend_dinheiro($n['aguardando'])) ?></div><div class="sub"><?= (int)$n['aguardando_n'] ?> venda(s) fechada(s)</div></div>
        <div class="card"><div class="label"><?= icone('grafico', 16) ?> Já recebido</div><div class="value"><?= e(vend_dinheiro($n['recebido_total'])) ?></div><div class="sub"><?= e(vend_dinheiro($n['recebido_mes'])) ?> este mês</div></div>
    </div>

    <div class="vd-dois">
        <section class="vd-bloco vd-dica" aria-labelledby="dicaTit">
            <h2 id="dicaTit">Dica do dia</h2>
            <p class="vd-dica-txt"><?= e(vk_dica_do_dia()) ?></p>
            <div class="vd-acoes"><a class="btn btn-sm btn-ghost" href="kit.php?aba=objecoes">Respostas às objeções</a><a class="btn btn-sm btn-ghost" href="kit.php?aba=mensagens">Mensagens prontas</a><a class="btn btn-sm btn-ghost" href="apresentar.php">Modo apresentação</a></div>
        </section>
        <section class="vd-bloco" aria-labelledby="metaTit">
            <h2 id="metaTit">Minha meta do mês</h2>
            <?php if ($meta['vendas']): ?>
            <p><?= (int)$n['vendas_mes'] ?> de <?= (int)$meta['vendas'] ?> venda(s) · <?= $metaPct ?>%</p>
            <div class="vd-barra" role="img" aria-label="<?= $metaPct ?>% da meta"><i style="width:<?= $metaPct ?>%"></i></div>
            <?php else: ?><p>Você ainda não definiu uma meta. Quem tem meta vende mais.</p><?php endif; ?>
            <a class="btn btn-sm" href="kit.php?aba=metas"><?= $meta['vendas'] ? 'Ver metas e ranking' : 'Definir minha meta' ?></a>
        </section>
    </div>

    <div class="vd-dois">
        <section class="vd-bloco" aria-labelledby="simTit">
            <h2 id="simTit">Quanto você quer ganhar?</h2>
            <p>Escolha quantos sites quer fechar e por quanto. A conta é a sua parte (<?= e($pctTxt) ?> da criação).</p>
            <div class="vd-sim" id="vdSim" data-pct="<?= e((string)$pct) ?>" data-min="<?= e((string)$cfg['taxa_minima']) ?>">
                <label>Sites fechados no mês
                    <span class="vd-passo"><button type="button" data-alvo="vdSites" data-passo="-1" aria-label="Menos um site">−</button><input type="number" id="vdSites" min="1" max="500" value="10" inputmode="numeric"><button type="button" data-alvo="vdSites" data-passo="1" aria-label="Mais um site">+</button></span></label>
                <label>Valor da criação (mínimo <?= e(vend_dinheiro($cfg['taxa_minima'])) ?>)
                    <span class="vd-passo"><button type="button" data-alvo="vdValor" data-passo="-50" aria-label="Menos 50 reais">−</button><input type="number" id="vdValor" min="<?= e((string)$cfg['taxa_minima']) ?>" step="50" value="<?= e((string)$cfg['taxa_minima']) ?>" inputmode="numeric"><button type="button" data-alvo="vdValor" data-passo="50" aria-label="Mais 50 reais">+</button></span></label>
                <div class="vd-resultado" aria-live="polite"><span>Você ganharia</span><strong id="vdTotal">—</strong><span id="vdDetalhe"></span></div>
            </div>
        </section>
        <section class="vd-bloco" aria-labelledby="precoTit">
            <h2 id="precoTit">Tabela de preços</h2>
            <p>O que você pode oferecer. A criação é cobrada uma vez; a mensalidade mantém o site no ar e fica com a plataforma.</p>
            <ul class="vd-precos">
                <li class="destaque"><span>Criação do site <small class="muted">(taxa mínima)</small></span><b>a partir de <?= e(vend_dinheiro($cfg['taxa_minima'])) ?></b></li>
                <li><span>Sua parte por site, no mínimo</span><b><?= e(vend_dinheiro($cfg['taxa_minima'] * $pct / 100)) ?></b></li>
                <?php foreach ($planos as $pl): ?><li><span><?= e(vend_plano_nome($pl['nome'])) ?></span><b><?= e(vend_dinheiro($pl['valor'])) ?><?= $pl['ciclo'] === 'anual' ? '/ano' : '/mês' ?></b></li><?php endforeach; ?>
                <?php if (!$planos): ?><li><span>Planos</span><b>a partir de <?= e(vend_dinheiro($cfg['plano_minimo'])) ?>/mês</b></li><?php endif; ?>
            </ul>
        </section>
    </div>

    <div class="vd-dois">
        <section class="vd-bloco" aria-labelledby="hojeTit">
            <h2 id="hojeTit">Para chamar hoje</h2>
            <p><?= (int)$n['leads_ativos'] ?> lead(s) ativos · <?= (int)$n['negociando'] ?> negociando · <?= (int)$n['abriram_previa'] ?> abriram a prévia<?= $n['previsao_comissao'] > 0 ? ' · previsão ' . e(vend_dinheiro($n['previsao_comissao'])) : '' ?></p>
            <?php if (!$hoje): ?><p>Ninguém para hoje. <a class="link" href="leads.php#buscar">Busque negócios sem site</a>: cada um que você achar fica reservado para você.</p>
            <?php else: ?><ul class="vd-lista"><?php foreach ($hoje as $l): ?><li><a href="leads.php#l<?= (int)$l['id'] ?>"><span><?= e($l['nome']) ?><br><small><?= e($l['bairro'] ?: $l['cidade']) ?></small></span><span class="vd-st"><?= e(VEND_STATUS_LEAD[$l['status']] ?? $l['status']) ?></span></a></li><?php endforeach; ?></ul>
            <p style="margin-top:12px"><a class="btn btn-sm" href="leads.php?f=hoje">Ver todos de hoje</a></p><?php endif; ?>
        </section>
        <section class="vd-bloco" aria-labelledby="vendasTit">
            <h2 id="vendasTit">Minhas vendas</h2>
            <p>A comissão é liberada quando o cliente paga a criação.</p>
            <?php if (!$vendas): ?><p>Nenhuma venda ainda. A primeira está a uma mensagem de distância.</p>
            <?php else: ?><div class="tabela-wrap"><table>
                <thead><tr><th>Cliente</th><th>Criação</th><th>Sua parte</th><th>Situação</th></tr></thead>
                <tbody><?php foreach ($vendas as $v): ?><tr>
                    <td><?= e($v['cliente_nome']) ?><br><small class="muted"><?= e(date('d/m/Y', strtotime($v['criado_em']))) ?><?= $v['plano_nome'] ? ' · ' . e($v['plano_nome']) : '' ?></small></td>
                    <td><?= e(vend_dinheiro($v['valor_criacao'])) ?></td><td><b><?= e(vend_dinheiro($v['comissao'])) ?></b></td>
                    <td><span class="vd-st <?= e($v['status']) ?>"><?= e(VEND_STATUS_VENDA[$v['status']] ?? $v['status']) ?></span></td>
                </tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
        </section>
    </div>
    <?php endif; ?>
</main>
</div>
<script>
(function () {
  var box = document.getElementById('vdSim'); if (!box) return;
  var pct = parseFloat(box.dataset.pct) || 50, min = parseFloat(box.dataset.min) || 500;
  var sites = document.getElementById('vdSites'), valor = document.getElementById('vdValor');
  var brl = function (v) { return v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' }); };
  function calc() {
    var s = Math.max(1, Math.min(500, parseInt(sites.value, 10) || 1));
    var v = Math.max(min, parseFloat(valor.value) || min);
    var por = v * pct / 100;
    document.getElementById('vdTotal').textContent = brl(s * por);
    document.getElementById('vdDetalhe').textContent = s + (s === 1 ? ' site' : ' sites') + ' × ' + brl(por) + ' por site' + (parseFloat(valor.value) < min ? ' (calculado pelo mínimo de ' + brl(min) + ')' : '');
  }
  box.querySelectorAll('button[data-alvo]').forEach(function (b) {
    b.addEventListener('click', function () {
      var alvo = document.getElementById(b.dataset.alvo), passo = parseFloat(b.dataset.passo);
      var lim = b.dataset.alvo === 'vdValor' ? min : 1;
      alvo.value = Math.max(lim, (parseFloat(alvo.value) || lim) + passo); calc();
    });
  });
  sites.addEventListener('input', calc); valor.addEventListener('input', calc); calc();
})();
</script>
</body>
</html>
