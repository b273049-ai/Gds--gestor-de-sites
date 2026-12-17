<?php
// ============================================================
// Admin → Cérebro: abas Comercial, Jarvis, Engenharia, Objetivos e Linha do tempo (Etapa 7).
// Incluído por admin/cerebro.php depois de exigir_login('admin'). Tudo do banco sai com e(); sem dado, a tela diz.
// ============================================================
if (!defined('GDS_CEREBRO_UI') || !function_exists('painel_comercial')) { http_response_code(404); exit; }
$din = fn($v) => 'R$ ' . number_format((float)$v, 2, ',', '.');
$quando = fn($t) => $t ? date('d/m H:i', strtotime((string)$t)) : '—';
$pctTxt = fn($a, $b) => $b > 0 ? number_format(100 * $a / $b, 1, ',', '.') . '%' : '—';
$intNome = ['nao_quer' => 'Não quer', 'ja_tenho' => 'Já tem site', 'nao_preciso' => 'Acha que não precisa', 'sem_tempo' => 'Sem tempo agora', 'parar' => 'Pediu para parar', 'preco' => 'Perguntou o preço (sem fechar)'];
?>
<?php if (!nucleo_pronto()): ?>
<div class="form-box largo"><p class="dica">O banco ainda não recebeu a atualização da central (migração 61). Abra <a class="link" href="diagnostico.php">Diagnóstico</a>.</p></div>

<?php elseif ($aba === 'comercial'):
    $dias = (int)($_GET['dias'] ?? 30); if (!in_array($dias, [7, 30, 90], true)) $dias = 30;
    $c = painel_comercial($dias); ?>
<nav class="cb-filtros" aria-label="Período">
    <?php foreach ([7 => '7 dias', 30 => '30 dias', 90 => '90 dias'] as $k => $r): ?><a href="cerebro.php?aba=comercial&amp;dias=<?= $k ?>"<?= $dias === $k ? ' aria-current="page"' : '' ?>><?= e($r) ?></a><?php endforeach; ?>
</nav>
<div class="cards">
    <div class="card"><div class="label">Leads encontrados</div><div class="value"><?= (int)$c['encontrados'] ?></div><div class="sub"><?= (int)$c['qualificados'] ?> com WhatsApp e sem site</div></div>
    <div class="card"><div class="label">Conversas iniciadas</div><div class="value"><?= (int)$c['conversas'] ?></div><div class="sub"><?= (int)$c['respostas'] ?> respostas (<?= e($pctTxt($c['respostas'], $c['conversas'])) ?>)</div></div>
    <div class="card"><div class="label">Propostas</div><div class="value"><?= (int)$c['propostas'] ?></div><div class="sub"><?= (int)$c['aceitas'] ?> aceita(s)</div></div>
    <div class="card"><div class="label">Vendas</div><div class="value"><?= (int)$c['vendas'] ?></div><div class="sub">conversão <?= $c['conversao'] === null ? '—' : e(number_format($c['conversao'], 1, ',', '.') . '%') ?> das conversas</div></div>
    <div class="card"><div class="label">Perdidas</div><div class="value"><?= (int)$c['perdidas'] ?></div><div class="sub"><?= (int)$c['optout'] ?> pediram para parar</div></div>
    <div class="card"><div class="label">Receita recorrente</div><div class="value"><?= e($din($c['mrr'])) ?></div><div class="sub"><?= (int)$c['ativas'] ?> cliente(s) ativo(s), por mês</div></div>
</div>
<div class="form-box largo">
    <h3>Motivos de recusa (leitura da IA nas respostas)</h3>
    <?php if (!$c['motivos']): ?><p class="dica">Nenhuma recusa registrada no período.</p><?php else: ?>
    <ul class="cb-lista"><?php foreach ($c['motivos'] as $m): ?><li><?= e($intNome[$m['k']] ?? $m['k']) ?>: <strong><?= (int)$m['n'] ?></strong></li><?php endforeach; ?></ul>
    <?php endif; ?>
    <p class="dica">Vendas = leads que viraram cliente no período. "Qualificados" = com WhatsApp e sem site conferido. Receita recorrente = soma das mensalidades dos clientes ativos.</p>
</div>

<?php elseif ($aba === 'jarvis'):
    $j = painel_jarvis(); $cron = $j['cron']; ?>
<div class="cards">
    <div class="card"><div class="label">Estado</div><div class="value" style="font-size:20px"><?= $j['emergencia'] ? '<span class="cb-estado" data-estado="perigo">Parada</span>' : ($j['pausado'] ? '<span class="cb-estado" data-estado="off">Pausado</span>' : '<span class="cb-estado" data-estado="on">Ativo</span>') ?></div><div class="sub">rotinas automáticas</div></div>
    <div class="card"><div class="label">Comandos (7 dias)</div><div class="value"><?= (int)$j['comandos_7d'] ?></div><div class="sub">pedidos seus ao Jarvis</div></div>
    <div class="card"><div class="label">Tarefas executadas (7 dias)</div><div class="value"><?= (int)$j['tarefas_ok_7d'] ?></div><div class="sub"><?= (int)$j['tarefas_falha_7d'] ?> falharam</div></div>
    <div class="card"><div class="label">Mensagens aprovadas (7 dias)</div><div class="value"><?= (int)$j['envios_7d'] ?></div><div class="sub"><?= (int)$j['erros_7d'] ?> erro(s) no histórico</div></div>
</div>
<div class="form-box largo">
    <h3>Integrações</h3>
    <ul class="cb-lista"><?php foreach ($j['integracoes'] as $nome => $ok): ?><li class="cb-estado" data-estado="<?= $ok ? 'on' : 'off' ?>"><?= e($nome) ?>: <?= $ok ? 'ligada' : 'não configurada' ?></li><?php endforeach; ?></ul>
    <p class="dica">Cron: <?= $cron ? 'última execução ' . e($quando(date('c', (int)$cron['quando']))) . ', em ' . e(number_format((float)$cron['segundos'], 1, ',', '.')) . ' s' . (!empty($cron['erros']) ? '; com erro em ' . e(implode(', ', array_keys($cron['erros']))) : ', sem erro') : 'ainda sem registro' ?>.</p>
    <?php if ($j['interrompido']): ?><p class="dica cb-estado" data-estado="aviso">A execução de <?= e($quando(date('c', (int)$j['interrompido']['quando']))) ?> parou no meio, depois de "<?= e($j['interrompido']['depois_de']) ?>"<?= $j['interrompido']['erro'] !== '' ? ': ' . e($j['interrompido']['erro']) : '' ?>.</p><?php endif; ?>
    <p class="dica">Se o cron ficar <?= (int)$j['vigia_min'] ?> minutos sem rodar, o Conector do WhatsApp (ou a sua visita ao painel) percebe e avisa você no WhatsApp, no máximo uma vez por hora. Sem o Conector ligado e sem visita, ninguém percebe: o sistema não tem um vigia independente 24 horas.</p>
</div>
<div class="form-box largo">
    <h3>Histórico de execução</h3>
    <?php if (!$j['historico']): ?><p class="dica">Nada registrado ainda.</p><?php else: ?>
    <div class="tabela-wrap"><table><thead><tr><th>Quando</th><th>Ação</th><th>O que fez</th><th>Resultado</th></tr></thead><tbody>
    <?php foreach ($j['historico'] as $h): ?><tr><td><?= e($quando($h['criado_em'])) ?></td><td><?= e($h['acao']) ?></td><td><?= e(mb_strimwidth((string)$h['detalhe'], 0, 200, '…')) ?></td><td><?= e($h['status']) ?></td></tr><?php endforeach; ?>
    </tbody></table></div><?php endif; ?>
</div>

<?php elseif ($aba === 'engenharia'):
    $g = painel_engenharia(); ?>
<div class="cards">
    <div class="card"><div class="label">Problemas abertos</div><div class="value"><?= (int)$g['abertos'] ?></div><div class="sub"><?= (int)$g['esperando'] ?> esperando o seu OK</div></div>
    <div class="card"><div class="label">Corrigidos</div><div class="value"><?= (int)$g['corrigidos'] ?></div><div class="sub"><?= (int)$g['falharam'] ?> não resolvidos</div></div>
    <div class="card"><div class="label">Melhorias</div><div class="value"><?= (int)$g['propostas'] ?></div><div class="sub"><?= (int)$g['implementadas'] ?> implementada(s)</div></div>
    <div class="card"><div class="label">Tabelas sem RLS</div><div class="value"><?= (int)$g['sem_rls'] ?></div><div class="sub"><?= $g['rls'] ? 'última checagem ' . e($quando($g['rls']['respondida_em'])) : 'checagem diária' ?></div></div>
</div>
<div class="form-box largo">
    <h3>Fila do engenheiro</h3>
    <?php if (!$g['abertas']): ?><p class="dica">Nenhum problema de engenharia aberto.</p><?php else: ?>
    <div class="tabela-wrap"><table><thead><tr><th>#</th><th>Problema</th><th>Tipo</th><th>Área</th><th>Estado</th><th>Desde</th></tr></thead><tbody>
    <?php foreach ($g['abertas'] as $t): ?><tr><td><?= (int)$t['id'] ?></td><td><?= e($t['titulo']) ?></td><td><?= e($t['tipo']) ?></td><td><?= e($t['area']) ?></td><td><?= e($t['estado']) ?></td><td><?= e($quando($t['criado_em'])) ?></td></tr><?php endforeach; ?>
    </tbody></table></div><?php endif; ?>
    <p class="dica">Para autorizar uma publicação, use a aba Tarefas. O engenheiro só publica o que você autorizou.</p>
</div>
<div class="form-box largo">
    <h3>Testes e correções relatados</h3>
    <?php if (!$g['relatos']): ?><p class="dica">O engenheiro ainda não relatou nenhuma correção.</p><?php else: ?>
    <div class="tabela-wrap"><table><thead><tr><th>Tarefa</th><th>Branch</th><th>Testes</th><th>Estado</th><th>Quando</th></tr></thead><tbody>
    <?php foreach ($g['relatos'] as $r): $x = json_decode((string)$r['resultado'], true) ?: []; ?>
    <tr><td><?= e($r['titulo']) ?><?= !empty($x['resumo']) ? '<br><small class="muted">' . e(mb_strimwidth($x['resumo'], 0, 200, '…')) . '</small>' : '' ?></td>
        <td><?= e($x['branch'] ?? '—') ?><?= !empty($x['commit']) ? '<br><small class="muted">' . e($x['commit']) . '</small>' : '' ?></td>
        <td><?php foreach ((array)($x['testes'] ?? []) as $k => $v): ?><?= e($k . ': ' . $v) ?><br><?php endforeach; ?></td>
        <td><?= e($r['estado']) ?></td><td><?= e($quando($r['atualizado_em'])) ?></td></tr>
    <?php endforeach; ?>
    </tbody></table></div><?php endif; ?>
</div>
<?php if ($g['mudancas']): ?>
<div class="form-box largo">
    <h3>Alterações automáticas recentes</h3>
    <ul class="cb-lista"><?php foreach ($g['mudancas'] as $m): ?><li><small><?= e($quando($m['criado_em'])) ?></small> · <?= e($m['descricao']) ?> (<?= e($m['status']) ?>)</li><?php endforeach; ?></ul>
</div>
<?php endif; ?>

<?php elseif ($aba === 'objetivos'):
    $o = painel_objetivos(); ?>
<div class="cards">
    <div class="card"><div class="label">Vendas no mês</div><div class="value"><?= (int)$o['vendas_mes'] ?><?= $o['meta_vendas'] ? ' / ' . (int)$o['meta_vendas'] : '' ?></div><div class="sub"><?= $o['meta_vendas'] ? ($o['vendas_mes'] >= $o['meta_vendas'] ? 'meta batida' : 'faltam ' . e((string)$o['falta_por_dia']) . ' por dia') : 'sem meta definida' ?></div></div>
    <div class="card"><div class="label">Receita recorrente</div><div class="value"><?= e($din($o['mrr'])) ?></div><div class="sub"><?= $o['meta_mrr'] > 0 ? 'meta ' . e($din($o['meta_mrr'])) . ' (' . e($pctTxt($o['mrr'], $o['meta_mrr'])) . ')' : 'sem meta definida' ?></div></div>
    <div class="card"><div class="label">Clientes ativos</div><div class="value"><?= (int)$o['ativas'] ?></div><div class="sub"><?= (int)$o['risco']['alto'] ?> em risco alto · <?= (int)$o['risco']['medio'] ?> médio</div></div>
    <div class="card"><div class="label">Cancelados</div><div class="value"><?= (int)$o['canceladas_total'] ?></div><div class="sub">total (a data do cancelamento não é registrada) · <?= (int)$o['suspensas'] ?> suspenso(s)</div></div>
</div>
<div class="form-box largo">
    <h3>Metas</h3>
    <form method="post" class="cb-busca"><?= csrf_campo() ?><input type="hidden" name="acao" value="metas"><input type="hidden" name="aba" value="objetivos">
        <div><label for="mVendas">Vendas por mês</label><input id="mVendas" name="meta_vendas" type="number" min="0" max="10000" value="<?= (int)$o['meta_vendas'] ?>"></div>
        <div><label for="mMrr">Receita recorrente (R$/mês)</label><input id="mMrr" name="meta_mrr" inputmode="decimal" maxlength="12" value="<?= $o['meta_mrr'] > 0 ? e(number_format($o['meta_mrr'], 2, ',', '')) : '' ?>"></div>
        <button class="btn" type="submit" style="min-height:44px">Salvar metas</button>
    </form>
    <p class="dica">A meta de vendas é a mesma do Jarvis (Jarvis → Vendas).</p>
</div>
<div class="form-box largo">
    <h3>Evolução das vendas (últimos 6 meses)</h3>
    <?php if (!$o['evolucao']): ?><p class="dica">Nenhuma venda registrada nos últimos 6 meses.</p><?php else: $max = max(array_column($o['evolucao'], 'n')) ?: 1; ?>
    <ul class="cb-barras"><?php foreach ($o['evolucao'] as $m): ?><li><span><?= e($m['mes']) ?></span><span class="cb-barra" style="--w:<?= round(100 * (int)$m['n'] / $max) ?>%"></span><strong><?= (int)$m['n'] ?></strong></li><?php endforeach; ?></ul>
    <?php endif; ?>
</div>
<div class="form-box largo">
    <h3>Objetivos pendentes por área</h3>
    <?php if (!$o['pendentes_por_area']): ?><p class="dica">Nenhuma tarefa aberta.</p><?php else: ?>
    <ul class="cb-lista"><?php foreach ($o['pendentes_por_area'] as $p): ?><li><?= e($p['area']) ?>: <strong><?= (int)$p['n'] ?></strong> tarefa(s) aberta(s)</li><?php endforeach; ?></ul>
    <?php endif; ?>
</div>

<?php elseif ($aba === 'linha'):
    $dia = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['dia'] ?? '')) ? $_GET['dia'] : date('Y-m-d');
    if (strtotime($dia) > time()) $dia = date('Y-m-d');
    $r = painel_relatorio($dia); $ev = painel_linha($dia);
    $tipoRot = ['investigou' => 'Investigou', 'aprendeu' => 'Aprendeu', 'executou' => 'Executou', 'tarefa' => 'Tarefa', 'alterou' => 'Alterou', 'jarvis' => 'Jarvis'];
    $ant = date('Y-m-d', strtotime($dia . ' -1 day')); $prox = date('Y-m-d', strtotime($dia . ' +1 day')); ?>
<nav class="cb-filtros" aria-label="Escolher o dia">
    <a href="cerebro.php?aba=linha&amp;dia=<?= e($ant) ?>">← <?= e(date('d/m', strtotime($ant))) ?></a>
    <a aria-current="page" href="cerebro.php?aba=linha&amp;dia=<?= e($dia) ?>"><?= e(date('d/m/Y', strtotime($dia))) ?></a>
    <?php if ($prox <= date('Y-m-d')): ?><a href="cerebro.php?aba=linha&amp;dia=<?= e($prox) ?>"><?= e(date('d/m', strtotime($prox))) ?> →</a><?php endif; ?>
</nav>
<div class="form-box largo">
    <h3>Relatório do dia <?= e(date('d/m/Y', strtotime($dia))) ?></h3>
    <div class="cards">
        <div class="card"><div class="label">Investigações respondidas</div><div class="value"><?= (int)$r['investigacoes'] ?></div><div class="sub"><?= (int)$r['sem_dados'] ?> sem dados suficientes</div></div>
        <div class="card"><div class="label">Tarefas concluídas</div><div class="value"><?= (int)$r['concluidas'] ?></div><div class="sub"><?= (int)$r['falharam'] ?> falharam</div></div>
        <div class="card"><div class="label">Prospecção</div><div class="value"><?= (int)$r['contatos'] ?></div><div class="sub"><?= (int)$r['respostas'] ?> responderam</div></div>
        <div class="card"><div class="label">Mensagens do Jarvis</div><div class="value"><?= (int)$r['envios_jarvis'] ?></div><div class="sub">aprovadas por você</div></div>
    </div>
    <h4>Aprendizados validados</h4>
    <?php if (!$r['aprendizados']): ?><p class="dica">Nenhum fato ou conclusão com 75% de confiança ou mais neste dia.</p><?php else: ?>
    <ul class="cb-lista"><?php foreach ($r['aprendizados'] as $k): ?><li><?= e($k['texto']) ?> <small class="muted">(<?= e($k['tipo']) ?>, <?= (int)$k['confianca'] ?>%)</small></li><?php endforeach; ?></ul><?php endif; ?>
    <h4>Problemas encontrados</h4>
    <?php if (!$r['problemas']): ?><p class="dica">Nenhum problema novo neste dia.</p><?php else: ?>
    <ul class="cb-lista"><?php foreach ($r['problemas'] as $p): ?><li><?= e($p['titulo']) ?> <small class="muted">(<?= e($p['area']) ?>, para <?= e($p['destino'] === 'dono' ? 'você' : $p['destino']) ?>)</small></li><?php endforeach; ?></ul><?php endif; ?>
    <h4>Próximas ações</h4>
    <?php if (!$r['proximas']): ?><p class="dica">Nada na fila.</p><?php else: ?>
    <ol class="cb-lista"><?php foreach ($r['proximas'] as $p): ?><li><?= e($p['titulo']) ?> <small class="muted">(<?= $p['estado'] === 'aguardando_aprovacao' ? 'esperando você' : 'na fila de ' . e($p['destino']) ?>)</small></li><?php endforeach; ?></ol><?php endif; ?>
</div>
<div class="form-box largo">
    <h3>Linha do tempo</h3>
    <?php if (!$ev): ?><p class="dica">Nada registrado neste dia.</p><?php else: ?>
    <ol class="cb-linha">
    <?php foreach (array_slice($ev, 0, 300) as $x): ?>
        <li><time><?= e(date('H:i', strtotime((string)$x['t']))) ?></time><div><strong><?= e($tipoRot[$x['tipo']] ?? $x['tipo']) ?>:</strong> <?= e(mb_strimwidth((string)$x['o_que'], 0, 220, '…')) ?>
            <small>Resultado: <?= e(mb_strimwidth((string)$x['resultado'], 0, 240, '…')) ?> · Por quê: <?= e(mb_strimwidth((string)$x['porque'], 0, 160, '…')) ?></small></div></li>
    <?php endforeach; ?>
    </ol><?php endif; ?>
</div>
<?php endif; ?>
