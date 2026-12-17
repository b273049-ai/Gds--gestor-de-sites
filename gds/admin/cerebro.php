<?php
// ============================================================
// ADMIN → CÉREBRO: o que a plataforma aprendeu, o que mudou sozinha (com desfazer), as perguntas
// que ela tem para o dono e o custo de IA por recurso (com teto mensal).
// ============================================================
require_once __DIR__ . '/../includes/auth.php';
exigir_login('admin');
require_once __DIR__ . '/../includes/cron_vigia.php'; cron_vigia(); // segunda vigia do cron: a visita do dono
require_once __DIR__ . '/../includes/inteligencia.php';
require_once __DIR__ . '/../includes/cerebro.php';
require_once __DIR__ . '/../includes/cerebro_nucleo.php';
require_once __DIR__ . '/../includes/cerebro_aprendizado.php';
require_once __DIR__ . '/../includes/cerebro_painel.php';
require_once __DIR__ . '/../includes/cerebro_vendas.php';

const CEREBRO_ABAS = ['agora' => 'Agora', 'vendas' => 'Fechar vendas', 'aprendizado' => 'Aprendizado', 'investigacoes' => 'Investigações', 'comercial' => 'Comercial', 'jarvis' => 'Jarvis', 'engenharia' => 'Engenharia',
    'objetivos' => 'Objetivos', 'memoria' => 'Memória', 'tarefas' => 'Tarefas', 'controles' => 'Controles', 'linha' => 'Linha do tempo'];
// Navegação agrupada (redesign 2026-12): a tela inicial é "Agora", o Cérebro trabalhando em tempo real
const CEREBRO_GRUPOS = ['' => ['agora', 'vendas'], 'Operação' => ['tarefas', 'linha', 'investigacoes'], 'Inteligência' => ['aprendizado', 'memoria', 'objetivos', 'comercial'], 'Sistema' => ['jarvis', 'engenharia', 'controles']];
const CEREBRO_ICONES = ['agora' => 'pulso', 'vendas' => 'dinheiro', 'aprendizado' => 'grafico', 'investigacoes' => 'lupa', 'comercial' => 'funil', 'jarvis' => 'estrela', 'engenharia' => 'codigo',
    'objetivos' => 'alvo', 'memoria' => 'camadas', 'tarefas' => 'prancheta', 'controles' => 'escudo', 'linha' => 'historico'];
const CEREBRO_ABAS_PAINEL = ['comercial', 'jarvis', 'engenharia', 'objetivos', 'linha'];
$aba = array_key_exists($_GET['aba'] ?? '', CEREBRO_ABAS) ? $_GET['aba'] : 'agora';
function cerebro_url_aba($k) { return 'cerebro.php' . ($k !== 'agora' ? '?aba=' . $k : ''); }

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
        $r = cerebro_responder((int)($_POST['id'] ?? 0), ($_POST['resposta'] ?? '') === 'sim', $_SESSION['nome'] ?? 'admin');
        flash($r['ok'] ? 'sucesso' : 'erro', $r['ok'] ? 'Resposta registrada.' : $r['erro']);
    } elseif ($acao === 'controle') {
        $oque = (string)($_POST['o_que'] ?? '');
        if (!in_array($oque, ['cerebro', 'jarvis', 'emergencia'], true)) { http_response_code(400); exit('Controle desconhecido.'); }
        if ($oque === 'emergencia') require_once __DIR__ . '/../includes/prospeccao_piloto.php';
        cerebro_controle($oque, ($_POST['ligar'] ?? '') === '1');
        flash('sucesso', 'Controle atualizado.');
    } elseif ($acao === 'tarefa') {
        $op = (string)($_POST['op'] ?? '');
        if (!in_array($op, ['cancelar', 'pausar', 'retomar', 'aprovar', 'prioridade'], true)) { http_response_code(400); exit('Ação desconhecida.'); }
        $ok = cerebro_tarefa_acao_dono((int)($_POST['id'] ?? 0), $op, $_POST['valor'] ?? null);
        flash($ok ? 'sucesso' : 'erro', $ok ? 'Tarefa atualizada.' : 'Essa tarefa não pode mais ser alterada (o estado dela mudou).');
    } elseif ($acao === 'conh_salvar') {
        $id = cerebro_conhecimento_salvar((string)($_POST['texto'] ?? ''), ['tipo' => (string)($_POST['tipo'] ?? 'fato'), 'categoria' => (string)($_POST['categoria'] ?? 'geral'),
            'origem' => 'dono', 'confianca' => 100, 'fonte' => trim((string)($_POST['fonte'] ?? '')) !== '' ? mb_substr((string)$_POST['fonte'], 0, 300) : 'Informado pelo dono no painel.',
            'valido_ate' => (string)($_POST['valido_ate'] ?? ''), 'motivo' => 'Editado pelo dono.']);
        flash($id ? 'sucesso' : 'erro', $id ? 'Guardado na memória.' : 'Escreva o que o Cérebro deve saber.');
    } elseif ($acao === 'conh_status') {
        $st = (string)($_POST['status'] ?? '');
        $ok = in_array($st, ['ativo', 'revisar', 'expirado'], true) && cerebro_conhecimento_status((int)($_POST['id'] ?? 0), $st, 'Mudado pelo dono.');
        flash($ok ? 'sucesso' : 'erro', $ok ? 'Memória atualizada.' : 'Não foi possível mudar esse item.');
    } elseif ($acao === 'conh_restaurar') {
        $ok = cerebro_conhecimento_restaurar((int)($_POST['id'] ?? 0), (int)($_POST['versao'] ?? 0));
        flash($ok ? 'sucesso' : 'erro', $ok ? 'Versão restaurada.' : 'Versão não encontrada.');
    } elseif ($acao === 'investigar') {
        if (!aprendizado_pronto()) flash('erro', 'O banco ainda não recebeu a atualização das investigações (migração 62).');
        elseif (cerebro_pausado() || cerebro_emergencia()) flash('erro', 'O Cérebro está pausado. Retome na aba Controles.');
        else {
            @set_time_limit(60);
            $novas = cerebro_perguntas_gerar();
            $r = cerebro_investigar(50, 25);
            flash('sucesso', "$novas pergunta(s) nova(s); {$r['respondidas']} respondida(s) com dados, {$r['sem_dados']} sem dados suficientes" . ($r['falhas'] ? ", {$r['falhas']} com erro" : '') . '.');
        }
    } elseif ($acao === 'metas') {
        set_config('jarvis_meta_vendas', (string)max(0, min(10000, (int)($_POST['meta_vendas'] ?? 0))));
        $v = str_replace(',', '.', str_replace('.', '', preg_replace('/[^\d,.]/', '', (string)($_POST['meta_mrr'] ?? ''))));
        set_config('cerebro_meta_mrr', is_numeric($v) && (float)$v > 0 ? number_format(min(10000000, (float)$v), 2, '.', '') : '0');
        flash('sucesso', 'Metas salvas.');
    } elseif ($acao === 'eng_chave') {
        $chave = bin2hex(random_bytes(24));
        set_config('engenheiro_chave_hash', hash('sha256', $chave));
        $_SESSION['eng_chave_nova'] = $chave; // mostrada uma única vez na aba Controles
        $pdo->prepare("INSERT INTO jarvis_historico (acao, detalhe, status) VALUES ('controle', ?, 'feito')")->execute(['Chave do engenheiro gerada pelo dono.']);
        flash('sucesso', 'Chave do engenheiro gerada. Copie agora.');
    } elseif ($acao === 'eng_auto') {
        require_once __DIR__ . '/../includes/engenheiro_conselheiro.php';
        set_config('eng_auto_envio', ($_POST['ligar'] ?? '') === '1' ? '1' : '0');
        $pdo->prepare("INSERT INTO jarvis_historico (acao, detalhe, status) VALUES ('controle', ?, 'feito')")->execute([get_config('eng_auto_envio') === '1' ? 'Mensagens seguras do engenheiro ligadas pelo dono.' : 'Mensagens seguras do engenheiro desligadas pelo dono (tudo passa a esperar aprovação).']);
        flash('sucesso', get_config('eng_auto_envio') === '1' ? 'O engenheiro pode mandar sozinho as mensagens seguras.' : 'Desligado: toda mensagem do engenheiro espera a sua aprovação.');
    } elseif ($acao === 'eng_site') {
        require_once __DIR__ . '/../includes/engenheiro_conselheiro.php';
        $r = eng_site_pedir((int)($_POST['empresa_id'] ?? 0), (string)($_POST['briefing'] ?? ''));
        flash($r['ok'] ? 'sucesso' : 'erro', $r['ok'] ? 'Pedido enviado ao engenheiro (tarefa #' . $r['tarefa_id'] . '). Na próxima rodada (de hora em hora, com o computador ligado) ele monta o site e você aprova a prévia em Jarvis → Aprovações.' : $r['erro']);
    } elseif ($acao === 'eng_revogar') {
        set_config('engenheiro_chave_hash', '');
        $pdo->prepare("INSERT INTO jarvis_historico (acao, detalhe, status) VALUES ('controle', ?, 'feito')")->execute(['Chave do engenheiro revogada pelo dono.']);
        flash('sucesso', 'Chave revogada: o engenheiro não acessa mais nada até você gerar outra.');
    } elseif ($acao === 'pergunta_descartar') {
        if (aprendizado_pronto()) $pdo->prepare("UPDATE cerebro_perguntas SET estado='descartada' WHERE id=? AND estado IN ('aberta','sem_dados','falhou')")->execute([(int)($_POST['id'] ?? 0)]);
        flash('sucesso', 'Pergunta descartada.');
    } elseif ($acao === 'rodar') {
        $r = cerebro_rotina(true);
        flash('sucesso', 'Cérebro atualizado' . (!empty($r['feito']) ? ': ' . implode(', ', $r['feito']) . '.' : '.'));
    } else {
        http_response_code(400); exit('Ação desconhecida.');
    }
    $volta = array_key_exists($_POST['aba'] ?? '', CEREBRO_ABAS) ? $_POST['aba'] : 'aprendizado';
    header('Location: ' . cerebro_url_aba($volta), true, 303); exit;
}

// Atualização ao vivo da tela Agora (GET, só leitura; a sessão de admin já foi conferida acima)
if ($aba === 'agora' && ($_GET['parcial'] ?? '') === '1') {
    header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store');
    if (nucleo_pronto()) { define('GDS_CEREBRO_UI', 1); include __DIR__ . '/../includes/cerebro_agora_ui.php'; }
    exit;
}

$pronto = cerebro_pronto() && $aba === 'aprendizado'; // os números do aprendizado só são lidos na aba dele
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
$saude = nucleo_pronto() ? painel_saude() : ['nivel' => 'sem', 'rotulo' => 'Núcleo sem banco', 'min' => null];
$jvNome = (json_decode((string)get_config('jarvis_perfil', ''), true)['nome'] ?? '') ?: 'Jarvis';
$jvConversa = array_reverse(cerebro_q("SELECT papel, texto FROM jarvis_mensagens ORDER BY id DESC LIMIT 8"));
$sugestoes = ['agora' => ['Como está o cérebro?', 'O que está esperando por mim?', 'Resumo de hoje'], 'tarefas' => ['Quais tarefas falharam?', 'O que está na fila?'],
    'comercial' => ['Como estão as vendas este mês?', 'Quantos leads responderam hoje?'], 'objetivos' => ['Vou bater a meta de vendas?'], 'jarvis' => ['O que você fez hoje?'],
    'engenharia' => ['Tem algum problema de engenharia aberto?'], 'memoria' => ['O que você aprendeu esta semana?']][$aba] ?? ['Como está o cérebro?'];
$esperandoTopo = nucleo_pronto() ? painel_n("SELECT COUNT(*)::int n FROM cerebro_tarefas WHERE estado='aguardando_aprovacao'") : 0;
?>
<!DOCTYPE html>
<html lang="pt-br">
<head><?= painel_head(CEREBRO_ABAS[$aba] . ' · Cérebro - GDS Admin') ?>
<meta name="theme-color" content="#05070b">
<link rel="stylesheet" href="/assets/css/cerebro.css?v=3">
<script src="/assets/js/cerebro.js?v=3" defer></script>
</head>
<body class="cb-app" data-aba="<?= e($aba) ?>">
<a class="pular-conteudo" href="#cbConteudo">Pular para o conteúdo</a>
<div class="layout">
<?php include '_sidebar.php'; ?>
<main class="content cb-conteudo" id="cbConteudo">
    <header class="cb-topo">
        <div class="cb-marca">
            <span class="cb-marca-ponto" data-saude="<?= e($saude['nivel']) ?>" aria-hidden="true"></span>
            <div><h1>Cérebro<span class="cb-marca-secao"><?= $aba !== 'agora' ? e(CEREBRO_ABAS[$aba]) : '' ?></span></h1>
                <p class="cb-marca-estado"><span class="js-estado"><?= e($saude['rotulo']) ?></span><?php if ($saude['min'] !== null): ?>, <span class="js-ciclo">último ciclo há <?= (int)$saude['min'] ?> min</span><?php endif; ?></p></div>
        </div>
        <div class="cb-topo-acoes">
            <?php if ($aba === 'agora'): ?>
            <span class="cb-vivo js-vivo" data-estado="ok" role="status"><span aria-hidden="true"></span><span class="js-vivo-txt">Ao vivo</span></span>
            <button type="button" class="btn btn-ghost btn-sm cb-so-largo js-personalizar" aria-pressed="false"><?= icone('ajustes', 16) ?><span>Personalizar</span></button>
            <?php endif; ?>
            <form method="post" class="cb-so-largo"><?= csrf_campo() ?><input type="hidden" name="acao" value="rodar"><input type="hidden" name="aba" value="<?= e($aba) ?>">
                <button class="btn btn-ghost btn-sm" type="submit" title="Roda agora a rotina do Cérebro (o que o cron faria no próximo ciclo)"><?= icone('atualizar', 16) ?><span>Rodar ciclo</span></button></form>
            <button type="button" class="btn btn-sm cb-btn-jarvis js-copiloto-abrir" aria-haspopup="dialog" aria-controls="cbCopiloto"><?= icone('chat', 16) ?><span>Perguntar ao <?= e($jvNome) ?></span></button>
        </div>
    </header>
    <nav class="cb-nav" aria-label="Seções do Cérebro">
        <?php foreach (CEREBRO_GRUPOS as $g => $ks): ?>
        <div class="cb-nav-grupo"<?= $g !== '' ? ' role="group" aria-label="' . e($g) . '"' : '' ?>>
            <?php if ($g !== ''): ?><span class="cb-nav-rot" aria-hidden="true"><?= e($g) ?></span><?php endif; ?>
            <?php foreach ($ks as $k): ?><a href="<?= e(cerebro_url_aba($k)) ?>"<?= $aba === $k ? ' aria-current="page"' : '' ?>><?= icone(CEREBRO_ICONES[$k], 16) ?><span><?= e(CEREBRO_ABAS[$k]) ?></span><?php if ($k === 'tarefas' && $esperandoTopo): ?><b class="cb-selo" title="<?= (int)$esperandoTopo ?> esperando você"><?= (int)$esperandoTopo ?></b><?php endif; ?></a><?php endforeach; ?>
        </div>
        <?php endforeach; ?>
    </nav>
    <?= flash_render() ?>
    <?php if (cerebro_emergencia()): ?><div class="alert alert-erro" role="alert">Parada de emergência acionada: o Cérebro, as rotinas do Jarvis e o piloto da prospecção estão parados. <a class="link" href="cerebro.php?aba=controles">Abrir controles</a></div>
    <?php elseif (cerebro_pausado() || jarvis_auto_pausado()): ?><div class="alert alert-aviso" role="status"><?= cerebro_pausado() ? 'Cérebro pausado. ' : '' ?><?= jarvis_auto_pausado() ? 'Rotinas automáticas do Jarvis pausadas. ' : '' ?><a class="link" href="cerebro.php?aba=controles">Abrir controles</a></div><?php endif; ?>
    <?php if ($aba === 'agora'): ?>
    <?php if (!nucleo_pronto()): ?><div class="form-box largo"><p class="dica">O banco ainda não recebeu a atualização da central (migração 61). Abra <a class="link" href="diagnostico.php">Diagnóstico</a>.</p></div>
    <?php else: ?>
    <div class="cb-personalizar" id="cbPersonalizar" hidden>
        <p>Use as setas para reordenar e o olho para ocultar. A arrumação fica guardada neste aparelho.</p>
        <div class="cb-ocultos" id="cbOcultos"></div>
        <button type="button" class="btn btn-ghost btn-sm js-layout-padrao">Voltar ao padrão</button>
        <button type="button" class="btn btn-sm js-personalizar-fim">Concluir</button>
    </div>
    <div id="cbAgora" aria-live="off"><?php define('GDS_CEREBRO_UI', 1); include __DIR__ . '/../includes/cerebro_agora_ui.php'; ?></div>
    <?php endif; ?>
    <?php elseif ($aba === 'vendas'): define('GDS_CEREBRO_UI', 1); include __DIR__ . '/../includes/cerebro_vendas_ui.php'; ?>
    <?php elseif (in_array($aba, CEREBRO_ABAS_PAINEL, true)): define('GDS_CEREBRO_UI', 1); include __DIR__ . '/../includes/cerebro_painel_ui.php'; ?>
    <?php elseif ($aba !== 'aprendizado'): define('GDS_CEREBRO_UI', 1); include __DIR__ . '/../includes/cerebro_central_ui.php'; ?>
    <?php elseif (!$pronto): ?>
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
        <h3>Perguntas que eu tenho para você</h3>
        <?php foreach ($perguntas as $q): $temAcao = (json_decode((string)$q['depois'], true) ?: []) !== []; $rk = $q['risco'] ?? gds_risco($q['tipo']); ?>
        <div class="barra-linha" style="display:flex;gap:10px;align-items:center;justify-content:space-between;flex-wrap:wrap">
            <span><span class="pill <?= in_array($rk, ['alto', 'critico'], true) ? 'pill-aviso' : 'pill-neutro' ?>"><?= e(GDS_RISCOS[$rk] ?? 'Risco médio') ?></span> <?= e($q['descricao']) ?>
                <span class="mini">Pedido por <?= e($q['origem'] === 'sistema' ? 'rotina automática' : $q['origem']) ?> em <?= date('d/m H:i', strtotime($q['criado_em'])) ?></span></span>
            <form method="post" style="display:flex;gap:6px"><?= csrf_campo() ?><input type="hidden" name="acao" value="responder"><input type="hidden" name="aba" value="aprendizado"><input type="hidden" name="id" value="<?= (int)$q['id'] ?>">
                <button class="btn btn-sm" name="resposta" value="sim" type="submit"><?= $temAcao ? 'Aprovar' : 'Entendi' ?></button><button class="btn btn-ghost btn-sm" name="resposta" value="nao" type="submit"><?= $temAcao ? 'Recusar' : 'Dispensar' ?></button></form>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <div class="form-box largo">
            <h3>O que fecha, por ramo (180 dias)</h3>
            <?php if ($porSeg): ?>
            <div class="tabela-wrap"><table><thead><tr><th>Ramo</th><th>Mensagens</th><th>Responderam</th><th>Fecharam</th><th>Taxa de venda</th><th>Receita</th></tr></thead><tbody>
            <?php foreach ($porSeg as $l): ?><tr><td><?= e($l['grupo']) ?></td><td><?= (int)$l['enviados'] ?></td><td><?= (int)$l['responderam'] ?></td><td><strong><?= (int)$l['fecharam'] ?></strong></td><td><?= $pct($l['fecharam'], $l['enviados']) ?>%</td><td><?= e(intel_dinheiro($l['receita'])) ?></td></tr><?php endforeach; ?>
            </tbody></table></div>
            <?php else: ?><p class="dica">Assim que houver mensagens enviadas pela prospecção, aparece aqui quem responde e quem compra.</p><?php endif; ?>
        </div>
    <div class="grid-2">
        <div class="form-box largo">
            <h3>Teste da 1ª mensagem (decidido pela venda)</h3>
            <p class="dica"><?= e($ab['motivo']) ?></p>
            <?php foreach (['a', 'b'] as $v): $d = $ab['dados'][$v] ?? null; if (!$d) continue; ?>
            <div class="barra-linha"><div class="rotulo"><span>Versão <?= strtoupper($v) ?><?= get_config('prosp_ab_vencedora', '') === $v ? ', em uso para todos' : '' ?></span><span><?= (int)$d['enviados'] ?> envios · <?= $pct($d['responderam'], $d['enviados']) ?>% respondem · <strong><?= (int)$d['fecharam'] ?> fecharam</strong></span></div><div class="progresso"><div style="width:<?= min(100, $pct($d['fecharam'], $d['enviados']) * 5) ?>%"></div></div></div>
            <?php endforeach; ?>
            <p class="dica" style="margin-top:8px">Regra: <?= CEREBRO_AB_MIN_ENVIOS ?> envios e <?= CEREBRO_AB_MIN_DIAS ?> dias por versão, pelo menos 5 vendas na vencedora, 30% de vantagem e 95% de confiança estatística (não pode ser sorte). Quando decide, eu passo a usar a vencedora e registro a mudança abaixo, com desfazer.</p>
        </div>
        <div class="form-box largo">
            <h3>Objeções por ramo</h3>
            <?php if ($objecoes): ?>
            <div class="tabela-wrap"><table><thead><tr><th>Ramo</th><th>Objeção</th><th>Vezes</th><th>Fecharam mesmo assim</th></tr></thead><tbody>
            <?php foreach ($objecoes as $o): ?><tr><td><?= e($o['seg']) ?></td><td><?= e($intencoes[$o['chave']] ?? $o['chave']) ?></td><td><?= (int)$o['ocorrencias'] ?></td><td><strong><?= (int)$o['conversoes'] ?></strong> (<?= $pct($o['conversoes'], $o['ocorrencias']) ?>%)</td></tr><?php endforeach; ?>
            </tbody></table></div>
            <?php else: ?><p class="dica">As objeções aparecem quando o piloto automático lê as respostas dos leads (IA ligada na prospecção).</p><?php endif; ?>
        </div>
        <div class="form-box largo">
            <h3>Horário do envio × resultado</h3>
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
            <h3>O que funciona em cada ramo (todas as empresas, 90 dias)</h3>
            <?php if ($ramos): ?>
            <div class="tabela-wrap"><table><thead><tr><th>Ramo</th><th>Empresas</th><th>Agendamentos pelo site</th><th>Pedidos pelo site</th><th>Cancelamentos</th></tr></thead><tbody>
            <?php foreach ($ramos as $r): ?><tr><td><?= e($r['ramo']) ?></td><td><?= (int)$r['empresas'] ?></td><td><?= (int)$r['agendamentos_site'] ?></td><td><?= (int)$r['pedidos_site'] ?></td><td><?= (int)$r['cancelamentos'] ?></td></tr><?php endforeach; ?>
            </tbody></table></div>
            <?php else: ?><p class="dica">Só mostro números de um ramo quando ele tem <?= CEREBRO_MIN_EMPRESAS ?> empresas ou mais — assim nenhuma empresa fica identificável.</p><?php endif; ?>
        </div>
        <div class="form-box largo">
            <h3>O que eu mudei (com desfazer)</h3>
            <?php foreach ($mudancas as $m): ?>
            <div class="barra-linha" style="display:flex;gap:10px;align-items:center;justify-content:space-between;flex-wrap:wrap">
                <span><small class="muted"><?= e(date('d/m H:i', strtotime($m['criado_em']))) ?> · <?= e($m['origem'] === 'dono' ? 'você' : 'cérebro') ?></small><br><?= e($m['descricao']) ?><?= $m['status'] !== 'aplicada' ? ' <em class="muted">(' . e($m['status']) . ')</em>' : '' ?></span>
                <?php if ($m['status'] === 'aplicada' && $m['tipo'] !== 'pergunta'): ?>
                <form method="post"><?= csrf_campo() ?><input type="hidden" name="acao" value="desfazer"><input type="hidden" name="aba" value="aprendizado"><input type="hidden" name="id" value="<?= (int)$m['id'] ?>"><button class="btn btn-ghost btn-sm" type="submit">Desfazer</button></form>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
            <?php if (!$mudancas): ?><p class="dica">Nada mudado ainda. Mudanças automáticas só acontecem em textos sem dinheiro (a versão da 1ª mensagem); o resto vira pergunta para você.</p><?php endif; ?>
        </div>
    </div>

    <div class="grid-2">
        <div class="form-box largo">
            <h3>Custo de IA por recurso (30 dias)</h3>
            <?php if ($uso): ?>
            <div class="tabela-wrap"><table><thead><tr><th>Recurso</th><th>IA</th><th>Chamadas</th><th>Falhas</th><th>Tokens (estim.)</th><th>Custo (estim.)</th><th>Tempo médio</th></tr></thead><tbody>
            <?php foreach ($uso as $u): ?><tr><td><?= e($u['recurso']) ?></td><td><?= e(ia_nome_provedor($u['provedor'])) ?></td><td><?= (int)$u['chamadas'] ?></td><td><?= (int)$u['falhas'] ?></td><td><?= number_format((int)$u['tokens'], 0, ',', '.') ?></td><td><?= e(intel_dinheiro($u['custo'])) ?></td><td><?= isset($u['ms_medio']) && (int)$u['ms_medio'] > 0 ? number_format((int)$u['ms_medio'] / 1000, 1, ',', '.') . ' s' : '—' ?></td></tr><?php endforeach; ?>
            </tbody></table></div>
            <?php else: ?><p class="dica">Nenhuma chamada de IA registrada ainda.</p><?php endif; ?>
            <p class="dica">Tokens estimados pelo tamanho do texto (cerca de 4 letras por token). O custo usa o preço que você informar ao lado.</p>
        </div>
        <form class="form-box largo" id="limites" method="post"><?= csrf_campo() ?><input type="hidden" name="acao" value="config"><input type="hidden" name="aba" value="aprendizado">
            <h3>Limites do cérebro</h3>
            <label for="teto">Teto mensal de custo de IA (R$) — 0 = sem teto</label>
            <input id="teto" type="number" step="0.01" min="0" name="ia_teto_mensal" value="<?= e(get_config('ia_teto_mensal', '0')) ?>">
            <p class="dica">Ao chegar em 80% eu aviso; ao passar do teto, as funções de IA usam o modo sem IA até o mês virar.</p>
            <?php $semPrecoIa = true; foreach (['gemini', 'anthropic', 'openai'] as $pv) if ((float)str_replace(',', '.', get_config("ia_preco_{$pv}_entrada", '0')) > 0 || (float)str_replace(',', '.', get_config("ia_preco_{$pv}_saida", '0')) > 0) $semPrecoIa = false; ?>
            <?php if ($semPrecoIa && (float)str_replace(',', '.', get_config('ia_teto_mensal', '0')) > 0): ?><p class="alert alert-aviso" role="status">Todos os preços abaixo estão em 0, então o custo calculado é sempre R$ 0 e o teto nunca dispara. Se alguma das suas chaves de IA for paga, informe o preço do plano dela (está na página de preços do provedor).</p><?php endif; ?>
            <?php if ((int)get_config('ia_disjuntor_ate', '0') > time()): ?><p class="alert alert-aviso" role="status">A IA principal falhou várias vezes seguidas: até as <?= e(date('H:i', (int)get_config('ia_disjuntor_ate', '0'))) ?> as chamadas vão direto para a IA reserva.</p><?php endif; ?>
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
<nav class="cb-dock" aria-label="Atalhos do Cérebro">
    <?php foreach (['agora' => 'Agora', 'tarefas' => 'Tarefas', 'linha' => 'Atividade'] as $k => $r): ?>
    <a href="<?= e(cerebro_url_aba($k)) ?>"<?= $aba === $k ? ' aria-current="page"' : '' ?>><?= icone(CEREBRO_ICONES[$k], 20) ?><span><?= e($r) ?></span><?php if ($k === 'tarefas' && $esperandoTopo): ?><b class="cb-selo"><?= (int)$esperandoTopo ?></b><?php endif; ?></a>
    <?php endforeach; ?>
    <button type="button" class="js-copiloto-abrir" aria-haspopup="dialog" aria-controls="cbCopiloto"><?= icone('chat', 20) ?><span><?= e($jvNome) ?></span></button>
    <button type="button" class="js-secoes-abrir" aria-haspopup="dialog" aria-controls="cbSecoes"<?= !in_array($aba, ['agora', 'tarefas', 'linha'], true) ? ' aria-current="page"' : '' ?>><?= icone('dashboard', 20) ?><span>Seções</span></button>
</nav>
<dialog class="cb-folha" id="cbSecoes" aria-labelledby="cbSecoesT">
    <header><h2 id="cbSecoesT">Seções do Cérebro</h2><button type="button" class="cb-ic js-fechar" aria-label="Fechar"><?= icone('fechar', 20) ?></button></header>
    <?php foreach (CEREBRO_GRUPOS as $g => $ks): ?>
    <?php if ($g !== ''): ?><h3><?= e($g) ?></h3><?php endif; ?>
    <ul><?php foreach ($ks as $k): ?><li><a href="<?= e(cerebro_url_aba($k)) ?>"<?= $aba === $k ? ' aria-current="page"' : '' ?>><?= icone(CEREBRO_ICONES[$k], 18) ?><span><?= e(CEREBRO_ABAS[$k]) ?></span></a></li><?php endforeach; ?></ul>
    <?php endforeach; ?>
    <form method="post"><?= csrf_campo() ?><input type="hidden" name="acao" value="rodar"><input type="hidden" name="aba" value="<?= e($aba) ?>"><button class="btn btn-ghost" type="submit"><?= icone('atualizar', 16) ?> Rodar ciclo do Cérebro agora</button></form>
</dialog>
<dialog class="cb-copiloto" id="cbCopiloto" aria-labelledby="cbCopilotoT">
    <header>
        <div><h2 id="cbCopilotoT"><?= e($jvNome) ?></h2><p>O mesmo <?= e($jvNome) ?> da página dele: esta conversa entra no histórico.</p></div>
        <button type="button" class="cb-ic js-fechar" aria-label="Fechar conversa"><?= icone('fechar', 20) ?></button>
    </header>
    <div class="cb-cop-log" id="cbCopLog" role="log" aria-live="polite">
        <?php if (!$jvConversa): ?><p class="cb-vazio js-cop-vazio">Pergunte sobre o Cérebro, tarefas, vendas ou peça uma ação. O <?= e($jvNome) ?> responde aqui.</p><?php endif; ?>
        <?php foreach ($jvConversa as $m): ?><div class="cb-msg" data-papel="<?= $m['papel'] === 'dono' ? 'dono' : 'jarvis' ?>"><?= e(mb_strimwidth((string)$m['texto'], 0, 1200, '…')) ?></div><?php endforeach; ?>
    </div>
    <div class="cb-cop-sugestoes" aria-label="Sugestões para esta seção">
        <?php foreach ($sugestoes as $t): ?><button type="button" class="cb-chip" data-texto="<?= e($t) ?>"><?= e($t) ?></button><?php endforeach; ?>
    </div>
    <form class="cb-cop-form" id="cbCopForm">
        <label class="sr-only" for="cbCopTexto">Mensagem para o <?= e($jvNome) ?></label>
        <textarea id="cbCopTexto" rows="1" maxlength="2000" placeholder="Pergunte ou peça algo…" required></textarea>
        <button class="btn" type="submit" aria-label="Enviar"><?= icone('enviar', 18) ?></button>
    </form>
    <p class="cb-cop-rodape"><a class="link" href="jarvis.php">Abrir a página completa do <?= e($jvNome) ?></a> (voz, roteiros, ações)</p>
</dialog>
</body>
</html>
