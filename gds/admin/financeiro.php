<?php
require_once __DIR__ . '/../includes/auth.php';
exigir_login('admin');

// Cobranças vencidas viram "atrasado" automaticamente
$pdo->exec("UPDATE pagamentos_assinaturas SET status='atrasado' WHERE status='pendente' AND vencimento < CURRENT_DATE");

require_once __DIR__ . '/../includes/financeiro_conciliacao.php';
// Marcar como pago: ativa a empresa, empurra o vencimento e já cria a próxima cobrança (idempotente)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['marcar_pago'])) {
    $r = fin_baixa_manual((int)$_POST['pagamento_id'], (string)($_POST['metodo'] ?? 'manual'), isset($_POST['gerar_proxima']), $_SESSION['nome'] ?? 'admin');
    flash($r['ok'] ? 'sucesso' : 'erro', $r['ok'] ? 'Pagamento registrado. Empresa ativa até ' . date('d/m/Y', strtotime($r['vencimento'])) . '.' : $r['erro']);
    header('Location: financeiro.php'); exit;
}
// Conciliar: a pessoa diz o que aconteceu com a cobrança vencida (baixa só com confirmação ou reconferência no MP)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['conciliar'])) {
    $r = fin_conciliar((int)$_POST['pagamento_id'], (string)($_POST['categoria'] ?? ''), (string)($_POST['nota'] ?? ''), !empty($_POST['confirmo']), (string)($_POST['mp_id'] ?? ''), $_SESSION['nome'] ?? 'admin');
    flash($r['ok'] ? (isset($r['aviso']) ? 'aviso' : 'sucesso') : 'erro', $r['ok'] ? ($r['aviso'] ?? 'Registrado: ' . FIN_CATEGORIAS[$r['categoria']][0] . '.') : $r['erro']);
    header('Location: financeiro.php#conciliacao'); exit;
}
// Alíquota de imposto (só muda o cálculo do lucro; fica registrada no Cérebro com quem e quando)
require_once __DIR__ . '/../includes/financeiro_rentabilidade.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['aliquota'])) {
    $r = fin_definir_aliquota((string)$_POST['aliquota'], $_SESSION['nome'] ?? 'admin');
    flash($r['ok'] ? 'sucesso' : 'erro', $r['ok'] ? (!empty($r['igual']) ? 'A alíquota já era essa.' : 'Alíquota registrada. O lucro passa a descontar o imposto.') : $r['erro']);
    header('Location: financeiro.php#lucro'); exit;
}
// Link de pagamento do Mercado Pago (Pix, cartão ou boleto): quando pagar, dá baixa sozinho
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['gerar_link'])) {
    require_once __DIR__ . '/../includes/mp_assinaturas.php';
    $r = mp_link_assinatura((int)$_POST['pagamento_id']);
    flash($r['ok'] ? 'sucesso' : 'erro', $r['ok'] ? 'Link de pagamento pronto (copie ou mande no WhatsApp na linha da cobrança). Quando o cliente pagar, a baixa é automática.' : $r['erro']);
    header('Location: financeiro.php'); exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cancelar'])) {
    $pdo->prepare("UPDATE pagamentos_assinaturas SET status='cancelado' WHERE id=? AND status <> 'pago'")->execute([(int)$_POST['pagamento_id']]);
    flash('sucesso', 'Cobrança cancelada.');
    header('Location: financeiro.php'); exit;
}

$filtro = $_GET['status'] ?? 'abertos';
$where = match ($filtro) {
    'pago' => "pa.status='pago'",
    'todos' => "TRUE",
    default => "pa.status IN ('pendente','atrasado')",
};
$pagamentos = $pdo->query("
    SELECT pa.*, e.nome AS empresa_nome, e.id AS empresa_id, e.whatsapp AS empresa_whatsapp
    FROM pagamentos_assinaturas pa JOIN empresas e ON e.id = pa.empresa_id
    WHERE $where ORDER BY pa.vencimento DESC LIMIT 300")->fetchAll();

$tot = $pdo->query("SELECT
    COALESCE(SUM(valor) FILTER (WHERE status='pago' AND estornado_em IS NULL),0) pago,
    COALESCE(SUM(valor) FILTER (WHERE status='pendente'),0) pendente,
    COALESCE(SUM(valor) FILTER (WHERE status='atrasado'),0) atrasado,
    COALESCE(SUM(valor) FILTER (WHERE status='pago' AND estornado_em IS NULL AND date_trunc('month', pago_em)=date_trunc('month', CURRENT_DATE)),0) mes
    FROM pagamentos_assinaturas")->fetch();
$temToken = trim(get_config('mercadopago_access_token', '')) !== '';
// Conciliação: cobrança vencida há mais de 3 dias sem baixa. O sistema não presume pagamento: quem recebeu por fora
// (Pix direto) dá baixa aqui; empresa cancelada com cobrança aberta é decisão do dono (cancelar a cobrança ou cobrar).
$conc = [];
try {
    $conc = $pdo->query("SELECT e.status, COUNT(*) n, COALESCE(SUM(pa.valor),0) v, COUNT(*) FILTER (WHERE pa.link_pagamento IS NULL) sem_link
        FROM pagamentos_assinaturas pa JOIN empresas e ON e.id = pa.empresa_id
        WHERE pa.status IN ('pendente','atrasado') AND pa.vencimento < CURRENT_DATE - 3 GROUP BY e.status")->fetchAll(PDO::FETCH_UNIQUE);
} catch (PDOException $e) {}
$concLista = [];
try {
    $concLista = $pdo->query("SELECT pa.id, pa.valor, pa.vencimento, e.nome, e.status AS empresa_status FROM pagamentos_assinaturas pa JOIN empresas e ON e.id = pa.empresa_id
        WHERE pa.status IN ('pendente','atrasado') AND pa.vencimento < CURRENT_DATE - 3 ORDER BY pa.vencimento LIMIT 50")->fetchAll();
} catch (PDOException $e) {}
$concCls = fin_classificacoes(array_column($concLista, 'id'));
$estados = fin_estados_resumo();
?>
<!DOCTYPE html>
<html lang="pt-br">
<head><?= painel_head('Financeiro - GDS Admin') ?></head>
<body>
<div class="layout">
<?php include '_sidebar.php'; ?>
<main class="content">
    <div class="page-header"><div><h1>Financeiro</h1><p class="subtitulo">Assinaturas das empresas na plataforma.</p></div></div>
    <?= flash_render() ?>
    <div class="cards">
        <div class="card"><div class="label">Recebido no mês</div><div class="value">R$ <?= number_format($tot['mes'], 2, ',', '.') ?></div></div>
        <div class="card"><div class="label">Total recebido</div><div class="value">R$ <?= number_format($tot['pago'], 2, ',', '.') ?></div></div>
        <div class="card"><div class="label">A vencer</div><div class="value">R$ <?= number_format($tot['pendente'], 2, ',', '.') ?></div></div>
        <div class="card"><div class="label">Atrasado</div><div class="value" style="color:<?= $tot['atrasado'] > 0 ? 'var(--danger)' : 'inherit' ?>">R$ <?= number_format($tot['atrasado'], 2, ',', '.') ?></div></div>
    </div>
    <?php if (!$temToken): ?><?= alerta('info', 'Configure o Access Token do Mercado Pago em Configurações para usar "Gerar PIX". Sem token, marque os pagamentos manualmente.') ?><?php endif; ?>

    <?php if ($conc): $nConc = array_sum(array_column($conc, 'n')); ?>
    <div class="form-box largo" id="conciliacao"><h3>Conciliar <?= (int)$nConc ?> cobrança(s) vencida(s) há mais de 3 dias</h3>
        <p class="dica">O GDS não presume que foi pago. Diga o que aconteceu com cada uma: Pix direto ou transferência só dão baixa se você confirmar que viu o dinheiro; “Mercado Pago” só dá baixa depois de o GDS reconferir o pagamento lá. As outras opções apenas registram, sem mudar nada.</p>
        <ul style="margin:8px 0 0;padding-left:20px;display:grid;gap:4px">
        <?php foreach (['ativo' => 'de clientes ativos', 'pendente' => 'de empresas ainda pendentes (não ativadas)', 'suspenso' => 'de empresas suspensas', 'cancelado' => 'de empresas canceladas (provavelmente cancelar a cobrança)'] as $st => $rot): if (empty($conc[$st])) continue; $c = $conc[$st]; ?>
            <li><strong><?= (int)$c['n'] ?></strong> <?= e($rot) ?> · R$ <?= number_format((float)$c['v'], 2, ',', '.') ?><?= (int)$c['sem_link'] ? ' · ' . (int)$c['sem_link'] . ' sem link de pagamento' : '' ?></li>
        <?php endforeach; ?>
        </ul>
        <div class="tabela-wrap" style="margin-top:12px"><table>
            <thead><tr><th>Cobrança</th><th>Última classificação</th><th>O que aconteceu?</th></tr></thead>
            <tbody>
            <?php foreach ($concLista as $c): $cl = $concCls[(int)$c['id']] ?? null; ?>
            <tr>
                <td><strong><?= e($c['nome']) ?></strong><span class="mini">R$ <?= number_format((float)$c['valor'], 2, ',', '.') ?> · venceu <?= date('d/m/Y', strtotime($c['vencimento'])) ?> · empresa <?= e($c['empresa_status']) ?></span></td>
                <td><?= $cl ? '<span class="pill pill-neutro" style="white-space:normal">' . e(FIN_CATEGORIAS[$cl['categoria']][0]) . '</span><span class="mini">' . e($cl['texto']) . ' · ' . date('d/m H:i', strtotime($cl['em'])) . '</span>' : '<span class="mini">Ainda não classificada</span>' ?></td>
                <td>
                    <form method="post" class="form-concilia" style="display:grid;gap:6px;min-width:220px">
                        <?= csrf_campo() ?><input type="hidden" name="pagamento_id" value="<?= (int)$c['id'] ?>">
                        <label class="sr-only" for="cat<?= (int)$c['id'] ?>">O que aconteceu com esta cobrança</label>
                        <select id="cat<?= (int)$c['id'] ?>" name="categoria" required>
                            <option value="">Escolha…</option>
                            <?php foreach (FIN_CATEGORIAS as $k => [$rot]): ?><option value="<?= e($k) ?>"><?= e($rot) ?></option><?php endforeach; ?>
                        </select>
                        <label class="mini" style="display:flex;gap:6px;align-items:flex-start"><input type="checkbox" name="confirmo" value="1"> Conferi o dinheiro na conta (obrigatório para Pix direto ou transferência)</label>
                        <label class="sr-only" for="mp<?= (int)$c['id'] ?>">Número do pagamento no Mercado Pago</label>
                        <input id="mp<?= (int)$c['id'] ?>" name="mp_id" inputmode="numeric" maxlength="20" placeholder="Nº do pagamento no Mercado Pago (se for o caso)">
                        <label class="sr-only" for="nota<?= (int)$c['id'] ?>">Observação</label>
                        <input id="nota<?= (int)$c['id'] ?>" name="nota" maxlength="200" placeholder="Observação (opcional)">
                        <button class="btn btn-sm" type="submit" name="conciliar" value="1">Registrar</button>
                    </form>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    </div>
    <?php endif; ?>

    <section class="form-box largo" id="estadosFin" aria-labelledby="tituloEstados">
        <h3 id="tituloEstados">Onde está o dinheiro</h3>
        <p class="dica">Cada cobrança em um único estado. Quando não há registro para medir, aparece “dados insuficientes” em vez de zero.</p>
        <div class="tabela-wrap"><table>
            <thead><tr><th>Estado</th><th>Quantidade</th><th>Valor</th></tr></thead>
            <tbody>
            <?php foreach (FIN_ESTADOS as $k => $rot): $v = $estados[$k]; ?>
            <tr><td><?= e($rot) ?></td>
                <?php if ($v === null): ?><td colspan="2"><span class="mini">Dados insuficientes (nenhuma proposta registrada no Comercial)</span></td>
                <?php else: ?><td><?= (int)$v['n'] ?></td><td>R$ <?= number_format((float)$v['valor'], 2, ',', '.') ?><?= !empty($v['sem_valor']) ? '<span class="mini">' . (int)$v['sem_valor'] . ' sem valor informado</span>' : '' ?></td><?php endif; ?></tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    </section>
    <?php $lucro = fin_lucro_mes(); $canais = fin_rentabilidade_canais(12); $vends = fin_rentabilidade_vendedores(12);
          $rs = fn($v) => $v === null ? '<span class="mini">dados insuficientes</span>' : 'R$ ' . number_format((float)$v, 2, ',', '.'); ?>
    <section class="form-box largo" id="lucro" aria-labelledby="tituloLucro">
        <h3 id="tituloLucro">Lucro e rentabilidade</h3>
        <p class="dica">Só entra o que foi <strong>recebido</strong> (pago e sem estorno). Comissão conta no mês em que o cliente pagou. O lucro só aparece quando a alíquota e as despesas são conhecidas.</p>
        <div class="tabela-wrap"><table>
            <thead><tr><th>Este mês (<?= e($lucro['mes']) ?>)</th><th>Valor</th></tr></thead>
            <tbody>
                <tr><td>Recebido (<?= (int)$lucro['pagamentos'] ?> pagamento(s))</td><td><?= $rs($lucro['recebido']) ?></td></tr>
                <tr><td>Imposto<?= $lucro['aliquota'] !== null ? ' (' . number_format($lucro['aliquota'], 2, ',', '.') . '%)' : '' ?></td><td><?= $rs($lucro['imposto']) ?></td></tr>
                <tr><td>Comissões de vendedores</td><td><?= $rs($lucro['comissoes']) ?></td></tr>
                <tr><td>Despesas</td><td><?= $rs($lucro['despesas']) ?></td></tr>
                <tr><td><strong>Lucro conhecido</strong></td><td><strong><?= $rs($lucro['lucro']) ?></strong><?= $lucro['margem_pct'] !== null ? '<span class="mini">margem ' . number_format($lucro['margem_pct'], 1, ',', '.') . '%</span>' : '' ?></td></tr>
            </tbody>
        </table></div>
        <?php if ($lucro['falta']): ?><p class="dica">Para calcular o lucro falta: <?= e(implode('; ', $lucro['falta'])) ?>.</p><?php endif; ?>
        <form method="post" class="form-linha" style="display:flex;gap:8px;align-items:flex-end;flex-wrap:wrap">
            <?= csrf_campo() ?>
            <div><label for="aliquota">Alíquota de imposto sobre o recebido (%)</label>
                <input id="aliquota" name="aliquota" inputmode="decimal" maxlength="6" style="max-width:120px" value="<?= $lucro['aliquota'] !== null ? e(number_format($lucro['aliquota'], 2, ',', '')) : '' ?>" placeholder="ex.: 6"></div>
            <button class="btn btn-sm" type="submit">Salvar alíquota</button>
        </form>
        <p class="mini">Confira a alíquota com o seu contador (no Simples Nacional, a do seu anexo e faixa). Fica registrado no Cérebro quem mudou e quando.</p>

        <h4 style="margin-top:20px">Por canal (últimos 12 meses)</h4>
        <?php if (!$canais['suficiente']): ?><p class="dica">Dados insuficientes: menos de 3 pagamentos confirmados no período. Os números abaixo ainda não dizem qual canal rende mais.</p><?php endif; ?>
        <div class="tabela-wrap"><table>
            <thead><tr><th>Canal</th><th>Clientes</th><th>Recebido</th><th>Comissões</th><th>Líquido (após imposto)</th></tr></thead>
            <tbody><?php foreach ($canais['canais'] as $c): ?>
                <tr><td><?= e($c['rotulo']) ?></td><td><?= (int)$c['clientes'] ?></td><td><?= $rs($c['recebido']) ?></td><td><?= $rs($c['comissoes']) ?></td><td><?= $rs($c['liquido']) ?></td></tr>
            <?php endforeach; ?></tbody>
        </table></div>
        <?php if ($vends): ?>
        <h4 style="margin-top:20px">Por vendedor (últimos 12 meses)</h4>
        <div class="tabela-wrap"><table>
            <thead><tr><th>Vendedor</th><th>Vendas</th><th>Recebido dos clientes</th><th>Comissão a pagar</th><th>Comissão paga</th><th>Líquido</th></tr></thead>
            <tbody><?php foreach ($vends as $v): ?>
                <tr><td><?= e($v['nome']) ?></td><td><?= (int)$v['vendas'] ?><?= $v['canceladas'] ? '<span class="mini">' . (int)$v['canceladas'] . ' cancelada(s)</span>' : '' ?></td><td><?= $rs($v['recebido']) ?></td><td><?= $rs($v['comissao_a_pagar']) ?></td><td><?= $rs($v['comissao_paga']) ?></td><td><?= $rs($v['liquido']) ?></td></tr>
            <?php endforeach; ?></tbody>
        </table></div>
        <?php endif; ?>
    </section>
    <div class="toolbar">
        <?php foreach (['abertos' => 'Em aberto', 'pago' => 'Pagos', 'todos' => 'Todos'] as $v => $l): ?>
        <a class="btn btn-sm <?= $filtro === $v ? '' : 'btn-ghost' ?>" href="?status=<?= $v ?>"><?= $l ?></a>
        <?php endforeach; ?>
    </div>
    <div class="tabela-wrap"><table>
        <thead><tr><th>Empresa</th><th>Valor</th><th>Vencimento</th><th>Status</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($pagamentos as $p): ?>
        <tr>
            <td><a class="link" href="empresa_editar.php?id=<?= $p['empresa_id'] ?>"><?= e($p['empresa_nome']) ?></a><?php if ($p['pago_em']): ?><span class="mini">pago em <?= date('d/m/Y', strtotime($p['pago_em'])) ?><?= $p['metodo'] ? ' · ' . e($p['metodo']) : '' ?></span><?php endif; ?></td>
            <td>R$ <?= number_format($p['valor'], 2, ',', '.') ?></td>
            <td><?= date('d/m/Y', strtotime($p['vencimento'])) ?></td>
            <td><span class="badge badge-<?= e($p['status']) ?>"><?= e($p['status']) ?></span></td>
            <td class="acoes">
                <?php if (in_array($p['status'], ['pendente', 'atrasado'], true)): ?>
                <form method="post" onsubmit="return confirm('Confirmar recebimento de R$ <?= number_format($p['valor'], 2, ',', '.') ?>?')">
                    <?= csrf_campo() ?><input type="hidden" name="pagamento_id" value="<?= $p['id'] ?>"><input type="hidden" name="gerar_proxima" value="1">
                    <button class="btn btn-sm" type="submit" name="marcar_pago" value="1">Marcar pago</button>
                </form>
                <?php if ($temToken && empty($p['link_pagamento'])): ?><form method="post"><?= csrf_campo() ?><input type="hidden" name="pagamento_id" value="<?= $p['id'] ?>"><button class="btn btn-ghost btn-sm" type="submit" name="gerar_link" value="1">🔗 Link de pagamento</button></form><?php endif; ?>
                <?php if (!empty($p['link_pagamento'])): $msgPg = 'Olá! Segue o link para ativar o site (Pix, cartão ou boleto): ' . $p['link_pagamento']; ?>
                <a class="btn btn-wa btn-sm" target="_blank" rel="noopener" href="https://wa.me/<?= e(($p['empresa_whatsapp'] ?? '') !== '' ? (strlen(preg_replace('/\D/', '', $p['empresa_whatsapp'])) <= 11 ? '55' : '') . preg_replace('/\D/', '', $p['empresa_whatsapp']) : '') ?>?text=<?= rawurlencode($msgPg) ?>">Mandar link</a>
                <button type="button" class="btn btn-ghost btn-sm" onclick="navigator.clipboard.writeText(<?= e(json_encode($p['link_pagamento'])) ?>).then(() => this.textContent = 'Copiado ✔')">Copiar link</button>
                <?php endif; ?>
                <?php if ($temToken): ?><form method="post" action="mp_gerar_cobranca.php"><?= csrf_campo() ?><input type="hidden" name="id" value="<?= $p['id'] ?>"><button class="btn btn-ghost btn-sm" type="submit">Gerar PIX</button></form><?php endif; ?>
                <form method="post" onsubmit="return confirm('Cancelar esta cobrança?')"><?= csrf_campo() ?><input type="hidden" name="pagamento_id" value="<?= $p['id'] ?>"><button class="btn btn-perigo btn-sm" type="submit" name="cancelar" value="1">Cancelar</button></form>
                <?php endif; ?>
            </td>
        </tr>
        <?php endforeach; ?>
        <?php if (!$pagamentos): ?><tr class="vazio"><td colspan="5">Nada por aqui.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
    <p class="dica">Ao marcar como pago, a empresa fica ativa, o vencimento avança um ciclo do plano e a próxima cobrança é criada automaticamente.</p>
</main>
</div>
</body>
</html>
