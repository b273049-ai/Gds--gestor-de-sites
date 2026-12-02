<?php
// Manifesto do app do painel (celular/Android): é o que faz o painel virar um aplicativo instalável
// e o que o app de Android (TWA) abre. Sem dados de ninguém: só nome, cores e ícones.
header('Content-Type: application/manifest+json; charset=utf-8');
header('Cache-Control: public, max-age=3600');
header('X-Content-Type-Options: nosniff');
$v = '1';
echo json_encode([
    'id' => '/app',
    'name' => 'GDS — Gestor de Sites',
    'short_name' => 'GDS',
    'description' => 'Painel do GDS: empresas, vendas, WhatsApp e o Jarvis no seu celular.',
    'lang' => 'pt-BR',
    'dir' => 'ltr',
    'start_url' => '/login.php?app=1',
    'scope' => '/',
    'display' => 'standalone',
    'display_override' => ['standalone', 'minimal-ui'],
    'orientation' => 'any',
    'background_color' => '#0b0d18',
    'theme_color' => '#0b0d18',
    'categories' => ['business', 'productivity'],
    'icons' => [
        ['src' => "/assets/img/app/icone-192.png?v=$v", 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
        ['src' => "/assets/img/app/icone-512.png?v=$v", 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
        ['src' => "/assets/img/app/icone-maskable-512.png?v=$v", 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
    ],
    'shortcuts' => [
        ['name' => 'Jarvis', 'short_name' => 'Jarvis', 'url' => '/admin/jarvis.php?app=1', 'icons' => [['src' => "/assets/img/app/icone-192.png?v=$v", 'sizes' => '192x192']]],
        ['name' => 'Painel', 'short_name' => 'Painel', 'url' => '/login.php?app=1', 'icons' => [['src' => "/assets/img/app/icone-192.png?v=$v", 'sizes' => '192x192']]],
    ],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
