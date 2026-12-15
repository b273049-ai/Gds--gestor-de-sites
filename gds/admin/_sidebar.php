<?php if (!function_exists('menu_item')) { http_response_code(404); exit; } // só funciona incluído pelas telas do painel ?>
<button class="sidebar-toggle" onclick="document.body.classList.toggle('sidebar-aberta')" aria-label="Abrir menu"><?= icone('menu', 20) ?></button>
<div class="sidebar-overlay" onclick="document.body.classList.remove('sidebar-aberta')"></div>
<aside class="sidebar">
    <div class="sidebar-brand"><span class="brand-logo">G</span><div><strong>GDS</strong><small>Painel Admin</small></div><?= sidebar_recolher_botao() ?></div>
    <nav>
        <div class="sidebar-grupo">Visão geral</div>
        <?= menu_item('/admin/jarvis.php', 'jarvis.php', 'estrela', (json_decode((string)get_config('jarvis_perfil', ''), true)['nome'] ?? '') ?: 'Jarvis') ?>
        <?= menu_item('/admin/index.php', 'index.php', 'dashboard', 'Dashboard') ?>
        <?= menu_item('/admin/relatorios.php', 'relatorios.php', 'grafico', 'Relatórios') ?>
        <?= menu_item('/admin/cerebro.php', 'cerebro.php', 'brilho', 'Cérebro') ?>
        <div class="sidebar-grupo">Clientes da plataforma</div>
        <?= menu_item('/admin/empresas.php', 'empresas.php', 'predio', 'Empresas') ?>
        <?= menu_item('/admin/financeiro.php', 'financeiro.php', 'dinheiro', 'Financeiro') ?>
        <div class="sidebar-grupo">Catálogo</div>
        <?= menu_item('/admin/planos.php', 'planos.php', 'pacote', 'Planos') ?>
        <?= menu_item('/admin/segmentos.php', 'segmentos.php', 'tag', 'Segmentos') ?>
        <?= menu_item('/admin/templates.php', 'templates.php', 'layout', 'Templates') ?>
        <div class="sidebar-grupo">Sistema</div>
        <?= menu_item('/admin/prospeccao.php', 'prospeccao.php', 'usuarios', 'Prospecção de clientes') ?>
        <?= menu_item('/admin/vendedores.php', 'vendedores.php', 'cracha', 'Vendedores') ?>
        <?= menu_item('/admin/ligacoes.php', 'ligacoes.php', 'celular', 'Ligações') ?>
        <?= menu_item('/admin/comercial.php', 'comercial.php', 'funil', 'Inteligência Comercial') ?>
        <?= menu_item('/admin/marketing.php', 'marketing.php', 'brilho', 'Marketing com IA') ?>
        <?= menu_item('/admin/atendimento_ia.php', 'atendimento_ia.php', 'chat', 'Respostas do direct') ?>
        <?= menu_item('/admin/whatsapp.php', 'whatsapp.php', 'chat', 'WhatsApp') ?>
        <?= menu_item('/admin/dominios.php', 'dominios.php', 'globo', 'Domínios') ?>
        <?= menu_item('/admin/configuracoes.php', 'configuracoes.php', 'engrenagem', 'Configurações') ?>
        <?= menu_item('/admin/diagnostico.php', 'diagnostico.php', 'olho', 'Diagnóstico') ?>
        <?= menu_item('/admin/backup.php', 'backup.php', 'download', 'Backup do banco') ?>
    </nav>
    <div class="sidebar-rodape">
        <div class="sidebar-usuario"><span class="avatar"><?= e(mb_strtoupper(mb_substr($_SESSION['nome'] ?? 'A', 0, 1))) ?></span><span><?= e($_SESSION['nome'] ?? '') ?></span></div>
        <a href="/logout.php" class="logout"><?= icone('sair') ?><span>Sair</span></a>
    </div>
</aside>
<?= painel_topo('Admin') ?>
