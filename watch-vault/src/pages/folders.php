<?php
declare(strict_types=1);
defined('WV') or exit;

function page_folder(): void
{
    $id = (int)($_GET['id'] ?? 0);
    $f = one('SELECT * FROM folders WHERE id = ?', [$id]);
    if (!$f) {
        not_found();
        return;
    }
    $path = folder_path($id);
    $all = folders_all();
    $kids = folder_children()[$id] ?? [];
    $counts = folder_watch_counts();
    $deep = !empty($_GET['all']);
    $ids = $deep ? folder_descendants($id) : [$id];
    $watches = all('SELECT w.id, w.model, w.reference, w.nickname, w.status, w.year_from, w.year_to, w.folder_id, b.name AS brand,
                      (SELECT i.id FROM watch_images i WHERE i.watch_id = w.id ORDER BY i.is_primary DESC, i.sort, i.id LIMIT 1) AS img
                    FROM watches w LEFT JOIN brands b ON b.id = w.brand_id
                    WHERE w.folder_id IN (' . implode(',', array_map('intval', $ids)) . ')
                    ORDER BY b.name, w.model, w.reference');
    $inside = $counts[$id] ?? 0;
    $here = count(array_filter($watches, fn($w) => (int)$w['folder_id'] === $id));
    $subBodies = [];
    if ($kids) {
        foreach (all('SELECT id, body FROM folders WHERE parent_id = ?', [$id]) as $r) {
            $subBodies[(int)$r['id']] = (string)$r['body'];
        }
    }

    page_start($f['name'], 'list', ['folder' => $id]);
    ?>
    <?= breadcrumb(array_slice($path, 0, -1)) ?>
    <div class="watch-head">
      <div>
        <h1 class="folder-title"><?= icon_folder() ?><?= h($f['name']) ?></h1>
        <p class="sub small muted"><?= count($kids) ?> folder<?= count($kids) === 1 ? '' : 's' ?> · <?= $inside ?> watch<?= $inside === 1 ? '' : 'es' ?> inside</p>
      </div>
      <div class="head-actions">
        <a class="btn btn-ghost btn-small" href="?p=folder-edit&amp;id=<?= $id ?>">Edit page</a>
        <a class="btn btn-small" href="?p=new&amp;folder=<?= $id ?>">+ Watch here</a>
      </div>
    </div>

    <?php if (trim((string)$f['body']) !== ''): ?>
      <div class="prose page-body"><?= md($f['body']) ?></div>
    <?php else: ?>
      <p class="muted page-empty">This page is empty. <a href="?p=folder-edit&amp;id=<?= $id ?>">Write it</a>: the history, the references, how to tell them apart, what to look for.</p>
    <?php endif; ?>

    <section class="block wide-block">
      <div class="list-head">
        <h2>Folders</h2>
        <form method="post" action="?p=folder-save" class="inline-add">
          <?= csrf_field() ?>
          <input type="hidden" name="parent" value="<?= $id ?>">
          <input type="hidden" name="stay" value="1">
          <input name="name" placeholder="New folder in <?= h($f['name']) ?>" required maxlength="160" aria-label="New folder name">
          <button class="btn btn-small btn-ghost">Add</button>
        </form>
      </div>
      <?php if ($kids): ?>
        <div class="folder-rows">
          <?php foreach ($kids as $k):
              $sub = count(folder_children()[$k] ?? []);
              $n = $counts[$k] ?? 0;
              $excerpt = trim(preg_replace('/\s+/', ' ', preg_replace('/[#*\[\]]/', '', $subBodies[$k] ?? ''))); ?>
            <a class="folder-row" href="<?= folder_url($k) ?>">
              <span class="folder-ico"><?= icon_folder() ?></span>
              <span class="folder-main">
                <span class="folder-name"><?= h($all[$k]['name']) ?></span>
                <?php if ($excerpt !== ''): ?><span class="folder-excerpt"><?= h(mb_strimwidth($excerpt, 0, 140, '…')) ?></span><?php endif; ?>
              </span>
              <span class="muted small"><?= implode(' · ', array_filter([$sub ? "$sub folder" . ($sub === 1 ? '' : 's') : '', $n ? "$n watch" . ($n === 1 ? '' : 'es') : ''])) ?: 'Empty' ?></span>
            </a>
          <?php endforeach; ?>
        </div>
      <?php else: ?>
        <p class="muted small">No folders in here yet. Add one for each reference or variant you're researching.</p>
      <?php endif; ?>
    </section>

    <section class="block wide-block">
      <div class="list-head">
        <h2>Watches</h2>
        <?php if ($kids && $inside > $here): ?>
          <a class="chip<?= $deep ? ' on' : '' ?>" href="?p=folder&amp;id=<?= $id ?><?= $deep ? '' : '&amp;all=1' ?>"><?= $deep ? 'Showing everything inside' : 'Include watches in sub-folders' ?></a>
        <?php endif; ?>
      </div>
      <?php if ($watches): ?>
        <div class="grid"><?php foreach ($watches as $w) { echo watch_card($w); } ?></div>
      <?php else: ?>
        <p class="muted small">No watches filed here<?= $inside ? ' directly' : '' ?>. <a href="?p=new&amp;folder=<?= $id ?>">Add one</a>, or file an existing watch here from its Edit page.</p>
      <?php endif; ?>
    </section>
    <p class="muted small stamp">Page updated <?= h(substr($f['updated_at'], 0, 16)) ?></p>
    <?php
    page_end();
}

function page_folder_edit(): void
{
    $id = (int)($_GET['id'] ?? 0);
    if ($id) {
        $f = one('SELECT * FROM folders WHERE id = ?', [$id]);
        if (!$f) {
            not_found();
            return;
        }
    } else {
        $f = ['name' => (string)($_GET['name'] ?? ''), 'body' => '', 'parent_id' => (int)($_GET['parent'] ?? 0)];
    }
    page_start($id ? 'Edit ' . $f['name'] : 'New folder', 'list', ['folder' => $id ?: (int)$f['parent_id']]);
    ?>
    <?= breadcrumb($id ? folder_path($id) : folder_path((int)$f['parent_id'])) ?>
    <div class="edit-head"><h1><?= $id ? 'Edit <span class="muted">' . h($f['name']) . '</span>' : 'New folder' ?></h1></div>
    <form method="post" action="?p=folder-save<?= $id ? '&amp;id=' . $id : '' ?>" class="panel" id="watch-form">
      <?= csrf_field() ?>
      <div class="fields">
        <label>Name <input name="name" value="<?= h($f['name']) ?>" required maxlength="160" placeholder="e.g. Vacheron Constantin, Overseas, 4500V" <?= $id ? '' : 'autofocus' ?>></label>
        <label>Inside <select name="parent"><?= folder_select_options((int)$f['parent_id'], $id) ?></select></label>
      </div>
      <label class="wide">Page <span class="hint">What you know: history, references and how they differ, production years, what to check when buying. Blank line = new paragraph; "# " heading; "- " list; **bold**; [[Name]] links to another folder or watch.</span>
        <textarea name="body" rows="18"><?= h($f['body'] ?? '') ?></textarea>
      </label>
      <div class="savebar">
        <button class="btn">Save</button>
        <a class="cancel" href="<?= $id ? folder_url($id) : ((int)$f['parent_id'] ? folder_url((int)$f['parent_id']) : '?p=list') ?>">Cancel</a>
      </div>
    </form>
    <?php if ($id): ?>
      <form method="post" action="?p=folder-delete&amp;id=<?= $id ?>" class="danger" data-confirm="Delete the folder “<?= h($f['name']) ?>” and its page? Its watches and folders are kept: they move up one level.">
        <?= csrf_field() ?><button class="btn btn-danger">Delete this folder</button>
      </form>
    <?php endif; ?>
    <?php
    page_end();
}

function action_folder_save(): void
{
    $id = (int)($_GET['id'] ?? 0);
    $name = mb_substr(trim(preg_replace('/\s+/', ' ', post('name'))), 0, 160);
    $parent = (int)post('parent');
    $stay = post('stay') === '1';
    $back = $id ? "?p=folder-edit&id=$id" : ($stay ? ($parent ? folder_url($parent) : '?p=list') : "?p=folder-new&parent=$parent");

    if ($parent && !isset(folders_all()[$parent])) {
        $parent = 0;
    }
    if ($name === '') {
        flash('A folder needs a name.', 'error');
        redirect($back);
    }
    if ($id && in_array($parent, folder_descendants($id), true)) {
        flash("A folder can't go inside itself.", 'error');
        redirect($back);
    }
    $clash = $parent
        ? val('SELECT id FROM folders WHERE parent_id = ? AND LOWER(name) = LOWER(?) AND id <> ?', [$parent, $name, $id])
        : val('SELECT id FROM folders WHERE parent_id IS NULL AND LOWER(name) = LOWER(?) AND id <> ?', [$name, $id]);
    if ($clash) {
        flash("There's already a folder called $name there.", 'error');
        redirect($id || $stay ? $back : folder_url((int)$clash));
    }
    $body = post('body');
    if ($id) {
        q('UPDATE folders SET name = ?, parent_id = ?, body = ?, updated_at = ? WHERE id = ?', [$name, $parent ?: null, $body !== '' ? $body : null, now(), $id]);
        flash('Saved.');
    } else {
        q('INSERT INTO folders (parent_id, name, body, created_at, updated_at) VALUES (?, ?, ?, ?, ?)', [$parent ?: null, $name, $body !== '' ? $body : null, now(), now()]);
        $id = (int)db()->lastInsertId();
        if ($stay) {
            flash("Added the folder $name.");
            redirect($parent ? folder_url($parent) : '?p=list');
        }
    }
    redirect(folder_url($id));
}

function action_folder_delete(): void
{
    $id = (int)($_GET['id'] ?? 0);
    $f = one('SELECT id, parent_id, name FROM folders WHERE id = ?', [$id]);
    if (!$f) {
        redirect('?p=list');
    }
    $parent = $f['parent_id'] === null ? null : (int)$f['parent_id'];
    db()->beginTransaction();
    // Sub-folders and watches move up one level. Rename a moved folder if its name is taken there.
    foreach (all('SELECT id, name FROM folders WHERE parent_id = ?', [$id]) as $k) {
        $name = $k['name'];
        $taken = fn($n) => $parent === null
            ? val('SELECT id FROM folders WHERE parent_id IS NULL AND LOWER(name) = LOWER(?)', [$n])
            : val('SELECT id FROM folders WHERE parent_id = ? AND LOWER(name) = LOWER(?)', [$parent, $n]);
        for ($i = 2; $taken($name); $i++) {
            $name = $k['name'] . " ($i)";
        }
        q('UPDATE folders SET parent_id = ?, name = ? WHERE id = ?', [$parent, $name, (int)$k['id']]);
    }
    q('UPDATE watches SET folder_id = ? WHERE folder_id = ?', [$parent, $id]);
    q('DELETE FROM folders WHERE id = ?', [$id]);
    db()->commit();
    flash('Deleted the folder ' . $f['name'] . '. What was in it moved up one level.');
    redirect($parent ? folder_url($parent) : '?p=list');
}
