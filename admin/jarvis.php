<?php
// ============================================================
// JARVIS (Admin → Jarvis) — etapa 1: núcleo HUD, conversa (texto e voz do navegador),
// comandos do negócio sem IA, memória, histórico e ajustes. Regras em includes/jarvis.php.
// ============================================================
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/jarvis.php';
require_once __DIR__ . '/../includes/jarvis_radar.php';
require_once __DIR__ . '/../includes/jarvis_roteiros.php';
require_once __DIR__ . '/../includes/jarvis_acoes.php';
require_once __DIR__ . '/../includes/jarvis_resultados.php';
require_once __DIR__ . '/../includes/jarvis_concorrentes.php';
require_once __DIR__ . '/../includes/jarvis_vendas.php';
require_once __DIR__ . '/../includes/jarvis_dinheiro.php';
exigir_login('admin');
require_once __DIR__ . '/../includes/cron_vigia.php'; cron_vigia(); // segunda vigia do cron: a visita do dono
gds_garantir_schema();
$pronto = (bool)$pdo->query("SELECT to_regclass('public.jarvis_mensagens') IS NOT NULL")->fetchColumn();

if ($pronto && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['acao'])) {
    try {
        switch ($_POST['acao']) {
            case 'falar':
                session_write_close(); @set_time_limit(60);
                $GLOBALS['jarvis_chamado'] = ($_POST['chamado'] ?? '') === '1';
                $r = jarvis_responder((string)($_POST['texto'] ?? ''), ($_POST['voz'] ?? '') === '1');
                if (!empty($r['cartoes'])) foreach ($r['cartoes'] as &$c) foreach ($c['itens'] as &$i) $i['link'] = jarvis_link_seguro($i['link'] ?? '');
                unset($c, $i);
                if (isset($r['abrir'])) $r['abrir'] = jarvis_link_seguro($r['abrir']);
                $r['uso_ia'] = jarvis_uso_hoje();
                responder_json($r);
            case 'briefing':
                session_write_close();
                $r = jarvis_briefing();
                foreach ($r['cartoes'] as &$c) foreach ($c['itens'] as &$i) $i['link'] = jarvis_link_seguro($i['link'] ?? '');
                unset($c, $i);
                responder_json($r);
            case 'numeros':
                $n = jarvis_numeros(); unset($n['_saude'], $n['_prev']);
                responder_json(['ok' => true] + $n);
            case 'radar_atualizar':
                session_write_close(); @set_time_limit(90);
                $c = jarvis_radar_coletar();
                responder_json($c + ['resumo' => jarvis_radar_resumo()]);
            case 'roteiro_criar':
                session_write_close(); @set_time_limit(120);
                $r = jarvis_roteiro_criar((string)($_POST['tema'] ?? ''), (string)($_POST['formato'] ?? 'reels'), (string)($_POST['duracao'] ?? '30-60'), !empty($_POST['usar_ia']), (int)($_POST['trend_id'] ?? 0) ?: null);
                if (session_status() !== PHP_SESSION_ACTIVE) session_start();
                flash($r['ok'] ? 'sucesso' : 'erro', $r['ok'] ? 'Roteiro #' . $r['id'] . ' criado ' . ($r['fonte'] === 'ia' ? 'com IA' : 'por modelo (sem IA)') . '.' : $r['erro']);
                header('Location: jarvis.php?aba=roteiros' . ($r['ok'] ? '#r' . $r['id'] : '')); exit;
            case 'roteiro_aprovar':
                $r = jarvis_roteiro_aprovar((int)($_POST['id'] ?? 0));
                flash($r['ok'] ? 'sucesso' : 'erro', $r['ok'] ? 'Aprovado! Entrou pronto no plano de marketing "Roteiros do Jarvis" para ' . date('d/m', strtotime($r['data'])) . ' às 19h.' : $r['erro']);
                header('Location: jarvis.php?aba=roteiros'); exit;
            case 'roteiro_recusar':
                jarvis_roteiro_recusar((int)($_POST['id'] ?? 0));
                flash('sucesso', 'Roteiro recusado. Vou levar isso em conta.');
                header('Location: jarvis.php?aba=roteiros'); exit;
            case 'roteiro_melhorar':
                session_write_close(); @set_time_limit(120);
                $r = jarvis_roteiro_melhorar((int)($_POST['id'] ?? 0));
                if (session_status() !== PHP_SESSION_ACTIVE) session_start();
                flash($r['ok'] ? 'sucesso' : 'erro', $r['ok'] ? 'Roteiro melhorado com IA.' : $r['erro']);
                header('Location: jarvis.php?aba=roteiros#r' . (int)($_POST['id'] ?? 0)); exit;
            case 'acoes_gerar':
                $n = jarvis_acoes_gerar();
                flash('sucesso', $n ? "$n nova(s) sugestão(ões)." : 'Nenhuma sugestão nova agora.');
                header('Location: jarvis.php?aba=aprovacoes'); exit;
            case 'acao_aprovar':
                $r = jarvis_acao_aprovar((int)($_POST['id'] ?? 0), isset($_POST['mensagem']) ? (string)$_POST['mensagem'] : null);
                $tipoAp = (string)($pdo->query('SELECT tipo FROM jarvis_acoes WHERE id = ' . (int)($_POST['id'] ?? 0))->fetchColumn() ?: '');
                flash($r['ok'] ? 'sucesso' : 'erro', $r['ok'] ? (in_array($tipoAp, JARVIS_ACOES_SEM_ENVIO, true) ? 'Aprovado: ' . (string)$pdo->query('SELECT resultado FROM jarvis_acoes WHERE id = ' . (int)($_POST['id'] ?? 0))->fetchColumn() : ($r['status'] === 'executada' ? 'Enviado no WhatsApp.' : 'Pronto! O WhatsApp da plataforma não está configurado: toque em "Abrir no WhatsApp" na lista de feitas.')) : $r['erro']);
                header('Location: jarvis.php?aba=aprovacoes'); exit;
            case 'acoes_lote':
                $op = (string)($_POST['op'] ?? '');
                if (!in_array($op, ['aprovar', 'recusar'], true)) { http_response_code(400); exit('Operação desconhecida.'); }
                $r = jarvis_acoes_lote((array)($_POST['ids'] ?? []), $op);
                $msg = $op === 'aprovar' ? "{$r['ok']} aprovada(s)" : "{$r['ok']} recusada(s)";
                if ($r['erros']) $msg .= ", {$r['erros']} com falha no envio";
                if ($r['pulados']) $msg .= ", {$r['pulados']} pulada(s) (já decididas ou \"fechar\", que é um por um)";
                flash($r['erros'] || $r['parou'] ? 'aviso' : 'sucesso', $msg . '.' . ($r['parou'] ? ' ' . $r['parou'] : ''));
                header('Location: jarvis.php?aba=aprovacoes'); exit;
            case 'acao_recusar':
                jarvis_acao_recusar((int)($_POST['id'] ?? 0));
                flash('sucesso', 'Sugestão recusada.');
                header('Location: jarvis.php?aba=aprovacoes'); exit;
            case 'venda_preparar':
                $ok = jv_sugerir_contato((int)($_POST['id'] ?? 0));
                flash($ok ? 'sucesso' : 'aviso', $ok ? 'Mensagem preparada: está na aba Aprovações esperando você.' : 'Esse lead já tem mensagem na fila, pediu para parar ou está sem WhatsApp.');
                header('Location: jarvis.php?aba=vendas'); exit;
            case 'vendas_config':
                $meta = max(0, min(10000, (int)($_POST['meta'] ?? 0)));
                require_once __DIR__ . '/../includes/comercial_pisos.php';
                $minimo = max(GDS_PISO_MENSAL, min(100000, (float)str_replace(',', '.', (string)($_POST['preco_minimo'] ?? '0'))));
                $termos = mb_substr(trim(strip_tags(str_replace("\r\n", "\n", (string)($_POST['termos'] ?? '')))), 0, 6000);
                set_config('jarvis_meta_vendas', (string)$meta);
                set_config('jarvis_preco_minimo', $minimo > 0 ? number_format($minimo, 2, '.', '') : '0');
                set_config('com_termos', $termos === trim(com_termos_padrao()) ? '' : $termos);
                jarvis_registrar('vendas', 'Ajustou meta (' . $meta . '), preço mínimo e termos do serviço.');
                flash('sucesso', 'Metas, preço mínimo e termos salvos.');
                header('Location: jarvis.php?aba=vendas'); exit;
            case 'despesa_adicionar':
                $r = jd_despesa_adicionar($_POST['descricao'] ?? '', $_POST['valor'] ?? '0', (string)($_POST['categoria'] ?? ''), (string)($_POST['data'] ?? ''), !empty($_POST['fixa']));
                flash($r['ok'] ? 'sucesso' : 'erro', $r['ok'] ? ($r['fixa'] ? 'Custo fixo cadastrado: conta todo mês.' : 'Despesa anotada.') : $r['erro']);
                header('Location: jarvis.php?aba=dinheiro#despesas'); exit;
            case 'despesa_remover':
                $ok = jd_despesa_remover((int)($_POST['id'] ?? 0));
                flash($ok ? 'sucesso' : 'erro', $ok ? 'Pronto.' : 'Despesa não encontrada.');
                header('Location: jarvis.php?aba=dinheiro#despesas'); exit;
            case 'dinheiro_config':
                set_config('jarvis_queda_pct', (string)max(5, min(90, (int)($_POST['queda_pct'] ?? 15))));
                set_config('jarvis_dias_negociar', (string)max(8, min(90, (int)($_POST['dias_negociar'] ?? 15))));
                jarvis_registrar('dinheiro', 'Ajustou o alerta de queda e o prazo de negociação.');
                flash('sucesso', 'Ajustes do dinheiro salvos.');
                header('Location: jarvis.php?aba=dinheiro#dcfg'); exit;
            case 'conc_adicionar':
                $r = jc_adicionar($_POST['nome'] ?? '', $_POST['site'] ?? '', $_POST['instagram'] ?? '');
                flash($r['ok'] ? 'sucesso' : 'erro', $r['ok'] ? 'Concorrente cadastrado. Faço a primeira leitura agora.' : $r['erro']);
                if ($r['ok']) { foreach (jc_lista() as $c) if ((int)$c['id'] === $r['id']) { @set_time_limit(60); jc_verificar($c); } }
                header('Location: jarvis.php?aba=concorrentes'); exit;
            case 'conc_verificar':
                session_write_close(); @set_time_limit(180);
                $rel = jarvis_concorrentes_verificar_todos();
                if (session_status() !== PHP_SESSION_ACTIVE) session_start();
                flash('sucesso', $rel ? count($rel) . ' concorrente(s) com mudança.' : 'Nenhuma mudança desde a última leitura.');
                header('Location: jarvis.php?aba=concorrentes'); exit;
            case 'conc_remover':
                jc_remover((int)($_POST['id'] ?? 0));
                flash('sucesso', 'Concorrente removido.');
                header('Location: jarvis.php?aba=concorrentes'); exit;
            case 'ajustes':
                jarvis_perfil_salvar($_POST);
                $yt = trim((string)($_POST['jarvis_youtube_key'] ?? ''));
                if (isset($_POST['limpar_youtube'])) set_config('jarvis_youtube_key', '');
                elseif ($yt !== '' && preg_match('/^[A-Za-z0-9_\-]{20,60}$/', $yt)) set_config('jarvis_youtube_key', $yt);
                flash('sucesso', 'Ajustes do assistente salvos.');
                header('Location: jarvis.php?aba=ajustes'); exit;
            case 'esquecer':
                $pdo->prepare("DELETE FROM jarvis_memoria WHERE id=?")->execute([(int)($_POST['id'] ?? 0)]);
                jarvis_esquecer_compartilhada([(int)($_POST['id'] ?? 0)]);
                jarvis_registrar('memoria', 'Apagou um item da memória.');
                header('Location: jarvis.php?aba=memoria'); exit;
            case 'lembrar':
                jarvis_lembrar((string)($_POST['texto'] ?? ''), in_array($_POST['tipo'] ?? '', ['fato', 'preferencia', 'regra'], true) ? $_POST['tipo'] : 'fato');
                header('Location: jarvis.php?aba=memoria'); exit;
            case 'limpar_conversa':
                $pdo->exec("DELETE FROM jarvis_mensagens");
                jarvis_registrar('conversa', 'Conversa apagada pelo dono.');
                header('Location: jarvis.php'); exit;
        }
        responder_json(['ok' => false, 'erro' => 'Ação desconhecida.'], 400);
    } catch (Throwable $e) {
        error_log('GDS jarvis: ' . $e->getMessage());
        responder_json(['ok' => false, 'erro' => 'Falha no servidor. Tente de novo.'], 500);
    }
}

$aba = in_array($_GET['aba'] ?? '', ['conversa', 'aprovacoes', 'vendas', 'dinheiro', 'radar', 'roteiros', 'resultados', 'concorrentes', 'memoria', 'ajustes', 'comandos'], true) ? $_GET['aba'] : 'conversa';
$p = jarvis_perfil();
$n = $pronto ? jarvis_numeros() : [];
$conversa = $pronto ? jarvis_conversa(40) : [];
$iaOk = $pronto && jarvis_ia_disponivel();
$cfgJs = ['nome' => $p['nome'], 'tratamento' => $p['tratamento'], 'voz' => (bool)$p['voz'], 'voz_sempre' => (bool)$p['voz_sempre'], 'velocidade' => (float)$p['velocidade'], 'tom' => (float)($p['tom'] ?? 0.92), 'hora_chamar' => get_config('jarvis_hora_chamar', '1') === '1'];
$hud = $n ? [
    ['Recorrente', jarvis_dinheiro($n['mrr']), 'por mês'], ['Recebido', jarvis_dinheiro($n['receita_mes']), 'este mês'],
    ['Leads quentes', $n['leads_quentes'], 'para chamar'], ['Atrasado', jarvis_dinheiro($n['atrasadas_valor']), $n['atrasadas'] . ' cobrança(s)'],
    ['Em risco', $n['risco_alto'], 'cliente(s)'], ['Rascunhos', $n['rascunhos'], 'site(s) parados'],
] : [];
?>
<!DOCTYPE html>
<html lang="pt-br">
<head><?= painel_head($p['nome'] . ' · Assistente') ?>
<?php if ($aba === 'conversa'): ?><link rel="stylesheet" href="/assets/css/jarvis-voz.css?v=6"><style>@media (max-width: 999px) { .jv .page-header .subtitulo { display: none; } .jv .page-header { margin-bottom: 10px; } }</style><?php endif; ?>
<style>
.jv { --jv-c: #5ee7ff; --jv-c2: #3b82f6; --jv-fundo: #070b18; --jv-linha: rgba(94,231,255,.22); }
.jv-abas { display: flex; gap: 6px; flex-wrap: wrap; margin-bottom: 16px; }
@media (max-width: 999px) { nav.jv-abas[aria-label="Seções do assistente"] { flex-wrap: nowrap; overflow-x: auto; padding-bottom: 4px; margin-bottom: 12px; scrollbar-width: none; } nav.jv-abas a { flex: none; } }
.jv-abas a { padding: 9px 14px; border-radius: 999px; border: 1px solid var(--border); background: var(--surface); color: var(--text); text-decoration: none; font-weight: 600; font-size: 14px; min-height: 40px; display: inline-flex; align-items: center; }
.jv-abas a[aria-current] { border-color: var(--jv-c); box-shadow: 0 0 0 1px var(--jv-c) inset; background: rgba(94,231,255,.08); }
.jv-bloco { background: radial-gradient(120% 80% at 50% 0%, rgba(59,130,246,.14), transparent 60%), var(--jv-fundo); border: 1px solid var(--jv-linha); border-radius: 18px; padding: 18px; min-width: 0; }
.jv-hud { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; width: 100%; }
.jv-hud div { border: 1px solid var(--jv-linha); border-radius: 12px; padding: 10px; text-align: left; background: rgba(7,11,24,.6); }
.jv-hud small { display: block; font-size: 11px; color: #a9c7d6; text-transform: none; }
.jv-hud strong { display: block; font: 700 17px/1.2 ui-monospace, SFMono-Regular, Menlo, monospace; color: #e7fbff; font-variant-numeric: tabular-nums; overflow-wrap: anywhere; }
.jv-hud span { font-size: 11px; color: #8fb3c4; }
.jv-abas a:focus-visible { outline: 3px solid var(--jv-c); outline-offset: 2px; }
.jv-bloco h2 { margin: 0 0 6px; font-size: 18px; color: #e7fbff; } .jv-bloco p { color: #a9c7d6; margin: 0 0 12px; }
.jv-form { display: grid; gap: 12px; max-width: 640px; } .jv-form label { display: grid; gap: 4px; font-size: 13px; color: #a9c7d6; }
.jv-funil { list-style: none; margin: 0; padding: 0; display: grid; gap: 10px; } .jv-funil-rot { display: flex; justify-content: space-between; gap: 8px; color: #e7fbff; font-size: 14px; }
.jv-funil-barra { height: 10px; border-radius: 99px; background: rgba(127,231,255,.08); overflow: hidden; margin: 4px 0 2px; } .jv-funil-barra i { display: block; height: 100%; border-radius: inherit; background: linear-gradient(90deg, #22d3ee, #8b5cf6); }
.jv-hud4 { grid-template-columns: repeat(2, minmax(0,1fr)); } @media (min-width: 900px) { .jv-hud4 { grid-template-columns: repeat(4, minmax(0,1fr)); } }
.jv-alerta { border: 1px solid rgba(252,165,165,.5); background: rgba(127,29,29,.35); color: #fee2e2; border-radius: 12px; padding: 12px 14px; margin-bottom: 14px; }
.jd-graf { display: grid; grid-auto-flow: column; grid-auto-columns: 1fr; gap: 8px; align-items: end; height: 160px; padding: 6px 0; }
.jd-col { display: flex; flex-direction: column; align-items: center; gap: 4px; height: 100%; min-width: 0; } .jd-col small { color: #8fb3c4; font-size: 11px; }
.jd-barras { flex: 1; width: 100%; display: flex; gap: 3px; align-items: flex-end; justify-content: center; }
.jd-barras i, .jd-leg i { display: block; width: 40%; max-width: 18px; min-height: 2px; border-radius: 4px 4px 0 0; }
.jd-r { background: linear-gradient(180deg, #22d3ee, #0891b2); } .jd-d { background: linear-gradient(180deg, #f472b6, #9d174d); }
.jd-leg { display: flex; gap: 16px; font-size: 13px; margin: 4px 0 10px !important; } .jd-leg span { display: inline-flex; align-items: center; gap: 6px; } .jd-leg i { width: 12px; height: 12px; border-radius: 3px; }
.jd-tab { overflow-x: auto; position: relative; } .jd-tab table { width: 100%; border-collapse: collapse; font-size: 14px; color: #e7fbff; } .jd-neg { color: #fca5a5; }
.jd-h3 { font-size: 15px; color: #e7fbff; margin: 16px 0 8px; }
.jd-campos { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 12px; }
.jd-check { display: flex !important; flex-direction: row !important; align-items: center; gap: 10px; min-height: 44px; } .jd-check input { width: 22px; height: 22px; }
@media (prefers-reduced-motion: no-preference) { .jd-barras i { animation: jd-sobe .6s ease-out both; } @keyframes jd-sobe { from { transform: scaleY(0); transform-origin: bottom; } } }
.jv-funil small { color: #8fb3c4; font-size: 12px; }
.jv-form input[type=text], .jv-form input[type=number], .jv-form input[type=url], .jv-form input[type=date], .jv-form select, .jv-form textarea { background: #0b1226; color: #eef4ff; border: 1px solid var(--jv-linha); border-radius: 10px; padding: 10px 12px; font: inherit; min-height: 44px; }
.jv-form input[type=date] { color-scheme: dark; } .jd-tab td, .jv-lista strong { white-space: nowrap; }
.jv-opcoes { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 8px; }
.jv-opcoes label { border: 1px solid var(--jv-linha); border-radius: 12px; padding: 10px 12px; cursor: pointer; color: #e7fbff; display: grid; gap: 2px; }
.jv-opcoes label:has(input:checked) { border-color: var(--jv-c); box-shadow: 0 0 0 1px var(--jv-c) inset; background: rgba(94,231,255,.08); }
.jv-opcoes small { color: #a9c7d6; } .jv-opcoes input { accent-color: var(--jv-c); }
.jv-check { display: flex !important; gap: 8px; align-items: center; color: #e7fbff !important; font-size: 14px !important; }
.jv-lista { list-style: none; margin: 0; padding: 0; display: grid; gap: 6px; }
.jv-lista li { display: flex; justify-content: space-between; gap: 10px; align-items: flex-start; border: 1px solid var(--jv-linha); border-radius: 10px; padding: 10px 12px; color: #e7fbff; font-size: 14px; }
.jc-topo { display: flex; flex-wrap: wrap; gap: 12px 24px; align-items: baseline; margin-bottom: 14px; }
.jc-total { font: 700 clamp(34px, 7vw, 54px)/1 ui-monospace, SFMono-Regular, Menlo, monospace; color: #e7fbff; font-variant-numeric: tabular-nums; text-shadow: 0 0 24px rgba(94,231,255,.35); }
.jc-grade { display: grid; gap: 14px; grid-template-columns: repeat(auto-fit, minmax(min(100%, 340px), 1fr)); }
.jc-grupo h2 { display: flex; justify-content: space-between; gap: 10px; align-items: baseline; } .jc-grupo h2 span { font: 700 15px ui-monospace, monospace; color: var(--jv-c); white-space: nowrap; }
.jc-ex { display: flex; flex-wrap: wrap; gap: 6px; margin: 0; padding: 0; list-style: none; }
.jc-ex a { display: inline-flex; align-items: center; min-height: 44px; padding: 8px 12px; border-radius: 999px; border: 1px solid var(--jv-linha); color: #e7fbff; text-decoration: none; font-size: 13px; background: rgba(94,231,255,.05); }
.jc-ex a:hover { border-color: var(--jv-c); } .jc-ex a:focus-visible { outline: 3px solid var(--jv-c); outline-offset: 2px; }
.jc-det summary { cursor: pointer; color: #bfeeff; min-height: 44px; display: flex; align-items: center; } .jc-det ul { columns: 2 260px; color: #a9c7d6; font-size: 14px; padding-left: 18px; }
.jv-lista small { color: #8fb3c4; display: block; } .jv-lista form { flex: none; } .jv-lista .btn-sm { min-height: 44px; padding: 8px 14px; font-size: 13px; }
.jv-radar li > div { min-width: 0; } .jv-radar strong { white-space: normal; overflow-wrap: anywhere; }
.jv-dois { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 16px; }
</style>
</head>
<body>
<div class="layout">
<?php include '_sidebar.php'; ?>
<main class="content jv">
    <div class="page-header"><div><h1><?= e($p['nome']) ?></h1>
        <p class="subtitulo">Seu assistente: responde na hora pelos dados da plataforma e só usa IA quando precisa.</p></div></div>
    <?= flash_render() ?>
    <nav class="jv-abas" aria-label="Seções do assistente">
        <?php $nPend = $pronto ? count(jarvis_acoes_pendentes(100)) : 0; foreach (['conversa' => 'Conversa', 'aprovacoes' => 'Aprovações' . ($nPend ? " ($nPend)" : ''), 'vendas' => 'Vendas', 'dinheiro' => 'Dinheiro', 'radar' => 'Radar de tendências', 'roteiros' => 'Roteiros', 'resultados' => 'Resultados', 'concorrentes' => 'Concorrentes', 'memoria' => 'Memória e histórico', 'comandos' => 'Comandos', 'ajustes' => 'Ajustes'] as $k => $rot): ?><a href="jarvis.php?aba=<?= $k ?>"<?= $k === $aba ? ' aria-current="page"' : '' ?>><?= e($rot) ?></a><?php endforeach; ?><a href="jarvis_painel.php">Painéis</a>
    </nav>
<?php if (!$pronto): ?>
    <div class="vazio-box"><h2>Preparando…</h2><p>O banco está sendo atualizado. Recarregue em alguns segundos.</p></div>
<?php elseif ($aba === 'conversa'): ?>
<?php $jvzChips = ['Como estamos?', 'O que tem para aprovar?', 'Leads quentes', 'Quem cobrar?', 'Como está o dinheiro?', 'Radar de hoje', 'Clientes em risco', 'Ajuda'];
    $jvzStatus = $iaOk ? 'IA disponível · ' . jarvis_uso_hoje() . '/' . (int)$p['limite_ia_dia'] . ' hoje' : 'IA em pausa · comandos sem IA ativos';
    include __DIR__ . '/../includes/jarvis_palco.php'; ?>
<?php elseif ($aba === 'aprovacoes'): $pend = jarvis_acoes_pendentes(50); $feitas = jarvis_acoes_feitas(20); $stRot = ['executada' => 'Enviada', 'manual' => 'Link pronto', 'recusada' => 'Recusada', 'erro' => 'Falhou', 'executando' => 'Enviando…', 'expirada' => 'Expirou']; ?>
    <div class="jv-dois">
    <section class="jv-bloco">
        <div style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;align-items:flex-start">
            <div><h2>Esperando o seu ok</h2><p>O <?= e($p['nome']) ?> prepara; nada é enviado sem você aprovar. Dá para editar a mensagem antes. Hoje: <?= jarvis_envios_hoje() ?>/<?= JARVIS_ENVIOS_DIA ?> envios.</p></div>
            <form method="post"><?= csrf_campo() ?><input type="hidden" name="acao" value="acoes_gerar"><button class="btn btn-sm btn-ghost" type="submit">Procurar agora</button></form>
        </div>
        <?php if (!$pend): ?><p>Nada esperando agora. 👌</p><?php else:
            $porTipo = []; foreach ($pend as $a) if ($a['tipo'] !== 'fechar') $porTipo[$a['tipo']] = ($porTipo[$a['tipo']] ?? 0) + 1; ?>
        <form method="post" id="jvLote" class="jv-lote"><?= csrf_campo() ?><input type="hidden" name="acao" value="acoes_lote">
            <fieldset style="border:1px solid var(--jv-linha);border-radius:12px;padding:10px 12px;margin:0 0 12px;display:grid;gap:8px">
                <legend style="padding:0 6px;color:#e7fbff;font-weight:600">Decidir em lote</legend>
                <div style="display:flex;gap:6px;flex-wrap:wrap" role="group" aria-label="Marcar por tipo">
                    <?php foreach ($porTipo as $tp => $n): ?><button class="btn btn-sm btn-ghost js-marcar-tipo" type="button" data-tipo="<?= e($tp) ?>"><?= e(JARVIS_ACOES_TIPOS[$tp] ?? $tp) ?> (<?= (int)$n ?>)</button><?php endforeach; ?>
                    <button class="btn btn-sm btn-ghost js-marcar-tipo" type="button" data-tipo="">Desmarcar todas</button>
                </div>
                <p style="margin:0;color:#8fb3c4;font-size:13px"><span id="jvLoteN" aria-live="polite">0 marcada(s)</span>. Envia com a mensagem sugerida, até 50 por vez e dentro do limite de <?= JARVIS_ENVIOS_DIA ?> por dia. "Fechar" é sempre um por um.</p>
                <div style="display:flex;gap:8px;flex-wrap:wrap"><button class="btn btn-sm" type="submit" name="op" value="aprovar">Aprovar marcadas</button>
                    <button class="btn btn-sm btn-perigo" type="submit" name="op" value="recusar">Recusar marcadas</button></div>
            </fieldset>
        </form>
        <div style="display:grid;gap:10px">
        <?php foreach ($pend as $a): ?>
            <article id="a<?= (int)$a['id'] ?>" style="border:1px solid var(--jv-linha);border-radius:12px;padding:12px;display:grid;gap:8px">
                <label style="display:flex;gap:8px;align-items:center;min-height:44px;color:#bcd3e0;font-size:14px;cursor:pointer"><input type="checkbox" name="ids[]" value="<?= (int)$a['id'] ?>" form="jvLote" data-tipo="<?= e($a['tipo']) ?>" style="width:22px;height:22px"<?= in_array($a['tipo'], ['fechar', 'eng_site'], true) ? ' disabled' : '' ?>> <?= $a['tipo'] === 'fechar' ? 'Decida esta sozinha (fechar)' : ($a['tipo'] === 'eng_site' ? 'Decida esta sozinha (troca o site)' : 'Marcar para o lote') ?></label>
                <div style="color:#e7fbff;font-weight:600"><?= e(JARVIS_ACOES_TIPOS[$a['tipo']] ?? $a['tipo']) ?> · <?= e($a['titulo']) ?>
                    <small style="display:block;color:#8fb3c4;font-weight:400">Para: <?= e($a['alvo_nome']) ?><?= $a['telefone'] ? ' · WhatsApp ' . e(substr($a['telefone'], 0, 4) . '…' . substr($a['telefone'], -4)) : '' ?><?= $a['link'] ? ' · <a style="color:#bfeeff" href="' . e(jarvis_link_seguro($a['link'])) . '">' . ($a['tipo'] === 'eng_site' ? 'ver a prévia (celular e computador)' : 'ver no painel') . '</a>' : '' ?></small>
                    <?php if ($a['tipo'] === 'eng_msg' && str_starts_with((string)$a['resultado'], 'Esperando você:')): ?><small style="display:block;color:#ffd58a;font-weight:400">Não saiu sozinha: <?= e(mb_substr((string)$a['resultado'], 16)) ?></small><?php endif; ?></div>
                <form method="post" style="display:grid;gap:8px"><?= csrf_campo() ?><input type="hidden" name="acao" value="acao_aprovar"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
                    <label class="sr-only" for="msg<?= (int)$a['id'] ?>">Mensagem</label>
                    <textarea id="msg<?= (int)$a['id'] ?>" name="mensagem" rows="4" maxlength="1500" style="background:#0b1226;color:#eef4ff;border:1px solid var(--jv-linha);border-radius:10px;padding:10px;font:inherit;font-size:14px"><?= e($a['mensagem']) ?></textarea>
                    <div style="display:flex;gap:8px;flex-wrap:wrap"><button class="btn btn-sm" type="submit"><?= $a['tipo'] === 'eng_site' ? 'Aprovar e colocar no ar' : ($a['tipo'] === 'eng_dica' ? 'Aprovar' : 'Aprovar e enviar') ?></button>
                        <button class="btn btn-sm btn-perigo" type="submit" formaction="jarvis.php" name="acao" value="acao_recusar" formnovalidate>Recusar</button></div>
                </form>
            </article>
        <?php endforeach; ?>
        </div><?php endif; ?>
    </section>
    <section class="jv-bloco"><h2>Decididas</h2><p>As últimas ações aprovadas ou recusadas.</p>
        <?php if (!$feitas): ?><p>Nenhuma ainda.</p><?php else: ?><ul class="jv-lista"><?php foreach ($feitas as $a): $wa = (string)$a['resultado']; ?>
            <li><div><?= e($a['titulo']) ?><small><?= e($stRot[$a['status']] ?? $a['status']) ?> · <?= $a['decidido_em'] ? e(date('d/m H:i', strtotime($a['decidido_em']))) : '' ?><?= $a['status'] === 'erro' ? ' · ' . e($wa) : '' ?></small></div>
            <?php if ($a['status'] === 'manual' && str_starts_with($wa, 'https://wa.me/')): ?><a class="btn btn-sm" href="<?= e($wa) ?>" target="_blank" rel="noopener noreferrer">Abrir no WhatsApp</a><?php endif; ?></li>
        <?php endforeach; ?></ul><?php endif; ?>
    </section>
    </div>
<?php elseif ($aba === 'radar'): $filtro = (string)($_GET['nicho'] ?? ''); $tr = jarvis_radar_hoje(80, $filtro); $nomesNichos = array_column(jarvis_nichos(), 'nome'); $fonteRot = ['trends' => 'Google Trends', 'noticias' => 'Google Notícias', 'hn' => 'Hacker News', 'youtube' => 'Em alta no YouTube', 'formato' => 'Formato que viraliza']; ?>
    <section class="jv-bloco">
        <div style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;align-items:flex-start">
            <div><h2>Radar de tendências virais</h2><p>Ideias de vídeo de tecnologia com chance de viralizar com o público geral, não notícia de bastidor. O número é o potencial viral (público amplo, curiosidade, medo, utilidade, surpresa, o que já está em alta). Sem IA. Última coleta: <?= e(get_config('jarvis_radar_ultima', '') ?: 'nunca') ?><?= $p['radar'] ? ' · resumo automático às ' . e($p['radar_hora']) : ' · resumo automático desligado' ?>.</p></div>
            <button class="btn" type="button" id="jvRadarAtualizar">Atualizar agora</button>
        </div>
        <nav class="jv-abas" aria-label="Filtrar por nicho" style="margin:8px 0 14px">
            <a href="jarvis.php?aba=radar"<?= $filtro === '' ? ' aria-current="page"' : '' ?>>Tudo</a>
            <?php foreach ($nomesNichos as $nn): ?><a href="jarvis.php?aba=radar&amp;nicho=<?= e(rawurlencode($nn)) ?>"<?= $filtro === $nn ? ' aria-current="page"' : '' ?>><?= e($nn) ?></a><?php endforeach; ?>
        </nav>
        <p id="jvRadarMsg" aria-live="polite" style="min-height:1.2em"></p>
        <?php if (!$tr): ?><p>Nenhuma tendência coletada ainda. Toque em "Atualizar agora".</p><?php else: ?>
        <ul class="jv-lista jv-radar">
        <?php foreach ($tr as $t): ?>
            <li><div><strong><?= preg_match('#^https?://#i', (string)$t['link']) ? '<a href="' . e($t['link']) . '" target="_blank" rel="noopener noreferrer" style="color:#e7fbff">' . e($t['titulo']) . '</a>' : e($t['titulo']) ?></strong>
                <small><?= e($fonteRot[$t['fonte']] ?? $t['fonte']) ?> · <?= e($t['regiao'] === 'BR' ? 'Brasil' : 'Mundo') ?><?= $t['nicho'] ? ' · ' . e($t['nicho']) : '' ?><?= $t['volume'] ? ' · volume ' . e(number_format((int)$t['volume'], 0, ',', '.')) : '' ?></small>
                <?php if ($t['ideia']): ?><small style="color:#bfeeff;margin-top:4px;white-space:pre-line">🎬 <?= e($t['ideia']) ?></small><?php endif; ?>
                <a class="btn btn-sm btn-ghost" style="margin-top:8px;display:inline-flex" href="jarvis.php?aba=roteiros&amp;trend=<?= (int)$t['id'] ?>&amp;tema=<?= e(rawurlencode(jr_angulo($t['ideia'], $t['titulo']))) ?>#novo">Criar roteiro deste vídeo</a></div>
                <span class="jv-pontos" title="Potencial viral" style="font:700 14px ui-monospace,monospace;color:var(--jv-c);white-space:nowrap"><?= (int)$t['pontos'] ?></span></li>
        <?php endforeach; ?>
        </ul><?php endif; ?>
    </section>
<?php elseif ($aba === 'roteiros'): $lista = jarvis_roteiros(30); $temaPre = mb_substr(trim((string)($_GET['tema'] ?? '')), 0, 160); $trendPre = (int)($_GET['trend'] ?? 0); $statusRot = ['rascunho' => 'Aguardando você', 'aprovado' => 'Aprovado · no plano', 'recusado' => 'Recusado']; ?>
    <div class="jv-dois">
    <section class="jv-bloco" id="novo"><h2>Novo roteiro</h2><p>Por modelo (sem IA, na hora) ou com IA se estiver disponível. Você aprova e ele entra pronto no plano de marketing.</p>
        <form method="post" class="jv-form"><?= csrf_campo() ?><input type="hidden" name="acao" value="roteiro_criar"><input type="hidden" name="trend_id" value="<?= $trendPre ?>">
            <label>Tema<input type="text" name="tema" maxlength="160" required value="<?= e($temaPre) ?>" placeholder="Ex.: agendamento online para barbearias"></label>
            <span style="font-size:13px;color:#a9c7d6">Formato</span>
            <div class="jv-opcoes"><?php $fPref = jarvis_aprendizado()['formato_preferido'] ?: 'reels'; foreach (JARVIS_FORMATOS as $k => $r): ?><label><span><input type="radio" name="formato" value="<?= $k ?>"<?= $k === $fPref ? ' checked' : '' ?>> <?= e($r) ?><?= $k === $fPref && $fPref !== 'reels' ? ' (o que você mais aprova)' : '' ?></span></label><?php endforeach; ?></div>
            <span style="font-size:13px;color:#a9c7d6">Duração (Reels/TikTok)</span>
            <div class="jv-opcoes"><?php foreach (JARVIS_DURACOES as $k => $r): ?><label><span><input type="radio" name="duracao" value="<?= $k ?>"<?= $k === '30-60' ? ' checked' : '' ?>> <?= e($r) ?></span></label><?php endforeach; ?></div>
            <label class="jv-check"><input type="checkbox" name="usar_ia" value="1"<?= jarvis_ia_disponivel() ? ' checked' : ' disabled' ?>> Usar IA <?= jarvis_ia_disponivel() ? '(gasta 1 do limite de hoje)' : '(desligada ou limite de hoje acabou — vai por modelo)' ?></label>
            <button class="btn" type="submit">Criar roteiro</button>
        </form>
    </section>
    <section class="jv-bloco"><h2>Roteiros</h2><p>Os mais recentes primeiro.</p>
        <?php if (!$lista): ?><p>Nenhum roteiro ainda. Crie um aqui ou peça na conversa: "roteiro de reels sobre …".</p><?php else: ?>
        <div style="display:grid;gap:10px">
        <?php foreach ($lista as $r): $txt = jarvis_roteiro_texto($r); ?>
            <details class="jv-rot" id="r<?= (int)$r['id'] ?>" style="border:1px solid var(--jv-linha);border-radius:12px;padding:12px"<?= $r['status'] === 'rascunho' && $r === $lista[0] ? ' open' : '' ?>>
                <summary style="cursor:pointer;color:#e7fbff;font-weight:600">#<?= (int)$r['id'] ?> · <?= e(JARVIS_FORMATOS[$r['formato']] ?? $r['formato']) ?> · <?= e(mb_strimwidth($r['tema'], 0, 70, '…')) ?>
                    <small style="display:block;color:#8fb3c4;font-weight:400"><?= e($statusRot[$r['status']] ?? $r['status']) ?> · <?= $r['fonte'] === 'ia' ? 'com IA' : 'por modelo' ?> · <?= e(date('d/m H:i', strtotime($r['criado_em']))) ?></small></summary>
                <pre class="jv-rot-txt" style="white-space:pre-wrap;color:#e7fbff;font:14px/1.55 system-ui,sans-serif;margin:10px 0"><?= e($txt) ?></pre>
                <div style="display:flex;gap:8px;flex-wrap:wrap">
                    <?php if ($r['formato'] !== 'carrossel'): ?><a class="btn btn-sm" href="teleprompter.php?id=<?= (int)$r['id'] ?>">Abrir no teleprompter</a><?php endif; ?>
                    <button class="btn btn-sm btn-ghost js-copiar-rot" type="button">Copiar</button>
                    <?php if ($r['status'] === 'rascunho'): ?>
                    <form method="post"><?= csrf_campo() ?><input type="hidden" name="acao" value="roteiro_aprovar"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn btn-sm" type="submit">Aprovar e pôr no plano</button></form>
                    <?php if (jarvis_ia_disponivel()): ?><form method="post"><?= csrf_campo() ?><input type="hidden" name="acao" value="roteiro_melhorar"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn btn-sm btn-ghost" type="submit">Melhorar com IA</button></form><?php endif; ?>
                    <form method="post"><?= csrf_campo() ?><input type="hidden" name="acao" value="roteiro_recusar"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn btn-sm btn-perigo" type="submit">Recusar</button></form>
                    <?php elseif ($r['status'] === 'aprovado'): ?><a class="btn btn-sm btn-ghost" href="marketing.php">Ver no Marketing</a><?php endif; ?>
                </div>
            </details>
        <?php endforeach; ?>
        </div><?php endif; ?>
    </section>
    </div>
<?php elseif ($aba === 'resultados'): $rr = jarvis_resumo_resultados(30); $plc = jarvis_placar(20); $vd = $rr['vendas']; $ap = $rr['aprendizado']; ?>
    <div class="jv-dois">
    <section class="jv-bloco"><h2>Relatório da semana</h2><p>Também chega no domingo, no horário do radar<?= $p['relatorio'] ? '' : ' (desligado em Ajustes)' ?>.</p>
        <pre style="white-space:pre-wrap;color:#e7fbff;font:14px/1.55 system-ui,sans-serif;margin:0"><?= e(jarvis_relatorio_texto(7)) ?></pre></section>
    <section class="jv-bloco"><h2>Vendas que o <?= e($p['nome']) ?> ajudou (90 dias)</h2>
        <div class="jv-hud" style="grid-template-columns:repeat(2,minmax(0,1fr))">
            <div><small>Leads chamados</small><strong><?= (int)$vd['leads_chamados'] ?></strong><span>aprovados por você</span></div>
            <div><small>Viraram cliente</small><strong><?= count($vd['clientes']) ?></strong><span><?= e(implode(', ', array_slice($vd['clientes'], 0, 2))) ?: '—' ?></span></div>
            <div><small>Cobranças enviadas</small><strong><?= (int)$vd['cobrancas_enviadas'] ?></strong><span>lembretes</span></div>
            <div><small>Recuperado</small><strong><?= e(intel_dinheiro($vd['recuperado'])) ?></strong><span><?= (int)$vd['cobrancas_pagas'] ?> paga(s) depois</span></div>
        </div>
        <h2 style="margin-top:16px">O que eu aprendi</h2>
        <?php if (!$ap['nichos'] && !$ap['formatos']): ?><p>Ainda nada: aprove ou recuse roteiros e eu aprendo o que você prefere.</p><?php else: ?>
        <ul class="jv-lista"><?php foreach ($ap['nichos'] as $nn => $v): ?><li><div><?= e($nn) ?><small>nicho · <?= $v > 0 ? 'sobe ' . e((string)jarvis_aprendizado_bonus($nn)) . ' pontos no radar' : 'desce ' . e((string)abs(jarvis_aprendizado_bonus($nn))) . ' pontos no radar' ?></small></div><strong style="color:var(--jv-c)"><?= $v > 0 ? '+' . $v : $v ?></strong></li><?php endforeach; ?>
        <?php foreach ($ap['formatos'] as $ff => $v): ?><li><div><?= e(JARVIS_FORMATOS[$ff] ?? $ff) ?><small>formato</small></div><strong style="color:var(--jv-c)"><?= $v > 0 ? '+' . $v : $v ?></strong></li><?php endforeach; ?></ul><?php endif; ?>
    </section>
    </div>
    <section class="jv-bloco" style="margin-top:16px"><h2>Placar das trends</h2><p>Da tendência ao resultado: roteiro, post no plano e desempenho real no Instagram (quando a conta está conectada).</p>
        <?php if (!$plc): ?><p>Nenhum roteiro ainda.</p><?php else: ?><div class="cm-rolar" style="overflow-x:auto;position:relative"><table style="width:100%;border-collapse:collapse;font-size:14px;color:#e7fbff">
            <thead><tr><th scope="col" style="text-align:left;padding:8px;color:#a9c7d6">Roteiro</th><th scope="col" style="text-align:left;padding:8px;color:#a9c7d6">Origem</th><th scope="col" style="text-align:left;padding:8px;color:#a9c7d6">Situação</th><th scope="col" style="text-align:left;padding:8px;color:#a9c7d6">Resultado</th></tr></thead><tbody>
            <?php foreach ($plc as $x): $met = json_decode((string)$x['metricas'], true) ?: []; ?>
                <tr style="border-top:1px solid var(--jv-linha)"><td style="padding:8px"><?= e(mb_strimwidth($x['tema'], 0, 60, '…')) ?><small style="display:block;color:#8fb3c4"><?= e(JARVIS_FORMATOS[$x['formato']] ?? $x['formato']) ?></small></td>
                <td style="padding:8px"><?= $x['trend_fonte'] ? 'Radar' . ($x['nicho'] ? ' · ' . e($x['nicho']) : '') : 'Pedido seu' ?></td>
                <td style="padding:8px"><?= e(['rascunho' => 'Aguardando', 'aprovado' => 'Aprovado', 'recusado' => 'Recusado'][$x['status']] ?? $x['status']) ?><?= $x['post_data'] ? '<small style="display:block;color:#8fb3c4">post ' . e(date('d/m', strtotime($x['post_data']))) . ' · ' . e($x['post_status']) . '</small>' : '' ?></td>
                <td style="padding:8px"><?= $x['nota_real'] !== null ? 'nota ' . e(number_format((float)$x['nota_real'], 1, ',', '')) . (!empty($met['reach']) ? ' · alcance ' . e(number_format((int)$met['reach'], 0, ',', '.')) : '') : '—' ?></td></tr>
            <?php endforeach; ?></tbody></table></div><?php endif; ?>
    </section>
<?php elseif ($aba === 'vendas'): $fu = jv_funil(30); $pv = jv_previsao_mes(); $mh = jv_melhor_horario(); $ld = jv_lista_do_dia(10); $sm = jv_sumiram(10);
    $cvN = jv_conversao_por('nicho', 180, 8); $cvC = jv_conversao_por('cidade', 180, 8); $sim = isset($_GET['preco']) ? jv_simular_preco((float)str_replace(',', '.', (string)$_GET['preco']), (float)($_GET['desc'] ?? 0), 12) : null;
    $pct = fn($v) => $v === null ? '—' : str_replace('.', ',', (string)$v) . '%'; ?>
    <div class="jv-hud" style="margin-bottom:16px">
        <div><small>Vendas este mês</small><strong><?= (int)$pv['fechados'] ?></strong><span><?= $pv['meta'] ? 'meta ' . (int)$pv['meta'] . ($pv['falta_por_dia'] ? ' · faltam ' . e(str_replace('.', ',', (string)$pv['falta_por_dia'])) . '/dia' : ' · batida 🎉') : 'defina a meta abaixo' ?></span></div>
        <div><small>Previsão do mês</small><strong><?= (int)$pv['previsto'] ?></strong><span><?= $pv['recorrente_novo'] > 0 ? '≈ ' . e(intel_dinheiro($pv['recorrente_novo'])) . '/mês a mais' : 'pelo ritmo e pelos leads quentes' ?></span></div>
        <div><small>Leads quentes</small><strong><?= (int)$pv['quentes'] ?></strong><span>conversão histórica <?= e($pct($pv['taxa'])) ?></span></div>
        <div><small>Melhor horário</small><strong style="font-size:18px"><?= $mh['ok'] ? e(implode(', ', $mh['horas'])) : '9h–11h' ?></strong><span><?= $mh['ok'] ? e(implode(' e ', $mh['dias'])) : 'padrão até ter 5 respostas' ?></span></div>
    </div>
    <div class="jv-dois">
    <section class="jv-bloco" aria-labelledby="t-funil"><h2 id="t-funil">Funil (30 dias)</h2><p>Do lead encontrado ao cliente. A porcentagem é sobre a etapa anterior.</p>
        <ol class="jv-funil"><?php foreach ($fu['etapas'] as $et): ?><li><div class="jv-funil-rot"><span><?= e($et['nome']) ?></span><strong><?= (int)$et['n'] ?></strong></div>
            <div class="jv-funil-barra" aria-hidden="true"><i style="width:<?= max(2, min(100, (float)$et['pct_total'])) ?>%"></i></div><small><?= $et['pct_etapa'] === null ? 'topo do funil' : ($et['pct_etapa'] > 100 ? 'mais que a etapa anterior (inclui leads de antes)' : e($pct($et['pct_etapa'])) . ' da etapa anterior') ?></small></li><?php endforeach; ?></ol>
        <p style="margin-top:10px;font-size:13px"><?= e($mh['texto']) ?></p></section>
    <section class="jv-bloco" aria-labelledby="t-lista"><h2 id="t-lista">Lista do dia</h2><p>Os melhores leads ainda não chamados. "Preparar" coloca a 1ª mensagem da sua cadência na fila de aprovação<?= get_config('prosp_auto', '0') === '1' ? ' (o piloto automático está ligado e também chama esses leads)' : '' ?>.</p>
        <?php if (!$ld): ?><p>Nenhum lead novo com WhatsApp. Diga ao <?= e($p['nome']) ?>: "caçar barbearias em Jundiaí".</p><?php else: ?>
        <ul class="jv-lista"><?php foreach ($ld as $l): ?><li><div><?= e($l['nome']) ?><small><?= e(trim(($l['categoria'] ?: '') . ($l['cidade'] ? ' · ' . $l['cidade'] : ''), ' ·')) ?> · chance <?= (int)max((int)$l['score_ia'], (int)$l['pontuacao']) ?>/100<?= $l['nota'] ? ' · nota ' . e(str_replace('.', ',', (string)$l['nota'])) : '' ?></small></div>
            <form method="post"><?= csrf_campo() ?><input type="hidden" name="acao" value="venda_preparar"><input type="hidden" name="id" value="<?= (int)$l['id'] ?>"><button class="btn btn-sm" type="submit">Preparar</button></form></li><?php endforeach; ?></ul><?php endif; ?>
    </section>
    </div>
    <div class="jv-dois" style="margin-top:16px">
    <section class="jv-bloco" aria-labelledby="t-sumiu"><h2 id="t-sumiu">Quem sumiu</h2><p>Chamados há mais de 7 dias sem resposta. <?= get_config('prosp_auto', '0') === '1' ? 'O piloto automático cuida do follow-up.' : 'Os follow-ups vencidos aparecem sozinhos na aba Aprovações (a cada hora).' ?></p>
        <?php if (!$sm): ?><p>Ninguém sumiu.</p><?php else: ?><ul class="jv-lista"><?php foreach ($sm as $r): ?><li><div><?= e($r['nome']) ?><small>contato <?= (int)$r['passo'] ?>/3 em <?= e(date('d/m', strtotime((string)$r['ultimo_envio_em']))) ?><?= $r['previa_aberta_em'] ? ' · abriu a prévia' : '' ?></small></div>
            <?php if ((int)$r['passo'] < 3): ?><form method="post"><?= csrf_campo() ?><input type="hidden" name="acao" value="venda_preparar"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn btn-sm btn-ghost" type="submit">Follow-up</button></form><?php endif; ?></li><?php endforeach; ?></ul><?php endif; ?></section>
    <section class="jv-bloco" aria-labelledby="t-sim"><h2 id="t-sim">Simulador de preço</h2>
        <form method="get" class="jv-form" style="grid-template-columns:1fr 1fr auto;align-items:end"><input type="hidden" name="aba" value="vendas">
            <label>Preço por mês (R$)<input type="number" name="preco" min="1" max="100000" step="0.01" required value="<?= e($_GET['preco'] ?? '') ?>"></label>
            <label>Desconto (%)<input type="number" name="desc" min="0" max="90" step="1" value="<?= e($_GET['desc'] ?? '0') ?>"></label>
            <button class="btn" type="submit">Simular</button></form>
        <?php if ($sim): ?><ul class="jv-lista" style="margin-top:12px" aria-live="polite">
            <li><div>Fica por mês<small><?= $sim['desconto'] ? e(str_replace('.', ',', (string)$sim['desconto'])) . '% de desconto' : 'sem desconto' ?></small></div><strong><?= e(intel_dinheiro($sim['final'])) ?></strong></li>
            <li><div>Em 12 meses<small><?= $sim['perda'] > 0 ? 'você abre mão de ' . e(intel_dinheiro($sim['perda'])) : 'valor cheio' ?></small></div><strong><?= e(intel_dinheiro($sim['total'])) ?></strong></li>
            <li><div>Anual à vista (15% off)<small>oferta para renovação</small></div><strong><?= e(intel_dinheiro($sim['anual_vista'])) ?></strong></li>
            <?php if ($sim['abaixo_minimo']): ?><li><div>⚠ Abaixo do seu preço mínimo<small>mínimo: <?= e(intel_dinheiro($sim['minimo'])) ?></small></div></li><?php endif; ?></ul><?php endif; ?></section>
    </div>
    <div class="jv-dois" style="margin-top:16px">
    <?php foreach (['Conversão por nicho (180 dias)' => $cvN, 'Conversão por cidade (180 dias)' => $cvC] as $tit => $cv): ?>
    <section class="jv-bloco"><h2><?= e($tit) ?></h2><?php if (!$cv): ?><p>Ainda sem leads.</p><?php else: ?>
        <div style="overflow-x:auto;position:relative"><table style="width:100%;border-collapse:collapse;font-size:14px;color:#e7fbff">
        <thead><tr><th scope="col" style="text-align:left;padding:6px;color:#a9c7d6">Grupo</th><th scope="col" style="text-align:right;padding:6px;color:#a9c7d6">Leads</th><th scope="col" style="text-align:right;padding:6px;color:#a9c7d6">Responde</th><th scope="col" style="text-align:right;padding:6px;color:#a9c7d6">Fecha</th></tr></thead><tbody>
        <?php foreach ($cv as $r): ?><tr style="border-top:1px solid var(--jv-linha)"><td style="padding:6px"><?= e(mb_strimwidth($r['grupo'], 0, 40, '…')) ?></td><td style="padding:6px;text-align:right"><?= (int)$r['leads'] ?></td><td style="padding:6px;text-align:right"><?= e($pct($r['taxa_resposta'])) ?></td><td style="padding:6px;text-align:right"><?= (int)$r['clientes'] ?> · <?= e($pct($r['taxa_cliente'])) ?></td></tr><?php endforeach; ?>
        </tbody></table></div><?php endif; ?></section>
    <?php endforeach; ?>
    </div>
    <section class="jv-bloco" style="margin-top:16px" aria-labelledby="t-vcfg"><h2 id="t-vcfg">Meta, preço mínimo e termos do serviço</h2>
        <p>Os termos aparecem em toda proposta e viram o contrato no aceite (fica gravado quem aceitou, quando e uma cópia dos termos). Use {valor}, {plano} e {ciclo}.</p>
        <form method="post" class="jv-form" style="max-width:none"><?= csrf_campo() ?><input type="hidden" name="acao" value="vendas_config">
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px">
            <label>Meta de vendas do mês<input type="number" name="meta" min="0" max="10000" value="<?= (int)get_config('jarvis_meta_vendas', '0') ?>"></label>
            <label>Preço mínimo por mês (R$, nunca abaixo de R$ 100)<input type="number" name="preco_minimo" min="100" step="0.01" value="<?= e((float)get_config('jarvis_preco_minimo', '0') ?: '') ?>"></label></div>
            <label>Termos do serviço<textarea name="termos" rows="8" maxlength="6000"><?= e(trim((string)get_config('com_termos', '')) ?: com_termos_padrao()) ?></textarea></label>
            <button class="btn" type="submit">Salvar</button></form></section>
<?php elseif ($aba === 'dinheiro'): $rd = jd_resumo(); $se = jd_serie(6); $p3 = jd_previsao_3m(); $lc = jd_lucro_clientes(); $pl = jd_planos_lucro();
    $pnN = jd_preco_por('nicho', 8); $pnC = jd_preco_por('cidade', 8); $ab = jd_abaixo_tabela(15); $dm = jd_despesas_mes(30); $cf = jd_custos_fixos();
    $rj = isset($_GET['reajuste']) && $_GET['reajuste'] !== '' ? jd_simular_reajuste($_GET['reajuste']) : null;
    $maxS = max(1, ...array_map(fn($x) => max($x['receita'], $x['despesa']), $se ?: [['receita' => 1, 'despesa' => 0]]));
    $pctTxt = fn($v) => ($v >= 0 ? '+' : '') . str_replace('.', ',', (string)$v) . '%';
    $th = 'style="text-align:left;padding:6px;color:#a9c7d6"'; $thr = 'style="text-align:right;padding:6px;color:#a9c7d6"'; $tr = 'style="border-top:1px solid var(--jv-linha)"'; $td = 'style="padding:6px"'; $tdr = 'style="padding:6px;text-align:right;font-variant-numeric:tabular-nums"'; ?>
    <?php if ($rd['queda']): ?><div class="jv-alerta" role="status">📉 A receita do mês está <?= e(str_replace('.', ',', (string)abs($rd['variacao']))) ?>% abaixo do mesmo período do mês passado. Confira os atrasados na aba Aprovações.</div><?php endif; ?>
    <div class="jv-hud jv-hud4" style="margin-bottom:16px">
        <div><small>Entrou na semana</small><strong><?= e(jd_real($rd['semana'])) ?></strong><span>a receber em 7 dias: <?= e(jd_real($rd['receber_semana'])) ?></span></div>
        <div><small>Entrou no mês</small><strong><?= e(jd_real($rd['mes'])) ?></strong><span><?= $rd['variacao'] === null ? 'mês passado: ' . e(jd_real($rd['mes_passado'])) : e($pctTxt($rd['variacao'])) . ' vs. mesmo período' ?></span></div>
        <div><small>Despesas do mês</small><strong><?= e(jd_real($rd['despesa_mes'])) ?></strong><span>a receber no mês: <?= e(jd_real($rd['receber_mes'])) ?></span></div>
        <div><small>Lucro do mês</small><strong<?= $rd['lucro_mes'] < 0 ? ' style="color:#fca5a5"' : '' ?>><?= e(jd_real($rd['lucro_mes'])) ?></strong><span>atrasado: <?= e(jd_real($rd['atrasado'])) ?> (<?= (int)$rd['atrasadas'] ?>)</span></div>
    </div>
    <?php $fn = jd_funil(); $cobTxt = fn($d) => $d ? 'dados desde ' . $d : 'sem registro ainda'; ?>
    <section class="jv-bloco" aria-labelledby="t-funil" style="margin-bottom:16px"><h2 id="t-funil">Funil do dinheiro neste mês</h2>
        <p>Cobrança emitida não é dinheiro recebido: só conta como recebido o pagamento confirmado pelo Mercado Pago (ou baixa manual sua) e não estornado.</p>
        <table style="width:100%;border-collapse:collapse"><thead><tr><th <?= $th ?>>Etapa</th><th <?= $thr ?>>Qtd.</th><th <?= $thr ?>>Valor</th><th <?= $th ?>>Cobertura</th></tr></thead><tbody>
        <?php foreach ([['Proposto', $fn['proposto'], $fn['cobertura']['proposto']], ['Contratado (proposta aceita)', $fn['contratado'], $fn['cobertura']['proposto']], ['Cobrado (emitido)', $fn['cobrado'], $fn['cobertura']['cobrado']], ['Recebido (confirmado)', $fn['recebido'], $fn['cobertura']['recebido']], ['Estornado', $fn['estornado'], $fn['cobertura']['eventos_mp']]] as [$rot, $x, $cob]): ?>
            <tr <?= $tr ?>><td <?= $td ?>><?= e($rot) ?></td><td <?= $tdr ?>><?= (int)$x['n'] ?></td><td <?= $tdr ?>><?= e(jd_real($x['valor'])) ?></td><td <?= $td ?>><small><?= e($cobTxt($cob)) ?></small></td></tr>
        <?php endforeach; ?>
            <tr <?= $tr ?>><td <?= $td ?>>MRR (clientes ativos × plano)</td><td <?= $tdr ?>><?= (int)$fn['mrr']['clientes'] ?></td><td <?= $tdr ?>><?= e(jd_real($fn['mrr']['valor'])) ?></td><td <?= $td ?>><small>valor de tabela do plano, não é recebimento</small></td></tr>
            <tr <?= $tr ?>><td <?= $td ?>>Despesas</td><td <?= $tdr ?>>—</td><td <?= $tdr ?>><?= e(jd_real($fn['despesas'])) ?></td><td <?= $td ?>><small><?= e($cobTxt($fn['cobertura']['despesas'])) ?></small></td></tr>
            <tr <?= $tr ?>><td <?= $td ?>><strong>Margem (recebido − despesas)</strong></td><td <?= $tdr ?>><?= $fn['margem_pct'] === null ? '—' : e(str_replace('.', ',', (string)$fn['margem_pct'])) . '%' ?></td><td <?= $tdr ?>><strong><?= e(jd_real($fn['margem'])) ?></strong></td><td <?= $td ?>></td></tr>
            <tr <?= $tr ?>><td <?= $td ?>>CAC (anúncios ÷ clientes novos)</td><td <?= $tdr ?>>—</td><td <?= $tdr ?>><?= $fn['cac'] === null ? '—' : e(jd_real($fn['cac'])) ?></td><td <?= $td ?>><small><?= $fn['cac'] === null ? 'dados insuficientes: ' . e($fn['cac_motivo']) : '' ?></small></td></tr>
        </tbody></table></section>
    <div class="jv-dois">
    <section class="jv-bloco" aria-labelledby="t-graf"><h2 id="t-graf">Receita, despesa e lucro</h2><p>Últimos 6 meses. Receita = mensalidades pagas; despesas = avulsas + custos fixos.</p>
        <div class="jd-graf" aria-hidden="true"><?php foreach ($se as $x): ?><div class="jd-col"><div class="jd-barras"><i class="jd-r" style="height:<?= round($x['receita'] / $maxS * 100, 1) ?>%"></i><i class="jd-d" style="height:<?= round($x['despesa'] / $maxS * 100, 1) ?>%"></i></div><small><?= e($x['rotulo']) ?></small></div><?php endforeach; ?></div>
        <p class="jd-leg"><span><i class="jd-r"></i>Receita</span><span><i class="jd-d"></i>Despesa</span></p>
        <div class="jd-tab"><table><caption class="sr-only">Receita, despesa e lucro por mês</caption><thead><tr><th scope="col" <?= $th ?>>Mês</th><th scope="col" <?= $thr ?>>Receita</th><th scope="col" <?= $thr ?>>Despesa</th><th scope="col" <?= $thr ?>>Lucro</th></tr></thead><tbody>
        <?php foreach (array_reverse($se) as $x): ?><tr <?= $tr ?>><td <?= $td ?>><?= e($x['rotulo']) ?></td><td <?= $tdr ?>><?= e(jd_real($x['receita'])) ?></td><td <?= $tdr ?>><?= e(jd_real($x['despesa'])) ?></td><td <?= $tdr ?>><?= e(jd_real($x['lucro'])) ?></td></tr><?php endforeach; ?></tbody></table></div></section>
    <section class="jv-bloco" aria-labelledby="t-prev3"><h2 id="t-prev3">Previsão de caixa</h2><p>Pela saúde de cada cliente, pelos leads em negociação e pelo custo mensal (<?= e(jd_real(jd_custo_mensal()['total'])) ?>).</p>
        <ul class="jv-lista"><?php foreach ($p3 as $x): ?><li><div><?= e($x['rotulo']) ?><small>entra ≈ <?= e(jd_real($x['receita'])) ?> · custos <?= e(jd_real($x['custo'])) ?></small></div><strong<?= $x['saldo'] < 0 ? ' style="color:#fca5a5"' : '' ?>><?= e(jd_real($x['saldo'])) ?></strong></li><?php endforeach; ?></ul>
        <?php if ($rd['por_categoria']): ?><h3 class="jd-h3">Despesas do mês por categoria</h3><ul class="jv-lista"><?php foreach ($rd['por_categoria'] as $c => $v): ?><li><div><?= e(JD_CATEGORIAS[$c] ?? $c) ?></div><strong><?= e(jd_real($v)) ?></strong></li><?php endforeach; ?></ul><?php endif; ?></section>
    </div>
    <div class="jv-dois" style="margin-top:16px">
    <section class="jv-bloco" id="despesas" aria-labelledby="t-desp"><h2 id="t-desp">Despesas</h2><p>Também pela conversa: "gastei 50 de anúncio" ou "paguei 29,90 da Hostinger por mês".</p>
        <form method="post" class="jv-form" style="max-width:none"><?= csrf_campo() ?><input type="hidden" name="acao" value="despesa_adicionar">
            <div class="jd-campos"><label>Com o quê<input type="text" name="descricao" maxlength="160" required placeholder="Ex.: anúncio no Instagram"></label>
            <label>Valor (R$)<input type="number" name="valor" min="0.01" step="0.01" max="1000000" required inputmode="decimal"></label>
            <label>Categoria<select name="categoria"><option value="">Descobrir sozinho</option><?php foreach (JD_CATEGORIAS as $k => $rot): ?><option value="<?= e($k) ?>"><?= e($rot) ?></option><?php endforeach; ?></select></label>
            <label>Data<input type="date" name="data" value="<?= e(date('Y-m-d')) ?>"></label></div>
            <label class="jd-check"><input type="checkbox" name="fixa" value="1"> Custo fixo (conta todo mês: hospedagem, banco de dados, domínio…)</label>
            <button class="btn" type="submit">Anotar</button></form>
        <?php if ($cf): ?><h3 class="jd-h3">Custos fixos (todo mês)</h3><ul class="jv-lista"><?php foreach ($cf as $d): ?><li><div><?= e($d['descricao']) ?><small><?= e(JD_CATEGORIAS[$d['categoria']] ?? $d['categoria']) ?> · desde <?= e(date('d/m/Y', strtotime($d['data']))) ?></small></div><strong><?= e(jd_real($d['valor'])) ?></strong>
            <form method="post"><?= csrf_campo() ?><input type="hidden" name="acao" value="despesa_remover"><input type="hidden" name="id" value="<?= (int)$d['id'] ?>"><button class="btn btn-sm btn-ghost" type="submit" aria-label="Desligar o custo fixo <?= e($d['descricao']) ?>">Desligar</button></form></li><?php endforeach; ?></ul><?php endif; ?>
        <h3 class="jd-h3">Avulsas deste mês</h3><?php if (!$dm): ?><p>Nenhuma despesa avulsa neste mês.</p><?php else: ?><ul class="jv-lista"><?php foreach ($dm as $d): ?><li><div><?= e($d['descricao']) ?><small><?= e(JD_CATEGORIAS[$d['categoria']] ?? $d['categoria']) ?> · <?= e(date('d/m', strtotime($d['data']))) ?><?= $d['origem'] !== 'painel' ? ' · pela conversa' : '' ?></small></div><strong><?= e(jd_real($d['valor'])) ?></strong>
            <form method="post"><?= csrf_campo() ?><input type="hidden" name="acao" value="despesa_remover"><input type="hidden" name="id" value="<?= (int)$d['id'] ?>"><button class="btn btn-sm btn-ghost" type="submit" aria-label="Apagar a despesa <?= e($d['descricao']) ?>">Apagar</button></form></li><?php endforeach; ?></ul><?php endif; ?></section>
    <section class="jv-bloco" id="reajuste" aria-labelledby="t-reaj"><h2 id="t-reaj">E se eu subir o preço?</h2><p>Quanto entra a mais e quem pode cancelar, pela saúde de cada cliente.</p>
        <form method="get" class="jv-form" style="grid-template-columns:1fr auto;align-items:end"><input type="hidden" name="aba" value="dinheiro">
            <label>Reajuste (%)<input type="number" name="reajuste" min="-50" max="100" step="0.5" required value="<?= e($_GET['reajuste'] ?? '10') ?>"></label><button class="btn" type="submit">Simular</button></form>
        <?php if ($rj): ?><ul class="jv-lista" style="margin-top:12px" aria-live="polite">
            <li><div>Recorrente hoje<small><?= (int)$rj['clientes'] ?> cliente(s) pagando</small></div><strong><?= e(jd_real($rj['atual'])) ?></strong></li>
            <li><div>Com o reajuste<small>+<?= e(jd_real($rj['ganho'])) ?> por mês se ninguém sair</small></div><strong><?= e(jd_real($rj['novo'])) ?></strong></li>
            <li><div>Perda estimada<small>cancelamentos prováveis</small></div><strong><?= e(jd_real($rj['perda_estimada'])) ?></strong></li>
            <li><div>Saldo por mês<small>comparado a hoje</small></div><strong<?= $rj['saldo'] < 0 ? ' style="color:#fca5a5"' : '' ?>><?= e(($rj['saldo'] >= 0 ? '+' : '') . jd_real($rj['saldo'])) ?></strong></li></ul>
            <?php if ($rj['quem_pode_sair']): ?><h3 class="jd-h3">Quem pode sair</h3><ul class="jv-lista"><?php foreach ($rj['quem_pode_sair'] as $q): ?><li><div><?= e($q['nome']) ?><small>risco <?= e($q['risco']) ?></small></div><strong><?= e(jd_real($q['mensal'])) ?> → <?= e(jd_real($q['novo'])) ?></strong></li><?php endforeach; ?></ul><?php endif; ?><?php endif; ?>
        <h3 class="jd-h3">Pagando abaixo da tabela</h3><?php if (!$ab): ?><p>Todos pagam o valor do plano.</p><?php else: ?><ul class="jv-lista"><?php foreach ($ab as $x): ?><li><div><?= e($x['nome']) ?><small><?= e($x['plano']) ?>: tabela <?= e(jd_real($x['tabela'])) ?></small></div><strong><?= e(jd_real($x['pago'])) ?> <small style="display:inline">(−<?= e(jd_real($x['diferenca'])) ?>)</small></strong></li><?php endforeach; ?></ul><?php endif; ?></section>
    </div>
    <div class="jv-dois" style="margin-top:16px">
    <section class="jv-bloco" aria-labelledby="t-lcli"><h2 id="t-lcli">Lucro por cliente</h2><p>Mensalidade menos o custo dividido entre os <?= count($lc['clientes']) ?> cliente(s) ativos (<?= e(jd_real($lc['rateio'])) ?> cada).</p>
        <?php if (!$lc['clientes']): ?><p>Ainda sem clientes ativos.</p><?php else: ?><div class="jd-tab"><table><caption class="sr-only">Lucro por cliente</caption><thead><tr><th scope="col" <?= $th ?>>Cliente</th><th scope="col" <?= $thr ?>>Paga</th><th scope="col" <?= $thr ?>>Lucro</th></tr></thead><tbody>
        <?php foreach (array_slice($lc['clientes'], 0, 15) as $x): ?><tr <?= $tr ?>><td <?= $td ?>><?= e(mb_strimwidth($x['nome'], 0, 36, '…')) ?><?= $x['risco'] === 'alto' ? ' <small style="color:#fca5a5">· risco</small>' : '' ?></td><td <?= $tdr ?>><?= e(jd_real($x['mensal'])) ?></td><td <?= $tdr ?><?= $x['lucro'] < 0 ? ' class="jd-neg"' : '' ?>><?= e(jd_real($x['lucro'])) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>
    <section class="jv-bloco" aria-labelledby="t-plan"><h2 id="t-plan">Planos que dão mais lucro</h2>
        <?php if (!$pl): ?><p>Nenhum plano ativo.</p><?php else: ?><div class="jd-tab"><table><caption class="sr-only">Lucro por plano</caption><thead><tr><th scope="col" <?= $th ?>>Plano</th><th scope="col" <?= $thr ?>>Clientes</th><th scope="col" <?= $thr ?>>Por mês</th><th scope="col" <?= $thr ?>>Lucro</th></tr></thead><tbody>
        <?php foreach ($pl as $x): ?><tr <?= $tr ?>><td <?= $td ?>><?= e($x['nome']) ?> <small style="color:#8fb3c4"><?= e(jd_real($x['valor'])) ?>/<?= $x['ciclo'] === 'anual' ? 'ano' : 'mês' ?></small></td><td <?= $tdr ?>><?= (int)$x['clientes'] ?></td><td <?= $tdr ?>><?= e(jd_real($x['receita'])) ?></td><td <?= $tdr ?>><?= e(jd_real($x['lucro'])) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>
    </div>
    <div class="jv-dois" style="margin-top:16px">
    <?php foreach (['Preço sugerido por nicho' => $pnN, 'Preço sugerido por cidade' => $pnC] as $tit => $pn): ?>
    <section class="jv-bloco"><h2><?= e($tit) ?></h2><p>Pela média que seus clientes pagam hoje (arredondada, nunca abaixo do seu preço mínimo).</p><?php if (!$pn): ?><p>Ainda sem clientes ativos com plano.</p><?php else: ?>
        <div class="jd-tab"><table><caption class="sr-only"><?= e($tit) ?></caption><thead><tr><th scope="col" <?= $th ?>>Grupo</th><th scope="col" <?= $thr ?>>Clientes</th><th scope="col" <?= $thr ?>>Média</th><th scope="col" <?= $thr ?>>Sugerido</th></tr></thead><tbody>
        <?php foreach ($pn as $x): ?><tr <?= $tr ?>><td <?= $td ?>><?= e(mb_strimwidth($x['grupo'], 0, 36, '…')) ?></td><td <?= $tdr ?>><?= (int)$x['clientes'] ?></td><td <?= $tdr ?>><?= e(jd_real($x['media'])) ?></td><td <?= $tdr ?>><strong><?= e(jd_real($x['sugerido'])) ?></strong></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>
    <?php endforeach; ?>
    </div>
    <section class="jv-bloco" id="dcfg" style="margin-top:16px" aria-labelledby="t-dcfg"><h2 id="t-dcfg">Régua de cobrança e alertas</h2>
        <p>Toda mensalidade em aberto ganha, na aba Aprovações: lembrete 3 dias antes, no dia, cobrança 3 e 7 dias depois e, passado o prazo abaixo, uma proposta de negociação (com o atalho para suspender). Com o Mercado Pago configurado, o link de pagamento vai junto. Nada sai sem você aprovar.</p>
        <form method="post" class="jv-form" style="max-width:none"><?= csrf_campo() ?><input type="hidden" name="acao" value="dinheiro_config">
            <div class="jd-campos"><label>Negociar depois de (dias de atraso)<input type="number" name="dias_negociar" min="8" max="90" value="<?= (int)get_config('jarvis_dias_negociar', '15') ?>"></label>
            <label>Avisar queda de receita acima de (%)<input type="number" name="queda_pct" min="5" max="90" value="<?= (int)get_config('jarvis_queda_pct', '15') ?>"></label></div>
            <button class="btn" type="submit">Salvar</button></form></section>
<?php elseif ($aba === 'concorrentes'): $cl = jc_lista(); ?>
    <div class="jv-dois">
    <section class="jv-bloco"><h2>Acompanhar um concorrente</h2><p>Todo dia, depois do horário do radar, eu abro o site e procuro notícias com o nome dele, e aviso o que mudou (título, seções, preços, texto, notícias). Sem IA, sem custo.</p>
        <form method="post" class="jv-form"><?= csrf_campo() ?><input type="hidden" name="acao" value="conc_adicionar">
            <label>Nome<input type="text" name="nome" maxlength="120" required placeholder="Ex.: Agência Concorrente"></label>
            <label>Site (opcional)<input type="url" name="site" maxlength="300" placeholder="https://concorrente.com.br"></label>
            <label>Instagram (opcional, só para o link)<input type="text" name="instagram" maxlength="60" placeholder="@concorrente"></label>
            <button class="btn" type="submit">Acompanhar</button></form>
        <p style="margin-top:10px;font-size:13px">O Instagram de outras contas não tem leitura gratuita oficial; fica como atalho.</p>
    </section>
    <section class="jv-bloco">
        <div style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;align-items:flex-start"><div><h2>Concorrentes (<?= count($cl) ?>)</h2><p>Última leitura e o que mudou.</p></div>
            <?php if ($cl): ?><form method="post"><?= csrf_campo() ?><input type="hidden" name="acao" value="conc_verificar"><button class="btn btn-sm btn-ghost" type="submit">Verificar agora</button></form><?php endif; ?></div>
        <?php if (!$cl): ?><p>Nenhum ainda.</p><?php else: ?><ul class="jv-lista"><?php foreach ($cl as $c): $mud = json_decode((string)$c['mudancas'], true) ?: []; $ret = json_decode((string)$c['retrato'], true) ?: []; ?>
            <li><div><strong><?= e($c['nome']) ?></strong>
                <small><?= preg_match('#^https?://#i', (string)$c['site']) ? '<a style="color:#bfeeff" href="' . e($c['site']) . '" target="_blank" rel="noopener noreferrer">site</a> · ' : '' ?><?= $c['instagram'] ? '<a style="color:#bfeeff" href="https://www.instagram.com/' . e(rawurlencode($c['instagram'])) . '/" target="_blank" rel="noopener noreferrer">@' . e($c['instagram']) . '</a> · ' : '' ?>lido <?= $c['verificado_em'] ? e(date('d/m H:i', strtotime($c['verificado_em']))) : 'ainda não' ?><?= $c['site'] && $c['verificado_em'] && empty($ret['site']) ? ' · o site não abriu' : '' ?></small>
                <?php if ($mud): ?><small style="color:#bfeeff;margin-top:4px">Mudou em <?= e(date('d/m', strtotime($c['mudou_em']))) ?>: <?= e(implode(' · ', array_slice($mud, 0, 4))) ?></small><?php elseif (!empty($ret['site']['titulo'])): ?><small>"<?= e(mb_strimwidth($ret['site']['titulo'], 0, 80, '…')) ?>"<?= !empty($ret['site']['precos']) ? ' · preços: ' . e(implode(', ', array_slice($ret['site']['precos'], 0, 4))) : '' ?></small><?php endif; ?></div>
                <form method="post" onsubmit="return confirm('Parar de acompanhar?')"><?= csrf_campo() ?><input type="hidden" name="acao" value="conc_remover"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><button class="btn btn-sm btn-perigo" type="submit">Remover</button></form></li>
        <?php endforeach; ?></ul><?php endif; ?>
    </section>
    </div>
<?php elseif ($aba === 'memoria'): $mem = jarvis_memorias(100); $hist = $pdo->query("SELECT acao, detalhe, status, criado_em FROM jarvis_historico ORDER BY id DESC LIMIT 60")->fetchAll(); ?>
    <div class="jv-dois">
        <section class="jv-bloco"><h2>Memória</h2><p>O que <?= e($p['nome']) ?> sabe sobre você e o negócio. Também dá para dizer "lembre-se que …" na conversa.</p>
            <form method="post" class="jv-form" style="margin-bottom:12px"><?= csrf_campo() ?><input type="hidden" name="acao" value="lembrar">
                <label>Novo item<textarea name="texto" rows="2" maxlength="500" required placeholder="Ex.: Meu público são donos de barbearia e pet shop"></textarea></label>
                <div class="jv-opcoes"><?php foreach (['fato' => 'Fato', 'preferencia' => 'Preferência', 'regra' => 'Regra'] as $k => $r): ?><label><span><input type="radio" name="tipo" value="<?= $k ?>"<?= $k === 'fato' ? ' checked' : '' ?>> <?= $r ?></span></label><?php endforeach; ?></div>
                <button class="btn" type="submit">Guardar</button></form>
            <?php if (!$mem): ?><p>Nada guardado ainda.</p><?php else: ?><ul class="jv-lista"><?php foreach ($mem as $m): ?>
                <li><div><?= e($m['texto']) ?><small><?= e($m['tipo']) ?> · <?= e(date('d/m H:i', strtotime($m['criado_em']))) ?></small></div>
                <form method="post" onsubmit="return confirm('Esquecer este item?')"><?= csrf_campo() ?><input type="hidden" name="acao" value="esquecer"><input type="hidden" name="id" value="<?= (int)$m['id'] ?>"><button class="btn btn-sm btn-perigo" type="submit">Esquecer</button></form></li>
            <?php endforeach; ?></ul><?php endif; ?>
        </section>
        <section class="jv-bloco"><h2>Histórico</h2><p>Tudo o que <?= e($p['nome']) ?> fez, com data.</p>
            <?php if (!$hist): ?><p>Nenhuma ação ainda.</p><?php else: ?><ul class="jv-lista"><?php foreach ($hist as $h): ?>
                <li><div><?= e($h['detalhe']) ?><small><?= e($h['acao']) ?> · <?= e($h['status']) ?> · <?= e(date('d/m H:i', strtotime($h['criado_em']))) ?></small></div></li>
            <?php endforeach; ?></ul><?php endif; ?>
            <form method="post" style="margin-top:12px" onsubmit="return confirm('Apagar toda a conversa? A memória e o histórico continuam.')"><?= csrf_campo() ?><input type="hidden" name="acao" value="limpar_conversa"><button class="btn btn-sm btn-ghost" type="submit">Apagar a conversa</button></form>
        </section>
    </div>
<?php elseif ($aba === 'comandos'): require_once __DIR__ . '/../includes/jarvis_motor.php'; $cat = jarvis_catalogo(); ?>
    <section class="jv-bloco" style="margin-bottom:14px">
        <div class="jc-topo"><span class="jc-total"><?= number_format($cat['total'], 0, ',', '.') ?></span>
            <p style="margin:0;max-width:60ch">coisas diferentes que o <?= e($p['nome']) ?> faz <strong style="color:#e7fbff">sem IA</strong>, na hora e sem gastar cota. A conta soma cada combinação distinta que ele entende: métrica × período × forma de mostrar, cada ação, cada conversão de unidade, cada data etc.</p></div>
        <p style="margin:0 0 10px">E com as <strong style="color:#e7fbff">rotinas</strong> (uma frase que faz até 8 coisas em sequência, montada por voz) dá para combinar <?= (int)$cat['rotina_passos'] ?> passos diferentes em <strong style="color:#e7fbff"><?= e(number_format($cat['rotina_combinacoes'], 0, ',', '.')) ?></strong> rotinas distintas. Isso é contagem de combinações possíveis, não de funções separadas.</p>
        <p style="margin:0">Toque num exemplo para levar a frase para a conversa. Ações que mudam dados sempre pedem um "sim" antes e podem ser desfeitas com "desfazer".</p>
    </section>
    <div class="jc-grade">
    <?php foreach ($cat['grupos'] as [$tit, $qtd, $desc, $exs]): ?>
        <section class="jv-bloco jc-grupo"><h2><?= e($tit) ?> <span><?= number_format($qtd, 0, ',', '.') ?></span></h2><p><?= e($desc) ?></p>
            <ul class="jc-ex"><?php foreach ($exs as $ex): ?><li><a href="jarvis.php?aba=conversa&amp;cmd=<?= e(rawurlencode($ex)) ?>"><?= e($ex) ?></a></li><?php endforeach; ?></ul>
        </section>
    <?php endforeach; ?>
    </div>
    <div class="jv-dois" style="margin-top:14px">
        <section class="jv-bloco"><details class="jc-det"><summary>Todas as ações na plataforma (<?= array_sum($cat['acoes']) ?>)</summary><ul><?php foreach ($cat['acoes'] as $a => $q): ?><li><?= e($a) ?><?= $q > 1 ? ' (' . (int)$q . ')' : '' ?></li><?php endforeach; ?></ul></details>
            <details class="jc-det"><summary>Ajustes nele mesmo (<?= array_sum($cat['proprios']) ?>)</summary><ul><?php foreach ($cat['proprios'] as $a => $q): ?><li><?= e($a) ?><?= $q > 1 ? ' (' . (int)$q . ')' : '' ?></li><?php endforeach; ?></ul></details></section>
        <section class="jv-bloco"><details class="jc-det"><summary>Telas que ele abre (<?= count(jp_telas()) ?>)</summary><ul><?php foreach (jp_telas() as [$rot]): ?><li><?= e($rot) ?></li><?php endforeach; ?></ul></details>
            <details class="jc-det"><summary>Métricas que ele consulta (<?= count(jm_metricas()) ?>)</summary><ul><?php foreach (jm_metricas() as $m): ?><li><?= e(str_replace('_', ' ', $m[0])) ?></li><?php endforeach; ?></ul></details></section>
    </div>
<?php else: ?>
    <section class="jv-bloco"><h2>Ajustes do assistente</h2><p>Tudo aqui é seu: o nome dele, como ele te chama, o jeito de falar, a voz e quanto de IA ele pode usar.</p>
        <form method="post" class="jv-form"><?= csrf_campo() ?><input type="hidden" name="acao" value="ajustes">
            <label>Nome do assistente<input type="text" name="nome" maxlength="30" value="<?= e($p['nome']) ?>" required></label>
            <label>Como ele chama você<input type="text" name="tratamento" maxlength="40" value="<?= e($p['tratamento']) ?>" required placeholder="Ex.: senhor, chefe, seu nome"></label>
            <label>Para quem é o seu conteúdo (público dos roteiros)<input type="text" name="publico" maxlength="80" value="<?= e($p['publico']) ?>" placeholder="Ex.: donos de barbearia e salão"></label>
            <span style="font-size:13px;color:#a9c7d6">Jeito de falar</span>
            <div class="jv-opcoes"><?php foreach (JARVIS_PERSONALIDADES as $k => $x): ?><label><span><input type="radio" name="personalidade" value="<?= $k ?>"<?= $k === $p['personalidade'] ? ' checked' : '' ?>> <?= e($x['rotulo']) ?></span><small><?= e($x['desc']) ?></small></label><?php endforeach; ?></div>
            <label class="jv-check"><input type="checkbox" name="voz" value="1"<?= $p['voz'] ? ' checked' : '' ?>> Responder em voz quando eu falar com ele</label>
            <label class="jv-check"><input type="checkbox" name="voz_sempre" value="1"<?= $p['voz_sempre'] ? ' checked' : '' ?>> Falar todas as respostas (mesmo as digitadas)</label>
            <label>Velocidade da voz: <output id="jvVelOut"><?= e(number_format($p['velocidade'], 1, ',', '')) ?></output><input type="range" name="velocidade" min="0.7" max="1.4" step="0.1" value="<?= e((string)$p['velocidade']) ?>" oninput="document.getElementById('jvVelOut').textContent=String(this.value).replace('.',',')"></label>
            <label>Tom da voz (grave ↔ agudo): <output id="jvTomOut"><?= e(number_format((float)($p['tom'] ?? 0.92), 2, ',', '')) ?></output><input type="range" name="tom" min="0.5" max="1.5" step="0.02" value="<?= e((string)($p['tom'] ?? 0.92)) ?>" oninput="document.getElementById('jvTomOut').textContent=String(this.value).replace('.',',')"></label>
            <span style="font-size:13px;color:#a9c7d6">Inteligência artificial</span>
            <div class="jv-opcoes">
                <label><span><input type="radio" name="ia" value="auto"<?= $p['ia'] === 'auto' ? ' checked' : '' ?>> Só quando precisar</span><small>Comandos sem IA primeiro; IA para o resto.</small></label>
                <label><span><input type="radio" name="ia" value="nunca"<?= $p['ia'] === 'nunca' ? ' checked' : '' ?>> Nunca</span><small>Zero token: só comandos e regras.</small></label>
            </div>
            <label>Limite de chamadas de IA por dia<input type="number" name="limite_ia_dia" min="0" max="500" value="<?= (int)$p['limite_ia_dia'] ?>"></label>
            <p style="font-size:13px">IA configurada na plataforma: <strong><?= ia_configurada() ? 'sim' : 'não' ?></strong> (Admin → Configurações). Hoje: <?= jarvis_uso_hoje() ?> chamada(s).</p>
            <span style="font-size:13px;color:#a9c7d6;margin-top:8px">Radar de tendências</span>
            <label class="jv-check"><input type="checkbox" name="radar" value="1"<?= $p['radar'] ? ' checked' : '' ?>> Montar o radar todo dia</label>
            <label>Horário do resumo da manhã<input type="time" name="radar_hora" value="<?= e($p['radar_hora']) ?>" required></label>
            <label class="jv-check"><input type="checkbox" name="whatsapp_comando" value="1"<?= $p['whatsapp_comando'] ? ' checked' : '' ?>> Falar com o <?= e($p['nome']) ?> pelo WhatsApp (texto e áudio) — só os seus números de alerta</label>
            <label class="jv-check"><input type="checkbox" name="relatorio" value="1"<?= $p['relatorio'] ? ' checked' : '' ?>> Relatório semanal aos domingos (mesmo horário)</label>
            <label class="jv-check"><input type="checkbox" name="radar_whatsapp" value="1"<?= $p['radar_whatsapp'] ? ' checked' : '' ?>> Mandar o resumo no meu WhatsApp (o número de alertas da Prospecção/Marketing)</label>
            <?php $ytSalvo = (string)get_config('jarvis_youtube_key', ''); ?>
            <label>Chave do YouTube (opcional, gratuita — liga a fonte "YouTube em alta")<input type="password" name="jarvis_youtube_key" autocomplete="off" placeholder="<?= e($ytSalvo !== '' ? 'Salva: ' . substr($ytSalvo, 0, 4) . '••••••••' . substr($ytSalvo, -4) . ' — cole outra para trocar' : 'Cole a chave do Google Cloud (YouTube Data API v3)') ?>"></label>
            <?php if ($ytSalvo !== ''): ?><label class="jv-check"><input type="checkbox" name="limpar_youtube" value="1"> Remover a chave do YouTube</label><?php endif; ?>
            <span style="font-size:13px;color:#a9c7d6">Nichos que o radar vigia (até 6). Toque nas palavras ou acrescente as suas.</span>
            <?php $nichosForm = jarvis_nichos(); if (count($nichosForm) < 6) $nichosForm[] = ['nome' => '', 'palavras' => '']; foreach ($nichosForm as $i => $ni): ?>
            <div style="border:1px solid var(--jv-linha);border-radius:12px;padding:12px;display:grid;gap:8px">
                <label>Nicho <?= $i + 1 ?><?= $ni['nome'] === '' ? ' (novo — opcional)' : '' ?><input type="text" name="nicho_nome[]" maxlength="40" value="<?= e($ni['nome']) ?>" placeholder="Ex.: Moda feminina"></label>
                <input type="hidden" name="nicho_palavras[]" data-editor-chips data-novo="1" data-opcoes="<?= e(implode('|', array_filter(array_map('trim', explode(',', (string)$ni['palavras']))))) ?>" value="<?= e((string)$ni['palavras']) ?>">
            </div>
            <?php endforeach; ?>
            <button class="btn" type="submit">Salvar ajustes</button>
        </form>
    </section>
<?php endif; ?>
</main>
</div>
<?php if ($pronto && $aba === 'roteiros'): ?>
<script>
[].forEach.call(document.querySelectorAll('.js-copiar-rot'), function (b) {
  b.addEventListener('click', function () {
    var t = b.closest('details').querySelector('.jv-rot-txt').textContent;
    (navigator.clipboard ? navigator.clipboard.writeText(t) : Promise.reject()).then(function () { b.textContent = 'Copiado ✓'; setTimeout(function () { b.textContent = 'Copiar'; }, 1500); }, function () { prompt('Copie:', t); });
  });
});
</script>
<?php endif; ?>
<?php if ($pronto && $aba === 'aprovacoes'): ?>
<script>
(function () {
  var caixas = [].slice.call(document.querySelectorAll('input[form="jvLote"]:not([disabled])')), n = document.getElementById('jvLoteN');
  if (!n) return;
  function contar() { n.textContent = caixas.filter(function (c) { return c.checked; }).length + ' marcada(s)'; }
  caixas.forEach(function (c) { c.addEventListener('change', contar); });
  [].forEach.call(document.querySelectorAll('.js-marcar-tipo'), function (b) {
    b.addEventListener('click', function () { var t = b.getAttribute('data-tipo'); caixas.forEach(function (c) { c.checked = t !== '' && c.getAttribute('data-tipo') === t; }); contar(); });
  });
  document.getElementById('jvLote').addEventListener('submit', function (ev) {
    var q = caixas.filter(function (c) { return c.checked; }).length;
    if (!q) { ev.preventDefault(); n.textContent = 'Marque pelo menos uma.'; }
  });
})();
</script>
<?php endif; ?>
<?php if ($pronto && $aba === 'radar'): ?>
<script>
document.getElementById('jvRadarAtualizar').addEventListener('click', function () {
  var b = this, msg = document.getElementById('jvRadarMsg'); b.disabled = true; msg.textContent = 'Coletando nas fontes gratuitas… (até 1 minuto)';
  var fd = new FormData(); fd.append('csrf_token', document.querySelector('meta[name="csrf-token"]').content); fd.append('acao', 'radar_atualizar');
  fetch('jarvis.php', { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
    .then(function (r) { return r.json(); }).catch(function () { return { ok: false }; })
    .then(function (r) { if (r.ok) { msg.textContent = r.itens + ' tendência(s) coletada(s). Atualizando…'; location.reload(); } else { b.disabled = false; msg.textContent = 'Não consegui coletar agora. Tente de novo.'; } });
});
</script>
<?php endif; ?>
<?php if ($pronto && $aba === 'conversa'): ?>
<script type="application/json" id="jvCfg"><?= json_encode($cfgJs, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script type="application/json" id="jvHist"><?= json_encode(array_map(fn($m) => ['papel' => $m['papel'], 'texto' => $m['texto'], 'fonte' => $m['fonte'], 'cartoes' => array_map(fn($c) => ['titulo' => (string)($c['titulo'] ?? ''), 'itens' => array_map(fn($i) => ['texto' => (string)($i['texto'] ?? ''), 'link' => jarvis_link_seguro($i['link'] ?? '')], (array)($c['itens'] ?? []))], (array)(json_decode((string)$m['dados'], true) ?: []))], $conversa), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script src="/assets/js/jarvis-voz.js?v=6"></script>
<?php endif; ?>
</body>
</html>
