<?php
declare(strict_types=1);

/*
 * Pistache — point d'entrée unique.
 * URLs propres (avec .htaccess) :  /  /article/<slug>  /page/<slug>
 *                                  /search?q=…  /admin/…
 * Sans réécriture : index.php?route=article/<slug>
 */

require __DIR__ . '/app/core.php';
require __DIR__ . '/app/views.php';
require __DIR__ . '/app/admin.php';
require __DIR__ . '/app/backup.php';

$route = trim($_GET['route'] ?? '', '/');
if ($route === '' && rewrite_active()) {
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    $route = trim(substr($path, strlen(base_url())), '/');
}
$seg = $route === '' ? [] : explode('/', $route);

switch ($seg[0] ?? '') {

    case '': // Accueil : derniers articles, paginés
        $all = feed_items();
        $per = max(1, (int) config()['per_page']);
        $pages = max(1, (int) ceil(count($all) / $per));
        $page = min($pages, max(1, (int) ($_GET['p'] ?? 1)));
        $items = array_slice($all, ($page - 1) * $per, $per);
        $html = $items
            ? implode('', array_map('article_card', $items)) . pagination($page, $pages, '')
            : '<p>' . e(t('no_article')) . '</p>';
        render(t('home'), $html);
        break;

    case 'article':
        $a = find_article($seg[1] ?? '');
        $visible = $a && (($a['status'] ?? 'published') === 'published' || can_edit_article($a));
        if (!$visible) {
            http_response_code(404);
            render_message('404', t('not_found'));
            break;
        }
        $date = !empty($a['date']) ? date('d/m/Y', strtotime($a['date'])) : '';
        render($a['title'],
            '<article class="card"><h1>' . e($a['title']) . '</h1>'
            . '<p class="meta">' . e($date) . ' · ' . e($a['author_name'] ?? '') . '</p>'
            . (trim($a['excerpt'] ?? '') !== ''
                ? '<p class="chapeau">' . e(trim($a['excerpt'])) . '</p>' : '')
            . '<div class="content">' . fix_upload_urls($a['content']) . '</div></article>');
        break;

    case 'search':
        $q = trim($_GET['q'] ?? '');
        if ($q === '') {
            // Recherche vide (zone effacee) : retour a l'accueil,
            // pas une page vide.
            redirect('');
        }
        $results = search_articles($q);
        // Pas de second formulaire : celui de l'en-tete suffit, il garde
        // deja le mot cherche affiche.
        $html = '<h1>' . e(t('search')) . '</h1>';
        $html .= '<p>' . count($results) . ' ' . e(t('results_for')) . ' « ' . e($q) . ' »</p>';
        $html .= $results
            ? implode('', array_map('article_card', $results))
            : '<p>' . e(t('no_result')) . '</p>';
        render(t('search'), $html);
        break;

    case 'page': // Page statique HTML ou PHP (dossier pages/)
        $found = null;
        foreach (load_json('pages', []) as $p) {
            if (($p['slug'] ?? '') === ($seg[1] ?? '')) {
                $found = $p;
            }
        }
        $file = $found ? ROOT . '/pages/' . basename($found['file']) : null;
        $visible = $found && (($found['status'] ?? 'published') === 'published' || can('pages'));
        if (!$found || !$visible || !$file || !is_file($file)) {
            http_response_code(404);
            render_message('404', t('not_found'));
            break;
        }
        ob_start();
        if ($found['type'] === 'php') {
            include $file; // HTML + PHP + JavaScript libres (page créée par un admin)
        } else {
            echo file_get_contents($file);
        }
        $content = ob_get_clean();
        render($found['title'], '<article class="card"><h1>' . e($found['title']) . '</h1>'
            . (trim($found['excerpt'] ?? '') !== ''
                ? '<p class="chapeau">' . e(trim($found['excerpt'])) . '</p>' : '')
            . '<div class="content">' . fix_upload_urls($content) . '</div></article>');
        break;

    case 'admin':
        admin_route($seg);
        break;

    default:
        http_response_code(404);
        render_message('404', t('not_found'));
}
