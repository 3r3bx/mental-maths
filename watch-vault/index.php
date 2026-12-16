<?php
/*
 * Watch Vault: a personal database of watches, their photos, specs and history.
 * Every page goes through this file: index.php?p=<page>.
 */
declare(strict_types=1);
define('WV', true);

require __DIR__ . '/src/bootstrap.php';
require __DIR__ . '/src/layout.php';
require __DIR__ . '/src/pages/auth.php';
require __DIR__ . '/src/pages/watches.php';
require __DIR__ . '/src/pages/brands.php';
require __DIR__ . '/src/pages/settings.php';
require __DIR__ . '/src/pages/folders.php';

header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

start_session();

try {
    db();
} catch (Throwable $e) {
    http_response_code(500);
    render_fatal($e);
    exit;
}

$p = (string)($_GET['p'] ?? 'list');
$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';

if ($isPost) {
    // A POST bigger than post_max_size arrives with nothing in it.
    if (!$_POST && !$_FILES && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        flash('That was more than the server accepts in one go (' . ini_get('post_max_size') . '). Add fewer or smaller photos at a time.', 'error');
        redirect($_SERVER['HTTP_REFERER'] ?? '?p=list');
    }
    if (!csrf_ok()) {
        flash('That form had expired. Please try again.', 'error');
        redirect(str_contains((string)($_SERVER['HTTP_REFERER'] ?? ''), $_SERVER['HTTP_HOST'] ?? '') ? $_SERVER['HTTP_REFERER'] : '?p=list');
    }
}

try {
    if (setting('password_hash') === null) {
        page_setup($isPost);
        exit;
    }
    if ($p === 'login') {
        page_login($isPost);
        exit;
    }
    if (!logged_in()) {
        if ($p === 'img') {
            http_response_code(403);
            exit;
        }
        if (!$isPost) {
            $_SESSION['after_login'] = '?' . (string)($_SERVER['QUERY_STRING'] ?? '');
        }
        redirect('?p=login');
    }

    $get = [
        'list'     => 'page_list',
        'watch'    => 'page_watch',
        'new'      => 'page_edit',
        'edit'     => 'page_edit',
        'brands'   => 'page_brands',
        'brand'    => 'page_brand',
        'settings' => 'page_settings',
        'img'      => 'serve_image',
        'export'   => 'export_download',
        'setup'    => fn() => redirect('?p=list'),
        'folder'      => 'page_folder',
        'folder-new'  => 'page_folder_edit',
        'folder-edit' => 'page_folder_edit',
    ];
    $post = [
        'save'         => 'action_save',
        'delete'       => 'action_delete',
        'brand-save'   => 'action_brand_save',
        'brand-delete' => 'action_brand_delete',
        'import'       => 'action_import',
        'password'     => 'action_password',
        'logout'       => 'action_logout',
        'folder-save'   => 'action_folder_save',
        'folder-delete' => 'action_folder_delete',
    ];

    if ($p === 'img' || $p === 'export') {
        session_write_close(); // let the browser load many photos at once
    }
    if ($isPost && isset($post[$p])) {
        $post[$p]();
    } elseif (!$isPost && isset($get[$p])) {
        $get[$p]();
    } elseif (isset($post[$p])) {
        http_response_code(405);
        echo 'Use the form for this.';
    } else {
        not_found();
    }
} catch (Throwable $e) {
    if (db()->inTransaction()) {
        db()->rollBack();
    }
    error_log('Watch Vault: ' . $e);
    if (!headers_sent()) {
        http_response_code(500);
    }
    render_fatal($e);
}
