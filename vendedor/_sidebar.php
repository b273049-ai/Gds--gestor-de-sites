<?php if (!function_exists('menu_item')) { http_response_code(404); exit; } // só funciona incluído pelas telas do painel ?>
<button class="sidebar-toggle" onclick="document.body.classList.toggle('sidebar-aberta')" aria-label="Abrir menu"><?= icone('menu', 20) ?></button>
<div class="sidebar-overlay" onclick="document.body.classList.remove('sidebar-aberta')"></div>
<aside class="sidebar">
    <div class="sidebar-brand"><span class="brand-logo">G</span><div><strong>GDS</strong><small>Área do vendedor</small></div><?= sidebar_recolher_botao() ?></div>
    <nav>
        <?= menu_item('/vendedor/index.php', 'index.php', 'dashboard', 'Início e ganhos') ?>
        <?= menu_item('/vendedor/jarvis.php', 'jarvis.php', 'estrela', (json_decode((string)get_config('jarvis_perfil', ''), true)['nome'] ?? '') ?: 'Jarvis') ?>
        <?= menu_item('/vendedor/leads.php', 'leads.php', 'usuarios', 'Meus leads') ?>
        <?= menu_item('/vendedor/kit.php', 'kit.php', 'prancheta', 'Kit de vendas') ?>
        <?= menu_item('/vendedor/apresentar.php', 'apresentar.php', 'grafico', 'Modo apresentação') ?>
    </nav>
    <div class="sidebar-rodape">
        <div class="sidebar-usuario"><span class="avatar"><?= e(mb_strtoupper(mb_substr($_SESSION['nome'] ?? 'V', 0, 1))) ?></span><span><?= e($_SESSION['nome'] ?? '') ?></span></div>
        <a href="/logout.php" class="logout"><?= icone('sair') ?><span>Sair</span></a>
    </div>
</aside>
<?= painel_topo('Área do vendedor') ?>
