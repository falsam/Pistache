<?php
declare(strict_types=1);

/*
 * Pistache — moteur sans base de données.
 * Toutes les données vivent dans des fichiers JSON du dossier data/.
 * PHP 8.1+ recommandé (fonctionne dès PHP 8.0).
 */

define('ROOT', dirname(__DIR__));
define('DATA_DIR', ROOT . '/data');

// Detection de la reecriture cote PHP : certains hebergeurs refusent
// le drapeau E= du .htaccess (erreur 500 sur les URLs propres).
// Si la requete arrive sur un chemin propre avec un parametre route,
// c'est que la regle de reecriture a fonctionne.
if (empty($_SERVER['PISTACHE_REWRITE']) && !empty($_GET['route'])) {
    $reqPath = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '';
    if (!str_ends_with($reqPath, '/index.php') && $reqPath !== 'index.php') {
        $_SERVER['PISTACHE_REWRITE'] = '1';
    }
}

session_set_cookie_params([
    'httponly' => true,
    'samesite' => 'Lax',
    'secure'   => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
]);
session_start();

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: same-origin');
// Les articles/pages d'admin peuvent contenir du JS libre (fonctionnalite
// assumee) : la CSP bloque donc surtout l'embarquement et les objets.
header("Content-Security-Policy: default-src 'self' https: data: blob:; "
    . "script-src 'self' 'unsafe-inline' https:; style-src 'self' 'unsafe-inline' https:; "
    . "img-src 'self' https: data:; media-src 'self' https: blob:; "
    . "object-src 'none'; base-uri 'self'; frame-ancestors 'self'; form-action 'self'");

// Un parametre tableau (?q[]=x, title[]=x) ne doit pas provoquer d'erreur
// fatale : tout devient chaine vide, sauf permissions[] (liste attendue).
foreach ($_GET as $k => $v) {
    if (!is_scalar($v)) $_GET[$k] = '';
}
foreach ($_POST as $k => $v) {
    if ($k === 'permissions') {
        $_POST[$k] = is_array($v) ? array_filter($v, 'is_scalar') : [];
    } elseif (!is_scalar($v)) {
        $_POST[$k] = '';
    }
}

/* ---------- JSON ---------- */

function data_file(string $name): string
{
    return DATA_DIR . '/' . $name . '.json';
}

/** Lit un fichier JSON ; renvoie $default s'il est absent ou illisible. */
function load_json(string $name, mixed $default = []): mixed
{
    $file = data_file($name);
    if (!is_file($file)) {
        return $default;
    }
    $raw = file_get_contents($file);
    if ($raw === false || trim($raw) === '') {
        return $default;
    }
    $data = json_decode($raw, true);
    return (json_last_error() === JSON_ERROR_NONE) ? $data : $default;
}

/** Écrit un fichier JSON de façon atomique (fichier temporaire + rename). */
function save_json(string $name, mixed $data): bool
{
    if (!is_dir(DATA_DIR)) {
        mkdir(DATA_DIR, 0775, true);
    }
    $file = data_file($name);
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        return false;
    }
    $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
    if (file_put_contents($tmp, $json . "\n", LOCK_EX) === false) {
        return false;
    }
    return rename($tmp, $file);
}

/* ---------- Configuration & langue ---------- */

function config(): array
{
    static $cfg = null;
    if ($cfg === null) {
        $cfg = array_merge([
            'site_title'    => 'Pistache',
            'site_subtitle' => '',
            'theme'         => 'default',
            'default_lang'  => 'fr',
            'per_page'      => 10,
            'max_upload_mb' => 20,
            'footer_text'   => '',
            'rewrite'       => false,
        ], load_json('config', []));
    }
    return $cfg;
}

function save_config(array $changes): void
{
    save_json('config', array_merge(config(), $changes));
}

/** Langues disponibles = fichiers lang/<code>.json présents. */
function available_langs(): array
{
    $langs = [];
    foreach (glob(ROOT . '/lang/*.json') ?: [] as $f) {
        $langs[] = basename($f, '.json');
    }
    sort($langs);
    return $langs ?: ['fr'];
}

function current_lang(): string
{
    $langs = available_langs();
    if (!empty($_GET['lang']) && in_array($_GET['lang'], $langs, true)) {
        $_SESSION['lang'] = $_GET['lang'];
    }
    $lang = $_SESSION['lang'] ?? config()['default_lang'];
    return in_array($lang, $langs, true) ? $lang : $langs[0];
}

/** Traduction d'une clé d'interface, repli sur le français puis sur la clé. */
function t(string $key): string
{
    static $dicts = [];
    $lang = current_lang();
    foreach ([$lang, 'fr'] as $l) {
        if (!isset($dicts[$l])) {
            $raw = @file_get_contents(ROOT . '/lang/' . $l . '.json');
            $dicts[$l] = $raw ? (json_decode($raw, true) ?: []) : [];
        }
        if (isset($dicts[$l][$key])) {
            return (string) $dicts[$l][$key];
        }
    }
    return $key;
}

/* ---------- Petits utilitaires ---------- */

function e(mixed $v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}

/** Retire les accents sans dépendre d'iconv (résultat variable selon l'hébergeur). */
function strip_accents(string $text): string
{
    static $map = [
        'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'å' => 'a', 'æ' => 'ae',
        'ç' => 'c', 'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e',
        'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i', 'ñ' => 'n',
        'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o', 'œ' => 'oe', 'ø' => 'o',
        'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u', 'ý' => 'y', 'ÿ' => 'y', 'ß' => 'ss',
    ];
    return strtr(mb_strtolower($text, 'UTF-8'), $map);
}

function slugify(string $text): string
{
    $text = trim(preg_replace('/[^a-z0-9]+/', '-', strip_accents($text)), '-');
    return $text !== '' ? $text : 'article-' . date('Ymd-His');
}

function unique_slug(string $slug, array $items, ?string $exceptId = null): string
{
    $taken = [];
    foreach ($items as $it) {
        if (($it['id'] ?? null) !== $exceptId && isset($it['slug'])) {
            $taken[$it['slug']] = true;
        }
    }
    $base = $slug;
    $n = 2;
    while (isset($taken[$slug])) {
        $slug = $base . '-' . $n++;
    }
    return $slug;
}

/** Minuscules sans accents, pour une recherche tolérante. */
function fold(string $text): string
{
    return strip_accents($text);
}

function excerpt(string $html, int $len = 220): string
{
    // Scripts et styles retires avant strip_tags, sinon leur code
    // se retrouverait en texte dans l'extrait.
    $html = preg_replace('#<(script|style)\b.*?</\1>#is', ' ', $html);
    $text = trim(preg_replace('/\s+/', ' ', strip_tags($html)));
    if (mb_strlen($text) <= $len) {
        return $text;
    }
    return rtrim(mb_substr($text, 0, $len)) . '…';
}

function base_url(): string
{
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/index.php')), '/');
    return $dir === '' ? '' : $dir;
}

/** URL propre si la réécriture est active, sinon ?route=… (voir .htaccess). */
function rewrite_active(): bool
{
    // Reecriture detectee sur la requete, ou forcee dans les Reglages
    // (hebergeur ou la detection ne peut pas se faire depuis l'accueil).
    return !empty($_SERVER['PISTACHE_REWRITE']) || !empty(config()['rewrite']);
}

function url(string $path = ''): string
{
    $path = ltrim($path, '/');
    if (rewrite_active()) {
        return base_url() . '/' . $path;
    }
    // Sans réécriture (php -S sans routeur, hébergeur sans mod_rewrite…)
    if ($path === '') {
        return base_url() . '/index.php';
    }
    $parts = explode('?', $path, 2);
    $u = base_url() . '/index.php?route=' . urlencode($parts[0]);
    if (isset($parts[1])) {
        $u .= '&' . $parts[1];
    }
    return $u;
}

/**
 * Réécrit src="/uploads/…" et href="/uploads/…" avec le préfixe du blog
 * quand il est installé dans un sous-dossier (ex. localhost/pistache),
 * sinon le navigateur cherche l'image à la racine du serveur : 404.
 */
function fix_upload_urls(string $html): string
{
    $base = base_url();
    // Normaliser les chemins d'uploads : un article ecrit en local
    // dans un sous-dossier (/pistache/uploads/...) doit s'afficher
    // en production a la racine, et inversement.
    $html = preg_replace('#(src|href)="(?:/[^"/]+)?/uploads/#',
        '$1="' . $base . '/uploads/', $html);
    // Chemins relatifs assets/... du contenu : en URL propre
    // (/article/slug), le navigateur les chercherait dans /article/.
    $html = preg_replace('#(src|href)="(?:\./)?(assets|uploads)/#',
        '$1="' . $base . '/$2/', $html);
    // Chemins assets/... dans le JavaScript du contenu (demos qui
    // chargent leurs images par nom) : memes regles, sinon en URL
    // propre /article/slug ils partent dans /article/assets/.
    $html = preg_replace('#([\'"])(?:\./)?(assets|uploads)/#',
        '$1' . $base . '/$2/', $html);
    // Liens internes par slug : <a href="mon-article"> pointe vers
    // l'article ou la page portant ce slug, reecriture ou non.
    // Sans cela, le navigateur resout le lien par rapport a l'URL
    // courante (/article/autre-chose) et tombe en 404.
    if (str_contains($html, 'href="')) {
        $slugs = [];
        foreach (articles() as $a) {
            $slugs[$a['slug']] = 'article/' . $a['slug'];
        }
        foreach (load_json('pages', []) as $p) {
            $slugs[$p['slug']] ??= 'page/' . $p['slug'];
        }
        $html = preg_replace_callback('#href="([a-z0-9][a-z0-9-]*)"#i',
            fn($m) => isset($slugs[$m[1]])
                ? 'href="' . e(url($slugs[$m[1]])) . '"' : $m[0], $html);
    }
    return $html;
}

/**
 * Champ cache a placer dans les formulaires GET (recherche) : sans
 * reecriture d'URLs, l'action vaut index.php?route=search, mais le
 * navigateur remplace la chaine de requete par les champs du formulaire
 * et route=search disparait — on retombe sur l'accueil, recherche perdue.
 */
function route_field(string $route): string
{
    return !rewrite_active()
        ? '<input type="hidden" name="route" value="' . e($route) . '">' : '';
}

function redirect(string $path): never
{
    header('Location: ' . url($path));
    exit;
}

function flash(string $msg, string $type = 'ok'): void
{
    $_SESSION['flash'] = ['msg' => $msg, 'type' => $type];
}

function take_flash(): ?array
{
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}

/* ---------- CSRF ---------- */

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_check(): void
{
    // Envoi plus gros que post_max_size : PHP vide $_POST et $_FILES, le
    // jeton semble absent. Ce n'est pas un problème CSRF, le dire clairement.
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'
        && empty($_POST) && empty($_FILES)
        && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        http_response_code(413);
        exit(t('upload_too_big_php')
            . ' (post_max_size=' . ini_get('post_max_size') . ')');
    }
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
        http_response_code(403);
        exit('Jeton CSRF invalide. Rechargez la page et réessayez.');
    }
}

/* ---------- Utilisateurs & autorisations ---------- */

/*
 * Autorisations par utilisateur (cases à cocher dans l'administration) :
 *  create  : créer des articles (édition)
 *  edit    : modifier les articles (les siens ; tous si "edit_all")
 *  edit_all: modifier les articles des autres
 *  delete  : supprimer des articles et des médias (suppression)
 *  media   : envoyer et gérer des médias
 *  pages   : créer/modifier des pages statiques HTML
 *  admin   : tout, y compris utilisateurs, réglages, thèmes et pages PHP
 */
function all_permissions(): array
{
    return ['create', 'edit', 'edit_all', 'delete', 'media', 'pages', 'admin'];
}

function users(): array
{
    return load_json('users', []);
}

function find_user(string $id): ?array
{
    foreach (users() as $u) {
        if (($u['id'] ?? '') === $id) {
            return $u;
        }
    }
    return null;
}

function current_user(): ?array
{
    if (empty($_SESSION['user_id'])) {
        return null;
    }
    return find_user($_SESSION['user_id']);
}

function can(string $perm): bool
{
    $u = current_user();
    if ($u === null) {
        return false;
    }
    $perms = $u['permissions'] ?? [];
    return in_array('admin', $perms, true) || in_array($perm, $perms, true);
}

function require_login(): array
{
    $u = current_user();
    if ($u === null) {
        redirect('admin/login');
    }
    return $u;
}

function require_perm(string $perm): void
{
    require_login();
    if (!can($perm)) {
        http_response_code(403);
        render_message(t('forbidden'), t('forbidden_text'));
        exit;
    }
}

/* ---------- Articles ---------- */

function articles(): array
{
    $list = load_json('articles', []);
    usort($list, fn($a, $b) => strcmp($b['date'] ?? '', $a['date'] ?? ''));
    return $list;
}

function published_articles(): array
{
    $lang = current_lang();
    $published = array_filter(articles(),
        fn($a) => ($a['status'] ?? 'published') === 'published');
    $inLang = array_filter($published, function ($a) use ($lang) {
        $al = $a['lang'] ?? 'all';
        return $al === 'all' || $al === $lang;
    });
    // Aucun article dans cette langue : on montre tout plutôt qu'un site vide.
    return array_values($inLang ?: $published);
}

/**
 * Flux d'accueil : articles publiés + pages statiques cochées
 * « dans le flux » (option indépendante du menu), triés par date décroissante.
 */
function feed_items(): array
{
    $items = [];
    foreach (published_articles() as $a) {
        $a['url'] = 'article/' . $a['slug'];
        $items[] = $a;
    }
    foreach (load_json('pages', []) as $p) {
        if (empty($p['in_feed'])
            || ($p['status'] ?? 'published') !== 'published'
            || !in_array($p['lang'] ?? 'all', ['all', current_lang()], true)) {
            continue;
        }
        $file = ROOT . '/pages/' . basename($p['file'] ?? '');
        $raw = is_file($file) ? (string) file_get_contents($file) : '';
        // Le PHP de la page n'est jamais execute dans le flux. Le
        // JavaScript est conserve : un canvas de page doit pouvoir
        // vivre dans sa carte, comme celui d'un article. L'extrait
        // texte, lui, retire scripts et styles (voir excerpt()).
        $raw = preg_replace('/<\?(?:php|=).*?\?>/s', ' ', $raw);
        $items[] = [
            'title' => $p['title'],
            'url' => 'page/' . $p['slug'],
            'content' => $raw,
            'excerpt' => $p['excerpt'] ?? '',
            'date' => $p['date'] ?? $p['updated_at'] ?? '',
            'author_name' => '',
        ];
    }
    usort($items, fn($a, $b) => strcmp($b['date'] ?? '', $a['date'] ?? ''));
    return $items;
}

function find_article(string $slug): ?array
{
    foreach (articles() as $a) {
        if (($a['slug'] ?? '') === $slug) {
            return $a;
        }
    }
    return null;
}

/** Recherche plein texte (titre + contenu), insensible aux accents et à la casse. */
function search_articles(string $query): array
{
    $words = array_filter(explode(' ', fold(trim($query))));
    if (!$words) {
        return [];
    }
    // Articles et pages statiques publiees : une page du flux
    // (ex. presentation d'un projet) doit se retrouver a la
    // recherche comme un article.
    $items = [];
    foreach (published_articles() as $a) {
        $a['url'] = 'article/' . $a['slug'];
        $items[] = $a;
    }
    foreach (load_json('pages', []) as $p) {
        // Une page ni dans le menu ni dans le flux est volontairement
        // discrete : elle ne doit pas ressortir a la recherche.
        if (($p['status'] ?? 'published') !== 'published'
            || (empty($p['in_menu']) && empty($p['in_feed']))
            || !in_array($p['lang'] ?? 'all', ['all', current_lang()], true)) {
            continue;
        }
        $file = ROOT . '/pages/' . basename($p['file'] ?? '');
        $raw = is_file($file) ? (string) file_get_contents($file) : '';
        $raw = preg_replace('/<\?(?:php|=).*?\?>/s', ' ', $raw);
        $items[] = [
            'title' => $p['title'],
            'url' => 'page/' . $p['slug'],
            'content' => $raw,
            'excerpt' => $p['excerpt'] ?? '',
            'date' => $p['date'] ?? $p['updated_at'] ?? '',
            'author_name' => '',
        ];
    }
    $results = [];
    foreach ($items as $a) {
        $haystack = fold(($a['title'] ?? '') . ' ' . ($a['excerpt'] ?? '') . ' ' . strip_tags($a['content'] ?? ''));
        $score = 0;
        foreach ($words as $w) {
            $score += substr_count($haystack, $w);
            if (str_contains(fold($a['title'] ?? ''), $w)) {
                $score += 5;
            }
        }
        if ($score > 0) {
            $results[] = ['article' => $a, 'score' => $score];
        }
    }
    usort($results, fn($x, $y) => $y['score'] <=> $x['score']);
    return array_column($results, 'article');
}

/**
 * Nettoie le HTML d'un article/page pour les non-administrateurs :
 * balises sûres uniquement, pas de script, pas d'attributs on*.
 */
function sanitize_html(string $html): string
{
    $allowed = '<p><br><strong><em><u><s><a><img><ul><ol><li><blockquote>'
        . '<h2><h3><h4><pre><code><table><thead><tbody><tr><th><td>'
        . '<figure><figcaption><video><source><audio><hr><div><span>';
    $html = strip_tags($html, $allowed);
    // Attributs dangereux : gestionnaires d'evenements, style (injection
    // CSS), srcset/formaction/xlink:href (contournements classiques).
    $html = preg_replace('/\s(on\w+|style|srcset|formaction|xlink:href)\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $html);
    // Protocoles dangereux, avec ou sans guillemets, espaces/tabulations
    // intercalees comprises (java\tscript: est execute par les navigateurs).
    $html = preg_replace_callback(
        '/(href|src)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))/i',
        function ($m) {
            $val = $m[2] !== '' ? $m[2] : ($m[3] !== '' ? $m[3] : ($m[4] ?? ''));
            $clean = preg_replace('/[\x00-\x20]/', '', html_entity_decode($val, ENT_QUOTES, 'UTF-8'));
            if (preg_match('/^(javascript|vbscript|data\s*:\s*text\/html)/i', $clean)) {
                return $m[1] . '="#"';
            }
            return $m[0];
        }, $html);
    return $html;
}

/** Contenu tel qu'il sera enregistré selon les droits de l'auteur. */
function prepare_content(string $html): string
{
    return can('admin') ? $html : sanitize_html($html);
}
