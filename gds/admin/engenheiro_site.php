<?php
// Prévia de um site entregue pelo engenheiro (versão do histórico, ainda NÃO aplicada), em celular e computador.
// Aprovar/recusar continua em Jarvis → Aprovações (o cartão "Site feito pelo engenheiro").
require_once __DIR__ . '/../includes/auth.php';
exigir_login('admin');
require_once __DIR__ . '/../includes/jarvis.php';

$vid = (int)($_GET['v'] ?? 0);
$st = $pdo->prepare("SELECT v.id, v.empresa_id, v.descricao, v.criado_em, e.nome FROM site_versoes v JOIN empresas e ON e.id = v.empresa_id WHERE v.id = ? AND v.origem = 'engenheiro'");
$st->execute([$vid]);
$v = $st->fetch();
if (!$v && $vid > 0) { http_response_code(404); }
$lista = !$v ? $pdo->query("SELECT v.id, v.descricao, v.criado_em, e.nome FROM site_versoes v JOIN empresas e ON e.id = v.empresa_id WHERE v.origem = 'engenheiro' ORDER BY v.id DESC LIMIT 30")->fetchAll() : [];
$acao = $v ? $pdo->query("SELECT id, status FROM jarvis_acoes WHERE chave = 'eng:site:" . (int)$v['id'] . "'")->fetch() : null;
$src = $v ? '../site/preview.php?empresa_id=' . (int)$v['empresa_id'] . '&modo=ia&versao_id=' . (int)$v['id'] : '';
?>
<!DOCTYPE html>
<html lang="pt-br">
<head><?= painel_head('Site do engenheiro - GDS Admin') ?>
<style>
.es-telas { display: flex; gap: 20px; align-items: flex-start; flex-wrap: wrap; }
.es-tela { display: grid; gap: 6px; }
.es-tela span { color: var(--muted, #9fb3c8); font-size: 13px; }
.es-tela iframe { border: 1px solid var(--linha-forte, #2a3a55); border-radius: 14px; background: #fff; }
.es-cel iframe { width: 390px; max-width: 100%; height: 760px; }
.es-pc { flex: 1 1 640px; min-width: 0; }
.es-pc iframe { width: 100%; height: 760px; }
</style>
</head>
<body>
<div class="layout">
<?php include '_sidebar.php'; ?>
<main class="content">
    <?php if (!$v): ?>
    <div class="page-header"><div><h1>Sites feitos pelo engenheiro</h1><p class="subtitulo"><?= $vid > 0 ? 'Esta versão não existe ou não foi feita pelo engenheiro. ' : '' ?>Peça um site novo em Cérebro → Controles.</p></div></div>
    <?php if (!$lista): ?><p class="dica">Nenhum site entregue ainda.</p><?php else: ?>
    <div class="tabela-wrap"><table><caption class="sr-only">Sites entregues pelo engenheiro</caption><thead><tr><th scope="col">Empresa</th><th scope="col">O que mudou</th><th scope="col">Quando</th></tr></thead><tbody>
    <?php foreach ($lista as $l): ?><tr><td><a class="link" href="engenheiro_site.php?v=<?= (int)$l['id'] ?>"><?= e($l['nome']) ?></a></td><td><?= e($l['descricao']) ?></td><td><?= e(date('d/m H:i', strtotime((string)$l['criado_em']))) ?></td></tr><?php endforeach; ?>
    </tbody></table></div><?php endif; ?>
    <?php else: ?>
    <div class="page-header">
        <div><h1>Site novo para <?= e($v['nome']) ?></h1>
            <p class="subtitulo">Feito pelo engenheiro em <?= e(date('d/m H:i', strtotime((string)$v['criado_em']))) ?>. Ainda não está no ar: <?= $acao && $acao['status'] === 'aguardando' ? 'aprove em Jarvis → Aprovações.' : 'esta versão já foi decidida.' ?></p></div>
        <?php if ($acao && $acao['status'] === 'aguardando'): ?><a class="btn" href="jarvis.php?aba=aprovacoes#a<?= (int)$acao['id'] ?>">Aprovar ou recusar</a><?php endif; ?>
    </div>
    <?php if ($v['descricao']): ?><p class="dica"><?= e($v['descricao']) ?></p><?php endif; ?>
    <div class="es-telas">
        <div class="es-tela es-cel"><span>Celular (390 px)</span><iframe src="<?= e($src) ?>" title="Prévia no celular" sandbox="allow-scripts allow-forms" loading="lazy"></iframe></div>
        <div class="es-tela es-pc"><span>Computador</span><iframe src="<?= e($src) ?>" title="Prévia no computador" sandbox="allow-scripts allow-forms" loading="lazy"></iframe></div>
    </div>
    <?php endif; ?>
</main>
</div>
</body>
</html>
