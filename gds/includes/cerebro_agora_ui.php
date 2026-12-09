<?php
// ============================================================
// Admin → Cérebro → Agora (tela inicial, redesign 2026-12): o Cérebro trabalhando, com dados reais.
// Incluído por admin/cerebro.php (página inteira) e pela atualização ao vivo (?aba=agora&parcial=1), sempre
// depois de exigir_login('admin'). Tudo do banco sai com e(). Sem dado, o painel diz que não há.
// ============================================================
if (!defined('GDS_CEREBRO_UI') || !function_exists('painel_agora')) { http_response_code(404); exit; }
$a = painel_agora(); $s = painel_saude();
$quando = fn($t) => $t ? date('d/m H:i', strtotime((string)$t)) : '—';
$hora = fn($t) => $t ? date('H:i', strtotime((string)$t)) : '—';
$din = fn($v) => 'R$ ' . number_format((float)$v, 2, ',', '.');
$destNome = ['jarvis' => 'Jarvis', 'cerebro' => 'Cérebro', 'engenheiro' => 'Engenheiro', 'dono' => 'Você'];
$tipoRot = ['investigou' => 'Investigou', 'aprendeu' => 'Aprendeu', 'executou' => 'Executou', 'tarefa' => 'Tarefa', 'alterou' => 'Alterou', 'jarvis' => 'Jarvis'];
$tipoNome = ['fato' => 'Fato', 'hipotese' => 'Hipótese', 'conclusao' => 'Conclusão', 'preferencia' => 'Preferência', 'procedimento' => 'Procedimento', 'limitacao' => 'Limitação', 'decisao' => 'Decisão', 'erro' => 'Erro'];
$c = $a['cont']; $cron = $a['cron']; $vig = (int)$a['vigia_min'];
$min = $cron['min'] ?? null;
$prog = $min === null ? 0 : min(1, max(0.02, $min / max(1, $vig)));
$form = function ($acao, $campos, $rotulo, $classe = 'btn btn-ghost btn-sm') {
    $h = '<form method="post" class="cb-form-inline">' . csrf_campo() . '<input type="hidden" name="acao" value="' . e($acao) . '"><input type="hidden" name="aba" value="agora">';
    foreach ($campos as $k => $v) $h .= '<input type="hidden" name="' . e($k) . '" value="' . e((string)$v) . '">';
    return $h . '<button class="' . e($classe) . '" type="submit">' . e($rotulo) . '</button></form>';
};
// Painel personalizável: cabeçalho com recolher e (no modo Personalizar) mover e ocultar
$wAbre = function ($id, $titulo, $meta = '', $tam = '') {
    return '<article class="cb-w" data-w="' . e($id) . '"' . ($tam ? ' data-tam="' . e($tam) . '"' : '') . ' aria-labelledby="cbw-' . e($id) . '-t">'
        . '<header class="cb-w-topo"><h3 id="cbw-' . e($id) . '-t">' . e($titulo) . '</h3>'
        . '<span class="cb-w-meta">' . e($meta) . '</span>'
        . '<div class="cb-w-edita" hidden>'
        . '<button type="button" class="cb-ic" data-w-mover="-1" aria-label="Mover ' . e($titulo) . ' para cima">' . icone('seta-cima', 16) . '</button>'
        . '<button type="button" class="cb-ic" data-w-mover="1" aria-label="Mover ' . e($titulo) . ' para baixo">' . icone('seta-baixo', 16) . '</button>'
        . '<button type="button" class="cb-ic" data-w-ocultar aria-label="Ocultar ' . e($titulo) . '">' . icone('ocultar', 16) . '</button></div>'
        . '<button type="button" class="cb-ic cb-w-dobrar" aria-expanded="true" aria-controls="cbw-' . e($id) . '-c" aria-label="Recolher ' . e($titulo) . '">' . icone('chevron', 18) . '</button>'
        . '</header><div class="cb-w-corpo" id="cbw-' . e($id) . '-c">';
};
$wFecha = '</div></article>';
$pl = fn($n, $um, $varios) => (int)$n . ' ' . ((int)$n === 1 ? $um : $varios);

// Frase do estado, montada só com o que foi medido
if ($s['nivel'] === 'parado') $frase = 'Parada de emergência acionada: Cérebro, rotinas do Jarvis e piloto da prospecção estão parados.';
elseif ($s['nivel'] === 'pausa') $frase = 'Cérebro pausado. Nada novo é investigado ou executado até você retomar em Controles.';
elseif ($s['nivel'] === 'sem') $frase = 'Ainda não há registro de um ciclo do cron neste servidor.';
else $frase = 'Último ciclo há ' . (int)$min . ' min' . (isset($cron['ultimo']['segundos']) ? ', levou ' . number_format((float)$cron['ultimo']['segundos'], 1, ',', '.') . ' s' : '') . '.'
    . ($s['nivel'] === 'atraso' ? " Passou de $vig min: o vigia avisa você no WhatsApp." : ' O cron roda a cada 5 min.');

// Alertas: só o que precisa de atenção agora
$alertas = [];
if ($s['nivel'] === 'atraso') $alertas[] = ['perigo', "O cron está há $min min sem rodar.", 'cerebro.php?aba=jarvis', 'Ver execução'];
if (!empty($cron['interrompido'])) $alertas[] = ['aviso', 'A última execução do cron parou no meio.', 'cerebro.php?aba=jarvis', 'Ver detalhes'];
if ($a['falhas_24h'] > 0) $alertas[] = ['aviso', $pl($a['falhas_24h'], 'tarefa falhou', 'tarefas falharam') . ' nas últimas 24 h.', 'cerebro.php?aba=tarefas&estado=falhou', 'Ver tarefas'];
if ($a['ia']['teto'] > 0 && $a['ia']['custo'] >= 0.8 * $a['ia']['teto']) $alertas[] = ['aviso', 'O custo de IA do mês chegou a ' . round(100 * $a['ia']['custo'] / $a['ia']['teto']) . '% do teto.', 'cerebro.php?aba=aprendizado#limites', 'Ver limites'];
if ($a['sem_rls'] > 0) $alertas[] = ['perigo', $pl($a['sem_rls'], 'tabela', 'tabelas') . ' do banco sem RLS.', 'cerebro.php?aba=engenharia', 'Ver engenharia'];
$esperandoN = (int)($c['aguardando_aprovacao'] ?? 0) + count($a['perguntas']);
// O que o núcleo mostra agora: sempre derivado de dado real (nada de "pensando" inventado)
if (in_array($s['nivel'], ['parado', 'pausa'], true)) { $ativ = 'parado'; $ativRot = $s['rotulo']; }
elseif ($a['falha_min'] !== null && (int)$a['falha_min'] < 60) { $ativ = 'erro'; $ativRot = 'Uma tarefa falhou há ' . (int)$a['falha_min'] . ' min'; }
elseif ((int)($c['em_andamento'] ?? 0) > 0) { $ativ = 'executando'; $ativRot = 'Executando ' . $pl($c['em_andamento'], 'tarefa', 'tarefas'); }
elseif ($a['aprendeu_min'] !== null && (int)$a['aprendeu_min'] < 15) { $ativ = 'aprendendo'; $ativRot = 'Aprendendo: memória atualizada há ' . (int)$a['aprendeu_min'] . ' min'; }
elseif ($esperandoN > 0) { $ativ = 'aguardando'; $ativRot = 'Aguardando você: ' . $pl($esperandoN, 'item', 'itens'); }
else { $ativ = 'ocioso'; $ativRot = 'Em espera: nada rodando agora'; }
?>
<div class="cb-agora-vivo" data-atividade="<?= e($ativ) ?>" data-gerado="<?= (int)$a['gerado'] ?>" data-saude="<?= e($s['nivel']) ?>" data-rotulo="<?= e($s['rotulo']) ?>"<?= $min !== null ? ' data-min="' . (int)$min . '"' : '' ?>>
<section class="cb-heroi" aria-labelledby="cbHeroiT">
    <div class="cb-heroi-texto">
        <p class="cb-heroi-rotulo"><span class="cb-atividade" data-atividade="<?= e($ativ) ?>"><?= e($ativRot) ?></span></p>
        <h2 id="cbHeroiT"><?= e($s['nivel'] === 'ok' || $s['nivel'] === 'lento' ? 'O Cérebro está ativo' : $s['rotulo']) ?></h2>
        <p><?= e($frase) ?></p>
        <ul class="cb-sinais" aria-label="Partes do sistema">
            <li data-estado="<?= $a['jarvis_pausado'] ? 'off' : 'on' ?>">Rotinas do Jarvis <?= $a['jarvis_pausado'] ? 'pausadas' : 'ligadas' ?></li>
            <li data-estado="<?= $a['engenheiro'] ? 'on' : 'off' ?>">Engenheiro <?= $a['engenheiro'] ? 'com chave' : 'sem chave' ?></li>
            <li data-estado="on"><?= e($pl($a['memoria'], 'conhecimento', 'conhecimentos')) ?> na memória</li>
        </ul>
    </div>
    <figure class="cb-nucleo" data-saude="<?= e($s['nivel']) ?>" data-atividade="<?= e($ativ) ?>" style="--prog:<?= round($prog, 3) ?>">
        <canvas class="cb-nucleo-tela" width="320" height="320" aria-hidden="true"></canvas>
        <svg viewBox="0 0 120 120" aria-hidden="true"><circle class="cb-nucleo-trilho" cx="60" cy="60" r="57"/><circle class="cb-nucleo-arco" cx="60" cy="60" r="57" pathLength="100"/></svg>
        <figcaption><strong><?= $min === null ? '—' : (int)$min . ' min' ?></strong> <?= $min === null ? 'sem ciclo registrado' : 'desde o último ciclo (limite ' . $vig . ' min)' ?></figcaption>
    </figure>
    <dl class="cb-vitais">
        <div><dt>Executando</dt><dd><?= (int)($c['em_andamento'] ?? 0) ?></dd></div>
        <div><dt>Na fila</dt><dd><?= (int)($c['nova'] ?? 0) ?></dd></div>
        <div<?= $esperandoN ? ' data-destaque' : '' ?>><dt>Esperando você</dt><dd><?= $esperandoN ?></dd></div>
        <div><dt>Feitas em 24 h</dt><dd><?= (int)$a['concluidas_24h'] ?></dd><?php if ($a['falhas_24h']): ?><small><?= (int)$a['falhas_24h'] ?> falharam</small><?php endif; ?></div>
    </dl>
</section>

<?php if ($alertas): ?>
<ul class="cb-alertas" aria-label="Precisa de atenção">
    <?php foreach ($alertas as [$nivel, $txt, $link, $rot]): ?>
    <li data-nivel="<?= e($nivel) ?>"><span><?= e($txt) ?></span><a href="<?= e($link) ?>"><?= e($rot) ?></a></li>
    <?php endforeach; ?>
</ul>
<?php endif; ?>

<div class="cb-grade" id="cbGrade">
<?= $wAbre('esperando', 'Esperando você', $esperandoN ? $pl($esperandoN, 'item', 'itens') : '') ?>
    <?php if (!$a['esperando'] && !$a['perguntas']): ?><p class="cb-vazio">Nada esperando a sua decisão. Quando uma tarefa precisar do seu OK, ela aparece aqui.</p>
    <?php else: ?><ul class="cb-itens">
        <?php foreach ($a['esperando'] as $t): ?>
        <li><div class="cb-item-txt"><strong><?= e($t['titulo']) ?></strong><small>Para <?= e($destNome[$t['destino']] ?? $t['destino']) ?>, prioridade <?= (int)$t['prioridade'] ?>, desde <?= e($quando($t['criado_em'])) ?></small></div>
            <div class="cb-item-acoes"><?= $form('tarefa', ['id' => $t['id'], 'op' => 'aprovar'], 'Autorizar', 'btn btn-sm') ?><?= $form('tarefa', ['id' => $t['id'], 'op' => 'cancelar'], 'Cancelar') ?></div></li>
        <?php endforeach; ?>
        <?php foreach ($a['perguntas'] as $q): ?>
        <li><div class="cb-item-txt"><strong><?= e($q['descricao']) ?></strong><small>Pergunta do Cérebro, <?= e($quando($q['criado_em'])) ?></small></div>
            <div class="cb-item-acoes"><?= $form('responder', ['id' => $q['id'], 'resposta' => 'sim'], 'Entendi', 'btn btn-sm') ?><?= $form('responder', ['id' => $q['id'], 'resposta' => 'nao'], 'Dispensar') ?></div></li>
        <?php endforeach; ?>
    </ul><?php endif; ?>
<?= $wFecha ?>

<?= $wAbre('linha', 'Atividade de hoje', count($a['linha']) ? $pl(count($a['linha']), 'evento', 'eventos') : '', 'alto') ?>
    <?php if (!$a['linha']): ?><p class="cb-vazio">Nada registrado hoje ainda. Investigações, tarefas e ações do Jarvis aparecem aqui assim que acontecem.</p>
    <?php else: ?><ol class="cb-fluxo">
        <?php foreach ($a['linha'] as $x): $k = substr(md5($x['t'] . $x['tipo'] . $x['o_que']), 0, 10); ?>
        <li data-k="<?= e($k) ?>" data-tipo="<?= e($x['tipo']) ?>"><time datetime="<?= e(date('c', strtotime((string)$x['t']))) ?>"><?= e($hora($x['t'])) ?></time>
            <div><span class="cb-fluxo-tipo"><?= e($tipoRot[$x['tipo']] ?? $x['tipo']) ?></span> <?= e(mb_strimwidth((string)$x['o_que'], 0, 160, '…')) ?>
            <small><?= e(mb_strimwidth((string)$x['resultado'], 0, 140, '…')) ?></small></div></li>
        <?php endforeach; ?>
    </ol><a class="cb-mais" href="cerebro.php?aba=linha">Abrir a linha do tempo completa</a><?php endif; ?>
<?= $wFecha ?>

<?= $wAbre('execucao', 'Em execução e na fila', $pl((int)($c['em_andamento'] ?? 0) + (int)($c['nova'] ?? 0), 'tarefa', 'tarefas')) ?>
    <?php if (!$a['executando'] && !$a['fila']): ?><p class="cb-vazio">Nenhuma tarefa rodando ou na fila. O Cérebro agenda a conferência de saúde a cada hora; o cron executa.</p>
    <?php else: ?><ul class="cb-itens">
        <?php foreach ($a['executando'] as $t): ?><li data-estado="rodando"><div class="cb-item-txt"><strong><?= e($t['titulo']) ?></strong><small><?= e($destNome[$t['destino']] ?? $t['destino']) ?> executando desde <?= e($hora($t['atualizado_em'])) ?></small></div></li><?php endforeach; ?>
        <?php foreach ($a['fila'] as $t): ?><li data-estado="fila"><div class="cb-item-txt"><strong><?= e($t['titulo']) ?></strong><small>Na fila de <?= e($destNome[$t['destino']] ?? $t['destino']) ?>, prioridade <?= (int)$t['prioridade'] ?></small></div></li><?php endforeach; ?>
    </ul><a class="cb-mais" href="cerebro.php?aba=tarefas">Abrir todas as tarefas</a><?php endif; ?>
<?= $wFecha ?>

<?= $wAbre('descobertas', 'Descobertas recentes') ?>
    <?php if (!$a['descobertas']): ?><p class="cb-vazio">A memória ainda está vazia. O que o Cérebro confirmar com dados, e o que você ensinar, aparece aqui.</p>
    <?php else: ?><ul class="cb-descobertas">
        <?php foreach ($a['descobertas'] as $k): ?>
        <li><p><?= e(mb_strimwidth((string)$k['texto'], 0, 200, '…')) ?></p>
            <div class="cb-confianca" title="Confiança <?= (int)$k['confianca'] ?>%"><span style="--v:<?= max(0, min(100, (int)$k['confianca'])) ?>%"></span></div>
            <small><?= e($tipoNome[$k['tipo']] ?? $k['tipo']) ?> com <?= (int)$k['confianca'] ?>% de confiança, <?= e($quando($k['atualizado_em'])) ?></small></li>
        <?php endforeach; ?>
    </ul><a class="cb-mais" href="cerebro.php?aba=memoria">Abrir a memória</a><?php endif; ?>
<?= $wFecha ?>

<?= $wAbre('hoje', 'Números de hoje') ?>
    <?php $h = $a['hoje']; ?>
    <dl class="cb-numeros">
        <div><dt>Investigações respondidas</dt><dd><?= (int)$h['investigacoes'] ?></dd></div>
        <div><dt>Contatos da prospecção</dt><dd><?= (int)$h['contatos'] ?></dd></div>
        <div><dt>Responderam</dt><dd><?= (int)$h['respostas'] ?></dd></div>
        <div><dt>Mensagens do Jarvis</dt><dd><?= (int)$h['envios_jarvis'] ?></dd></div>
    </dl>
<?= $wFecha ?>

<?= $wAbre('metas', 'Metas do mês') ?>
    <?php $v = $a['vendas']; $ia = $a['ia']; ?>
    <div class="cb-meta">
        <div class="cb-meta-topo"><span>Vendas</span><strong><?= (int)$v['fechados'] ?><?= $v['meta'] ? ' de ' . (int)$v['meta'] : '' ?></strong></div>
        <?php if ($v['meta']): ?><div class="cb-progresso" role="img" aria-label="<?= (int)$v['fechados'] ?> de <?= (int)$v['meta'] ?> vendas"><span style="--v:<?= min(100, round(100 * $v['fechados'] / max(1, $v['meta']))) ?>%"></span></div>
        <small>Previsão do Jarvis para o mês: <?= (int)$v['previsto'] ?>.</small>
        <?php else: ?><small>Sem meta definida. <a class="link" href="cerebro.php?aba=objetivos">Definir meta</a></small><?php endif; ?>
    </div>
    <div class="cb-meta">
        <div class="cb-meta-topo"><span>Custo de IA (estimado)</span><strong><?= e($din($ia['custo'])) ?></strong></div>
        <?php if ($ia['teto'] > 0): ?><div class="cb-progresso" data-tom="<?= $ia['custo'] >= 0.8 * $ia['teto'] ? 'aviso' : '' ?>" role="img" aria-label="<?= round(100 * $ia['custo'] / $ia['teto']) ?>% do teto"><span style="--v:<?= min(100, round(100 * $ia['custo'] / $ia['teto'])) ?>%"></span></div>
        <small>Teto de <?= e($din($ia['teto'])) ?> por mês.</small>
        <?php else: ?><small>Sem teto de custo definido.</small><?php endif; ?>
    </div>
<?= $wFecha ?>

<?= $wAbre('jarvis', 'Última conversa com o Jarvis') ?>
    <?php if (!$a['conversa']): ?><p class="cb-vazio">Vocês ainda não conversaram. Pergunte algo ao Jarvis pelo botão abaixo.</p>
    <?php else: ?><ul class="cb-conversa">
        <?php foreach ($a['conversa'] as $m): ?><li data-papel="<?= $m['papel'] === 'dono' ? 'dono' : 'jarvis' ?>"><span><?= $m['papel'] === 'dono' ? 'Você' : 'Jarvis' ?> <time><?= e($hora($m['criado_em'])) ?></time></span><p><?= e(mb_strimwidth((string)$m['texto'], 0, 220, '…')) ?></p></li><?php endforeach; ?>
    </ul><?php endif; ?>
    <button type="button" class="btn btn-ghost btn-sm js-copiloto-abrir">Continuar a conversa</button>
<?= $wFecha ?>
</div>
</div>
