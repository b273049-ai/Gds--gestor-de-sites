<?php
// Ícones SVG (traço) usados no painel — sem depender de biblioteca externa.
function icone($nome, $tamanho = 18) {
    static $p = [
        'download'  => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M7 10l5 5 5-5M12 15V3"/>',
        'dashboard' => '<rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/>',
        'predio'    => '<path d="M3 21h18M5 21V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2v16M9 7h2M13 7h2M9 11h2M13 11h2M9 15h2M13 15h2"/>',
        'layout'    => '<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18M9 21V9"/>',
        'tag'       => '<path d="M20.6 13.4 13.4 20.6a2 2 0 0 1-2.8 0L3 13V3h10l7.6 7.6a2 2 0 0 1 0 2.8z"/><circle cx="7.5" cy="7.5" r="1.5"/>',
        'pacote'    => '<path d="M21 8 12 3 3 8v8l9 5 9-5V8z"/><path d="m3 8 9 5 9-5M12 13v8"/>',
        'dinheiro'  => '<rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M6 12h.01M18 12h.01"/>',
        'grafico'   => '<path d="M3 3v18h18"/><path d="m7 15 4-4 3 3 5-6"/>',
        'engrenagem'=> '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/>',
        'sair'      => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>',
        'calendario'=> '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
        'usuarios'  => '<path d="M17 21v-2a4 4 0 0 0-4-4H7a4 4 0 0 0-4 4v2"/><circle cx="10" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.9M16 3.1a4 4 0 0 1 0 7.8"/>',
        'tesoura'   => '<circle cx="6" cy="6" r="3"/><circle cx="6" cy="18" r="3"/><path d="M20 4 8.1 15.9M14.5 14.5 20 20M8.1 8.1 12 12"/>',
        'cracha'    => '<rect x="4" y="3" width="16" height="18" rx="2"/><circle cx="12" cy="10" r="3"/><path d="M8 17c.8-1.5 2.3-2.5 4-2.5s3.2 1 4 2.5"/>',
        'prancheta' => '<rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4V3h6v1M9 10h6M9 14h6M9 18h3"/>',
        'caixa'     => '<path d="M22 12h-6l-2 3h-4l-2-3H2"/><path d="M5.5 5.1 2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.5-6.9A2 2 0 0 0 16.8 4H7.2a2 2 0 0 0-1.7 1.1z"/>',
        'estrela'   => '<path d="m12 2 3.1 6.3 6.9 1-5 4.9 1.2 6.8L12 17.8 5.8 21l1.2-6.8-5-4.9 6.9-1z"/>',
        'cupom'     => '<path d="M3 9a3 3 0 0 0 0 6v3a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-3a3 3 0 0 0 0-6V6a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2z"/><path d="M13 5v2M13 17v2M13 11v2"/>',
        'cartao'    => '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/>',
        'brilho'    => '<path d="M12 3l1.9 5.6L19.5 10l-5.6 1.9L12 17.5l-1.9-5.6L4.5 10l5.6-1.4z"/><path d="M19 3v4M17 5h4M5 17v4M3 19h4"/>',
        'globo'     => '<circle cx="12" cy="12" r="10"/><path d="M2 12h20M12 2a15 15 0 0 1 0 20M12 2a15 15 0 0 0 0 20"/>',
        'olho'      => '<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8S1 12 1 12z"/><circle cx="12" cy="12" r="3"/>',
        'codigo'    => '<path d="m16 18 6-6-6-6M8 6l-6 6 6 6"/>',
        'desktop'   => '<rect x="2" y="3" width="20" height="14" rx="2"/><path d="M8 21h8M12 17v4"/>',
        'tablet'    => '<rect x="4" y="2" width="16" height="20" rx="2"/><path d="M12 18h.01"/>',
        'celular'   => '<rect x="7" y="2" width="10" height="20" rx="2"/><path d="M11 18h2"/>',
        'atualizar' => '<path d="M21 12a9 9 0 1 1-2.6-6.4L21 8"/><path d="M21 3v5h-5"/>',
        'enviar'    => '<path d="m22 2-7 20-4-9-9-4z"/><path d="M22 2 11 13"/>',
        'historico' => '<path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5M12 7v5l3 2"/>',
        'chat'      => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
        'casa'      => '<path d="M3 11l9-7 9 7"/><path d="M5 10v10h14V10"/><path d="M10 20v-6h4v6"/>',
        'funil'     => '<path d="M3 5h18l-7 8v6l-4 2v-8z"/>',
        'mais'      => '<path d="M12 5v14M5 12h14"/>',
        'link'      => '<path d="M10 13a5 5 0 0 0 7.5.5l3-3a5 5 0 0 0-7-7l-1.7 1.7"/><path d="M14 11a5 5 0 0 0-7.5-.5l-3 3a5 5 0 0 0 7 7l1.7-1.7"/>',
        'lapis'     => '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/>',
        'lixeira'   => '<path d="M3 6h18M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/>',
        'menu'      => '<path d="M3 6h18M3 12h18M3 18h18"/>',
        'pulso'     => '<path d="M3 12h4l3-8 4 16 3-8h4"/>',
        'lapis'     => '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/>',
        'lupa'      => '<circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/>',
        'alvo'      => '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5"/><circle cx="12" cy="12" r="1"/>',
        'camadas'   => '<path d="m12 3 9 5-9 5-9-5z"/><path d="m3 13 9 5 9-5"/>',
        'escudo'    => '<path d="M12 3 4 6v6c0 5 3.4 8.3 8 9 4.6-.7 8-4 8-9V6z"/>',
        'chevron'   => '<path d="m6 9 6 6 6-6"/>',
        'seta-cima' => '<path d="M12 19V5M5 12l7-7 7 7"/>',
        'seta-baixo'=> '<path d="M12 5v14M19 12l-7 7-7-7"/>',
        'fechar'    => '<path d="M18 6 6 18M6 6l12 12"/>',
        'painel'    => '<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M9 3v18"/>',
        'ajustes'   => '<path d="M4 6h10M18 6h2M4 12h4M12 12h8M4 18h12M20 18h0"/><circle cx="16" cy="6" r="2"/><circle cx="10" cy="12" r="2"/><circle cx="18" cy="18" r="2"/>',
        'ocultar'   => '<path d="M3 3l18 18M10.6 5.1A10 10 0 0 1 12 5c7 0 11 7 11 7a18 18 0 0 1-3.2 4M6.6 6.6A18 18 0 0 0 1 12s4 7 11 7a10 10 0 0 0 5.4-1.6"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/>',
        'mapa'      => '<path d="M9 4 3 6.5v13L9 17l6 2.5 6-2.5V4l-6 2.5z"/><path d="M9 4v13M15 6.5v13"/>',
    ];
    return '<svg class="ico" data-icone="' . e($nome) . '" width="' . (int)$tamanho . '" height="' . (int)$tamanho . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($p[$nome] ?? '') . '</svg>';
}

function menu_item($href, $arquivo, $icone, $rotulo, $extraClasse = '') {
    $ativo = basename($_SERVER['PHP_SELF']) === $arquivo ? ' active' : '';
    if ($ativo && empty($GLOBALS['gds_pagina_rotulo'])) $GLOBALS['gds_pagina_rotulo'] = $rotulo; // a barra superior mostra onde você está
    return '<a href="' . e($href) . '" class="' . trim($ativo . ' ' . $extraClasse) . '" title="' . e($rotulo) . '"' . ($ativo ? ' aria-current="page"' : '') . '>' . icone($icone) . '<span>' . e($rotulo) . '</span></a>';
}

// Botão de recolher a barra lateral no computador (o estado fica no aparelho; gds-app.js troca e grava)
function sidebar_recolher_botao() {
    return '<button type="button" class="sidebar-recolher js-sidebar-recolher" aria-pressed="false" aria-label="Recolher menu lateral" title="Recolher menu lateral">' . icone('painel', 18) . '</button>';
}

// Barra superior de todas as telas dos painéis + paleta de comandos (Ctrl+K). Chamada no fim de cada _sidebar.php,
// depois do menu (é ele que diz qual é a página atual). A paleta é montada no navegador a partir dos links do menu
// do próprio papel: ela nunca mostra tela de outro papel.
function painel_topo($area) {
    $papel = $_SESSION['role'] ?? '';
    $rotulo = $GLOBALS['gds_pagina_rotulo'] ?? '';
    $nome = (string)($_SESSION['nome'] ?? '');
    $h = '<header class="topo" role="banner"><nav class="topo-trilha" aria-label="Você está em"><span>' . e($area) . '</span>'
       . '<span class="sep" aria-hidden="true">/</span><strong class="js-topo-pagina">' . e($rotulo) . '</strong></nav>'
       . '<button type="button" class="topo-busca js-paleta-abrir" aria-haspopup="dialog" aria-controls="gdsPaleta" aria-label="Buscar ou ir para (Ctrl K)" aria-keyshortcuts="Control+K">' . icone('lupa', 16) . '<span>Buscar ou ir para…</span><kbd>Ctrl K</kbd></button>'
       . '<div class="topo-acoes">';
    if ($papel === 'admin' && function_exists('get_config')) {
        $u = json_decode((string)get_config('cron_ultimo', ''), true);
        $min = is_array($u) && !empty($u['quando']) ? (int)floor((time() - (int)$u['quando']) / 60) : null;
        $emerg = get_config('cerebro_emergencia', '0') === '1';
        $nivel = $emerg ? 'parado' : ($min === null ? 'sem' : ($min >= 20 ? 'atraso' : ($min >= 10 ? 'lento' : 'ok')));
        $txt = $emerg ? 'Parada de emergência' : ($min === null ? 'Sem ciclo registrado' : ($nivel === 'ok' ? 'Sistema em dia' : "Cron há $min min"));
        $h .= '<a class="topo-estado" data-saude="' . $nivel . '" href="/admin/cerebro.php" title="' . e($txt . ($min !== null ? " (último ciclo há $min min)" : '')) . '"><i aria-hidden="true"></i><span>' . e($txt) . '</span></a>';
    }
    if ($papel === 'admin' || $papel === 'vendedor') {
        $jn = (json_decode((string)(function_exists('get_config') ? get_config('jarvis_perfil', '') : ''), true)['nome'] ?? '') ?: 'Jarvis';
        $h .= '<a class="topo-jarvis js-topo-jarvis" href="/' . ($papel === 'admin' ? 'admin' : 'vendedor') . '/jarvis.php" aria-label="Falar com o ' . e($jn) . '">' . icone('chat', 16) . '<span>' . e($jn) . '</span></a>';
    }
    $h .= '<details class="topo-menu"><summary class="topo-usuario" aria-label="Menu da conta"><span class="avatar">' . e(mb_strtoupper(mb_substr($nome ?: 'U', 0, 1))) . '</span><span class="topo-usuario-nome">' . e($nome) . '</span></summary>'
        . '<div class="topo-menu-caixa"><strong>' . e($nome) . '</strong><small>' . e($area) . '</small><a href="/logout.php">' . icone('sair', 16) . ' Sair da conta</a></div></details>';
    $h .= '</div></header>';
    $h .= '<dialog class="paleta" id="gdsPaleta" aria-label="Buscar ou ir para">'
        . '<div class="paleta-campo">' . icone('lupa', 18) . '<label class="sr-only" for="gdsPaletaBusca">Buscar tela ou ação</label>'
        . '<input id="gdsPaletaBusca" type="text" autocomplete="off" placeholder="Digite uma tela ou ação…" role="combobox" aria-expanded="true" aria-controls="gdsPaletaLista" aria-autocomplete="list"><kbd>Esc</kbd></div>'
        . '<ul class="paleta-lista" id="gdsPaletaLista" role="listbox" aria-label="Resultados"></ul>'
        . '<div class="paleta-rodape"><span>↑ ↓ para escolher</span><span>Enter para abrir</span></div></dialog>';
    return $h;
}

// <head> padrão do painel
function painel_head($titulo) {
    // barra lateral recolhida (preferência do aparelho) aplicada antes de desenhar, para a tela não pular
    return '<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">'
         . '<script>try{if(localStorage.getItem("gds-sidebar")==="1")document.documentElement.classList.add("sidebar-recolhida")}catch(e){}</script>'
         . '<title>' . e($titulo) . '</title>'
         . '<link rel="preload" href="/assets/fontes/inter-latin.woff2" as="font" type="font/woff2" crossorigin>'
         . '<link rel="stylesheet" href="/assets/css/style.css?v=12"><script src="/assets/js/gds-painel-editores.js?v=2" defer></script>'
         . '<link rel="manifest" href="/app/manifest.php"><meta name="theme-color" content="#0b0d18">'
         . '<link rel="icon" type="image/png" sizes="192x192" href="/assets/img/app/icone-192.png?v=1"><link rel="apple-touch-icon" href="/assets/img/app/apple-touch-180.png?v=1">'
         . '<meta name="mobile-web-app-capable" content="yes"><meta name="apple-mobile-web-app-capable" content="yes"><meta name="apple-mobile-web-app-title" content="GDS">'
         . '<script src="/assets/js/gds-app.js?v=3" defer></script>'
         . '<meta name="csrf-token" content="' . csrf_token() . '">';
}
