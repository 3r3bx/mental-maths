<?php
declare(strict_types=1);
defined('WV') or exit;

function page_settings(): void
{
    $stats = [
        'Watches'  => (int)val('SELECT COUNT(*) FROM watches'),
        'Folders'  => (int)val('SELECT COUNT(*) FROM folders'),
        'Brands'   => (int)val('SELECT COUNT(*) FROM brands'),
        'Photos'   => (int)val('SELECT COUNT(*) FROM watch_images'),
    ];
    $photoBytes = (int)val('SELECT COALESCE(SUM(bytes), 0) FROM watch_images');
    $d = config()['db'];
    $where = driver() === 'mysql'
        ? 'MySQL / MariaDB · ' . $d['name'] . ' on ' . $d['host']
        : 'SQLite · ' . $d['sqlite_path'];
    $fileSize = driver() === 'sqlite' && is_file($d['sqlite_path']) ? filesize($d['sqlite_path']) : null;
    $uploadMax = ini_get('upload_max_filesize');
    $postMax = ini_get('post_max_size');

    page_start('Settings', 'settings');
    ?>
    <h1>Settings</h1>

    <section class="panel">
      <h2>Your vault</h2>
      <dl class="kv">
        <?php foreach ($stats as $k => $v): ?><div><dt><?= h($k) ?></dt><dd><?= $v ?></dd></div><?php endforeach; ?>
        <div><dt>Photo storage</dt><dd><?= h(human_bytes($photoBytes)) ?></dd></div>
        <div><dt>Database</dt><dd><code><?= h($where) ?></code><?= $fileSize !== null ? ' (' . h(human_bytes($fileSize)) . ')' : '' ?></dd></div>
        <div><dt>Upload limits</dt><dd>PHP allows <?= h($uploadMax) ?> a file and <?= h($postMax) ?> a save. The app accepts <?= (int)config()['max_image_mb'] ?> MB a photo.</dd></div>
        <div><dt>Version</dt><dd><?= h(WV_VERSION) ?> · PHP <?= h(PHP_VERSION) ?><?= function_exists('imagecreatefromstring') ? '' : ' · <strong>GD missing: no thumbnails</strong>' ?></dd></div>
      </dl>
    </section>

    <section class="panel">
      <h2>Back up or move</h2>
      <p>The export holds everything: folders and their pages, watches, brands, history, timelines, sources, tags and every photo at full size. Import it into another copy of Watch Vault, on any server, with SQLite or MySQL.</p>
      <p><a class="btn" href="?p=export">Download export</a></p>
      <form method="post" action="?p=import" enctype="multipart/form-data" class="stack" data-confirm="Import this file? Watches already in this vault are skipped.">
        <?= csrf_field() ?>
        <label>Import an export file <input type="file" name="file" accept=".gz,.jsonl,application/gzip" required></label>
        <p class="small muted">Watches already in this vault are skipped, so importing the same file twice is safe. Files bigger than <?= h($postMax) ?> must be imported on the server: <code>php bin/import.php file.jsonl.gz</code>.</p>
        <button class="btn btn-ghost">Import</button>
      </form>
    </section>

    <section class="panel">
      <h2>Change password</h2>
      <form method="post" action="?p=password" class="stack narrow-form">
        <?= csrf_field() ?>
        <label>Current password <input type="password" name="current" autocomplete="current-password" required></label>
        <label>New password <input type="password" name="password" autocomplete="new-password" minlength="10" required></label>
        <label>New password again <input type="password" name="password2" autocomplete="new-password" minlength="10" required></label>
        <button class="btn btn-ghost">Change password</button>
      </form>
    </section>

    <form method="post" action="?p=logout"><?= csrf_field() ?><button class="btn btn-ghost">Log out</button></form>
    <?php
    page_end();
}

function action_import(): void
{
    $f = $_FILES['file'] ?? null;
    if (!$f || $f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
        flash('The file did not upload. If it is large, import it on the server with bin/import.php.', 'error');
        redirect('?p=settings');
    }
    try {
        $s = import_file($f['tmp_name']);
        flash(sprintf('Imported %d watches, %d photos, %d new folders and %d new brands.%s', $s['watches'], $s['images'], $s['folders'], $s['brands'],
            $s['skipped'] ? " Skipped {$s['skipped']} already here." : ''));
        foreach (array_slice($s['image_errors'], 0, 10) as $e) {
            flash($e, 'error');
        }
    } catch (Throwable $e) {
        flash('Nothing was imported: ' . $e->getMessage(), 'error');
    }
    redirect('?p=settings');
}
