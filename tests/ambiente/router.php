<?php
// Roteador do servidor embutido do PHP para os TESTES: reproduz as regras do gds/.htaccess
// (o php -S ignora o .htaccess), inclusive os BLOQUEIOS — assim os testes de arquivos sensíveis valem.
$raiz = realpath(__DIR__ . '/../../gds');
$caminho = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '/');
$negar = function () { http_response_code(403); echo 'Forbidden'; return true; };
// RewriteRule ^(sql|includes|config)(/|$) - [F] ; (^|/)\.git ; \.(md|sql|log|bak)$
if (preg_match('#^/(sql|includes|config)(/|$)#', $caminho) || preg_match('#(^|/)\.git#', $caminho) || preg_match('#\.(md|sql|log|bak)$#i', $caminho)) return $negar();
// uploads/.htaccess: nada executável
if (preg_match('#^/uploads/.*\.(php|phtml|phar|pl|py|cgi|sh)$#i', $caminho)) return $negar();
if (preg_match('#^/previa/([a-f0-9]+)/?$#', $caminho, $m)) { $_GET['t'] = $m[1]; require $raiz . '/site/previa.php'; return true; }
if (preg_match('#^/indica/([a-f0-9]+)/?$#', $caminho, $m)) { $_GET['c'] = $m[1]; require $raiz . '/site/indica.php'; return true; }
if ($caminho === '/robots.txt') { $_GET['robots'] = 1; require $raiz . '/site/sitemap.php'; return true; }
if ($caminho === '/sitemap.xml') { require $raiz . '/site/sitemap.php'; return true; }
if ($caminho !== '/' && is_file($raiz . $caminho)) return false;
if (preg_match('#^/([a-zA-Z0-9\-]+)/?$#', $caminho, $m) && !is_dir($raiz . $caminho)) { $_GET['slug'] = $m[1]; require $raiz . '/site/index.php'; return true; }
if ($caminho === '/') { require $raiz . '/index.php'; return true; }
return false;
