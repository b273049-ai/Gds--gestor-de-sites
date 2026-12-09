<?php
if (!function_exists('menu_item')) { http_response_code(404); exit; } // só funciona incluído pelas telas do painel
$estudioLiberado = empresa_pode_usar_estudio((int)empresa_id_atual());
$mods = modulos_atuais();
$soRastreio = ($mods['empresa']['segmento_slug'] ?? '') === 'rastreio-motoboy';
?>
<button class="sidebar-toggle" onclick="document.body.classList.toggle('sidebar-aberta')" aria-label="Abrir menu"><?= icone('menu', 20) ?></button>
<div class="sidebar-overlay" onclick="document.body.classList.remove('sidebar-aberta')"></div>
<aside class="sidebar">
    <div class="sidebar-brand"><span class="brand-logo">G</span><div><strong>Meu Negócio</strong><small><?= e($soRastreio ? 'Rastreamento de entregas' : (atendimento_modos()[$mods['modo']]['nome'] ?? 'GDS')) ?></small></div><?= sidebar_recolher_botao() ?></div>
    <nav>
        <?php if ($soRastreio):
            // Segmento "Rastreamento de motoboys": painel enxuto, só o que a loja usa
            $abaR = basename($_SERVER['PHP_SELF']) === 'rastreio.php' ? ($_GET['aba'] ?? 'mapa') : '';
            foreach (['mapa' => ['mapa', 'Mapa ao vivo'], 'motoboys' => ['cracha', 'Motoboys'], 'historico' => ['historico', 'Histórico'], 'ajustes' => ['desktop', 'Loja e TV']] as $k => [$ic, $rot]): ?>
            <a href="/empresa/rastreio.php<?= $k !== 'mapa' ? '?aba=' . $k : '' ?>" class="<?= $abaR === $k ? 'active' : '' ?><?= $k === 'mapa' ? ' destaque' : '' ?>"><?= icone($ic) ?><span><?= e($rot) ?></span></a>
        <?php endforeach; else: ?>
        <?= menu_item('/empresa/index.php', 'index.php', 'dashboard', 'Dashboard') ?>
        <?= menu_item('/empresa/desempenho.php', 'desempenho.php', 'grafico', 'Desempenho') ?>
        <?php if ($estudioLiberado): ?><?= menu_item('/empresa/ia_estudio.php', 'ia_estudio.php', 'brilho', 'Estúdio IA', 'destaque') ?><?php else: ?><?= menu_item('/empresa/meu_site.php', 'meu_site.php', 'globo', 'Meu site') ?><?php endif; ?>
        <div class="sidebar-grupo">Atendimento</div>
        <?php if (modulo_ativo('agenda')): ?><?= menu_item('/empresa/agenda.php', 'agenda.php', 'calendario', 'Agenda') ?><?php endif; ?>
        <?php if (modulo_ativo('agenda')): ?><?= menu_item('/empresa/caixa.php', 'caixa.php', 'dinheiro', 'Caixa e comandas') ?><?php endif; ?>
        <?php if (modulo_ativo('delivery')): ?><?= menu_item('/empresa/gestor.php', 'gestor.php', 'pacote', 'Gestor de pedidos', 'destaque') ?><?php endif; ?>
        <?php if (modulo_ativo('delivery')): ?><?= menu_item('/empresa/pdv.php', 'pdv.php', 'mais', 'Novo pedido (balcão)') ?><?= menu_item('/empresa/entregas.php', 'entregas.php', 'dinheiro', 'Entregas e fechamento') ?><?php endif; ?>
        <?php if (modulo_ativo('delivery') || modulo_ativo('orcamentos')): ?><?= menu_item('/empresa/pedidos.php', 'pedidos.php', modulo_ativo('delivery') ? 'pacote' : 'prancheta', modulos_rotulo_pedidos()) ?><?php endif; ?>
        <?php if (modulo_ativo('delivery')): ?><?= menu_item('/empresa/restaurante.php', 'restaurante.php', 'calendario', 'Reservas, fila e mesas') ?><?= menu_item('/empresa/mesas.php', 'mesas.php', 'layout', 'QR Code das mesas') ?><?php endif; ?>
        <?php if (modulo_ativo('agenda')): ?><?= menu_item('/empresa/clube.php', 'clube.php', 'estrela', 'Clube e pacotes') ?><?php endif; ?>
        <?php if (modulo_ativo('imoveis')): ?><?= menu_item('/empresa/imoveis.php', 'imoveis.php', 'casa', 'Imóveis', 'destaque') ?><?php endif; ?>
        <?= menu_item('/empresa/leads.php', 'leads.php', 'funil', 'Contatos e negociações') ?>
        <?= menu_item('/empresa/clientes.php', 'clientes.php', 'usuarios', 'Clientes') ?>
        <?= menu_item('/empresa/whatsapp.php', 'whatsapp.php', 'chat', 'WhatsApp automático') ?>
        <div class="sidebar-grupo">Meu catálogo</div>
        <?= menu_item('/empresa/servicos.php', 'servicos.php', $mods['modo'] === 'catalogo' ? 'pacote' : 'tesoura', modulos_rotulo_catalogo()) ?>
        <?php if (modulo_ativo('equipe')): ?><?= menu_item('/empresa/profissionais.php', 'profissionais.php', 'cracha', 'Equipe') ?><?php endif; ?>
        <?= menu_item('/empresa/recursos.php', 'recursos.php', 'estrela', 'Recursos do site') ?>
        <?php
        // Telas dos recursos ligados (treino e vale-presente aparecem só para quem usa)
        $recMenu = [];
        try { $rq = $GLOBALS['pdo']->prepare("SELECT recursos FROM sites WHERE empresa_id=?"); $rq->execute([(int)empresa_id_atual()]); $recMenu = (array)json_decode((string)$rq->fetchColumn(), true); } catch (Throwable $e) {}
        if (!empty($recMenu['treino']['ativo'])) echo menu_item('/empresa/treinos.php', 'treinos.php', 'calendario', 'Treinos dos alunos');
        if (!empty($recMenu['vale']['ativo'])) echo menu_item('/empresa/vales.php', 'vales.php', 'cupom', 'Vales-presente');
        if (!modulo_ativo('delivery') && array_filter(['reserva', 'fila', 'garcom'], fn($k) => !empty($recMenu[$k]['ativo']))) echo menu_item('/empresa/restaurante.php', 'restaurante.php', 'calendario', 'Reservas, fila e mesas');
        ?>
        <?php if (modulo_ativo('cupons')): ?><?= menu_item('/empresa/cupons.php', 'cupons.php', 'cupom', 'Cupons') ?><?php endif; ?>
        <?php if (modulo_ativo('avaliacoes')): ?><?= menu_item('/empresa/avaliacoes.php', 'avaliacoes.php', 'estrela', 'Avaliações') ?><?php endif; ?>
        <?php if (modulo_ativo('rastreio')): ?><?= menu_item('/empresa/rastreio.php', 'rastreio.php', 'mapa', 'Rastreamento de motoboys') ?><?php endif; ?>
        <?php endif; ?>
        <div class="sidebar-grupo">Conta</div>
        <?= menu_item('/empresa/dominio.php', 'dominio.php', 'globo', 'Meu domínio') ?>
        <?= menu_item('/empresa/assinatura.php', 'assinatura.php', 'cartao', 'Minha Assinatura') ?>
        <?= menu_item('/empresa/configuracoes.php', 'configuracoes.php', 'engrenagem', 'Configurações') ?>
    </nav>
    <div class="sidebar-rodape">
        <div class="sidebar-usuario"><span class="avatar"><?= e(mb_strtoupper(mb_substr($_SESSION['nome'] ?? 'E', 0, 1))) ?></span><span><?= e($_SESSION['nome'] ?? '') ?></span></div>
        <a href="/logout.php" class="logout"><?= icone('sair') ?><span>Sair</span></a>
    </div>
</aside>
<?= painel_topo('Meu negócio') ?>
