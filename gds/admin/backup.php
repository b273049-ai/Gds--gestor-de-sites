<?php
require_once __DIR__ . '/../includes/auth.php';
exigir_login('admin');
require_once __DIR__ . '/../includes/backup_banco.php';

// Download: só o admin, só arquivos do padrão do GDS, só da pasta do backup
if (isset($_GET['baixar'])) {
    $cam = bkp_caminho((string)$_GET['baixar']);
    if (!$cam) { http_response_code(404); exit('Arquivo não encontrado.'); }
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: application/gzip');
    header('Content-Disposition: attachment; filename="' . basename($cam) . '"');
    header('Content-Length: ' . filesize($cam));
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    readfile($cam);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $acao = (string)($_POST['acao'] ?? '');
    if ($acao === 'agora') {
        try {
            $r = bkp_gerar(null, 'painel');
            flash($r['verificado'] ? 'sucesso' : 'erro', $r['verificado']
                ? 'Backup feito e conferido: ' . number_format($r['linhas'], 0, ',', '.') . ' registros em ' . $r['tabelas'] . ' tabelas.'
                : 'O backup foi gravado mas não passou na conferência: ' . $r['verificacao']);
        } catch (Throwable $e) {
            error_log('GDS backup manual: ' . mb_substr($e->getMessage(), 0, 200));
            flash('erro', 'Não foi possível fazer o backup agora. Tente de novo em alguns minutos.');
        }
    } elseif ($acao === 'auto') {
        set_config('backup_auto', ($_POST['valor'] ?? '') === '1' ? '1' : '0');
        flash('sucesso', 'Preferência salva.');
    } else {
        http_response_code(400); exit('Ação desconhecida.');
    }
    header('Location: backup.php', true, 303); exit;
}

$pasta = bkp_pasta();
$saude = bkp_saude();
$arquivos = bkp_arquivos();
$hist = [];
foreach (bkp_historico() as $h) if (!empty($h['arquivo'])) $hist[$h['arquivo']] = $h;
$erro = json_decode((string)get_config('backup_erro', ''), true);
$auto = get_config('backup_auto', '1') === '1';
$tam = fn($b) => $b >= 1048576 ? number_format($b / 1048576, 1, ',', '.') . ' MB' : number_format($b / 1024, 0, ',', '.') . ' KB';
?>
<!DOCTYPE html>
<html lang="pt-br">
<head><?= painel_head('Backup do banco - GDS Admin') ?></head>
<body>
<div class="layout">
<?php include '_sidebar.php'; ?>
<main class="content">
    <div class="page-header"><div><h1>Backup do banco</h1><p class="subtitulo">Cópia diária de todos os dados da plataforma, feita às <?= BKP_HORA ?>h e guardada fora da área pública do site. Ficam as <?= BKP_RETENCAO ?> mais recentes.</p></div>
        <form method="post"><?= csrf_campo() ?><input type="hidden" name="acao" value="agora"><button type="submit" class="btn"><?= icone('atualizar', 16) ?> Fazer backup agora</button></form></div>
    <?= flash_render() ?>
    <div class="alert <?= $saude['ok'] ? 'alert-sucesso' : 'alert-erro' ?>" role="status"><strong><?= $saude['ok'] ? 'Backup em dia.' : 'Atenção:' ?></strong> <?= e($saude['msg']) ?></div>
    <?php if (!$pasta): ?><div class="alert alert-erro">Nenhuma pasta gravável foi encontrada para guardar os backups.</div>
    <?php elseif (bkp_pasta_publica($pasta)): ?><div class="alert alert-aviso">Os backups estão numa pasta protegida dentro do site (a pasta-mãe não aceitou gravação). O acesso pela web está bloqueado, mas o ideal é a pasta-mãe.</div><?php endif; ?>
    <?php if (is_array($erro) && !empty($erro['quando']) && $erro['quando'] > time() - 3 * 86400): ?><div class="alert alert-aviso">Último erro do backup automático em <?= e(date('d/m H:i', (int)$erro['quando'])) ?>.</div><?php endif; ?>

    <section class="form-box largo">
        <h3>Cópias guardadas</h3>
        <?php if (!$arquivos): ?><p class="subtitulo">Nenhuma cópia ainda. A primeira sai na próxima madrugada, ou clique em “Fazer backup agora”.</p>
        <?php else: ?>
        <div class="tabela-wrap"><table>
            <thead><tr><th scope="col">Quando</th><th scope="col">Tamanho</th><th scope="col">Registros</th><th scope="col">Conferência</th><th scope="col"><span class="sr-only">Baixar</span></th></tr></thead>
            <tbody>
            <?php foreach ($arquivos as $a): $h = $hist[$a['arquivo']] ?? []; ?>
                <tr>
                    <td><?= e(date('d/m/Y H:i', (int)($h['quando'] ?? $a['quando']))) ?></td>
                    <td><?= e($tam((int)$a['bytes'])) ?></td>
                    <td><?= isset($h['linhas']) ? e(number_format((int)$h['linhas'], 0, ',', '.')) : '—' ?></td>
                    <td><?= isset($h['verificado']) ? ($h['verificado'] ? '✅ conferido' : '❌ ' . e($h['verificacao'] ?? '')) : '—' ?></td>
                    <td><a class="btn btn-sm" href="backup.php?baixar=<?= e(rawurlencode($a['arquivo'])) ?>"><?= icone('download', 14) ?> Baixar</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php endif; ?>
    </section>

    <div class="grid-2">
        <section class="form-box largo">
            <h3>Backup automático</h3>
            <form method="post"<?= $auto ? ' onsubmit="return confirm(\'Desligar o backup automático? A plataforma fica sem cópia diária.\')"' : '' ?>><?= csrf_campo() ?><input type="hidden" name="acao" value="auto">
                <p><?= $auto ? 'Ligado: o cron faz uma cópia por dia.' : 'Desligado: só cópias feitas pelo botão.' ?></p>
                <button type="submit" name="valor" value="<?= $auto ? '0' : '1' ?>" class="btn<?= $auto ? ' btn-ghost' : '' ?>"><?= $auto ? 'Desligar' : 'Ligar' ?></button>
            </form>
        </section>
        <section class="form-box largo">
            <h3>Guarde uma cópia fora daqui</h3>
            <p>As cópias ficam na mesma hospedagem do site. Uma vez por semana, baixe a mais recente e guarde no Drive ou num HD externo. Assim, se a hospedagem falhar, os dados continuam salvos.</p>
            <p><small>A restauração é feita num banco novo, nunca por cima da produção. O passo a passo está em docs/operacao/BACKUP_E_RECUPERACAO.md no repositório.</small></p>
        </section>
    </div>
</main>
</div>
</body>
</html>
