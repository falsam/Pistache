<?php
declare(strict_types=1);

/* Rendu HTML : mise en page publique (thème) et administration. */

function theme_dir(): string
{
    $theme = preg_replace('/[^a-z0-9_-]/i', '', (string) config()['theme']);
    $dir = ROOT . '/themes/' . $theme;
    return is_dir($dir) ? $dir : ROOT . '/themes/default';
}

function theme_url(): string
{
    return base_url() . '/themes/' . basename(theme_dir());
}

function available_themes(): array
{
    $themes = [];
    foreach (glob(ROOT . '/themes/*', GLOB_ONLYDIR) ?: [] as $d) {
        if (is_file($d . '/style.css')) {
            $themes[] = basename($d);
        }
    }
    sort($themes);
    return $themes ?: ['default'];
}

function menu_pages(): array
{
    $pages = load_json('pages', []);
    $pages = array_filter($pages, fn($p) => !empty($p['in_menu'])
        && ($p['status'] ?? 'published') === 'published'
        && in_array($p['lang'] ?? 'all', ['all', current_lang()], true));
    usort($pages, fn($a, $b) => ($a['order'] ?? 0) <=> ($b['order'] ?? 0));
    return array_values($pages);
}

function lang_switcher(): string
{
    $html = '<span class="langs">';
    foreach (available_langs() as $l) {
        $active = $l === current_lang() ? ' class="active"' : '';
        // Sans reecriture, ?lang= seul perdrait route=... et renverrait
        // a l'accueil : on conserve la route courante.
        $href = '?lang=' . $l;
        if (empty($_SERVER['PISTACHE_REWRITE']) && !empty($_GET['route'])) {
            $href = '?route=' . urlencode($_GET['route']) . '&lang=' . $l;
        }
        $html .= '<a' . $active . ' href="' . e($href) . '">' . e(strtoupper($l)) . '</a> ';
    }
    return $html . '</span>';
}

/**
 * Page publique. Un thème peut fournir son propre layout.php recevant
 * $title, $content ; sinon cette mise en page par défaut est utilisée,
 * habillée par le style.css du thème (responsive, mobile d'abord).
 */
function render(string $title, string $content): void
{
    $layout = theme_dir() . '/layout.php';
    if (is_file($layout)) {
        include $layout;
        return;
    }
    $cfg = config();
    $flash = take_flash();
    ?>
<!DOCTYPE html>
<html lang="<?= e(current_lang()) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> — <?= e($cfg['site_title']) ?></title>
<link rel="stylesheet" href="<?= e(base_url()) ?>/assets/blog.css">
<link rel="stylesheet" href="<?= e(theme_url()) ?>/style.css">
<?php // Personnalisation locale, hors distribution : tous les .css de
      // assets/css/ et tous les .js de assets/js/ sont charges dans
      // l'en-tete, par ordre alphabetique. Deposez-y vos bibliotheques
      // (moteur de jeu, framework 3D...) sans toucher au code. Pour
      // maitriser l'ordre de chargement, prefixez : 01-..., 02-...
      foreach (glob(ROOT . '/assets/css/*.css') ?: [] as $f): ?>
<link rel="stylesheet" href="<?= e(base_url()) ?>/assets/css/<?= e(basename($f)) ?>">
<?php endforeach; ?>
<?php foreach (glob(ROOT . '/assets/js/*.js') ?: [] as $f): ?>
<script src="<?= e(base_url()) ?>/assets/js/<?= e(basename($f)) ?>"></script>
<?php endforeach; ?>
</head>
<body>
<header class="site-header">
  <a class="site-title" href="<?= e(url('')) ?>"><?= e($cfg['site_title']) ?></a>
  <?php if ($cfg['site_subtitle'] !== ''): ?>
  <p class="site-subtitle"><?= e($cfg['site_subtitle']) ?></p>
  <?php endif; ?>
  <nav class="site-nav">
    <a href="<?= e(url('')) ?>"><?= e(t('home')) ?></a>
    <?php foreach (menu_pages() as $p): ?>
    <a href="<?= e(url('page/' . $p['slug'])) ?>"><?= e($p['title']) ?></a>
    <?php endforeach; ?>
    <?= lang_switcher() ?>
  </nav>
  <form class="search" action="<?= e(url('search')) ?>" method="get">
    <?= route_field('search') ?>
    <input type="search" name="q" placeholder="<?= e(t('search_placeholder')) ?>"
           value="<?= e($_GET['q'] ?? '') ?>" aria-label="<?= e(t('search')) ?>">
    <button type="submit"><?= e(t('search')) ?></button>
  </form>
</header>
<main class="container">
<?php if ($flash): ?>
  <p class="flash flash-<?= e($flash['type']) ?>"><?= e($flash['msg']) ?></p>
<?php endif; ?>
<?= $content ?>
</main>
<footer class="site-footer">
<?php if (trim($cfg['footer_text'] ?? '') !== ''): ?>
  <div class="footer-text"><?= str_replace(
      ['{year}', '{site}'], [date('Y'), e($cfg['site_title'])], $cfg['footer_text']) ?></div>
<?php else: ?>
  <p><?= e($cfg['site_title']) ?> — <?= e(t('powered_by')) ?></p>
<?php endif; ?>
  <p><a href="<?= e(url('admin')) ?>"><?= e(t('admin')) ?></a></p>
</footer>
</body>
</html>
    <?php
}

function render_message(string $title, string $text): void
{
    render($title, '<article class="card"><h1>' . e($title) . '</h1><p>' . e($text) . '</p></article>');
}

function article_card(array $a): string
{
    $date = !empty($a['date']) ? date('d/m/Y', strtotime($a['date'])) : '';
    $link = url($a['url'] ?? 'article/' . $a['slug']);
    $meta = $date . (!empty($a['author_name']) ? ' · ' . $a['author_name'] : '');
    // Image de couverture : la première image du contenu, affichée dans
    // le flux (accueil et recherche), pas seulement dans l'article ouvert.
    $cover = '';
    if (preg_match('/<img\b[^>]*\bsrc=["\']([^"\']+)["\']/i', $a['content'] ?? '', $m)) {
        $src = fix_upload_urls('src="' . e($m[1]) . '"');
        // Deux fois la meme image : fond flou qui remplit le cadre, et
        // image entiere par-dessus (contain) — une image verticale n'est
        // plus rognee en haut et en bas.
        $cover = '<p class="card-cover"><a href="' . e($link) . '">'
            . '<img class="cover-blur" ' . $src . ' alt="" aria-hidden="true" loading="lazy">'
            . '<img class="cover-main" ' . $src . ' alt="' . e($a['title']) . '" loading="lazy">'
            . '</a></p>';
    }
    if ($cover === '' && preg_match('/<video\b[^>]*\bsrc=["\']([^"\']+)["\']/i', $a['content'] ?? '', $m)) {
        $cover = '<p class="card-cover"><video '
            . fix_upload_urls('src="' . e($m[1]) . '"') . ' controls preload="metadata"></video></p>';
    }
    if ($cover === '' && preg_match('/<audio\b[^>]*\bsrc=["\']([^"\']+)["\']/i', $a['content'] ?? '', $m)) {
        $cover = '<p class="card-audio"><audio '
            . fix_upload_urls('src="' . e($m[1]) . '"') . ' controls preload="metadata"></audio></p>';
    }
    if ($cover === '' && preg_match('/<canvas\b[^>]*>/i', $a['content'] ?? '', $cm)) {
        // Canvas (jeu JavaScript) : on reprend le canvas et les scripts de
        // l'article, dans l'ordre, pour qu'il vive aussi dans le flux.
        // L'id est suffixe pour eviter les collisions entre cartes.
        // Extraction separee canvas/scripts, fusionnee dans l'ordre
        // d'apparition (plus robuste qu'une alternance unique).
        $parts = [];
        if (preg_match_all('#<canvas\b[^>]*>(?:\s*</canvas>)?#is', $a['content'], $m, PREG_OFFSET_CAPTURE)) {
            foreach ($m[0] as $p) { $parts[$p[1]] = $p[0]; }
        }
        if (preg_match_all('#<script\b[^>]*>.*?</script>#is', $a['content'], $m, PREG_OFFSET_CAPTURE)) {
            foreach ($m[0] as $p) { $parts[$p[1]] = $p[0]; }
        }
        ksort($parts);
        $html = implode('', $parts);
        if (preg_match('/<canvas\b[^>]*\bid=["\']([^"\']+)["\']/i', $cm[0], $im)) {
            $newId = $im[1] . '-carte-' . preg_replace('/[^a-z0-9-]/i', '-', $a['slug'] ?? 'article');
            $html = str_replace(['"' . $im[1] . '"', "'" . $im[1] . "'"],
                ['"' . $newId . '"', "'" . $newId . "'"], $html);
        }
        // Execution differee au chargement complet : lance pendant
        // l'analyse de la page, le script mesure un canvas pas encore
        // mis en page (largeur 0) et dessine dans le vide — canvas noir.
        $html = preg_replace_callback('#<script(\b[^>]*)>(.*?)</script>#is',
            function ($m) {
                if (preg_match('/\bsrc\s*=/i', $m[1])) {
                    return $m[0]; // bibliotheque externe : telle quelle
                }
                // DOMContentLoaded, pas load : un media de la page peut
                // retarder load indefiniment, le canvas resterait noir.
                return '<script' . $m[1] . '>(function(){var f=function(){'
                    . $m[2] . '};if(document.readyState==="loading")'
                    . 'document.addEventListener("DOMContentLoaded",f);else f();})();</script>';
            }, $html);
        $cover = '<div class="card-cover card-canvas">' . fix_upload_urls($html) . '</div>';
    }
    // L'extrait sans la légende de l'image de couverture.
    $text = preg_replace('#<figcaption\b.*?</figcaption>#is', ' ', $a['content'] ?? '');
    return '<article class="card article-card">'
        . '<h2><a href="' . e($link) . '">' . e($a['title']) . '</a></h2>'
        . '<p class="meta">' . e($meta) . '</p>'
        . $cover
        . '<p>' . e(trim($a['excerpt'] ?? '') !== '' ? trim($a['excerpt']) : excerpt($text)) . '</p>'
        . '<p><a href="' . e($link) . '">' . e(t('read_more')) . ' →</a></p>'
        . '</article>';
}

function pagination(int $page, int $pages, string $base): string
{
    if ($pages <= 1) {
        return '';
    }
    $sep = str_contains($base, '?') ? '&' : '?';
    $html = '<nav class="pagination">';
    if ($page > 1) {
        $html .= '<a href="' . e(url($base . $sep . 'p=' . ($page - 1))) . '">← ' . e(t('previous')) . '</a> ';
    }
    $html .= '<span>' . $page . ' / ' . $pages . '</span> ';
    if ($page < $pages) {
        $html .= '<a href="' . e(url($base . $sep . 'p=' . ($page + 1))) . '">' . e(t('next')) . ' →</a>';
    }
    return $html . '</nav>';
}

/* ---------- Administration ---------- */

function render_admin(string $title, string $content): void
{
    $u = current_user();
    $flash = take_flash();
    $links = [];
    if ($u) {
        $links[] = ['admin', t('dashboard')];
        $links[] = ['admin/articles', t('articles')];
        if (can('media'))  $links[] = ['admin/media', t('media')];
        if (can('pages'))  $links[] = ['admin/pages', t('pages')];
        if (can('admin'))  $links[] = ['admin/users', t('users')];
        if (can('admin'))  $links[] = ['admin/settings', t('settings')];
        if (can('admin'))  $links[] = ['admin/backup', t('backup')];
    }
    ?>
<!DOCTYPE html>
<html lang="<?= e(current_lang()) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> — <?= e(t('admin')) ?></title>
<link rel="stylesheet" href="<?= e(base_url()) ?>/assets/admin.css">
</head>
<body class="admin">
<header class="admin-header">
  <a href="<?= e(url('admin')) ?>"><strong><?= e(config()['site_title']) ?></strong> · <?= e(t('admin')) ?></a>
  <span>
    <?= lang_switcher() ?>
    <a href="<?= e(url('')) ?>"><?= e(t('view_site')) ?></a>
    <?php if ($u): ?>
    · <?= e($u['name']) ?>
    <form method="post" action="<?= e(url('admin/logout')) ?>" class="inline">
      <?= csrf_field() ?><button type="submit"><?= e(t('logout')) ?></button>
    </form>
    <?php endif; ?>
  </span>
</header>
<?php if ($links): ?>
<nav class="admin-nav">
  <?php foreach ($links as [$path, $label]): ?>
  <a href="<?= e(url($path)) ?>"><?= e($label) ?></a>
  <?php endforeach; ?>
</nav>
<?php endif; ?>
<main class="container">
<?php if ($flash): ?>
  <p class="flash flash-<?= e($flash['type']) ?>"><?= e($flash['msg']) ?></p>
<?php endif; ?>
<h1><?= e($title) ?></h1>
<?= $content ?>
</main>
<script src="<?= e(base_url()) ?>/assets/admin.js"></script>
</body>
</html>
    <?php
}
