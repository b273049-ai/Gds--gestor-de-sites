<?php
require_once __DIR__ . '/../includes/auth.php';
exigir_login('admin');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['atualizar_banco'])) {
    $ok = gds_garantir_schema(true);
    flash($ok ? 'sucesso' : 'erro', $ok ? 'Banco de dados atualizado!' : 'Ainda há erros — veja abaixo.');
    header('Location: diagnostico.php'); exit;
}

$itens = [];
$add = function ($grupo, $nome, $ok, $detalhe = '', $aviso = false) use (&$itens) { $itens[$grupo][] = compact('nome', 'ok', 'detalhe', 'aviso'); };

// PHP e extensões
$add('Servidor', 'PHP ' . PHP_VERSION, version_compare(PHP_VERSION, '8.0', '>='), 'Precisa de PHP 8.0 ou mais novo.');
foreach (['pdo_pgsql' => 'conexão com o banco', 'curl' => 'IA, WhatsApp, PIX e verificação de domínio', 'mbstring' => 'textos com acento', 'json' => 'JSON'] as $ext => $pra) {
    $add('Servidor', "Extensão $ext", extension_loaded($ext), "Ative no painel da hospedagem (usada para $pra).");
}
$add('Servidor', 'Extensão intl (opcional)', extension_loaded('intl'), 'Só para domínios com acento.', true);
$add('Servidor', 'Função dns_get_record', function_exists('dns_get_record'), 'A verificação de DNS usa outro método.', true);

// Arquivos
$arquivos = ['includes/whatsapp.php', 'includes/dominio.php', 'includes/atendimento.php', 'includes/modulos.php', 'includes/site_render.php', 'includes/site_fragmentos.php',
             'includes/ia_site_engine.php', 'assets/js/gds-site.js', 'assets/js/gds-motion.js', 'assets/css/gds-componentes.css', 'site/pedido.php', 'cron.php'];
foreach (array_keys(gds_migracoes()) as $v) $arquivos[] = 'sql/' . gds_migracoes()[$v][0];
foreach ($arquivos as $a) $add('Arquivos', $a, is_file(__DIR__ . '/../' . $a), 'Arquivo faltando: envie de novo a pasta inteira do zip (sobrescrevendo).');

// Banco
$versao = (int)get_config('schema_versao', '0');
$add('Banco de dados', "Versão do banco: $versao de " . GDS_SCHEMA_VERSAO, $versao >= GDS_SCHEMA_VERSAO, 'Clique em "Atualizar banco agora".');
foreach (gds_migracoes() as $v => [$arq, $check]) {
    try { $ok = (bool)$pdo->query("SELECT ($check) AS ok")->fetch()['ok']; $det = ''; }
    catch (Throwable $e) { $ok = false; $det = $e->getMessage(); }
    $add('Banco de dados', "Atualização $v ($arq)", $ok, $det ?: 'Ainda não aplicada.');
}
$erroSchema = get_config('schema_erro', '');

// Configurações
$add('Configurações', 'IA configurada', ia_configurada(), 'Configurações → Inteligência Artificial.', true);
$add('Configurações', 'WhatsApp automático', wa_api_configurada(), 'Admin → WhatsApp (sem isso, as mensagens ficam para envio manual).', true);
$add('Configurações', 'IP do servidor (domínios)', dominio_ip_servidor() !== '', 'Admin → Domínios.', true);
$add('Configurações', 'Endereço da plataforma', get_config('plataforma_url', '') !== '', 'Admin → Domínios (usado nos links do WhatsApp).', true);
$ultimaRotina = (int)get_config('wa_rotina_ultima', '0');
$add('Configurações', 'Rotina automática (lembretes)', $ultimaRotina > time() - 86400, $ultimaRotina ? 'Última execução: ' . date('d/m/Y H:i', $ultimaRotina) : 'Nunca rodou.', true);
$add('Configurações', 'Fotos profissionais (Pexels)', get_config('pexels_api_key', '') !== '', 'Opcional: Configurações → Fotos (deixa os sites gerados mais bonitos).', true);
// Operação: backup, cron e WhatsApp (visão central de saúde)
try { require_once __DIR__ . '/../includes/backup_banco.php'; $bs = bkp_saude(); $add('Operação', 'Backup do banco', $bs['ok'], $bs['msg'] . ' Admin → Backup do banco.'); } catch (Throwable $e) { $add('Operação', 'Backup do banco', false, 'Não foi possível ler o estado do backup.'); }
$cu = json_decode((string)get_config('cron_ultimo', ''), true);
$cronOk = is_array($cu) && (int)($cu['quando'] ?? 0) > time() - 1800;
$add('Operação', 'Cron (rotina a cada 5 min)', $cronOk && empty($cu['erros']), is_array($cu) && !empty($cu['quando'])
    ? 'Última execução ' . date('d/m H:i', (int)$cu['quando']) . ' (' . ($cu['segundos'] ?? '?') . ' s)' . (!empty($cu['erros']) ? '; rotinas com erro: ' . implode(', ', array_keys((array)$cu['erros'])) : '') . '.'
    : 'O cron nunca registrou execução. Configure em Hostinger → Avançado → Cron Jobs.');
$ci = json_decode((string)get_config('cron_interrompido', ''), true);
if (is_array($ci) && (int)($ci['quando'] ?? 0) > time() - 86400) $add('Operação', 'Cron sem interrupção nas últimas 24 h', false, 'Parou depois de: ' . ($ci['depois_de'] ?? '?') . '.', true);
try {
    require_once __DIR__ . '/../includes/prospeccao_piloto.php';
    $pf = prosp_painel_fila();
    $add('Operação', 'Conector do WhatsApp', $pf['conector'] === 'online', $pf['conector'] === 'offline' ? 'Sem sinal do conector. Abra o app do conector no celular.' : 'O conector nunca se conectou.', true);
    $add('Operação', 'Fila da prospecção sem falhas hoje', $pf['falhas_hoje'] === 0, $pf['falhas_hoje'] . ' falha(s) de envio hoje. Veja Prospecção → Piloto.', true);
} catch (Throwable $e) {}
// Dependências externas: o que cada integração libera e o que fica parado sem ela (nunca mostra a chave)
$reserva = get_config('ia_provider_reserva', '');
$add('Dependências', 'IA de reserva', $reserva !== '' && function_exists('ia_chave') && ia_chave($reserva) !== '', $reserva !== '' ? 'Reserva: ' . $reserva . '. Quando a principal falha ou a cota acaba, a reserva responde.' : 'Sem reserva: se a IA principal ficar sem cota, os textos com IA param até o dia seguinte.', true);
$disj = (int)get_config('ia_disjuntor_ate', '0');
if ($disj > time()) $add('Dependências', 'IA principal disponível', false, 'Pausada por falhas seguidas até ' . date('d/m H:i', $disj) . ' (disjuntor). A reserva assume.', true);
try {
    require_once __DIR__ . '/../includes/cerebro.php';
    $teto = (float)str_replace(',', '.', get_config('ia_teto_mensal', '0'));
    $gasto = function_exists('ia_custo_mes') ? ia_custo_mes() : 0.0;
    $add('Dependências', 'Custo de IA dentro do teto', $teto > 0 && $gasto < $teto * 0.8, $teto > 0
        ? 'Gasto estimado no mês: R$ ' . number_format($gasto, 2, ',', '.') . ' de R$ ' . number_format($teto, 2, ',', '.') . '. Ao chegar no teto, cada recurso cai no modo sem IA.'
        : 'Sem teto mensal definido (Admin → Cérebro). Sem teto, nada impede passar do orçamento.', true);
} catch (Throwable $e) {}
$mpOk = get_config('mercadopago_access_token', '') !== '';
$add('Dependências', 'Mercado Pago (cobrança automática)', $mpOk && get_config('mp_webhook_secret', '') !== '', !$mpOk ? 'Sem o token, as mensalidades não geram link de pagamento e a baixa é manual (Admin → Configurações).' : (get_config('mp_webhook_secret', '') === '' ? 'Falta o segredo do webhook: os avisos de pagamento são recusados por segurança.' : 'Token e segredo do webhook configurados.'), true);
$add('Dependências', 'Busca de negócios (Google Places)', get_config('google_places_key', get_config('places_api_key', '')) !== '', 'Sem a chave, a prospecção usa só o mapa aberto (menos negócios e sem nota do Google).', true);
?>
<!DOCTYPE html>
<html lang="pt-br">
<head><?= painel_head('Diagnóstico - GDS Admin') ?></head>
<body>
<div class="layout">
<?php include '_sidebar.php'; ?>
<main class="content">
    <div class="page-header"><div><h1>Diagnóstico</h1><p class="subtitulo">Confere se o servidor, os arquivos e o banco estão em ordem. Se algo deu erro, comece por aqui.</p></div>
        <form method="post"><?= csrf_campo() ?><button type="submit" name="atualizar_banco" value="1"><?= icone('atualizar', 16) ?> Atualizar banco agora</button></form></div>
    <?= flash_render() ?>
    <?php if ($erroSchema): ?><div class="alert alert-erro"><strong>Último erro ao atualizar o banco:</strong><pre style="white-space:pre-wrap;margin:8px 0 0;font-size:12px"><?= e($erroSchema) ?></pre></div><?php endif; ?>
    <div class="grid-2">
    <?php foreach ($itens as $grupo => $lista): ?>
        <section class="form-box largo">
            <h3><?= e($grupo) ?></h3>
            <ul class="passos-dominio">
            <?php foreach ($lista as $i): ?>
                <li><span class="ico"><?= $i['ok'] ? '✅' : ($i['aviso'] ? '⚠️' : '❌') ?></span><span><strong><?= e($i['nome']) ?></strong><?php if (!$i['ok'] && $i['detalhe']): ?><br><small><?= e($i['detalhe']) ?></small><?php endif; ?></span></li>
            <?php endforeach; ?>
            </ul>
        </section>
    <?php endforeach; ?>
    </div>
</main>
</div>
</body>
</html>
