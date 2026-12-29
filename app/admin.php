<?php
declare(strict_types=1);

/* Administration : connexion, articles, médias, pages, utilisateurs, réglages. */

function admin_route(array $seg): void
{
    $action = $seg[1] ?? '';

    // Première installation : aucun utilisateur -> création de l'administrateur.
    if (users() === [] && $action !== 'install') {
        redirect('admin/install');
    }

    switch ($action) {
        case 'install':  admin_install(); break;
        case 'login':    admin_login(); break;
        case 'logout':   admin_logout(); break;
        case '':         admin_dashboard(); break;
        case 'articles': admin_articles($seg); break;
        case 'media':    admin_media($seg); break;
        case 'pages':    admin_pages($seg); break;
        case 'users':    admin_users($seg); break;
        case 'settings': admin_settings(); break;
        case 'backup':   admin_backup($seg); break;
        default:
            http_response_code(404);
            render_admin('404', '<p>' . e(t('not_found')) . '</p>');
    }
}

function admin_install(): void
{
    if (users() !== []) {
        redirect('admin/login');
    }
    $error = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $name  = trim($_POST['name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $pass  = $_POST['password'] ?? '';
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($pass) < 10) {
            $error = t('install_error');
        } else {
            save_json('users', [[
                'id' => bin2hex(random_bytes(8)),
                'name' => $name,
                'email' => $email,
                'password_hash' => password_hash($pass, PASSWORD_DEFAULT),
                'permissions' => ['admin'],
                'created_at' => date('c'),
            ]]);
            flash(t('install_done'));
            redirect('admin/login');
        }
    }
    $html = ($error ? '<p class="flash flash-error">' . e($error) . '</p>' : '')
        . '<p>' . e(t('install_text')) . '</p>'
        . '<form method="post" class="form">' . csrf_field()
        . '<label>' . e(t('name')) . '<input name="name" required></label>'
        . '<label>' . e(t('email')) . '<input name="email" type="email" required></label>'
        . '<label>' . e(t('password')) . ' (10+) <input name="password" type="password" required minlength="10"></label>'
        . '<button type="submit">' . e(t('create_admin')) . '</button></form>';
    render_admin(t('install'), $html);
}

function admin_login(): void
{
    if (current_user()) {
        redirect('admin');
    }
    $error = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $email = trim($_POST['email'] ?? '');
        // Frein anti-force-brute par IP + e-mail, conserve cote serveur
        // (un frein par session se contourne en changeant de cookie) :
        // au-dela de 10 echecs en 15 minutes, attente progressive.
        $key = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . '|' . strtolower($email));
        $throttle = load_json('login-throttle', []);
        $now = time();
        $throttle = array_filter($throttle, fn($v) => ($v['until'] ?? 0) > $now - 900);
        $tries = $throttle[$key]['tries'] ?? 0;
        if ($tries >= 10) {
            sleep(min(10, $tries - 8));
        }
        $found = null;
        foreach (users() as $u) {
            if (strcasecmp($u['email'], $email) === 0) {
                $found = $u;
            }
        }
        // Verification meme si l'e-mail est inconnu (temps de reponse
        // constant, pas d'enumeration des comptes).
        $hash = $found['password_hash']
            ?? '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG';
        if ($found && password_verify($_POST['password'] ?? '', $hash)) {
            unset($throttle[$key]);
            save_json('login-throttle', $throttle);
            session_regenerate_id(true);
            $_SESSION['user_id'] = $found['id'];
            redirect('admin');
        }
        $throttle[$key] = ['tries' => $tries + 1, 'until' => $now];
        save_json('login-throttle', $throttle);
        $error = t('login_error');
    }
    $html = ($error ? '<p class="flash flash-error">' . e($error) . '</p>' : '')
        . '<form method="post" class="form">' . csrf_field()
        . '<label>' . e(t('email')) . '<input name="email" type="email" required autofocus></label>'
        . '<label>' . e(t('password')) . '<input name="password" type="password" required></label>'
        . '<button type="submit">' . e(t('login')) . '</button></form>';
    render_admin(t('login'), $html);
}

function admin_logout(): void
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $_SESSION = [];
        session_destroy();
    }
    redirect('');
}

function admin_dashboard(): void
{
    $u = require_login();
    $html = '<p>' . e(t('welcome')) . ' ' . e($u['name']) . '.</p><ul class="stats">'
        . '<li>' . count(articles()) . ' ' . e(t('articles')) . '</li>'
        . '<li>' . count(load_json('pages', [])) . ' ' . e(t('pages')) . '</li>'
        . '<li>' . count(load_json('media', [])) . ' ' . e(t('media')) . '</li>'
        . '<li>' . count(users()) . ' ' . e(t('users')) . '</li></ul>';
    if (can('create')) {
        $html .= '<p><a class="button" href="' . e(url('admin/articles/new')) . '">+ '
            . e(t('new_article')) . '</a></p>';
    }
    render_admin(t('dashboard'), $html);
}

/* ---------- Articles ---------- */

function can_edit_article(array $a): bool
{
    $u = current_user();
    if (!$u || !can('edit')) {
        return false;
    }
    return can('edit_all') || ($a['author_id'] ?? '') === $u['id'];
}

function admin_articles(array $seg): void
{
    require_login();
    $sub = $seg[2] ?? '';

    if ($sub === 'new' || $sub === 'edit') {
        $article = null;
        if ($sub === 'edit') {
            foreach (articles() as $a) {
                if ($a['id'] === ($seg[3] ?? '')) {
                    $article = $a;
                }
            }
            if (!$article || !can_edit_article($article)) {
                http_response_code(403);
                render_admin(t('forbidden'), '<p>' . e(t('forbidden_text')) . '</p>');
                return;
            }
        } elseif (!can('create')) {
            require_perm('create');
        }
        article_form($article);
        return;
    }

    if ($sub === 'delete' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        require_perm('delete');
        $list = array_values(array_filter(articles(), fn($a) => $a['id'] !== ($_POST['id'] ?? '')));
        save_json('articles', $list);
        flash(t('deleted'));
        redirect('admin/articles');
    }

    // Liste
    $rows = '';
    foreach (articles() as $a) {
        $rows .= '<tr><td><a href="' . e(url('article/' . $a['slug'])) . '">' . e($a['title']) . '</a></td>'
            . '<td>' . e($a['status'] === 'draft' ? t('draft') : t('published')) . '</td>'
            . '<td>' . e($a['lang'] ?? 'all') . '</td>'
            . '<td>' . e(substr($a['date'] ?? '', 0, 10)) . '</td>'
            . '<td>' . e($a['author_name'] ?? '') . '</td><td class="actions">';
        if (can_edit_article($a)) {
            $rows .= '<a href="' . e(url('admin/articles/edit/' . $a['id'])) . '">' . e(t('edit')) . '</a> ';
        }
        if (can('delete')) {
            $rows .= '<form method="post" action="' . e(url('admin/articles/delete')) . '" class="inline"'
                . ' onsubmit="return confirm(\'' . e(t('confirm_delete')) . '\')">'
                . csrf_field() . '<input type="hidden" name="id" value="' . e($a['id']) . '">'
                . '<button type="submit" class="danger">' . e(t('delete')) . '</button></form>';
        }
        $rows .= '</td></tr>';
    }
    $html = (can('create')
            ? '<p><a class="button" href="' . e(url('admin/articles/new')) . '">+ ' . e(t('new_article')) . '</a></p>'
            : '')
        . '<div class="table-wrap"><table><thead><tr><th>' . e(t('title')) . '</th><th>' . e(t('status'))
        . '</th><th>' . e(t('language')) . '</th><th>Date</th><th>' . e(t('author')) . '</th><th></th></tr></thead>'
        . '<tbody>' . $rows . '</tbody></table></div>';
    render_admin(t('articles'), $html);
}

function article_form(?array $article): void
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $u = current_user();
        $title = trim($_POST['title'] ?? '');
        if ($title === '') {
            flash(t('title_required'), 'error');
        } else {
            $list = articles();
            $now = date('c');
            if ($article) {
                foreach ($list as &$a) {
                    if ($a['id'] === $article['id']) {
                        $a['title'] = $title;
                        $a['slug'] = unique_slug(slugify($_POST['slug'] ?: $title), $list, $a['id']);
                        $a['content'] = prepare_content($_POST['content'] ?? '');
                        $a['editor'] = !empty($_POST['quill']) ? 'quill' : 'html';
                        $a['excerpt'] = trim($_POST['excerpt'] ?? '');
                        $a['status'] = ($_POST['status'] ?? '') === 'draft' ? 'draft' : 'published';
                        $a['lang'] = in_array($_POST['lang'] ?? 'all', array_merge(['all'], available_langs()), true)
                            ? $_POST['lang'] : 'all';
                        $ts = $_POST['date'] ? strtotime($_POST['date']) : false;
                        $a['date'] = $ts ? date('c', $ts) : $a['date'];
                        $a['updated_at'] = $now;
                    }
                }
                unset($a);
            } else {
                $list[] = [
                    'id' => bin2hex(random_bytes(8)),
                    'title' => $title,
                    'slug' => unique_slug(slugify($_POST['slug'] ?: $title), $list),
                    'content' => prepare_content($_POST['content'] ?? ''),
                    'editor' => !empty($_POST['quill']) ? 'quill' : 'html',
                    'excerpt' => trim($_POST['excerpt'] ?? ''),
                    'status' => ($_POST['status'] ?? '') === 'draft' ? 'draft' : 'published',
                    'lang' => in_array($_POST['lang'] ?? 'all', array_merge(['all'], available_langs()), true)
                        ? $_POST['lang'] : 'all',
                    'date' => ($ts = strtotime($_POST['date'] ?? '')) ? date('c', $ts) : $now,
                    'author_id' => $u['id'],
                    'author_name' => $u['name'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            save_json('articles', $list);
            flash(t('saved'));
            redirect('admin/articles');
        }
    }

    $a = $article ?? ['title' => '', 'slug' => '', 'content' => '', 'status' => 'published',
                      'lang' => 'all', 'date' => date('c')];
    $langOptions = '<option value="all">' . e(t('all_languages')) . '</option>';
    foreach (available_langs() as $l) {
        $langOptions .= '<option value="' . e($l) . '"' . ($a['lang'] === $l ? ' selected' : '') . '>'
            . e(strtoupper($l)) . '</option>';
    }
    $useQuill = ($a['editor'] ?? null) === 'quill'
        || (!isset($a['editor'])
            && !preg_match('/<(canvas|script|table|div|figure|iframe|hr|details|section)[\s>]/i', $a['content'])
            && !preg_match('/class\s*=\s*"(?!ql-)[^"]*"/i', $a['content']));
    $html = '<form method="post" class="form">' . csrf_field()
        . '<label>' . e(t('title')) . '<input name="title" required value="' . e($a['title']) . '"></label>'
        . '<label>Slug<input name="slug" value="' . e($a['slug']) . '" placeholder="auto"></label>'
        . '<div class="row"><label>' . e(t('status')) . '<select name="status">'
        . '<option value="published"' . ($a['status'] === 'published' ? ' selected' : '') . '>' . e(t('published')) . '</option>'
        . '<option value="draft"' . ($a['status'] === 'draft' ? ' selected' : '') . '>' . e(t('draft')) . '</option>'
        . '</select></label>'
        . '<label>' . e(t('language')) . '<select name="lang">' . $langOptions . '</select></label>'
        . '<label>Date<input type="datetime-local" name="date" value="'
        . e(date('Y-m-d\TH:i', strtotime($a['date']))) . '"></label></div>'
        . '<label>' . e(t('summary')) . '<textarea name="excerpt" rows="3">'
        . e($a['excerpt'] ?? '') . '</textarea></label>'
        . '<link rel="stylesheet" href="' . e(base_url()) . '/assets/vendor/quill.snow.css">'
        . '<div id="quill-editor"></div>'
        . '<label id="html-editor">' . e(t('content')) . ' (HTML)'
        . '<span class="toolbar" data-target="content"></span>'
        . '<textarea id="content" name="content" rows="18">' . e($a['content']) . '</textarea></label>'
        . '<label class="check editor-check"><input type="checkbox" id="quill-toggle" name="quill" value="1"'
        . ($useQuill ? ' checked' : '') . '> Quill</label>'
        . '<script src="' . e(base_url()) . '/assets/vendor/quill.js"></script>'
        . media_picker_html('content')
        . '<button type="submit">' . e(t('save')) . '</button></form>';
    render_admin($article ? t('edit_article') : t('new_article'), $html);
}

/* ---------- Médias ---------- */

function media_kind(string $ext): ?string
{
    return match (strtolower($ext)) {
        'jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'avif' => 'images',
        'mp4', 'webm', 'mov', 'm4v' => 'videos',
        'mp3', 'ogg', 'wav', 'm4a', 'flac' => 'audio',
        'pdf', 'zip', 'txt', 'md', 'doc', 'docx', 'xls', 'xlsx', 'odt' => 'documents',
        default => null,
    };
}

/** Convertit une valeur php.ini (2M, 512K, 1G…) en octets. 0 ou -1 = illimité. */
function ini_bytes(string $value): int
{
    $value = trim($value);
    if ($value === '' || $value === '0' || $value === '-1') {
        return PHP_INT_MAX;
    }
    $number = (int) $value;
    return match (strtoupper(substr($value, -1))) {
        'G' => $number * 1024 * 1024 * 1024,
        'M' => $number * 1024 * 1024,
        'K' => $number * 1024,
        default => $number,
    };
}

/**
 * Limite d'envoi réellement applicable : le réglage du blog, mais aussi
 * upload_max_filesize et post_max_size de PHP, souvent plus bas (vidéos !).
 */
function effective_upload_max(): int
{
    return min(
        (int) config()['max_upload_mb'] * 1024 * 1024,
        ini_bytes((string) ini_get('upload_max_filesize')),
        ini_bytes((string) ini_get('post_max_size'))
    );
}

/** Mention « max X » pour les écrans d'envoi, avec la cause si PHP limite. */
function upload_max_hint(): string
{
    $hint = 'max ' . format_bytes(effective_upload_max());
    if (effective_upload_max() < (int) config()['max_upload_mb'] * 1024 * 1024) {
        $hint .= ' — ' . t('upload_limit_php')
            . ' (upload_max_filesize=' . ini_get('upload_max_filesize')
            . ', post_max_size=' . ini_get('post_max_size') . ')';
    }
    return $hint;
}

/** Envoi d'un média : validation puis enregistrement. Renvoie ok/media ou ok=false/error. */
function handle_media_upload(): array
{
    $f = $_FILES['file'] ?? null;
    $max = (int) config()['max_upload_mb'] * 1024 * 1024;
    if (!$f) {
        return ['ok' => false, 'error' => t('upload_error')];
    }
    // Fichier refusé par PHP avant même d'arriver au blog (fréquent en vidéo).
    if ($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE) {
        return ['ok' => false, 'error' => t('upload_too_big_php')
            . ' (upload_max_filesize=' . ini_get('upload_max_filesize')
            . ', post_max_size=' . ini_get('post_max_size') . ')'];
    }
    if ($f['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => t('upload_error')];
    }
    if ($f['size'] > $max) {
        return ['ok' => false, 'error' => t('upload_too_big')];
    }
    $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
    $kind = media_kind($ext);
    // SVG : accepté, mais on refuse tout script embarqué.
    if ($kind === null || ($ext === 'svg' && preg_match(
            '/<script|<foreignObject|on\w+\s*=|javascript\s*:|data\s*:\s*text\/html/i',
            (string) file_get_contents($f['tmp_name'])))) {
        return ['ok' => false, 'error' => t('upload_type_refused')];
    }
    $mime = mime_content_type($f['tmp_name']) ?: '';
    $mimeOk = match ($kind) {
        'images' => str_starts_with($mime, 'image/'),
        'videos' => str_starts_with($mime, 'video/'),
        'audio' => str_starts_with($mime, 'audio/') || $mime === 'application/ogg',
        default => !str_contains($mime, 'php') && !str_contains($mime, 'html'),
    };
    if (!$mimeOk) {
        return ['ok' => false, 'error' => t('upload_type_refused')];
    }
    // Nom régénéré : slug du nom d'origine + suffixe aléatoire anti-collision.
    $name = slugify(pathinfo($f['name'], PATHINFO_FILENAME)) . '-' . bin2hex(random_bytes(3)) . '.' . $ext;
    $dir = ROOT . '/uploads/' . $kind;
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
    if (!move_uploaded_file($f['tmp_name'], $dir . '/' . $name)) {
        return ['ok' => false, 'error' => t('upload_error')];
    }
    $entry = [
        'id' => bin2hex(random_bytes(8)),
        'file' => $kind . '/' . $name,
        'original_name' => $f['name'],
        'kind' => $kind,
        'size' => $f['size'],
        'mime' => $mime,
        'uploaded_by' => current_user()['name'],
        'uploaded_at' => date('c'),
    ];
    $media = load_json('media', []);
    $media[] = $entry;
    save_json('media', $media);
    return ['ok' => true, 'media' => $entry];
}

/**
 * Sélecteur de médias pour l'éditeur : cliquer un média l'insère à la
 * position du curseur ; on peut aussi envoyer un nouveau fichier sans
 * quitter l'article. Les URLs insérées portent le bon préfixe.
 */
function media_picker_html(string $targetId): string
{
    if (!can('media')) {
        return '';
    }
    $buttons = '';
    foreach (array_reverse(load_json('media', [])) as $m) {
        $u = base_url() . '/uploads/' . $m['file'];
        $preview = $m['kind'] === 'images'
            ? '<img src="' . e($u) . '" alt="">'
            : '<span class="doc-icon">' . e(strtoupper(pathinfo($m['file'], PATHINFO_EXTENSION))) . '</span>';
        $buttons .= '<button type="button" class="media-pick" data-url="' . e($u)
            . '" data-kind="' . e($m['kind']) . '" data-name="' . e($m['original_name']) . '">'
            . $preview . '<span>' . e($m['original_name']) . '</span></button>';
    }
    return '<fieldset class="media-picker" data-target="' . e($targetId)
        . '" data-upload-url="' . e(url('admin/media/upload-ajax')) . '">'
        . '<legend>' . e(t('insert_media')) . '</legend>'
        . '<div class="row"><input type="file" class="media-file">'
        . '<button type="button" class="media-upload">' . e(t('upload_and_insert')) . '</button></div>'
        . '<p class="hint">' . e(upload_max_hint()) . '</p>'
        . '<p class="hint">' . e(t('choose_media')) . '</p>'
        . '<div class="media-pick-grid">' . $buttons . '</div></fieldset>';
}

function admin_media(array $seg): void
{
    require_perm('media');
    $sub = $seg[2] ?? '';

    if (($sub === 'upload' || $sub === 'upload-ajax') && $_SERVER['REQUEST_METHOD'] === 'POST') {
        // Plus gros que post_max_size : $_POST/$_FILES vides, répondre en
        // JSON pour l'éditeur plutôt qu'un faux échec CSRF / réseau.
        if ($sub === 'upload-ajax' && empty($_POST) && empty($_FILES)
            && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
            http_response_code(413);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => t('upload_too_big_php')
                . ' (post_max_size=' . ini_get('post_max_size') . ')']);
            exit;
        }
        csrf_check();
        $result = handle_media_upload();
        if ($sub === 'upload-ajax') {
            header('Content-Type: application/json; charset=utf-8');
            if (!$result['ok']) {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => $result['error']]);
            } else {
                $m = $result['media'];
                echo json_encode(['ok' => true,
                    'url' => base_url() . '/uploads/' . $m['file'],
                    'kind' => $m['kind'], 'name' => $m['original_name']]);
            }
            exit;
        }
        flash($result['ok'] ? t('uploaded') : $result['error'],
              $result['ok'] ? 'ok' : 'error');
        redirect('admin/media');
    }

    if ($sub === 'delete' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        require_perm('delete');
        $media = load_json('media', []);
        foreach ($media as $m) {
            if ($m['id'] === ($_POST['id'] ?? '')) {
                $path = realpath(ROOT . '/uploads/' . $m['file']);
                if ($path && str_starts_with($path, realpath(ROOT . '/uploads') . DIRECTORY_SEPARATOR)) {
                    @unlink($path);
                }
            }
        }
        save_json('media', array_values(array_filter($media, fn($m) => $m['id'] !== ($_POST['id'] ?? ''))));
        flash(t('deleted'));
        redirect('admin/media');
    }

    $cards = '';
    foreach (array_reverse(load_json('media', [])) as $m) {
        $u = base_url() . '/uploads/' . $m['file'];
        $preview = match ($m['kind']) {
            'images' => '<img src="' . e($u) . '" alt="">',
            'videos' => '<video src="' . e($u) . '" controls preload="metadata"></video>',
            'audio' => '<audio src="' . e($u) . '" controls preload="metadata"></audio>',
            default => '<span class="doc-icon">' . e(strtoupper(pathinfo($m['file'], PATHINFO_EXTENSION))) . '</span>',
        };
        $cards .= '<figure class="media-card">' . $preview
            . '<figcaption>' . e($m['original_name']) . '<br>'
            . '<input readonly value="' . e($u) . '" onclick="this.select()">'
            . (can('delete')
                ? '<form method="post" action="' . e(url('admin/media/delete')) . '"'
                  . ' onsubmit="return confirm(\'' . e(t('confirm_delete')) . '\')">'
                  . csrf_field() . '<input type="hidden" name="id" value="' . e($m['id']) . '">'
                  . '<button class="danger" type="submit">' . e(t('delete')) . '</button></form>'
                : '')
            . '</figcaption></figure>';
    }
    $html = '<form method="post" enctype="multipart/form-data" action="' . e(url('admin/media/upload')) . '" class="form">'
        . csrf_field()
        . '<label>' . e(t('upload')) . ' (' . e(upload_max_hint()) . ')'
        . '<input type="file" name="file" required></label>'
        . '<button type="submit">' . e(t('upload')) . '</button></form>'
        . '<div class="media-grid">' . $cards . '</div>';
    render_admin(t('media'), $html);
}

/* ---------- Pages statiques ---------- */

/*
 * Une page = une entrée dans data/pages.json + un fichier dans pages/.
 * Type "html" : contenu HTML (+ JavaScript si l'auteur est admin).
 * Type "php"  : fichier .php inclus dans la mise en page — réservé aux
 *               administrateurs, car c'est du code exécuté par le serveur.
 */
function admin_pages(array $seg): void
{
    require_perm('pages');
    $sub = $seg[2] ?? '';
    $pages = load_json('pages', []);

    if ($sub === 'delete' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        require_perm('delete');
        foreach ($pages as $p) {
            if ($p['id'] === ($_POST['id'] ?? '')) {
                @unlink(ROOT . '/pages/' . basename($p['file']));
            }
        }
        save_json('pages', array_values(array_filter($pages, fn($p) => $p['id'] !== ($_POST['id'] ?? ''))));
        flash(t('deleted'));
        redirect('admin/pages');
    }

    if ($sub === 'new' || $sub === 'edit') {
        $page = null;
        if ($sub === 'edit') {
            foreach ($pages as $p) {
                if ($p['id'] === ($seg[3] ?? '')) {
                    $page = $p;
                }
            }
            if (!$page) {
                http_response_code(404);
                render_admin('404', '<p>' . e(t('not_found')) . '</p>');
                return;
            }
        }
        page_form($page, $pages);
        return;
    }

    $rows = '';
    foreach ($pages as $p) {
        $rows .= '<tr><td><a href="' . e(url('page/' . $p['slug'])) . '">' . e($p['title']) . '</a></td>'
            . '<td>' . e($p['type']) . '</td>'
            . '<td>' . e(t(($p['status'] ?? 'published') === 'draft' ? 'draft' : 'published')) . '</td>'
            . '<td>' . e($p['lang'] ?? 'all') . '</td>'
            . '<td>' . (!empty($p['in_menu']) ? '✓' : '') . '</td>'
            . '<td>' . (!empty($p['in_feed']) ? '✓' : '') . '</td>'
            . '<td class="actions"><a href="' . e(url('admin/pages/edit/' . $p['id'])) . '">' . e(t('edit')) . '</a> ';
        if (can('delete')) {
            $rows .= '<form method="post" action="' . e(url('admin/pages/delete')) . '" class="inline"'
                . ' onsubmit="return confirm(\'' . e(t('confirm_delete')) . '\')">'
                . csrf_field() . '<input type="hidden" name="id" value="' . e($p['id']) . '">'
                . '<button class="danger" type="submit">' . e(t('delete')) . '</button></form>';
        }
        $rows .= '</td></tr>';
    }
    $html = '<p><a class="button" href="' . e(url('admin/pages/new')) . '">+ ' . e(t('new_page')) . '</a></p>'
        . '<div class="table-wrap"><table><thead><tr><th>' . e(t('title')) . '</th><th>Type</th><th>'
        . e(t('status')) . '</th><th>' . e(t('language')) . '</th><th>'
        . e(t('in_menu')) . '</th><th>' . e(t('in_feed')) . '</th><th></th></tr></thead><tbody>' . $rows . '</tbody></table></div>';
    render_admin(t('pages'), $html);
}

function page_form(?array $page, array $pages): void
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $title = trim($_POST['title'] ?? '');
        $type = ($_POST['type'] ?? 'html') === 'php' ? 'php' : 'html';
        if ($type === 'php' && !can('admin')) {
            flash(t('php_admin_only'), 'error');
            redirect('admin/pages');
        }
        if ($title === '') {
            flash(t('title_required'), 'error');
            redirect('admin/pages');
        }
        $slug = unique_slug(slugify($_POST['slug'] ?: $title), $pages, $page['id'] ?? null);
        $file = $slug . '.' . $type;
        $content = $_POST['content'] ?? '';
        if ($type === 'html' && !can('admin')) {
            $content = sanitize_html($content);
        }
        if (!is_dir(ROOT . '/pages')) {
            mkdir(ROOT . '/pages', 0775, true);
        }
        // Ancien fichier renommé/supprimé si le slug ou le type a changé.
        if ($page && $page['file'] !== $file) {
            @unlink(ROOT . '/pages/' . basename($page['file']));
        }
        file_put_contents(ROOT . '/pages/' . $file, $content, LOCK_EX);

        $entry = [
            'id' => $page['id'] ?? bin2hex(random_bytes(8)),
            'title' => $title,
            'slug' => $slug,
            'type' => $type,
            'file' => $file,
            'in_menu' => !empty($_POST['in_menu']),
            'in_feed' => !empty($_POST['in_feed']),
            'status' => ($_POST['status'] ?? 'published') === 'draft' ? 'draft' : 'published',
            'lang' => in_array($_POST['lang'] ?? 'all', array_merge(['all'], available_langs()), true)
                ? $_POST['lang'] : 'all',
            'date' => ($ts = strtotime($_POST['date'] ?? '')) ? date('c', $ts)
                : ($page['date'] ?? date('c')),
            'order' => (int) ($_POST['order'] ?? 0),
            'excerpt' => trim($_POST['excerpt'] ?? ''),
            'updated_at' => date('c'),
        ];
        if ($page) {
            foreach ($pages as &$p) {
                if ($p['id'] === $page['id']) {
                    $p = $entry;
                }
            }
            unset($p);
        } else {
            $pages[] = $entry;
        }
        save_json('pages', $pages);
        flash(t('saved'));
        redirect('admin/pages');
    }

    $p = $page ?? ['title' => '', 'slug' => '', 'type' => 'html', 'in_menu' => true,
                   'in_feed' => false, 'order' => 0, 'file' => '', 'date' => date('c'),
                   'status' => 'published', 'lang' => 'all'];
    $p += ['status' => 'published', 'lang' => 'all'];
    $langOptions = '<option value="all">' . e(t('all_languages')) . '</option>';
    foreach (available_langs() as $l) {
        $langOptions .= '<option value="' . e($l) . '"' . ($p['lang'] === $l ? ' selected' : '') . '>'
            . e(strtoupper($l)) . '</option>';
    }
    $content = ($p['file'] && is_file(ROOT . '/pages/' . $p['file']))
        ? file_get_contents(ROOT . '/pages/' . basename($p['file'])) : '';
    $phpOption = can('admin')
        ? '<option value="php"' . ($p['type'] === 'php' ? ' selected' : '') . '>PHP (+ HTML/JS)</option>' : '';
    $html = '<form method="post" class="form">' . csrf_field()
        . '<label>' . e(t('title')) . '<input name="title" required value="' . e($p['title']) . '"></label>'
        . '<div class="row"><label>Slug<input name="slug" value="' . e($p['slug']) . '" placeholder="auto"></label>'
        . '<label>Type<select name="type">'
        . '<option value="html"' . ($p['type'] === 'html' ? ' selected' : '') . '>HTML</option>'
        . $phpOption . '</select></label>'
        . '<label>' . e(t('order')) . '<input type="number" name="order" value="' . (int) $p['order'] . '"></label></div>'
        . '<div class="row"><label>' . e(t('status')) . '<select name="status">'
        . '<option value="published"' . ($p['status'] === 'published' ? ' selected' : '') . '>' . e(t('published')) . '</option>'
        . '<option value="draft"' . ($p['status'] === 'draft' ? ' selected' : '') . '>' . e(t('draft')) . '</option>'
        . '</select></label>'
        . '<label>' . e(t('language')) . '<select name="lang">' . $langOptions . '</select></label></div>'
        . '<label class="check"><input type="checkbox" name="in_menu" value="1"'
        . (!empty($p['in_menu']) ? ' checked' : '') . '> ' . e(t('in_menu')) . '</label>'
        . '<label class="check"><input type="checkbox" name="in_feed" value="1"'
        . (!empty($p['in_feed']) ? ' checked' : '') . '> ' . e(t('in_feed')) . '</label>'
        . '<label>Date<input type="datetime-local" name="date" value="'
        . e(date('Y-m-d\TH:i', strtotime($p['date'] ?? $p['updated_at'] ?? 'now'))) . '"></label>'
        . '<label>' . e(t('summary')) . '<textarea name="excerpt" rows="3">'
        . e($p['excerpt'] ?? '') . '</textarea></label>'
        . '<label>' . e(t('content')) . ' (HTML)'
        . '<span class="toolbar" data-target="content"></span>'
        . '<textarea id="content" name="content" rows="18">' . e($content) . '</textarea></label>'
        . media_picker_html('content')
        . '<button type="submit">' . e(t('save')) . '</button></form>';
    render_admin($page ? t('edit_page') : t('new_page'), $html);
}

/* ---------- Utilisateurs ---------- */

function admin_users(array $seg): void
{
    require_perm('admin');
    $sub = $seg[2] ?? '';
    $users = users();

    if ($sub === 'delete' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        if (($_POST['id'] ?? '') === current_user()['id']) {
            flash(t('cannot_delete_self'), 'error');
        } else {
            save_json('users', array_values(array_filter($users, fn($u) => $u['id'] !== ($_POST['id'] ?? ''))));
            flash(t('deleted'));
        }
        redirect('admin/users');
    }

    if ($sub === 'new' || $sub === 'edit') {
        $user = null;
        if ($sub === 'edit') {
            $user = find_user($seg[3] ?? '');
            if (!$user) {
                http_response_code(404);
                render_admin('404', '<p>' . e(t('not_found')) . '</p>');
                return;
            }
        }
        user_form($user, $users);
        return;
    }

    $rows = '';
    foreach ($users as $u) {
        $rows .= '<tr><td>' . e($u['name']) . '</td><td>' . e($u['email']) . '</td>'
            . '<td>' . e(implode(', ', $u['permissions'])) . '</td>'
            . '<td class="actions"><a href="' . e(url('admin/users/edit/' . $u['id'])) . '">' . e(t('edit')) . '</a> ';
        if ($u['id'] !== current_user()['id']) {
            $rows .= '<form method="post" action="' . e(url('admin/users/delete')) . '" class="inline"'
                . ' onsubmit="return confirm(\'' . e(t('confirm_delete')) . '\')">'
                . csrf_field() . '<input type="hidden" name="id" value="' . e($u['id']) . '">'
                . '<button class="danger" type="submit">' . e(t('delete')) . '</button></form>';
        }
        $rows .= '</td></tr>';
    }
    $html = '<p><a class="button" href="' . e(url('admin/users/new')) . '">+ ' . e(t('new_user')) . '</a></p>'
        . '<div class="table-wrap"><table><thead><tr><th>' . e(t('name')) . '</th><th>' . e(t('email'))
        . '</th><th>' . e(t('permissions')) . '</th><th></th></tr></thead><tbody>' . $rows . '</tbody></table></div>';
    render_admin(t('users'), $html);
}

function user_form(?array $user, array $users): void
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $name = trim($_POST['name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $pass = $_POST['password'] ?? '';
        $perms = array_values(array_intersect(all_permissions(), $_POST['permissions'] ?? []));
        foreach ($users as $u) {
            if (strcasecmp($u['email'], $email) === 0 && $u['id'] !== ($user['id'] ?? '')) {
                flash(t('email_taken'), 'error');
                redirect('admin/users');
            }
        }
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)
            || (!$user && mb_strlen($pass) < 10) || ($pass !== '' && mb_strlen($pass) < 10)) {
            flash(t('user_error'), 'error');
            redirect('admin/users');
        }
        if ($user) {
            $admins = array_filter($users, fn($x) => in_array('admin', $x['permissions'] ?? [], true));
            if (count($admins) === 1 && in_array('admin', $user['permissions'] ?? [], true)
                && !in_array('admin', $perms, true)) {
                flash(t('last_admin'), 'error');
                redirect('admin/users');
            }
            foreach ($users as &$u) {
                if ($u['id'] === $user['id']) {
                    $u['name'] = $name;
                    $u['email'] = $email;
                    $u['permissions'] = $perms;
                    if ($pass !== '') {
                        $u['password_hash'] = password_hash($pass, PASSWORD_DEFAULT);
                    }
                }
            }
            unset($u);
        } else {
            $users[] = [
                'id' => bin2hex(random_bytes(8)),
                'name' => $name,
                'email' => $email,
                'password_hash' => password_hash($pass, PASSWORD_DEFAULT),
                'permissions' => $perms,
                'created_at' => date('c'),
            ];
        }
        save_json('users', $users);
        flash(t('saved'));
        redirect('admin/users');
    }

    $u = $user ?? ['name' => '', 'email' => '', 'permissions' => ['create', 'edit', 'media']];
    $checks = '';
    foreach (all_permissions() as $perm) {
        $checks .= '<label class="check"><input type="checkbox" name="permissions[]" value="' . e($perm) . '"'
            . (in_array($perm, $u['permissions'], true) ? ' checked' : '') . '> '
            . e(t('perm_' . $perm)) . ' <code>' . e($perm) . '</code></label>';
    }
    $html = '<form method="post" class="form">' . csrf_field()
        . '<label>' . e(t('name')) . '<input name="name" required value="' . e($u['name']) . '"></label>'
        . '<label>' . e(t('email')) . '<input name="email" type="email" required value="' . e($u['email']) . '"></label>'
        . '<label>' . e(t('password')) . ($user ? ' (' . e(t('keep_empty')) . ')' : ' (10+)')
        . '<input name="password" type="password" autocomplete="new-password"></label>'
        . '<fieldset><legend>' . e(t('permissions')) . '</legend>' . $checks . '</fieldset>'
        . '<button type="submit">' . e(t('save')) . '</button></form>';
    render_admin($user ? t('edit_user') : t('new_user'), $html);
}

/* ---------- Réglages ---------- */

function admin_settings(): void
{
    require_perm('admin');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $theme = in_array($_POST['theme'] ?? '', available_themes(), true) ? $_POST['theme'] : 'default';
        $lang = in_array($_POST['default_lang'] ?? '', available_langs(), true) ? $_POST['default_lang'] : 'fr';
        save_config([
            'site_title' => trim($_POST['site_title'] ?? 'Pistache'),
            'site_subtitle' => trim($_POST['site_subtitle'] ?? ''),
            'theme' => $theme,
            'default_lang' => $lang,
            'per_page' => max(1, min(50, (int) ($_POST['per_page'] ?? 10))),
            'max_upload_mb' => max(1, min(200, (int) ($_POST['max_upload_mb'] ?? 20))),
            'footer_text' => trim($_POST['footer_text'] ?? ''),
            'rewrite' => !empty($_POST['rewrite']),
        ]);
        flash(t('saved'));
        redirect('admin/settings');
    }
    $cfg = config();
    $themeOptions = '';
    foreach (available_themes() as $th) {
        $themeOptions .= '<option value="' . e($th) . '"' . ($cfg['theme'] === $th ? ' selected' : '') . '>'
            . e($th) . '</option>';
    }
    $langOptions = '';
    foreach (available_langs() as $l) {
        $langOptions .= '<option value="' . e($l) . '"' . ($cfg['default_lang'] === $l ? ' selected' : '') . '>'
            . e(strtoupper($l)) . '</option>';
    }
    $html = '<form method="post" class="form">' . csrf_field()
        . '<label>' . e(t('site_title')) . '<input name="site_title" value="' . e($cfg['site_title']) . '"></label>'
        . '<label>' . e(t('site_subtitle')) . '<input name="site_subtitle" value="' . e($cfg['site_subtitle']) . '"></label>'
        . '<label>' . e(t('footer_text')) . '<textarea name="footer_text" rows="3">'
        . e($cfg['footer_text'] ?? '') . '</textarea></label>'
        . '<p class="hint">' . e(t('footer_hint')) . '</p>'
        . '<div class="row"><label>' . e(t('theme')) . '<select name="theme">' . $themeOptions . '</select></label>'
        . '<label>' . e(t('default_language')) . '<select name="default_lang">' . $langOptions . '</select></label></div>'
        . '<div class="row"><label>' . e(t('per_page')) . '<input type="number" name="per_page" value="'
        . (int) $cfg['per_page'] . '"></label>'
        . '<label>' . e(t('max_upload')) . '<input type="number" name="max_upload_mb" value="'
        . (int) $cfg['max_upload_mb'] . '"></label></div>'
        . '<label class="check"><input type="checkbox" name="rewrite" value="1"'
        . (!empty($cfg['rewrite']) ? ' checked' : '') . '> ' . e(t('rewrite_urls')) . '</label>'
        . '<button type="submit">' . e(t('save')) . '</button></form>';
    render_admin(t('settings'), $html);
}
