<?php
// ============================================================
// Admin → Cérebro: abas da central (Tarefas, Memória, Controles). Incluído por admin/cerebro.php depois de
// exigir_login('admin'); aqui só se monta o HTML (a lógica das ações fica em admin/cerebro.php).
// Tudo o que vem do banco sai com e(). Nenhum número é inventado: sem dado, a tela diz que não há dado.
// ============================================================
if (!defined('GDS_CEREBRO_UI') || !function_exists('nucleo_pronto')) { http_response_code(404); exit; }

$estNome = ['nova' => 'Na fila', 'em_andamento' => 'Executando', 'aguardando_aprovacao' => 'Esperando você', 'pausada' => 'Pausada', 'concluida' => 'Concluída', 'falhou' => 'Falhou', 'cancelada' => 'Cancelada'];
$destNome = ['jarvis' => 'Jarvis', 'cerebro' => 'Cérebro', 'engenheiro' => 'Engenheiro', 'dono' => 'Você'];
$areaNome = ['seguranca' => 'Segurança', 'dados' => 'Dados', 'clientes' => 'Clientes', 'financeiro' => 'Financeiro', 'operacao' => 'Operação', 'comercial' => 'Comercial', 'produto' => 'Produto', 'aprendizado' => 'Aprendizado'];
$catNome = ['comercial' => 'Comercial', 'produto' => 'Produto', 'engenharia' => 'Engenharia', 'seguranca' => 'Segurança', 'cliente' => 'Cliente', 'operacao' => 'Operação', 'preferencia' => 'Preferência', 'geral' => 'Geral'];
$tipoNome = ['fato' => 'Fato', 'hipotese' => 'Hipótese', 'conclusao' => 'Conclusão', 'preferencia' => 'Preferência', 'procedimento' => 'Procedimento', 'limitacao' => 'Limitação', 'decisao' => 'Decisão', 'erro' => 'Erro'];
$botao = function ($acao, $campos, $rotulo, $classe = 'btn btn-ghost btn-sm') use ($aba) {
    $h = '<form method="post" style="display:inline">' . csrf_campo() . '<input type="hidden" name="acao" value="' . e($acao) . '"><input type="hidden" name="aba" value="' . e($aba) . '">';
    foreach ($campos as $k => $v) $h .= '<input type="hidden" name="' . e($k) . '" value="' . e((string)$v) . '">';
    return $h . '<button class="' . e($classe) . '" type="submit">' . e($rotulo) . '</button></form>';
};
?>
<?php if (!nucleo_pronto()): ?>
<div class="form-box largo"><p class="dica">O banco ainda não recebeu a atualização da central (migração 61). Abra <a class="link" href="diagnostico.php">Diagnóstico</a> e clique em "Atualizar banco agora".</p></div>
<?php elseif ($aba === 'tarefas'):
    $filtro = in_array($_GET['estado'] ?? '', ['abertas', 'concluida', 'falhou', 'cancelada'], true) ? $_GET['estado'] : 'abertas';
    $tarefas = $filtro === 'abertas'
        ? cerebro_q("SELECT * FROM cerebro_tarefas WHERE estado IN ('nova','em_andamento','aguardando_aprovacao','pausada') ORDER BY (estado='aguardando_aprovacao') DESC, prioridade DESC, id LIMIT 100")
        : cerebro_q("SELECT * FROM cerebro_tarefas WHERE estado = ? ORDER BY COALESCE(concluida_em, atualizado_em) DESC LIMIT 100", [$filtro]);
    $cont = []; foreach (cerebro_q("SELECT estado, COUNT(*)::int n FROM cerebro_tarefas GROUP BY 1") as $r) $cont[$r['estado']] = $r['n'];
    $verLog = (int)($_GET['log'] ?? 0);
?>
<div class="cards">
    <div class="card"><div class="label">Na fila</div><div class="value"><?= (int)($cont['nova'] ?? 0) ?></div></div>
    <div class="card"><div class="label">Esperando você</div><div class="value"><?= (int)($cont['aguardando_aprovacao'] ?? 0) ?></div></div>
    <div class="card"><div class="label">Concluídas</div><div class="value"><?= (int)($cont['concluida'] ?? 0) ?></div></div>
    <div class="card"><div class="label">Falharam</div><div class="value"><?= (int)($cont['falhou'] ?? 0) ?></div></div>
</div>
<div class="form-box largo">
    <h3>Fila de tarefas do Cérebro e do Jarvis</h3>
    <nav class="cb-filtros" aria-label="Filtrar tarefas">
        <?php foreach (['abertas' => 'Abertas', 'concluida' => 'Concluídas', 'falhou' => 'Falharam', 'cancelada' => 'Canceladas'] as $k => $r): ?>
        <a href="cerebro.php?aba=tarefas&amp;estado=<?= e($k) ?>"<?= $filtro === $k ? ' aria-current="page"' : '' ?>><?= e($r) ?></a>
        <?php endforeach; ?>
    </nav>
    <?php if (!$tarefas): ?><p class="dica">Nenhuma tarefa aqui. O Cérebro agenda a conferência de saúde a cada hora e a limpeza das sugestões uma vez por dia; o cron as executa.</p>
    <?php else: ?>
    <div class="tabela-wrap"><table><thead><tr><th>#</th><th>Tarefa</th><th>Para</th><th>Área</th><th>Prioridade</th><th>Estado</th><th>Quando</th><th>Ações</th></tr></thead><tbody>
    <?php foreach ($tarefas as $t): ?>
    <tr>
        <td><?= (int)$t['id'] ?></td>
        <td><?= e($t['titulo']) ?><?php if ($t['erro']): ?><br><small class="muted">Erro: <?= e(mb_strimwidth($t['erro'], 0, 160, '…')) ?></small><?php endif; ?>
            <br><a class="link" href="cerebro.php?aba=tarefas&amp;estado=<?= e($filtro) ?>&amp;log=<?= (int)$t['id'] ?>#log">Ver histórico e resultado</a></td>
        <td><?= e($destNome[$t['destino']] ?? $t['destino']) ?></td>
        <td><?= e($areaNome[$t['area']] ?? $t['area']) ?></td>
        <td><?= (int)$t['prioridade'] ?></td>
        <td><?= e($estNome[$t['estado']] ?? $t['estado']) ?><?= (int)$t['tentativas'] > 1 ? ' (tentativa ' . (int)$t['tentativas'] . ')' : '' ?></td>
        <td><small><?= e(date('d/m H:i', strtotime((string)$t['atualizado_em']))) ?></small></td>
        <td class="cb-acoes">
            <?php if ($t['estado'] === 'aguardando_aprovacao'): ?><?= $botao('tarefa', ['id' => $t['id'], 'op' => 'aprovar'], 'Autorizar', 'btn btn-sm') ?><?php endif; ?>
            <?php if (in_array($t['estado'], ['nova', 'aguardando_aprovacao'], true)): ?><?= $botao('tarefa', ['id' => $t['id'], 'op' => 'pausar'], 'Pausar') ?><?php endif; ?>
            <?php if ($t['estado'] === 'pausada'): ?><?= $botao('tarefa', ['id' => $t['id'], 'op' => 'retomar'], 'Retomar') ?><?php endif; ?>
            <?php if (in_array($t['estado'], ['nova', 'aguardando_aprovacao', 'pausada'], true)): ?>
                <?= $botao('tarefa', ['id' => $t['id'], 'op' => 'prioridade', 'valor' => min(100, (int)$t['prioridade'] + 10)], '▲ Prioridade') ?>
                <?= $botao('tarefa', ['id' => $t['id'], 'op' => 'prioridade', 'valor' => max(0, (int)$t['prioridade'] - 10)], '▼') ?>
                <?= $botao('tarefa', ['id' => $t['id'], 'op' => 'cancelar'], 'Cancelar') ?>
            <?php endif; ?>
        </td>
    </tr>
    <?php endforeach; ?>
    </tbody></table></div>
    <?php endif; ?>
</div>
<?php if ($verLog):
    $tl = cerebro_q("SELECT * FROM cerebro_tarefas WHERE id=?", [$verLog]);
    $log = cerebro_q("SELECT * FROM cerebro_tarefa_log WHERE tarefa_id=? ORDER BY id", [$verLog]);
    if ($tl): $res = json_decode((string)$tl[0]['resultado'], true); ?>
<div class="form-box largo" id="log">
    <h3>Tarefa #<?= (int)$verLog ?>: <?= e($tl[0]['titulo']) ?></h3>
    <?php if (is_array($res) && isset($res['itens'])): ?>
    <ul class="cb-lista"><?php foreach ($res['itens'] as $i): ?><li class="cb-estado" data-estado="<?= !empty($i['ok']) ? 'on' : 'aviso' ?>"><?= e((string)($i['detalhe'] ?? '')) ?></li><?php endforeach; ?></ul>
    <?php elseif ($res): ?><pre class="cb-json"><?= e(json_encode($res, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) ?></pre><?php endif; ?>
    <?php if ($tl[0]['evidencia']): ?><p class="dica"><strong>Evidência:</strong> <?= e($tl[0]['evidencia']) ?></p><?php endif; ?>
    <div class="tabela-wrap"><table><thead><tr><th>Quando</th><th>De</th><th>Para</th><th>Quem</th><th>Nota</th></tr></thead><tbody>
    <?php foreach ($log as $l): ?><tr><td><small><?= e(date('d/m H:i:s', strtotime((string)$l['criado_em']))) ?></small></td><td><?= e($l['de'] ?? '—') ?></td><td><?= e($l['para']) ?></td><td><?= e($l['ator']) ?></td><td><?= e((string)$l['nota']) ?></td></tr><?php endforeach; ?>
    </tbody></table></div>
</div>
<?php endif; endif; ?>

<?php elseif ($aba === 'memoria'):
    $fs = in_array($_GET['status'] ?? '', ['ativo', 'revisar', 'expirado'], true) ? $_GET['status'] : 'ativo';
    $busca = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 80);
    $args = [$fs]; $onde = 'status = ?';
    if ($busca !== '') { $onde .= ' AND texto ILIKE ?'; $args[] = '%' . str_replace(['%', '_'], ['\%', '\_'], $busca) . '%'; }
    $conh = cerebro_q("SELECT * FROM cerebro_conhecimento WHERE $onde ORDER BY atualizado_em DESC LIMIT 100", $args);
    $verV = (int)($_GET['versoes'] ?? 0);
?>
<div class="form-box largo">
    <h3>Memória compartilhada do Cérebro e do Jarvis</h3>
    <p class="dica">Só entra aqui o que alguém guardou de propósito: o que você pede ao Jarvis para lembrar (confiança 100) e o que o Cérebro conclui com evidência. Conversa não vira conhecimento sozinha. Cada mudança guarda a versão anterior.</p>
    <form method="get" class="cb-busca"><input type="hidden" name="aba" value="memoria">
        <label for="cbq">Buscar</label><input id="cbq" name="q" value="<?= e($busca) ?>" maxlength="80">
        <label for="cbs">Situação</label><select id="cbs" name="status"><?php foreach (['ativo' => 'Ativos', 'revisar' => 'Para revisar', 'expirado' => 'Expirados'] as $k => $r): ?><option value="<?= e($k) ?>"<?= $fs === $k ? ' selected' : '' ?>><?= e($r) ?></option><?php endforeach; ?></select>
        <button class="btn btn-ghost btn-sm" type="submit">Filtrar</button></form>
    <?php if (!$conh): ?><p class="dica">Nada aqui ainda.</p><?php else: ?>
    <div class="tabela-wrap"><table><thead><tr><th>Conhecimento</th><th>Tipo</th><th>Categoria</th><th>Confiança</th><th>Origem</th><th>Versão</th><th>Ações</th></tr></thead><tbody>
    <?php foreach ($conh as $k): ?>
    <tr><td><?= e($k['texto']) ?><?php if ($k['fonte']): ?><br><small class="muted">Fonte: <?= e(mb_strimwidth($k['fonte'], 0, 160, '…')) ?></small><?php endif; ?><?php if ($k['valido_ate']): ?><br><small class="muted">Válido até <?= e(date('d/m/Y', strtotime($k['valido_ate']))) ?></small><?php endif; ?></td>
        <td><?= e($tipoNome[$k['tipo']] ?? $k['tipo']) ?></td><td><?= e($catNome[$k['categoria']] ?? $k['categoria']) ?></td><td><?= (int)$k['confianca'] ?></td><td><?= e($k['origem']) ?></td>
        <td><a class="link" href="cerebro.php?aba=memoria&amp;status=<?= e($fs) ?>&amp;versoes=<?= (int)$k['id'] ?>#versoes">v<?= (int)$k['versao'] ?></a></td>
        <td class="cb-acoes">
            <?php if ($k['status'] !== 'ativo'): ?><?= $botao('conh_status', ['id' => $k['id'], 'status' => 'ativo'], 'Reativar') ?><?php endif; ?>
            <?php if ($k['status'] === 'ativo'): ?><?= $botao('conh_status', ['id' => $k['id'], 'status' => 'revisar'], 'Revisar') ?><?php endif; ?>
            <?php if ($k['status'] !== 'expirado'): ?><?= $botao('conh_status', ['id' => $k['id'], 'status' => 'expirado'], 'Expirar') ?><?php endif; ?>
        </td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
    <?php endif; ?>
</div>
<?php if ($verV):
    $kv = cerebro_q("SELECT * FROM cerebro_conhecimento WHERE id=?", [$verV]);
    $vs = cerebro_q("SELECT * FROM cerebro_conhecimento_versoes WHERE conhecimento_id=? ORDER BY versao DESC", [$verV]);
    if ($kv): ?>
<div class="form-box largo" id="versoes">
    <h3>Versões de: <?= e(mb_strimwidth($kv[0]['texto'], 0, 90, '…')) ?></h3>
    <?php if (!$vs): ?><p class="dica">Ainda não há versões anteriores.</p><?php else: ?>
    <div class="tabela-wrap"><table><thead><tr><th>Versão</th><th>Texto</th><th>Situação</th><th>Motivo da mudança</th><th>Quem</th><th>Quando</th><th></th></tr></thead><tbody>
    <?php foreach ($vs as $v): ?><tr><td>v<?= (int)$v['versao'] ?></td><td><?= e($v['texto']) ?></td><td><?= e((string)$v['status']) ?></td><td><?= e((string)$v['motivo']) ?></td><td><?= e((string)$v['autor']) ?></td><td><small><?= e(date('d/m H:i', strtotime((string)$v['criado_em']))) ?></small></td>
        <td><?= $botao('conh_restaurar', ['id' => $verV, 'versao' => $v['versao']], 'Restaurar') ?></td></tr><?php endforeach; ?>
    </tbody></table></div>
    <?php endif; ?>
</div>
<?php endif; endif; ?>
<form class="form-box largo" method="post"><?= csrf_campo() ?><input type="hidden" name="acao" value="conh_salvar"><input type="hidden" name="aba" value="memoria">
    <h3>Ensinar algo ao Cérebro</h3>
    <label for="cbt">O que ele deve saber</label><textarea id="cbt" name="texto" rows="2" maxlength="2000" required></textarea>
    <div style="display:flex;gap:10px;flex-wrap:wrap">
        <label style="flex:1;min-width:140px">Tipo<select name="tipo"><?php foreach ($tipoNome as $k => $r): ?><option value="<?= e($k) ?>"<?= $k === 'fato' ? ' selected' : '' ?>><?= e($r) ?></option><?php endforeach; ?></select></label>
        <label style="flex:1;min-width:140px">Categoria<select name="categoria"><?php foreach ($catNome as $k => $r): ?><option value="<?= e($k) ?>"><?= e($r) ?></option><?php endforeach; ?></select></label>
        <label style="flex:1;min-width:140px">Válido até (opcional)<input type="date" name="valido_ate"></label>
    </div>
    <label for="cbf">Fonte (opcional)</label><input id="cbf" name="fonte" maxlength="300">
    <button class="btn" type="submit" style="margin-top:10px">Guardar</button>
</form>

<?php elseif ($aba === 'investigacoes'):
    if (!aprendizado_pronto()): ?>
<div class="form-box largo"><p class="dica">O banco ainda não recebeu a atualização das investigações (migração 62). Abra <a class="link" href="diagnostico.php">Diagnóstico</a> e clique em "Atualizar banco agora".</p></div>
<?php else:
    $res = cerebro_aprendizado_resumo();
    $fAreas = ['todas' => 'Todas', 'comercial' => 'Comercial', 'interna' => 'Interna', 'geral' => 'Geral'];
    $fEst = ['respondida' => 'Respondidas', 'aberta' => 'Na fila', 'sem_dados' => 'Sem dados', 'falhou' => 'Com erro'];
    $area = array_key_exists($_GET['area'] ?? '', $fAreas) ? $_GET['area'] : 'todas';
    $est = array_key_exists($_GET['estado'] ?? '', $fEst) ? $_GET['estado'] : 'respondida';
    $args = [$est]; $sqlArea = '';
    if ($area !== 'todas') { $sqlArea = ' AND area = ?'; $args[] = $area; }
    $lista = cerebro_q("SELECT * FROM cerebro_perguntas WHERE estado = ?$sqlArea ORDER BY COALESCE(respondida_em, criada_em) DESC, id DESC LIMIT 80", $args);
    $areaRot = ['comercial' => 'Comercial', 'interna' => 'Interna', 'geral' => 'Geral'];
    $concRot = ['fato' => 'Fato', 'hipotese' => 'Hipótese', 'conclusao' => 'Conclusão'];
    $qs = fn($k, $v) => 'cerebro.php?' . http_build_query(['aba' => 'investigacoes', 'area' => $k === 'area' ? $v : $area, 'estado' => $k === 'estado' ? $v : $est]);
?>
<div class="cards">
    <div class="card"><div class="label">Perguntas hoje</div><div class="value"><?= (int)($res['hoje'] ?? 0) ?></div><div class="sub">teto de <?= CEREBRO_PERGUNTAS_DIA ?> por dia</div></div>
    <div class="card"><div class="label">Respondidas hoje</div><div class="value"><?= (int)($res['respondidas_hoje'] ?? 0) ?></div><div class="sub"><?= (int)($res['sem_dados_hoje'] ?? 0) ?> sem dados suficientes</div></div>
    <div class="card"><div class="label">Na fila</div><div class="value"><?= (int)($res['abertas'] ?? 0) ?></div></div>
    <div class="card"><div class="label">Conhecimento validado</div><div class="value"><?= (int)($res['validados'] ?? 0) ?></div><div class="sub"><?= (int)($res['hipoteses'] ?? 0) ?> hipótese(s) ainda em teste</div></div>
</div>
<div class="form-box largo">
    <div class="cb-controle" style="border-bottom:0;padding-top:0">
        <div><h3 style="margin:0">Investigações do Cérebro</h3>
        <p class="dica" style="margin:4px 0 0">Perguntas geradas só quando há dados reais para respondê-las. O cron responde até 25 a cada 5 minutos. Sem amostra suficiente, a pergunta fica "sem dados" e não vira conhecimento.</p></div>
        <?= $botao('investigar', [], 'Investigar agora', 'btn btn-sm') ?>
    </div>
    <nav class="cb-filtros" aria-label="Filtrar por área">
        <?php foreach ($fAreas as $k => $r): ?><a href="<?= e($qs('area', $k)) ?>"<?= $area === $k ? ' aria-current="page"' : '' ?>><?= e($r) ?></a><?php endforeach; ?>
    </nav>
    <nav class="cb-filtros" aria-label="Filtrar por situação">
        <?php foreach ($fEst as $k => $r): ?><a href="<?= e($qs('estado', $k)) ?>"<?= $est === $k ? ' aria-current="page"' : '' ?>><?= e($r) ?></a><?php endforeach; ?>
    </nav>
    <?php if (!$lista): ?>
    <p class="dica">Nenhuma pergunta nesta lista ainda.</p>
    <?php else: ?>
    <div class="tabela-wrap"><table><thead><tr><th>Pergunta</th><th>Área</th><th>Resposta</th><th>Base</th><th>Quando</th><?= $est !== 'respondida' ? '<th>Ações</th>' : '' ?></tr></thead><tbody>
    <?php foreach ($lista as $q): ?>
    <tr>
        <td><?= e($q['texto']) ?></td>
        <td><?= e($areaRot[$q['area']] ?? $q['area']) ?></td>
        <td><?= e($q['resposta'] ?: ($q['evidencia'] ?: '—')) ?></td>
        <td class="dica"><?php if ($q['conclusao']): ?><strong><?= e($concRot[$q['conclusao']] ?? $q['conclusao']) ?></strong> · confiança <?= (int)$q['confianca'] ?>% · <?php endif; ?><?= $q['amostra'] !== null ? 'amostra ' . (int)$q['amostra'] . ' · ' : '' ?><?= e(mb_strimwidth((string)$q['evidencia'], 0, 160, '…')) ?></td>
        <td><?= e(date('d/m H:i', strtotime($q['respondida_em'] ?: $q['criada_em']))) ?></td>
        <?php if ($est !== 'respondida'): ?><td><?= $botao('pergunta_descartar', ['id' => (int)$q['id']], 'Descartar') ?></td><?php endif; ?>
    </tr>
    <?php endforeach; ?>
    </tbody></table></div>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php elseif ($aba === 'controles'):
    $hist = cerebro_q("SELECT criado_em, detalhe FROM jarvis_historico WHERE acao='controle' ORDER BY id DESC LIMIT 15");
    $ctl = [
        ['cerebro', 'Cérebro', 'Para de agendar investigações e de aprender. As telas e o Jarvis continuam.', cerebro_pausado() && !cerebro_emergencia()],
        ['jarvis', 'Rotinas automáticas do Jarvis', 'Param o radar, as sugestões, o espião de concorrentes, o relatório e a execução da fila. O chat e os lembretes que você pediu continuam.', jarvis_auto_pausado() && !cerebro_emergencia()],
    ];
?>
<div class="form-box largo">
    <h3>Controles</h3>
    <?php foreach ($ctl as [$k, $nome, $desc, $pausado]): ?>
    <div class="cb-controle">
        <div><strong><?= e($nome) ?>:</strong> <?= $pausado ? '<span class="cb-estado" data-estado="off">pausado</span>' : '<span class="cb-estado" data-estado="on">funcionando</span>' ?><br><small class="muted"><?= e($desc) ?></small></div>
        <?= $botao('controle', ['o_que' => $k, 'ligar' => $pausado ? '0' : '1'], $pausado ? 'Retomar' : 'Pausar', $pausado ? 'btn btn-sm' : 'btn btn-ghost btn-sm') ?>
    </div>
    <?php endforeach; ?>
    <div class="cb-controle cb-emergencia">
        <div><strong>Parada de emergência:</strong> <?= cerebro_emergencia() ? '<span class="cb-estado" data-estado="perigo">acionada</span>' : '<span class="cb-estado" data-estado="off">desligada</span>' ?><br><small class="muted">Para o Cérebro, as rotinas do Jarvis e o piloto automático da prospecção de uma vez. Também dá para acionar dizendo ao Jarvis "parada de emergência". Retomar é só por aqui.</small></div>
        <?= $botao('controle', ['o_que' => 'emergencia', 'ligar' => cerebro_emergencia() ? '0' : '1'], cerebro_emergencia() ? 'Desligar a parada' : 'Acionar parada de emergência', cerebro_emergencia() ? 'btn btn-sm' : 'btn btn-perigo btn-sm') ?>
    </div>
    <?php if (cerebro_emergencia()): ?><p class="dica">Ao desligar a parada, o piloto da prospecção continua pausado até você religá-lo em Prospecção → Piloto automático.</p><?php endif; ?>
</div>
<div class="form-box largo">
    <h3>Limites que só você muda</h3>
    <ul class="cb-lista">
        <li>Desconto máximo sem sua autorização: <strong>0%</strong>. Preço, plano, contrato, reembolso e cobrança: só com você.</li>
        <li>Engenharia automática: corrige numa branch e roda os testes, mas <strong>só publica com o seu OK</strong>.</li>
        <li>Atendimento: a IA pode responder "quem é", "o que inclui" e enviar a prévia; valor só o que você definiu para aquele cliente. Proposta e fechamento voltam para você.</li>
        <li>Custo de IA: <strong>zero</strong> (Gemini grátis, com Groq de reserva). IA principal: <?= e(ia_nome_provedor(get_config('ia_provider', 'gemini'))) ?>; reserva: <?= get_config('ia_provider_reserva', '') !== '' ? e(ia_nome_provedor(get_config('ia_provider_reserva', ''))) : 'nenhuma' ?>.</li>
        <li>Nenhuma tarefa, rotina ou IA consegue mudar estes limites nem os controles acima: eles só mudam por esta tela, com o seu login.</li>
    </ul>
</div>
<div class="form-box largo">
    <h3>Engenheiro (Claude Code agendado)</h3>
    <?php $engHash = get_config('engenheiro_chave_hash', ''); $engUlt = (int)get_config('engenheiro_ultimo', '0');
          $engNova = $_SESSION['eng_chave_nova'] ?? ''; unset($_SESSION['eng_chave_nova']);
          $engCont = cerebro_q("SELECT estado, COUNT(*)::int n FROM cerebro_tarefas WHERE destino='engenheiro' AND estado IN ('nova','em_andamento','aguardando_aprovacao') GROUP BY 1"); $engN = array_column($engCont, 'n', 'estado'); ?>
    <p class="dica">O engenheiro lê as tarefas de engenharia que o Cérebro abriu, corrige num branch, roda os testes e relata aqui (aba Tarefas). <strong>Ele só publica depois que você clicar em "Autorizar"</strong>. Ele não aprova nada, não muda estes controles nem a própria chave, e para na hora com a pausa ou a parada de emergência.</p>
    <p>Chave: <strong><?= $engHash !== '' ? 'configurada' : 'nenhuma' ?></strong> · Último contato: <?= $engUlt ? e(date('d/m H:i', $engUlt)) : 'nunca' ?> · Tarefas: <?= (int)($engN['nova'] ?? 0) ?> na fila, <?= (int)($engN['em_andamento'] ?? 0) ?> em andamento, <?= (int)($engN['aguardando_aprovacao'] ?? 0) ?> esperando você</p>
    <?php if ($engNova !== ''): ?>
    <div class="alert alert-aviso" role="status"><strong>Copie agora: esta chave não aparece de novo.</strong><br>
        Endereço: <code><?php $engHost = preg_replace('/[^a-z0-9.\-:]/i', '', $_SERVER['HTTP_HOST'] ?? ''); ?><?= e(rtrim(get_config('plataforma_url', ''), '/') ?: ('https://' . $engHost)) ?>/api/engenheiro.php</code><br>
        Cabeçalho <code>X-GDS-Chave</code>: <code style="word-break:break-all"><?= e($engNova) ?></code><br>
        <small>Cole a chave só na configuração do agendamento (variável de ambiente), nunca em conversa, Git ou mensagem.</small></div>
    <?php endif; ?>
    <div class="cb-acoes">
        <?= $botao('eng_chave', [], $engHash !== '' ? 'Gerar chave nova (a antiga para de funcionar)' : 'Gerar chave do engenheiro', 'btn btn-sm') ?>
        <?php if ($engHash !== ''): ?><?= $botao('eng_revogar', [], 'Revogar a chave', 'btn btn-perigo btn-sm') ?><?php endif; ?>
    </div>
</div>
<?php $engAuto = get_config('eng_auto_envio', '1') === '1';
      $engHoje = cerebro_q("SELECT COUNT(*) FILTER (WHERE resultado LIKE 'Automática%' AND decidido_em::date = CURRENT_DATE)::int auto, COUNT(*) FILTER (WHERE status = 'aguardando')::int esperando FROM jarvis_acoes WHERE tipo IN ('eng_msg','eng_dica','eng_site')")[0] ?? ['auto' => 0, 'esperando' => 0];
      $empresasSite = cerebro_q("SELECT id, nome FROM empresas WHERE status <> 'cancelado' ORDER BY nome LIMIT 500"); ?>
<div class="form-box largo" id="conselheiro">
    <h3>Engenheiro conselheiro</h3>
    <p class="dica">De hora em hora (com o computador ligado) o engenheiro lê o retrato da plataforma (leads esperando, conversas da vendedora, clientes em risco, sites) e manda dicas. Quem responde os clientes na hora continua sendo a vendedora; as dicas aprovadas da vendedora viram orientação para ela.</p>
    <div class="cb-controle">
        <div><strong>Mensagens seguras sozinhas:</strong> <?= $engAuto ? '<span class="cb-estado" data-estado="on">ligado</span>' : '<span class="cb-estado" data-estado="off">desligado</span>' ?><br>
            <small class="muted">Só para lead que conversou nos últimos 7 dias e está sem mensagem há 24 h, que não pediu para parar; das <?php require_once __DIR__ . '/engenheiro_conselheiro.php'; [$ehI, $ehF] = eng_auto_horario(); ?><?= (int)$ehI ?>h às <?= (int)$ehF ?>h, até 10 por dia, texto curto sem preço, desconto, prazo, promessa ou link. Mensagem para cliente, design e regras sempre esperam você. Hoje: <?= (int)$engHoje['auto'] ?> automática(s), <?= (int)$engHoje['esperando'] ?> esperando você.</small></div>
        <?= $botao('eng_auto', ['ligar' => $engAuto ? '0' : '1'], $engAuto ? 'Desligar' : 'Ligar', $engAuto ? 'btn btn-ghost btn-sm' : 'btn btn-sm') ?>
    </div>
    <form method="post" class="form-grid" style="margin-top:14px"><?= csrf_campo() ?><input type="hidden" name="acao" value="eng_site"><input type="hidden" name="aba" value="controles">
        <h4 style="margin:0">Pedir um site ao engenheiro</h4>
        <label>Empresa<select name="empresa_id" required><option value="">Escolha…</option><?php foreach ($empresasSite as $es): ?><option value="<?= (int)$es['id'] ?>"><?= e($es['nome']) ?></option><?php endforeach; ?></select></label>
        <label>O que você quer no site (opcional)<textarea name="briefing" rows="3" maxlength="2000" placeholder="Ex.: visual escuro e elegante, destaque para o corte degradê, fotos grandes"></textarea></label>
        <div><button class="btn btn-sm" type="submit">Pedir o site</button> <small class="muted">Ele monta pelo Padrão GDS e entrega como prévia: nada vai para o ar sem a sua aprovação.</small></div>
    </form>
</div>
<div class="form-box largo">
    <h3>Histórico dos controles</h3>
    <?php if (!$hist): ?><p class="dica">Nenhum controle foi usado ainda.</p><?php else: ?>
    <ul class="cb-lista"><?php foreach ($hist as $h): ?><li><small><?= e(date('d/m H:i', strtotime((string)$h['criado_em']))) ?></small> — <?= e($h['detalhe']) ?></li><?php endforeach; ?></ul>
    <?php endif; ?>
</div>
<?php endif; ?>
