<?php
// Rotina automática: lembretes de agendamento, reenvio de mensagens de WhatsApp
// e fotos exclusivas por IA para os sites que ainda não têm foto.
// Configure na hospedagem (Hostinger: Avançado → Cron Jobs), a cada 5 minutos:
//   curl -s "https://SEU-DOMINIO/cron.php?chave=CHAVE" >/dev/null
// A chave aparece em Admin → WhatsApp.
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/migracoes.php';
require_once __DIR__ . '/includes/whatsapp.php';
require_once __DIR__ . '/includes/fotos.php';
require_once __DIR__ . '/includes/prospeccao.php';
require_once __DIR__ . '/includes/pagamentos.php';
require_once __DIR__ . '/includes/clube.php';
require_once __DIR__ . '/includes/espera.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$chave = get_config('cron_chave', '');
$enviada = (string)($_GET['chave'] ?? (PHP_SAPI === 'cli' ? ($argv[1] ?? '') : ''));
if ($chave === '' || !hash_equals($chave, $enviada)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'erro' => 'Chave inválida.']);
    exit;
}
@set_time_limit(120);
$cronInicio = microtime(true);
gds_garantir_schema();
// Trava: duas execuções ao mesmo tempo (cron atrasado + o seguinte) mandariam lembrete e cobrança em dobro.
// Linha com validade em configuracoes (funciona com o pooler do Supabase, onde trava de sessão não é confiável);
// vence sozinha em 150 s, acima do limite de 120 s, para não prender se uma execução morrer.
$cronTrava = bin2hex(random_bytes(8));
try {
    $st = $pdo->prepare("INSERT INTO configuracoes (chave, valor) VALUES ('cron_trava', ?) ON CONFLICT (chave) DO UPDATE SET valor = EXCLUDED.valor
        WHERE configuracoes.valor !~ '^[0-9]+:' OR split_part(configuracoes.valor, ':', 1)::bigint < ? RETURNING chave");
    $st->execute([time() . ':' . $cronTrava, time() - 150]);
    if (!$st->fetchColumn()) { echo json_encode(['ok' => true, 'pulou' => 'outra execução do cron ainda está rodando']); exit; }
} catch (Throwable $e) { $cronTrava = null; } // sem a trava (banco antigo), segue como antes
$res = [];
$cronFim = false;
// Se a execução morrer no meio (tempo esgotado, erro fatal), registra onde parou e solta a trava
register_shutdown_function(function () use (&$res, &$cronFim, $cronTrava) {
    if ($cronFim) return;
    global $pdo;
    $err = error_get_last();
    $chaves = array_keys($res);
    try {
        set_config('cron_interrompido', json_encode(['quando' => time(), 'depois_de' => (string)(end($chaves) ?: 'início'),
            'erro' => $err ? mb_substr(preg_replace('#/[^\s:]+/#', '', (string)$err['message']), 0, 160) : ''], JSON_UNESCAPED_UNICODE));
        if ($cronTrava) $pdo->prepare("UPDATE configuracoes SET valor='' WHERE chave='cron_trava' AND valor LIKE ?")->execute(['%:' . $cronTrava]);
    } catch (Throwable $e) {}
});
// Backup diário do banco (às 3h). Se rodou, esta execução termina aqui para não passar do limite de tempo.
$bkp = null;
try { require_once __DIR__ . '/includes/backup_banco.php'; $bkp = bkp_rotina(); } catch (Throwable $e) { $bkp = ['backup' => 'erro']; }
if ($bkp) {
    $res = ['ok' => true] + $bkp;
    try { set_config('cron_ultimo', json_encode(['quando' => time(), 'segundos' => round(microtime(true) - $cronInicio, 1), 'erros' => ($bkp['backup'] ?? '') === 'erro' ? ['backup' => true] : []])); } catch (Throwable $e) {}
    try { if ($cronTrava) $pdo->prepare("UPDATE configuracoes SET valor='' WHERE chave='cron_trava' AND valor LIKE ?")->execute(['%:' . $cronTrava]); } catch (Throwable $e) {}
    $cronFim = true;
    echo json_encode($res);
    exit;
}
$res = ['ok' => true] + wa_rotina(true);
// Fotos exclusivas por IA para sites sem foto (uma por execução, para não estourar o tempo)
try { $res += fotos_ia_rotina(); } catch (Throwable $e) { $res['fotos_ia'] = 'erro: ' . mb_substr($e->getMessage(), 0, 160); }
// Pix pendentes: confirma os que já caíram
try { $res += pag_rotina(); } catch (Throwable $e) { $res['pix'] = 'erro'; }
// Lembrete de retorno ("faz X dias do seu último corte")
try { $res += retorno_rotina(); } catch (Throwable $e) { $res['retorno'] = 'erro'; }
// Clube: avisa renovação e vence o que passou do prazo
try { $res += clube_rotina(); } catch (Throwable $e) { $res['clube'] = 'erro'; }
// Marketing: continua os planos com os posts prontos (até 3 por execução)
try { require_once __DIR__ . '/includes/marketing_ia.php'; $res += mkt_rotina(); } catch (Throwable $e) { $res['marketing'] = 'erro'; }
// Mercado Pago: confere as cobranças com link que ainda estão em aberto (reserva do webhook)
try { require_once __DIR__ . '/includes/mp_assinaturas.php'; $res += mp_rotina(); } catch (Throwable $e) { $res['mp'] = 'erro'; }
// Pesquisa de satisfação: só faz algo depois que o admin ligar (sat_ligada = '1'); desligada é só uma leitura de configuração
try { require_once __DIR__ . '/includes/satisfacao.php'; $res += sat_rotina(); } catch (Throwable $e) { $res['satisfacao'] = 'erro'; }
// Caçadas de prospecção continuam mesmo com a tela fechada
try { require_once __DIR__ . '/includes/prospeccao_cacada_auto.php'; $res += pca_rotina(); } catch (Throwable $e) { $res['cacada_auto'] = 'erro'; error_log('GDS caçada automática: ' . $e->getMessage()); }
try { $res += prosp_rotina(); } catch (Throwable $e) { $res['prospeccao'] = 'erro'; }
// Sistema de fechamento: reclassifica o histórico (uma vez), teste de 7 dias, anti-robô, reativação e resumo diário
try { require_once __DIR__ . '/includes/prospeccao_fechamento.php'; $res['fechamento'] = pf_rotina(); } catch (Throwable $e) { $res['fechamento'] = 'erro'; error_log('GDS fechamento: ' . mb_substr($e->getMessage(), 0, 200)); }
// Ligações de prospecção: avisa no WhatsApp quando chega a hora de um retorno combinado
try { require_once __DIR__ . '/includes/prospeccao_ligacoes.php'; $res['retornos_ligacao'] = lig_avisar_retornos(); require_once __DIR__ . '/includes/clientes_ligacoes.php'; $res['retornos_ligacao_clientes'] = cli_avisar_retornos(); } catch (Throwable $e) { $res['retornos_ligacao'] = 'erro'; }
// Visitas e cliques dos sites que estão na fila vão para o banco
// Cupom de aniversário (recurso do site): roda o dia todo, mas cada cliente recebe 1 vez por ano
try { require_once __DIR__ . '/includes/recursos_site.php'; $res += aniv_rotina(); } catch (Throwable $e) { $res['aniversario'] = 'erro'; }
try { require_once __DIR__ . '/includes/site_eventos.php'; $res['site_eventos'] = site_eventos_descarregar(); } catch (Throwable $e) { $res['site_eventos'] = 'erro'; }
// Visitas das prévias que foram contadas em arquivo (página servida do cache) vão para o banco
try { $res['previa_visitas'] = prosp_previa_descarregar_visitas(); } catch (Throwable $e) { $res['previa_visitas'] = 'erro'; }
// Jarvis: radar de tendências e resumo da manhã (uma vez por dia, no horário escolhido em Jarvis → Ajustes)
// Pausa do dono (Admin → Cérebro): as rotinas automáticas do Jarvis param; lembretes pedidos pelo dono continuam
$jarvisPausado = false;
try { require_once __DIR__ . '/includes/cerebro_nucleo.php'; $jarvisPausado = jarvis_auto_pausado(); } catch (Throwable $e) {}
if ($jarvisPausado) $res['jarvis'] = 'pausado pelo dono';
if (!$jarvisPausado) try { require_once __DIR__ . '/includes/jarvis_radar.php'; $res += jarvis_radar_rotina(); } catch (Throwable $e) { $res['jarvis_radar'] = 'erro'; }
// Jarvis: sugestões de ações (a cada hora) e alertas ao dono
if (!$jarvisPausado) try { require_once __DIR__ . '/includes/jarvis_acoes.php'; $res += jarvis_acoes_rotina(); } catch (Throwable $e) { $res['jarvis_acoes'] = 'erro'; }
// Jarvis: espião de concorrentes (uma vez por dia, depois do horário do radar)
if (!$jarvisPausado) try { require_once __DIR__ . '/includes/jarvis_concorrentes.php'; $res += jarvis_concorrentes_rotina(); } catch (Throwable $e) { $res['jarvis_concorrentes'] = 'erro'; }
// Jarvis: relatório semanal (domingo, no horário do radar)
// Cérebro + Jarvis: fila única de tarefas (agenda, executa no orçamento de tempo, recupera tarefa interrompida)
try { require_once __DIR__ . '/includes/cerebro_nucleo.php'; $res['cerebro_tarefas'] = cerebro_tarefas_rotina(20); } catch (Throwable $e) { $res['cerebro_tarefas'] = 'erro'; }
// Cérebro: aprendizado contínuo (gera perguntas a partir de dados reais 1x por hora e responde até 25 por execução)
try {
    require_once __DIR__ . '/includes/cerebro.php'; require_once __DIR__ . '/includes/cerebro_aprendizado.php';
    if (cerebro_pausado() || cerebro_emergencia()) $res['cerebro_aprendizado'] = 'pausado';
    else {
        $gerou = 0;
        if (get_config('cerebro_perguntas_hora', '') !== date('Y-m-d H')) { set_config('cerebro_perguntas_hora', date('Y-m-d H')); $gerou = cerebro_perguntas_gerar(); }
        $res['cerebro_aprendizado'] = ['novas' => $gerou] + cerebro_investigar(25, 10);
    }
} catch (Throwable $e) { $res['cerebro_aprendizado'] = 'erro'; }
try { require_once __DIR__ . '/includes/cerebro.php'; $c = cerebro_pausado() ? ['pulou' => true] : cerebro_rotina(); $res['cerebro'] = !empty($c['pulou']) ? 'feito hoje' : (empty($c['ok']) ? 'sem banco' : (implode(', ', $c['feito'] ?? []) ?: 'ok')); } catch (Throwable $e) { $res['cerebro'] = 'erro'; }
// Cérebro → Fechar vendas: resumo diário dos leads esperando resposta + releitura pela IA de quem ficou sem leitura
try {
    require_once __DIR__ . '/includes/cerebro_vendas.php';
    if (!cerebro_pausado()) { $cv = cerebro_vendas_rotina(); if ($cv) $res['fechar_vendas'] = $cv; }
    require_once __DIR__ . '/includes/prospeccao_piloto.php';
    if (get_config('prosp_fila_leitura', '[]') !== '[]' && !cerebro_pausado()) $res['leitura_fila'] = prosp_ler_respostas([], 35);
} catch (Throwable $e) { $res['fechar_vendas'] = 'erro'; error_log('GDS fechar vendas: ' . $e->getMessage()); }
if (!$jarvisPausado) try { require_once __DIR__ . '/includes/jarvis_resultados.php'; $res += jarvis_relatorio_rotina(); } catch (Throwable $e) { $res['jarvis_relatorio'] = 'erro'; }
// Lembretes que o dono pediu ao Jarvis ("me lembra amanhã às 9…"), enviados no WhatsApp de alertas
try { require_once __DIR__ . '/includes/jarvis.php'; require_once __DIR__ . '/includes/jarvis_poderes.php'; $res += jarvis_lembretes_rotina(); } catch (Throwable $e) { $res['jarvis_lembretes'] = 'erro'; }
// Registro da execução (o Cérebro confere se o cron parou ou se alguma rotina deu erro)
$errosCron = [];
foreach ($res as $k => $v) if (is_string($v) && str_starts_with($v, 'erro')) $errosCron[$k] = true;
try { set_config('cron_ultimo', json_encode(['quando' => time(), 'segundos' => round(microtime(true) - $cronInicio, 1), 'erros' => $errosCron])); } catch (Throwable $e) {}
try { require_once __DIR__ . '/includes/cron_vigia.php'; if (cron_vigia_voltou()) $res['vigia'] = 'avisou que voltou'; } catch (Throwable $e) {}
try { if ($cronTrava) $pdo->prepare("UPDATE configuracoes SET valor='' WHERE chave='cron_trava' AND valor LIKE ?")->execute(['%:' . $cronTrava]); } catch (Throwable $e) {}
$cronFim = true;
echo json_encode($res);
