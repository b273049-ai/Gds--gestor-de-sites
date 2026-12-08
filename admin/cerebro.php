<?php
// ============================================================
// ADMIN → CÉREBRO: o que a plataforma aprendeu, o que mudou sozinha (com desfazer), as perguntas
// que ela tem para o dono e o custo de IA por recurso (com teto mensal).
// ============================================================
require_once __DIR__ . '/../includes/auth.php';
exigir_login('admin');
require_once __DIR__ . '/../includes/inteligencia.php';
require_once __DIR__ . '/../includes/cerebro.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $acao = (string)($_POST['acao'] ?? '');
    if ($acao === 'config') {
        $num = fn($k, $max) => (string)min($max, max(0, round((float)str_replace(',', '.', (string)($_POST[$k] ?? '0')), 4)));
        set_config('ia_teto_mensal', $num('ia_teto_mensal', 100000));
        foreach (['gemini', 'anthropic', 'openai'] as $prov) {
            set_config("ia_preco_{$prov}_entrada", $num("preco_{$prov}_entrada", 100000));
            set_config("ia_preco_{$prov}_saida", $num("preco_{$prov}_saida", 100000));
        }
        set_config('cerebro_retencao_meses', (string)min(60, max(6, (int)($_POST['retencao'] ?? 18))));
        flash('sucesso', 'Configurações do cérebro salvas.');
    } elseif ($acao === 'desfazer') {
        $r = cerebro_desfazer((int)($_POST['id'] ?? 0));
        flash($r['ok'] ? 'sucesso' : 'erro', $r['ok'] ? 'Mudança desfeita.' : $r['erro']);
    } elseif ($acao === 'responder') {
        $r = cerebro_responder((int)($_POST['id'] ?? 0), ($_POST['resposta'] ?? '') === 'sim');
        flash($r['ok'] ? 'sucesso' : 'erro', $r['ok'] ? 'Resposta registrada.' : $r['erro']);
    } elseif ($acao === 'rodar') {
        $r = cerebro_rotina(true);
        flash('sucesso', 'Cérebro atualizado' . (!empty($r['feito']) ? ': ' . implode(', ', $r['feito']) . '.' : '.'));
    } else {
        http_response_code(400); exit('Ação desconhecida.');
    }
    header('Location: cerebro.php', true, 303); exit;
}

$pronto = cerebro_pronto();
$porSeg = $pronto ? cerebro_funil('segmento') : [];
$porHora = $pronto ? cerebro_funil('hora') : [];
$porVend = $pronto ? cerebro_funil('vendedor') : [];
$ab = $pronto ? cerebro_ab_veredito() : ['motivo' => '', 'dados' => []];
$objecoes = $pronto ? cerebro_objecoes() : [];
$ramos = $pronto ? cerebro_ramos() : [];
$mudancas = $pronto ? cerebro_q("SELECT * FROM cerebro_mudancas WHERE status IN ('aplicada','desfeita','recusada') ORDER BY id DESC LIMIT 30") : [];
$perguntas = $pronto ? cerebro_q("SELECT * FROM cerebro_mudancas WHERE status='pendente' ORDER BY id DESC LIMIT 20") : [];
$uso = $pronto ? ia_uso_resumo(30) : [];
$custoMes = $pronto ? ia_custo_mes() : 0;
$teto = (float)get_config('ia_teto_mensal', '0');
$semana = $pronto ? cerebro_q("SELECT tipo, COUNT(*)::int n FROM cerebro_eventos WHERE criado_em > NOW() - INTERVAL '7 days' GROUP BY 1") : [];
$sem = []; foreach ($semana as $s) $sem[$s['tipo']] = $s['n'];
$pct = fn($a, $b) => $b > 0 ? round(100 * $a / $b, 1) : 0;
$dias = [1 => 'segunda', 2 => 'terça', 3 => 'quarta', 4 => 'quinta', 5 => 'sexta', 6 => 'sábado', 7 => 'domingo'];
$intencoes = ['preco' => '💰 Quanto custa?', 'ja_tenho' => '🌐 Já tenho site', 'nao_preciso' => '🤷 Não preciso', 'sem_tempo' => '⏳ Sem tempo', 'duvida' => '❓ Dúvida', 'quem' => '🤔 Quem é você?', 'nao_quer' => '🙅 Não quer'];
?>
<!DOCTYPE html>
<html lang="pt-br">
<head><?= painel_head('Cérebro - GDS Admin') ?></head>
<body>
<div class="layout">
<?php include '_sidebar.php'; ?>
<main class="content">
    <div class="page-header"><div><h1>🧠 Cérebro</h1><p class="subtitulo">O que a plataforma aprendeu com cada uso — medido pela venda e pela receita, não só por resposta.</p></div>
        <form method="post"><?= csrf_campo() ?><input type="hidden" name="acao" value="rodar"><button class="btn btn-ghost btn-sm" type="submit">↻ Atualizar agora</button></form></div>
    <?= flash_render() ?>
    <?php if (!$pronto): ?>
    <div class="form-box largo"><p class="dica">O banco ainda não recebeu a atualização do cérebro (migração 59). Abra <a class="link" href="diagnostico.php">Diagnóstico</a> e clique em "Atualizar banco agora".</p></div>
    <?php else: ?>

    <div class="cards">
        <div class="card"><div class="label">Mensagens (7 dias)</div><div class="value"><?= (int)($sem['msg_enviada'] ?? 0) ?></div></div>
        <div class="card"><div class="label">Respostas (7 dias)</div><div class="value"><?= (int)($sem['respondeu'] ?? 0) ?></div></div>
        <div class="card"><div class="label">Vendas (7 dias)</div><div class="value"><?= (int)($sem['venda'] ?? 0) ?></div></div>
        <div class="card"><div class="label">IA no mês (estimado)</div><div class="value"><?= e(intel_dinheiro($custoMes)) ?></div><?php if ($teto > 0): ?><small class="muted"><?= round($pct($custoMes, $teto)) ?>% do teto de <?= e(intel_dinheiro($teto)) ?></small><?php endif; ?></div>
    </div>

    <?php if ($perguntas): ?>
    <div class="form-box largo">
        <h3>❓ Perguntas que eu tenho para você</h3>
        <?php foreach ($perguntas as $q): ?>
        <div class="barra-linha" style="display:flex;gap:10px;align-items:center;justify-content:space-between;flex-wrap:wrap">
            <span><?= e($q['descricao']) ?></span>
            <form method="post" style="display:flex;gap:6px"><?= csrf_campo() ?><input type="hidden" name="acao" value="responder"><input type="hidden" name="id" value="<?= (int)$q['id'] ?>">
                <button class="btn btn-sm" name="resposta" value="sim" type="submit">Entendi</button><button class="btn btn-ghost btn-sm" name="resposta" value="nao" type="submit">Dispensar</button></form>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <div class="form-box largo">
            <h3>💰 O que fecha, por ramo (180 dias)</h3>
            <?php if ($porSeg): ?>
            <div class="tabela-wrap"><table><thead><tr><th>Ramo</th><th>Mensagens</th><th>Responderam</th><th>Fecharam</th><th>Taxa de venda</th><th>Receita</th></tr></thead><tbody>
            <?php foreach ($porSeg as $l): ?><tr><td><?= e($l['grupo']) ?></td><td><?= (int)$l['enviados'] ?></td><td><?= (int)$l['responderam'] ?></td><td><strong><?= (int)$l['fecharam'] ?></strong></td><td><?= $pct($l['fecharam'], $l['enviados']) ?>%</td><td><?= e(intel_dinheiro($l['receita'])) ?></td></tr><?php endforeach; ?>
            </tbody></table></div>
            <?php else: ?><p class="dica">Assim que houver mensagens enviadas pela prospecção, aparece aqui quem responde e quem compra.</p><?php endif; ?>
        </div>
    <div class="grid-2">
        <div class="form-box largo">
            <h3>🧪 Teste da 1ª mensagem (decidido pela venda)</h3>
            <p class="dica"><?= e($ab['motivo']) ?></p>
            <?php foreach (['a', 'b'] as $v): $d = $ab['dados'][$v] ?? null; if (!$d) continue; ?>
            <div class="barra-linha"><div class="rotulo"><span>Versão <?= strtoupper($v) ?><?= get_config('prosp_ab_vencedora', '') === $v ? ' — 🏆 em uso para todos' : '' ?></span><span><?= (int)$d['enviados'] ?> envios · <?= $pct($d['responderam'], $d['enviados']) ?>% respondem · <strong><?= (int)$d['fecharam'] ?> fecharam</strong></span></div><div class="progresso"><div style="width:<?= min(100, $pct($d['fecharam'], $d['enviados']) * 5) ?>%"></div></div></div>
            <?php endforeach; ?>
            <p class="dica" style="margin-top:8px">Regra: <?= CEREBRO_AB_MIN_ENVIOS ?> envios e <?= CEREBRO_AB_MIN_DIAS ?> dias por versão, pelo menos 3 vendas na vencedora e 30% de vantagem. Quando decide, eu passo a usar a vencedora e registro a mudança abaixo, com desfazer.</p>
        </div>
        <div class="form-box largo">
            <h3>🗣 Objeções por ramo</h3>
            <?php if ($objecoes): ?>
            <div class="tabela-wrap"><table><thead><tr><th>Ramo</th><th>Objeção</th><th>Vezes</th><th>Fecharam mesmo assim</th></tr></thead><tbody>
            <?php foreach ($objecoes as $o): ?><tr><td><?= e($o['seg']) ?></td><td><?= e($intencoes[$o['chave']] ?? $o['chave']) ?></td><td><?= (int)$o['ocorrencias'] ?></td><td><strong><?= (int)$o['conversoes'] ?></strong> (<?= $pct($o['conversoes'], $o['ocorrencias']) ?>%)</td></tr><?php endforeach; ?>
            </tbody></table></div>
            <?php else: ?><p class="dica">As objeções aparecem quando o piloto automático lê as respostas dos leads (IA ligada na prospecção).</p><?php endif; ?>
        </div>
        <div class="form-box largo">
            <h3>⏰ Horário do envio × resultado</h3>
            <?php foreach ($porHora as $h): ?>
            <div class="barra-linha"><div class="rotulo"><span><?= (int)$h['grupo'] ?>h–<?= (int)$h['grupo'] + 2 ?>h</span><span><?= $pct($h['responderam'], $h['enviados']) ?>% respondem · <?= (int)$h['fecharam'] ?> vendas · <?= (int)$h['enviados'] ?> envios</span></div><div class="progresso"><div style="width:<?= $pct($h['responderam'], $h['enviados']) ?>%"></div></div></div>
            <?php endforeach; ?>
            <?php if (!$porHora): ?><p class="dica">Sem envios ainda.</p><?php endif; ?>
            <?php if (count($porVend) > 1): ?>
            <h4 style="margin:14px 0 6px">Por vendedor</h4>
            <?php foreach ($porVend as $l): ?><div class="barra-linha"><div class="rotulo"><span><?= e($l['grupo']) ?></span><span><?= (int)$l['fecharam'] ?> vendas de <?= (int)$l['enviados'] ?> · <?= e(intel_dinheiro($l['receita'])) ?></span></div></div><?php endforeach; ?>
            <?php endif; ?>
        </div>
        <div class="form-box largo">
            <h3>🏪 O que funciona em cada ramo (todas as empresas, 90 dias)</h3>
            <?php if ($ramos): ?>
            <div class="tabela-wrap"><table><thead><tr><th>Ramo</th><th>Empresas</th><th>Agendamentos pelo site</th><th>Pedidos pelo site</th><th>Cancelamentos</th></tr></thead><tbody>
            <?php foreach ($ramos as $r): ?><tr><td><?= e($r['ramo']) ?></td><td><?= (int)$r['empresas'] ?></td><td><?= (int)$r['agendamentos_site'] ?></td><td><?= (int)$r['pedidos_site'] ?></td><td><?= (int)$r['cancelamentos'] ?></td></tr><?php endforeach; ?>
            </tbody></table></div>
            <?php else: ?><p class="dica">Só mostro números de um ramo quando ele tem <?= CEREBRO_MIN_EMPRESAS ?> empresas ou mais — assim nenhuma empresa fica identificável.</p><?php endif; ?>
        </div>
        <div class="form-box largo">
            <h3>🔁 O que eu mudei (com desfazer)</h3>
            <?php foreach ($mudancas as $m): ?>
            <div class="barra-linha" style="display:flex;gap:10px;align-items:center;justify-content:space-between;flex-wrap:wrap">
                <span><small class="muted"><?= e(date('d/m H:i', strtotime($m['criado_em']))) ?> · <?= e($m['origem'] === 'dono' ? 'você' : 'cérebro') ?></small><br><?= e($m['descricao']) ?><?= $m['status'] !== 'aplicada' ? ' <em class="muted">(' . e($m['status']) . ')</em>' : '' ?></span>
                <?php if ($m['status'] === 'aplicada' && $m['tipo'] !== 'pergunta'): ?>
                <form method="post"><?= csrf_campo() ?><input type="hidden" name="acao" value="desfazer"><input type="hidden" name="id" value="<?= (int)$m['id'] ?>"><button class="btn btn-ghost btn-sm" type="submit">Desfazer</button></form>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
            <?php if (!$mudancas): ?><p class="dica">Nada mudado ainda. Mudanças automáticas só acontecem em textos sem dinheiro (a versão da 1ª mensagem); o resto vira pergunta para você.</p><?php endif; ?>
        </div>
    </div>

    <div class="grid-2">
        <div class="form-box largo">
            <h3>🤖 Custo de IA por recurso (30 dias)</h3>
            <?php if ($uso): ?>
            <div class="tabela-wrap"><table><thead><tr><th>Recurso</th><th>IA</th><th>Chamadas</th><th>Falhas</th><th>Tokens (estim.)</th><th>Custo (estim.)</th></tr></thead><tbody>
            <?php foreach ($uso as $u): ?><tr><td><?= e($u['recurso']) ?></td><td><?= e(ia_nome_provedor($u['provedor'])) ?></td><td><?= (int)$u['chamadas'] ?></td><td><?= (int)$u['falhas'] ?></td><td><?= number_format((int)$u['tokens'], 0, ',', '.') ?></td><td><?= e(intel_dinheiro($u['custo'])) ?></td></tr><?php endforeach; ?>
            </tbody></table></div>
            <?php else: ?><p class="dica">Nenhuma chamada de IA registrada ainda.</p><?php endif; ?>
            <p class="dica">Tokens estimados pelo tamanho do texto (cerca de 4 letras por token). O custo usa o preço que você informar ao lado.</p>
        </div>
        <form class="form-box largo" method="post"><?= csrf_campo() ?><input type="hidden" name="acao" value="config">
            <h3>⚙ Limites do cérebro</h3>
            <label for="teto">Teto mensal de custo de IA (R$) — 0 = sem teto</label>
            <input id="teto" type="number" step="0.01" min="0" name="ia_teto_mensal" value="<?= e(get_config('ia_teto_mensal', '0')) ?>">
            <p class="dica">Ao chegar em 80% eu aviso; ao passar do teto, as funções de IA usam o modo sem IA até o mês virar.</p>
            <?php foreach (['gemini' => 'Google Gemini', 'anthropic' => 'Anthropic Claude', 'openai' => 'Compatível com OpenAI'] as $prov => $nome): ?>
            <fieldset style="border:0;padding:0;margin:10px 0 0"><legend><strong><?= e($nome) ?></strong> — preço em R$ por 1 milhão de tokens (0 = grátis)</legend>
                <div style="display:flex;gap:10px;flex-wrap:wrap">
                    <label style="flex:1">Entrada<input type="number" step="0.0001" min="0" name="preco_<?= $prov ?>_entrada" value="<?= e(get_config("ia_preco_{$prov}_entrada", '0')) ?>"></label>
                    <label style="flex:1">Saída<input type="number" step="0.0001" min="0" name="preco_<?= $prov ?>_saida" value="<?= e(get_config("ia_preco_{$prov}_saida", '0')) ?>"></label>
                </div></fieldset>
            <?php endforeach; ?>
            <label for="retencao" style="margin-top:10px">Guardar a memória de eventos por (meses)</label>
            <input id="retencao" type="number" min="6" max="60" name="retencao" value="<?= e(get_config('cerebro_retencao_meses', '18')) ?>">
            <p class="dica">LGPD: a memória guarda só tipos de evento, IDs e valores — nunca nome, telefone ou texto de mensagem. Depois desse prazo, os eventos antigos saem sozinhos.</p>
            <button class="btn" type="submit" style="margin-top:10px">Salvar</button>
        </form>
    </div>
    <?php endif; ?>
</main>
</div>
</body>
</html>
