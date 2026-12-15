<?php
// ============================================================
// VENDEDORES (Admin) — a equipe que vende sites para a plataforma.
// Criar acesso de vendedor, ativar/desativar, nova senha, regras de preço e comissão,
// e as vendas: confirmar que o cliente pagou a criação (libera a comissão) e marcar a
// comissão como paga ao vendedor.
// ============================================================
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/vendedores.php';
exigir_login('admin');
gds_garantir_schema();
$pronto = vend_pronto();

if ($pronto && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $acao = (string)($_POST['acao'] ?? '');
    $id = (int)($_POST['id'] ?? 0);
    $ir = function ($ancora = '') { header('Location: vendedores.php' . $ancora, true, 303); exit; };
    $novaSenha = fn() => substr(str_replace(['+', '/', '='], '', base64_encode(random_bytes(12))), 0, 10);
    switch ($acao) {
        case 'config':
            $num = fn($c, $min, $max) => max($min, min($max, valor_decimal($_POST[$c] ?? '0')));
            require_once __DIR__ . '/../includes/comercial_pisos.php';
            set_config('vend_taxa_minima', number_format($num('taxa_minima', GDS_PISO_CRIACAO, 100000), 2, '.', ''));
            set_config('vend_plano_minimo', number_format($num('plano_minimo', GDS_PISO_MENSAL, 10000), 2, '.', ''));
            set_config('vend_comissao_pct', number_format($num('comissao_pct', 1, 100), 2, '.', ''));
            set_config('vend_buscas_dia', (string)(int)$num('buscas_dia', 1, 200));
            flash('sucesso', 'Regras de venda salvas.');
            $ir('#regras');
        case 'criar':
            $nome = mb_substr(trim(strip_tags((string)($_POST['nome'] ?? ''))), 0, 150);
            $email = mb_strtolower(trim((string)($_POST['email'] ?? '')));
            $tel = mb_substr(preg_replace('/\D/', '', (string)($_POST['telefone'] ?? '')), 0, 20);
            if ($nome === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150) { flash('erro', 'Informe o nome e um e-mail válido.'); $ir('#novo'); }
            $ja = $pdo->prepare("SELECT 1 FROM usuarios WHERE LOWER(email)=?"); $ja->execute([$email]);
            if ($ja->fetchColumn()) { flash('erro', 'Já existe um acesso com esse e-mail.'); $ir('#novo'); }
            $senha = $novaSenha();
            $pdo->prepare("INSERT INTO usuarios (empresa_id, nome, email, senha_hash, role, telefone) VALUES (NULL, ?, ?, ?, 'vendedor', ?)")
                ->execute([$nome, $email, password_hash($senha, PASSWORD_DEFAULT), $tel ?: null]);
            $_SESSION['vend_acesso'] = ['nome' => $nome, 'email' => $email, 'senha' => $senha];
            $ir('#equipe');
        case 'senha':
            if (!vend_usuario($id)) { flash('erro', 'Vendedor não encontrado.'); $ir(); }
            $senha = $novaSenha();
            $pdo->prepare("UPDATE usuarios SET senha_hash=? WHERE id=? AND role='vendedor'")->execute([password_hash($senha, PASSWORD_DEFAULT), $id]);
            $pdo->prepare("DELETE FROM sessoes_lembradas WHERE usuario_id=?")->execute([$id]);   // derruba o "manter conectado"
            $u = vend_usuario($id);
            $_SESSION['vend_acesso'] = ['nome' => $u['nome'], 'email' => $u['email'], 'senha' => $senha];
            $ir('#equipe');
        case 'ativo':
            $pdo->prepare("UPDATE usuarios SET ativo=? WHERE id=? AND role='vendedor'")->execute([($_POST['valor'] ?? '') === '1' ? 'true' : 'false', $id]);
            if (($_POST['valor'] ?? '') !== '1') $pdo->prepare("DELETE FROM sessoes_lembradas WHERE usuario_id=?")->execute([$id]);
            flash('sucesso', ($_POST['valor'] ?? '') === '1' ? 'Vendedor ativado.' : 'Vendedor desativado: o acesso foi encerrado. Os leads dele continuam reservados até você liberar.');
            $ir('#equipe');
        case 'liberar_leads':   // devolve os leads ainda não chamados de um vendedor (ex.: saiu da equipe)
            if (!vend_usuario($id)) { flash('erro', 'Vendedor não encontrado.'); $ir(); }
            $st = $pdo->prepare("UPDATE prospects SET vendedor_id=NULL WHERE vendedor_id=? AND status IN ('novo','contatado','respondeu','descartado')");
            $st->execute([$id]);
            flash('sucesso', $st->rowCount() . ' lead(s) voltaram para a prospecção da plataforma. Quem estava negociando continua com o vendedor.');
            $ir('#equipe');
        case 'pct':
            $v = trim((string)($_POST['pct'] ?? ''));
            $pct = $v === '' ? null : max(1, min(100, valor_decimal($v)));
            $pdo->prepare("UPDATE usuarios SET comissao_pct=? WHERE id=? AND role='vendedor'")->execute([$pct, $id]);
            flash('sucesso', 'Comissão do vendedor atualizada (vale para as próximas vendas).');
            $ir('#equipe');
        case 'venda':
            $para = (string)($_POST['para'] ?? '');
            $de = ['pago' => ['aguardando'], 'comissao_paga' => ['pago'], 'cancelada' => ['aguardando', 'pago'], 'aguardando' => ['cancelada']][$para] ?? null;
            if (!$de) { http_response_code(400); exit('Ação desconhecida.'); }
            $marc = implode(',', array_fill(0, count($de), '?'));
            $st = $pdo->prepare("UPDATE vendas_vendedor SET status=?,
                    pago_em = CASE WHEN ?='pago' THEN NOW() ELSE pago_em END,
                    comissao_paga_em = CASE WHEN ?='comissao_paga' THEN NOW() ELSE comissao_paga_em END
                WHERE id=? AND status IN ($marc)");
            $st->execute(array_merge([$para, $para, $para, $id], $de));
            flash($st->rowCount() ? 'sucesso' : 'erro', $st->rowCount() ? ['pago' => 'Pagamento confirmado: a comissão foi liberada para o vendedor.', 'comissao_paga' => 'Comissão marcada como paga.', 'cancelada' => 'Venda cancelada.', 'aguardando' => 'Venda reaberta.'][$para] : 'Essa venda já mudou de situação.');
            $ir('#vendas');
        default:
            http_response_code(400); exit('Ação desconhecida.');
    }
}

$cfg = vend_config();
$acesso = $_SESSION['vend_acesso'] ?? null; unset($_SESSION['vend_acesso']);
$equipe = $pronto ? $pdo->query("SELECT u.id, u.nome, u.email, u.telefone, u.ativo, u.comissao_pct, u.ultimo_login,
        (SELECT COUNT(*) FROM prospects p WHERE p.vendedor_id=u.id AND p.status NOT IN ('fechado','descartado')) AS leads,
        (SELECT COUNT(*) FROM vendas_vendedor v WHERE v.vendedor_id=u.id AND v.status<>'cancelada' AND date_trunc('month', v.criado_em)=date_trunc('month', NOW())) AS vendas_mes,
        (SELECT COALESCE(SUM(v.comissao),0) FROM vendas_vendedor v WHERE v.vendedor_id=u.id AND v.status='pago') AS a_pagar
    FROM usuarios u WHERE u.role='vendedor' ORDER BY u.ativo DESC, u.nome")->fetchAll() : [];
$fVenda = in_array($_GET['v'] ?? '', ['aguardando', 'pago', 'comissao_paga', 'cancelada', 'todas'], true) ? $_GET['v'] : 'abertas';
$wVenda = ['abertas' => "v.status IN ('aguardando','pago')", 'todas' => 'TRUE'][$fVenda] ?? 'v.status = ' . $pdo->quote($fVenda);
$vendas = $pronto ? $pdo->query("SELECT v.*, u.nome AS vendedor, p.nome AS plano_nome, e.slug FROM vendas_vendedor v JOIN usuarios u ON u.id=v.vendedor_id
    LEFT JOIN planos p ON p.id=v.plano_id LEFT JOIN empresas e ON e.id=v.empresa_id WHERE $wVenda ORDER BY v.id DESC LIMIT 200")->fetchAll() : [];
$tot = $pronto ? $pdo->query("SELECT COALESCE(SUM(valor_criacao) FILTER (WHERE status IN ('pago','comissao_paga') AND date_trunc('month', pago_em)=date_trunc('month', NOW())),0) AS recebido_mes,
        COALESCE(SUM(valor_criacao - comissao) FILTER (WHERE status IN ('pago','comissao_paga') AND date_trunc('month', pago_em)=date_trunc('month', NOW())),0) AS sua_parte_mes,
        COALESCE(SUM(comissao) FILTER (WHERE status='pago'),0) AS a_pagar, COALESCE(SUM(valor_criacao) FILTER (WHERE status='aguardando'),0) AS a_receber,
        COUNT(*) FILTER (WHERE status<>'cancelada' AND date_trunc('month', criado_em)=date_trunc('month', NOW())) AS vendas_mes
    FROM vendas_vendedor")->fetch() : ['recebido_mes' => 0, 'sua_parte_mes' => 0, 'a_pagar' => 0, 'a_receber' => 0, 'vendas_mes' => 0];
?>
<!DOCTYPE html>
<html lang="pt-br">
<head><?= painel_head('Vendedores · Admin') ?>
<style>
.vs-dois { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 340px), 1fr)); gap: 16px; margin-bottom: 20px; }
.vs-form { display: grid; gap: 12px; } .vs-form label { display: grid; gap: 6px; font-size: 13px; color: var(--text-dim); } .vs-form input { min-height: 44px; }
.vs-campos { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 150px), 1fr)); gap: 12px; } .vs-form input { min-width: 0; width: 100%; box-sizing: border-box; }
.vs-acesso { border: 2px solid #16a34a; border-radius: var(--radius); padding: 16px; margin-bottom: 18px; background: rgba(34,197,94,.06); }
.vs-acesso dl { display: grid; grid-template-columns: auto 1fr; gap: 6px 12px; margin: 10px 0 0; } .vs-acesso dd { margin: 0; font-weight: 600; overflow-wrap: anywhere; } .vs-acesso dt { color: var(--text-dim); }
.vs-filtros { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 12px; }
.vs-filtros a { min-height: 40px; padding: 8px 14px; border-radius: 999px; border: 1px solid var(--border); color: var(--text); text-decoration: none; display: inline-flex; align-items: center; font-size: 14px; }
.vs-filtros a[aria-current] { border-color: var(--primary); box-shadow: 0 0 0 1px var(--primary) inset; font-weight: 600; }
.vs-linha { display: flex; gap: 6px; flex-wrap: wrap; } .vs-linha form { margin: 0; }
.vs-pct { display: flex; gap: 6px; align-items: center; } .vs-pct input { width: 80px; min-height: 40px; }
td small { color: var(--text-dim); } .tabela-wrap { position: relative; } /* sr-only dentro da tabela com rolagem */
</style>
</head>
<body>
<div class="layout">
<?php include '_sidebar.php'; ?>
<main class="content">
    <div class="page-header"><div><h1>Vendedores</h1><p class="subtitulo">Sua equipe de vendas: cada vendedor prospecta, chama no WhatsApp e fecha pelo app. Você confirma o pagamento e paga a comissão.</p></div></div>
    <?= flash_render() ?>
<?php if (!$pronto): ?>
    <div class="vazio-box"><h2>Preparando…</h2><p>O banco está sendo atualizado. Recarregue em alguns segundos.</p></div>
<?php else: ?>
    <?php if ($acesso): ?>
    <section class="vs-acesso" role="status"><b>Acesso de <?= e($acesso['nome']) ?> pronto.</b> Envie para o vendedor (a senha aparece só desta vez). Ele entra pelo app GDS ou pelo site, com "Manter conectado".
        <dl><dt>Endereço</dt><dd><?= e(prosp_url_base()) ?>/login.php</dd><dt>E-mail</dt><dd><?= e($acesso['email']) ?></dd><dt>Senha</dt><dd><?= e($acesso['senha']) ?></dd></dl></section>
    <?php endif; ?>

    <div class="cards">
        <div class="card"><div class="label"><?= icone('grafico', 16) ?> Vendas no mês</div><div class="value"><?= (int)$tot['vendas_mes'] ?></div><div class="sub">feitas pelos vendedores</div></div>
        <div class="card"><div class="label"><?= icone('dinheiro', 16) ?> Sua parte no mês</div><div class="value"><?= e(vend_dinheiro($tot['sua_parte_mes'])) ?></div><div class="sub">de <?= e(vend_dinheiro($tot['recebido_mes'])) ?> em criação recebida</div></div>
        <div class="card"><div class="label"><?= icone('historico', 16) ?> Clientes devendo a criação</div><div class="value"><?= e(vend_dinheiro($tot['a_receber'])) ?></div><div class="sub">confirme quando pagarem</div></div>
        <div class="card"><div class="label"><?= icone('cartao', 16) ?> Comissões a pagar</div><div class="value"><?= e(vend_dinheiro($tot['a_pagar'])) ?></div><div class="sub">já liberadas</div></div>
    </div>

    <section class="card" id="vendas" style="margin-bottom:20px">
        <h2 style="margin:0 0 4px;font-size:17px">Vendas</h2>
        <p class="muted" style="margin:0 0 12px">Quando o cliente pagar a criação, toque em "Cliente pagou": a comissão do vendedor é liberada. Depois de pagar o vendedor, toque em "Paguei a comissão".</p>
        <nav class="vs-filtros" aria-label="Filtrar vendas"><?php foreach (['abertas' => 'Em aberto', 'aguardando' => 'Cliente não pagou', 'pago' => 'Comissão a pagar', 'comissao_paga' => 'Comissão paga', 'cancelada' => 'Canceladas', 'todas' => 'Todas'] as $k => $r): ?><a href="vendedores.php?v=<?= $k ?>#vendas"<?= $k === $fVenda ? ' aria-current="page"' : '' ?>><?= e($r) ?></a><?php endforeach; ?></nav>
        <?php if (!$vendas): ?><p>Nenhuma venda nesta situação.</p><?php else: ?>
        <div class="tabela-wrap"><table>
            <thead><tr><th>Cliente</th><th>Vendedor</th><th>Criação</th><th>Comissão</th><th>Sua parte</th><th>Situação</th><th></th></tr></thead>
            <tbody><?php foreach ($vendas as $v): ?><tr>
                <td><?= e($v['cliente_nome']) ?><br><small><?= e(date('d/m/Y', strtotime($v['criado_em']))) ?><?= $v['plano_nome'] ? ' · ' . e($v['plano_nome']) . ' ' . e(vend_dinheiro($v['valor_plano'])) . '/mês' : '' ?><?= $v['slug'] ? ' · <a class="link" href="/' . e($v['slug']) . '" target="_blank" rel="noopener">site</a>' : '' ?></small></td>
                <td><?= e($v['vendedor']) ?></td><td><?= e(vend_dinheiro($v['valor_criacao'])) ?></td>
                <td><?= e(vend_dinheiro($v['comissao'])) ?><br><small><?= e(rtrim(rtrim(number_format((float)$v['comissao_pct'], 2, ',', ''), '0'), ',')) ?>%</small></td>
                <td><?= e(vend_dinheiro((float)$v['valor_criacao'] - (float)$v['comissao'])) ?></td>
                <td><?= e(VEND_STATUS_VENDA[$v['status']] ?? $v['status']) ?></td>
                <td><div class="vs-linha"><?php foreach (['pago' => ['aguardando', 'Cliente pagou', ''], 'comissao_paga' => ['pago', 'Paguei a comissão', ''], 'cancelada' => ['aguardando|pago', 'Cancelar', ' btn-perigo'], 'aguardando' => ['cancelada', 'Reabrir', ' btn-ghost']] as $para => [$de, $rot, $cls]):
                    if (!in_array($v['status'], explode('|', $de), true)) continue; ?>
                    <form method="post"<?= $para === 'cancelada' ? ' onsubmit="return confirm(\'Cancelar esta venda?\')"' : '' ?>><?= csrf_campo() ?><input type="hidden" name="acao" value="venda"><input type="hidden" name="id" value="<?= (int)$v['id'] ?>"><input type="hidden" name="para" value="<?= $para ?>"><button class="btn btn-sm<?= $cls ?>" type="submit"><?= e($rot) ?></button></form>
                <?php endforeach; ?></div></td>
            </tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
    </section>

    <section class="card" id="equipe" style="margin-bottom:20px">
        <h2 style="margin:0 0 12px;font-size:17px">Equipe</h2>
        <?php if (!$equipe): ?><p>Nenhum vendedor ainda. Crie o primeiro acesso abaixo.</p><?php else: ?>
        <div class="tabela-wrap"><table>
            <thead><tr><th>Vendedor</th><th>Leads ativos</th><th>Vendas no mês</th><th>A pagar</th><th>Comissão</th><th></th></tr></thead>
            <tbody><?php foreach ($equipe as $u): $ativo = pg_bool($u['ativo']); ?><tr>
                <td><?= e($u['nome']) ?><?= $ativo ? '' : ' <span class="badge badge-suspenso">desativado</span>' ?><br><small><?= e($u['email']) ?><?= $u['ultimo_login'] ? ' · entrou ' . e(date('d/m H:i', strtotime($u['ultimo_login']))) : ' · ainda não entrou' ?></small></td>
                <td><?= (int)$u['leads'] ?></td><td><?= (int)$u['vendas_mes'] ?></td><td><?= e(vend_dinheiro($u['a_pagar'])) ?></td>
                <td><form method="post" class="vs-pct"><?= csrf_campo() ?><input type="hidden" name="acao" value="pct"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                    <label class="sr-only" for="pct<?= (int)$u['id'] ?>">Comissão de <?= e($u['nome']) ?> (%)</label>
                    <input type="number" id="pct<?= (int)$u['id'] ?>" name="pct" min="1" max="100" step="0.5" placeholder="<?= e((string)$cfg['comissao_pct']) ?>" value="<?= $u['comissao_pct'] !== null ? e((string)(float)$u['comissao_pct']) : '' ?>">%<button class="btn btn-sm btn-ghost" type="submit">Salvar</button></form></td>
                <td><div class="vs-linha">
                    <form method="post"><?= csrf_campo() ?><input type="hidden" name="acao" value="ativo"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>"><input type="hidden" name="valor" value="<?= $ativo ? '0' : '1' ?>"><button class="btn btn-sm<?= $ativo ? ' btn-ghost' : '' ?>" type="submit"><?= $ativo ? 'Desativar' : 'Ativar' ?></button></form>
                    <form method="post" onsubmit="return confirm('Gerar uma senha nova para <?= e($u['nome']) ?>?')"><?= csrf_campo() ?><input type="hidden" name="acao" value="senha"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>"><button class="btn btn-sm btn-ghost" type="submit">Nova senha</button></form>
                    <form method="post" onsubmit="return confirm('Devolver para a plataforma os leads que ele ainda não está negociando?')"><?= csrf_campo() ?><input type="hidden" name="acao" value="liberar_leads"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>"><button class="btn btn-sm btn-ghost" type="submit">Liberar leads</button></form>
                </div></td>
            </tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
    </section>

    <div class="vs-dois">
        <section class="card" id="novo"><h2 style="margin:0 0 4px;font-size:17px">Novo vendedor</h2><p class="muted" style="margin:0 0 12px">A senha é gerada aqui e aparece uma vez para você enviar a ele.</p>
            <form method="post" class="vs-form"><?= csrf_campo() ?><input type="hidden" name="acao" value="criar">
                <label for="vNome">Nome<input type="text" id="vNome" name="nome" maxlength="150" required></label>
                <label for="vEmail">E-mail (é o login)<input type="email" id="vEmail" name="email" maxlength="150" required autocomplete="off"></label>
                <label for="vTel">WhatsApp (opcional)<input type="tel" id="vTel" name="telefone" maxlength="20" inputmode="tel"></label>
                <button class="btn" type="submit">Criar acesso</button>
            </form></section>
        <section class="card" id="regras"><h2 style="margin:0 0 4px;font-size:17px">Regras de venda</h2><p class="muted" style="margin:0 0 12px">O vendedor não consegue registrar venda abaixo desses valores. Os pisos da plataforma (R$ 1.000 de criação e R$ 100/mês) não podem ser reduzidos aqui. A comissão é sobre a criação; a mensalidade é sua.</p>
            <form method="post" class="vs-form"><?= csrf_campo() ?><input type="hidden" name="acao" value="config">
                <div class="vs-campos">
                    <label for="rTaxa">Taxa mínima de criação (R$)<input type="number" id="rTaxa" name="taxa_minima" min="<?= (int)GDS_PISO_CRIACAO ?>" step="0.01" value="<?= e(number_format($cfg['taxa_minima'], 2, '.', '')) ?>"></label>
                    <label for="rPlano">Plano mínimo (R$/mês)<input type="number" id="rPlano" name="plano_minimo" min="<?= (int)GDS_PISO_MENSAL ?>" step="0.01" value="<?= e(number_format($cfg['plano_minimo'], 2, '.', '')) ?>"></label>
                    <label for="rPct">Comissão do vendedor (%)<input type="number" id="rPct" name="comissao_pct" min="1" max="100" step="0.5" value="<?= e((string)$cfg['comissao_pct']) ?>"></label>
                    <label for="rBuscas">Buscas por dia, por vendedor<input type="number" id="rBuscas" name="buscas_dia" min="1" max="200" value="<?= (int)$cfg['buscas_dia'] ?>"></label>
                </div>
                <button class="btn" type="submit">Salvar regras</button>
            </form></section>
    </div>
<?php endif; ?>
</main>
</div>
</body>
</html>
