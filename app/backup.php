<?php
declare(strict_types=1);

/*
 * Sauvegarde / restauration ZIP (administrateurs uniquement).
 * Périmètre strict : uploads/, data/, pages/, themes/ et les dossiers
 * de personnalisation assets/js/, assets/css/, assets/image/.
 * Le code du blog (index.php, app/, lang/, assets/*.js|css, vendor/)
 * n'est jamais touché.
 */

function backup_folders(): array
{
    $folders = ['uploads', 'data', 'pages', 'themes'];
    // Tous les sous-dossiers de personnalisation de assets/ (js, css,
    // image, et tout dossier ajoute par l'utilisateur), sauf vendor/
    // qui contient le code livre avec Pistache (Quill).
    foreach (glob(ROOT . '/assets/*', GLOB_ONLYDIR) ?: [] as $dir) {
        $name = basename($dir);
        if ($name !== 'vendor') {
            $folders[] = 'assets/' . $name;
        }
    }
    sort($folders);
    return $folders;
}

/** Extensions autorisées à la restauration, par dossier. */
function backup_allowed(string $folder, string $file): bool
{
    $base = basename($file);
    // .htaccess (protections) et .gitkeep (dossiers vides versionnes,
    // presents dans uploads/ depuis la publication GitHub) : sans danger,
    // et nos propres sauvegardes les contiennent.
    if ($base === '.htaccess' || $base === '.gitkeep') {
        return true;
    }
    $ext = strtolower(pathinfo($base, PATHINFO_EXTENSION));
    // Personnalisation assets/<dossier> : scripts, styles, images,
    // sons des demos. Jamais de PHP. (Hors match : une condition
    // booleenne dans un match sur chaine ne correspond jamais.)
    if (str_starts_with($folder, 'assets/') && $folder !== 'assets/vendor') {
        return in_array($ext,
            ['js', 'css', 'json', 'txt', 'html', 'png', 'jpg', 'jpeg',
             'gif', 'webp', 'svg', 'avif', 'ico', 'mp3', 'ogg', 'wav',
             'woff', 'woff2', 'ttf', 'otf'], true);
    }
    return match ($folder) {
        // Données : JSON uniquement.
        'data' => $ext === 'json',
        // Pages statiques : HTML/PHP (créées par un admin, comme dans l'éditeur).
        'pages' => in_array($ext, ['html', 'php'], true),
        // Médias : jamais de script.
        'uploads' => media_kind($ext) !== null,
        // Thèmes : styles, gabarit PHP éventuel, images et polices.
        'themes' => in_array($ext, ['css', 'php', 'html', 'js', 'json', 'txt',
            'png', 'jpg', 'jpeg', 'gif', 'webp', 'svg', 'avif', 'ico',
            'woff', 'woff2', 'ttf', 'otf'], true),
        default => false,
    };
}

function admin_backup(array $seg): void
{
    require_perm('admin');
    $sub = $seg[2] ?? '';

    if (!class_exists('ZipArchive')) {
        render_admin(t('backup'), '<p class="flash flash-error">' . e(t('backup_no_zip')) . '</p>');
        return;
    }
    if ($sub === 'download' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        backup_download();
        return;
    }
    if ($sub === 'restore' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        backup_restore();
        return; // backup_restore redirige toujours
    }

    $sizes = '';
    foreach (backup_folders() as $folder) {
        [$count, $bytes] = folder_stats(ROOT . '/' . $folder);
        $sizes .= '<li><code>' . e($folder) . '/</code> — ' . $count . ' '
            . e(t('files')) . ', ' . e(format_bytes($bytes)) . '</li>';
    }
    $iniMax = ini_get('upload_max_filesize');
    $html = '<h2>' . e(t('backup_create')) . '</h2>'
        . '<p>' . e(t('backup_text')) . '</p><ul>' . $sizes . '</ul>'
        . '<form method="post" action="' . e(url('admin/backup/download')) . '">' . csrf_field()
        . '<button type="submit">' . e(t('backup_download')) . ' (.zip)</button></form>'
        . '<h2>' . e(t('backup_restore')) . '</h2>'
        . '<p class="flash flash-error">' . e(t('backup_restore_warning')) . '</p>'
        . '<form method="post" enctype="multipart/form-data" action="'
        . e(url('admin/backup/restore')) . '" class="form">' . csrf_field()
        . '<label>' . e(t('backup_file')) . ' (max ' . e($iniMax) . ')'
        . '<input type="file" name="backup" accept=".zip,application/zip" required></label>'
        . '<label class="check"><input type="checkbox" name="confirm" value="1" required> '
        . e(t('backup_confirm')) . '</label>'
        . '<button type="submit" class="danger">' . e(t('backup_restore')) . '</button></form>';
    render_admin(t('backup'), $html);
}

function folder_stats(string $dir): array
{
    $count = 0;
    $bytes = 0;
    if (!is_dir($dir)) {
        return [0, 0];
    }
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if ($f->isFile()) {
            $count++;
            $bytes += $f->getSize();
        }
    }
    return [$count, $bytes];
}

function format_bytes(int $bytes): string
{
    if ($bytes < 1024) {
        return $bytes . ' o';
    }
    if ($bytes < 1024 * 1024) {
        return round($bytes / 1024, 1) . ' Ko';
    }
    return round($bytes / 1024 / 1024, 1) . ' Mo';
}

/** Crée l'archive et l'envoie en téléchargement (rien n'est gardé sur le serveur). */
function backup_download(): void
{
    $tmp = tempnam(sys_get_temp_dir(), 'pistache-backup-');
    $zip = new ZipArchive();
    if ($tmp === false || $zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        flash(t('backup_error'), 'error');
        redirect('admin/backup');
    }
    $count = 0;
    foreach (backup_folders() as $folder) {
        $base = ROOT . '/' . $folder;
        if (!is_dir($base)) {
            $zip->addEmptyDir($folder);
            continue;
        }
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST);
        foreach ($it as $f) {
            $rel = $folder . '/' . str_replace('\\', '/',
                substr($f->getPathname(), strlen($base) + 1));
            if ($f->isDir()) {
                $zip->addEmptyDir($rel);
            } elseif (substr($rel, -4) !== '.tmp') { // fichiers temporaires d'écriture JSON
                $zip->addFile($f->getPathname(), $rel);
                $count++;
            }
        }
    }
    $zip->addFromString('backup.json', json_encode([
        'site' => config()['site_title'],
        'created_at' => date('c'),
        'created_by' => current_user()['name'] ?? '',
        'folders' => backup_folders(),
        'files' => $count,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n");
    $zip->close();

    $name = 'pistache-backup-' . date('Ymd-His') . '.zip';
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="' . $name . '"');
    header('Content-Length: ' . filesize($tmp));
    readfile($tmp);
    unlink($tmp);
    exit;
}

/**
 * Restauration : validation complète de l'archive d'abord, extraction dans
 * un dossier temporaire, puis échange des dossiers (retour arrière si échec).
 * Une archive contenant autre chose que les 4 dossiers est refusée en bloc.
 */
function backup_restore(): void
{
    $fail = function (string $msg): never {
        flash($msg, 'error');
        redirect('admin/backup');
    };
    if (empty($_POST['confirm'])) {
        $fail(t('backup_confirm_required'));
    }
    $f = $_FILES['backup'] ?? null;
    if (!$f || $f['error'] !== UPLOAD_ERR_OK) {
        $fail(t('backup_upload_error'));
    }
    $zip = new ZipArchive();
    if ($zip->open($f['tmp_name']) !== true) {
        $fail(t('backup_invalid'));
    }

    // 1. Validation de chaque entrée avant de toucher au site.
    if ($zip->numFiles > 10000) {
        $zip->close();
        $fail(t('backup_refused') . ' : trop de fichiers');
    }
    $entries = [];
    $totalSize = 0;
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = str_replace('\\', '/', (string) $zip->getNameIndex($i));
        if ($name === 'backup.json') {
            continue;
        }
        $parts = explode('/', trim($name, '/'));
        $folder = ($parts[0] ?? '') === 'assets'
            ? 'assets/' . ($parts[1] ?? '') : ($parts[0] ?? '');
        // assets/<dossier> accepte meme si le dossier n'existe pas
        // encore sur cette installation (installation propre).
        $known = in_array($folder, backup_folders(), true)
            || (str_starts_with($folder, 'assets/')
                && $folder !== 'assets/vendor'
                && preg_match('#^assets/[a-z0-9_-]+$#i', $folder));
        if (!$known
            || in_array('..', $parts, true)
            || str_starts_with($name, '/')
            || preg_match('/^[a-zA-Z]:/', $name)) {
            $zip->close();
            $fail(t('backup_refused') . ' : ' . $name);
        }
        if (!str_ends_with($name, '/') && !backup_allowed($folder, $name)) {
            $zip->close();
            $fail(t('backup_refused') . ' : ' . $name);
        }
        $stat = $zip->statIndex($i);
        $totalSize += (int) ($stat['size'] ?? 0);
        if ($totalSize > 1024 * 1024 * 1024) { // 1 Gio decompresse maximum
            $zip->close();
            $fail(t('backup_refused') . ' : archive trop volumineuse');
        }
        $entries[] = $name;
    }
    if ($entries === []) {
        $zip->close();
        $fail(t('backup_invalid'));
    }

    // 2. Extraction en zone temporaire.
    // Zone temporaire dans le dossier du site : sur beaucoup
    // d'hebergeurs, /tmp est sur un autre systeme de fichiers et
    // rename() vers le site echoue (EXDEV), ce qui bloquait la
    // restauration en production alors qu'elle marchait en local.
    $stage = ROOT . '/.pistache-restore-' . bin2hex(random_bytes(6));
    if (!mkdir($stage, 0775, true)) {
        $zip->close();
        $fail(t('backup_error') . ' (dossier temporaire)');
    }
    $restoreFolders = backup_folders();
    foreach ($entries as $entry) {
        $p = explode('/', trim($entry, '/'));
        if (($p[0] ?? '') === 'assets' && isset($p[1])) {
            $restoreFolders[] = 'assets/' . $p[1];
        }
    }
    $restoreFolders = array_values(array_unique($restoreFolders));
    foreach ($restoreFolders as $folder) {
        mkdir($stage . '/' . $folder, 0775, true);
    }
    if (!$zip->extractTo($stage)) {
        $zip->close();
        remove_tree($stage);
        $fail(t('backup_error') . ' (extraction)');
    }
    $zip->close();
    @unlink($stage . '/backup.json');

    // 3. Échange dossier par dossier, avec retour arrière en cas d'échec.
    //    Un dossier absent de l'archive laisse le dossier actuel intact.
    $stamp = date('Ymd-His') . '-' . bin2hex(random_bytes(3));
    $swapped = [];
    foreach ($restoreFolders as $folder) {
        $hasContent = folder_stats($stage . '/' . $folder)[0] > 0
            || count(glob($stage . '/' . $folder . '/*') ?: []) > 0;
        if (!$hasContent) {
            continue;
        }
        $current = ROOT . '/' . $folder;
        $old = ROOT . '/' . $folder . '.avant-restauration-' . $stamp;
        if (is_dir($current) && !rename($current, $old)) {
            rollback_restore($swapped, $stamp);
            remove_tree($stage);
            $fail(t('backup_error') . ' (renommage ' . $folder . ')');
        }
        if (!rename($stage . '/' . $folder, $current)) {
            if (is_dir($old)) {
                rename($old, $current);
            }
            rollback_restore($swapped, $stamp);
            remove_tree($stage);
            $fail(t('backup_error') . ' (installation ' . $folder . ')');
        }
        $swapped[] = $folder;
    }
    // 4. Succès : on supprime les anciens dossiers.
    foreach ($swapped as $folder) {
        remove_tree(ROOT . '/' . $folder . '.avant-restauration-' . $stamp);
    }
    remove_tree($stage);
    flash(t('backup_restored') . ' (' . implode(', ', $swapped) . ')');
    redirect('admin/backup');
}

function rollback_restore(array $swapped, string $stamp): void
{
    foreach ($swapped as $folder) {
        $old = ROOT . '/' . $folder . '.avant-restauration-' . $stamp;
        if (is_dir($old)) {
            remove_tree(ROOT . '/' . $folder);
            rename($old, ROOT . '/' . $folder);
        }
    }
}

function remove_tree(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) {
        $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
    }
    rmdir($dir);
}
