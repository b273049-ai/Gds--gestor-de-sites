<?php
// ============================================================
// Admin → Cérebro → Fechar vendas. Incluído por admin/cerebro.php depois de exigir_login('admin').
// Tudo do banco (nome, mensagem do lead, sugestão da IA) sai com e().
// ============================================================
if (!defined('GDS_CEREBRO_UI') || !function_exists('cerebro_vendas_fila')) { http_response_code(404); exit; }
$fila = cv_pronto() ? cerebro_vendas_fila(40) : [];
$rs = cerebro_vendas_resumo(cv_pronto() ? array_map('cerebro_vendas_pontuar', cerebro_vendas_esperando()) : []);
?>
<div class="cards">
    <div class="card"><div class="label">Esperando sua resposta</div><div class="value"><?= (int)$rs['esperando'] ?></div><div class="sub">a última mensagem é do lead</div></div>
    <div class="card"><div class="label">Quentes</div><div class="value"><?= (int)$rs['quentes'] ?></div><div class="sub">perto de fechar</div></div>
    <div class="card"><div class="label">Há mais de 24 h</div><div class="value"><?= (int)$rs['mais_24h'] ?></div><div class="sub">quanto mais espera, mais esfria</div></div>
    <div class="card"><div class="label">Pediram preço sem preço definido</div><div class="value"><?= (int)$rs['sem_preco'] ?></div><div class="sub">a IA não responde valor sem você</div></div>
</div>
<div class="form-box largo">
    <h3>Fechar vendas: comece pelo topo</h3>
    <p class="dica">Ordem: força do sinal (quer fechar, preço, link…), se abriu a prévia e há quanto tempo espera. A resposta sugerida é da leitura da IA; confira antes de mandar. O que você responder pelo celular também conta (conector 1.5 ou mais novo).</p>
    <?php if (!$fila): ?><p class="cb-vazio">Ninguém esperando resposta agora. Bom sinal.</p>
    <?php else: ?>
    <ol class="cb-itens cv-fila">
        <?php foreach ($fila as $i => $l): ?>
        <li>
            <div class="cb-item-txt">
                <strong><?= e($l['nome']) ?><?= $l['do_vendedor'] ? ' <span class="cv-tag">vendedor</span>' : '' ?></strong>
                <small><?= e(trim($l['ramo'] . ($l['local'] !== '' ? ' · ' . $l['local'] : ''))) ?> · <?= e($l['intencao_txt']) ?> · esperando há <?= e($l['esperando_txt']) ?><?= $l['motivos'] ? ' · ' . e(implode(', ', $l['motivos'])) : '' ?></small>
                <?php if ($l['ultima'] !== ''): ?><blockquote class="cv-msg">“<?= e($l['ultima']) ?>”</blockquote><?php endif; ?>
                <p class="cv-acao"><?= e($l['acao']) ?></p>
                <?php if ($l['resposta'] !== ''): ?>
                <div class="cv-resp"><label for="cvr<?= (int)$l['id'] ?>">Resposta sugerida</label>
                    <textarea id="cvr<?= (int)$l['id'] ?>" rows="4" readonly><?= e($l['resposta']) ?></textarea></div>
                <?php endif; ?>
            </div>
            <div class="cb-item-acoes">
                <?php if ($l['resposta'] !== ''): ?><button type="button" class="btn btn-ghost btn-sm" data-copiar="cvr<?= (int)$l['id'] ?>">Copiar resposta</button><?php endif; ?>
                <a class="btn btn-sm" href="prospeccao.php?aba=conversas&amp;lead=<?= (int)$l['id'] ?>">Abrir conversa</a>
            </div>
        </li>
        <?php endforeach; ?>
    </ol>
    <?php endif; ?>
</div>
<?php $ciclo = cv_pronto() ? cerebro_ciclo_fila(10) : []; $etapas = cerebro_ciclo_etapas(); ?>
<div class="form-box largo">
    <h3>Onde a venda está parada</h3>
    <p class="dica">Do interesse ao dinheiro na conta: cada etapa mostra quem está parado e o próximo passo. Cobrança emitida só vira receita quando o pagamento é confirmado.</p>
    <?php foreach ($etapas as $k => $et): $itens = $ciclo[$k] ?? []; ?>
    <details class="cv-etapa"<?= $itens ? ' open' : '' ?>>
        <summary><strong><?= e($et['titulo']) ?></strong> · <?= count($itens) ?><?= count($itens) >= 10 ? '+' : '' ?></summary>
        <?php if (!$itens): ?><p class="cb-vazio">Nada parado aqui.</p>
        <?php else: ?><p class="cv-acao"><?= e($et['passo']) ?></p>
        <ul class="cb-itens">
            <?php foreach ($itens as $it): ?>
            <li><div class="cb-item-txt"><strong><?= e($it['nome']) ?></strong><small><?= e($it['detalhe']) ?><?= $it['dias'] !== null ? ' · há ' . (int)$it['dias'] . ' dia(s)' : '' ?></small></div>
                <div class="cb-item-acoes"><a class="btn btn-sm btn-ghost" href="<?= e($it['link']) ?>">Abrir</a></div></li>
            <?php endforeach; ?>
        </ul><?php endif; ?>
    </details>
    <?php endforeach; ?>
</div>
