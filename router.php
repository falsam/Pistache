<?php
// Routeur pour le serveur de développement PHP :
//   php -S localhost:8000 router.php
$_SERVER['PISTACHE_REWRITE'] = '1';
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$file = __DIR__ . $path;
if ($path !== '/' && is_file($file) && basename($file) !== 'router.php') {
    return false; // fichier statique servi tel quel
}
require __DIR__ . '/index.php';
