<?php
declare(strict_types=1);
defined('WV') or exit;

function page_brands(): void
{
    $brands = all('SELECT b.id, b.name, b.country, b.founded, COUNT(w.id) AS n,
                     (SELECT i.id FROM watch_images i JOIN watches w2 ON w2.id = i.watch_id WHERE w2.brand_id = b.id ORDER BY i.is_primary DESC, w2.updated_at DESC, i.id LIMIT 1) AS img
                   FROM brands b LEFT JOIN watches w ON w.brand_id = b.id
                   GROUP BY b.id, b.name, b.country, b.founded ORDER BY b.name');
    page_start('Brands', 'brands');
    ?>
    <div class="list-head">
      <h1>Brands</h1>
      <form method="post" action="?p=brand-save" class="inline-add">
        <?= csrf_field() ?>
        <input name="name" placeholder="New brand name" required aria-label="New brand name">
        <button class="btn btn-small">Add brand</button>
      </form>
    </div>
    <?php if (!$brands): ?>
      <div class="empty"><h2>No brands yet</h2><p>Brands appear here when you add a watch. You can also add one above and write up its history.</p></div>
    <?php else: ?>
      <div class="brand-list">
        <?php foreach ($brands as $b): ?>
          <a class="brand-row" href="?p=brand&amp;id=<?= (int)$b['id'] ?>">
            <span class="brand-img"><?= $b['img'] ? '<img src="?p=img&amp;s=thumb&amp;id=' . (int)$b['img'] . '" alt="" loading="lazy">' : watch_glyph() ?></span>
            <span class="brand-name"><?= h($b['name']) ?></span>
            <span class="muted small"><?= h(implode(' · ', array_filter([$b['country'], $b['founded'] ? 'since ' . $b['founded'] : '']))) ?></span>
            <span class="brand-count"><?= (int)$b['n'] ?> watch<?= (int)$b['n'] === 1 ? '' : 'es' ?></span>
          </a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
    <?php
    page_end();
}

function page_brand(): void
{
    $id = (int)($_GET['id'] ?? 0);
    $b = one('SELECT * FROM brands WHERE id = ?', [$id]);
    if (!$b) {
        not_found();
        return;
    }
    $editing = isset($_GET['edit']);
    $watches = all('SELECT w.id, w.model, w.reference, w.nickname, w.status, w.year_from, w.year_to, b.name AS brand,
                      (SELECT i.id FROM watch_images i WHERE i.watch_id = w.id ORDER BY i.is_primary DESC, i.sort, i.id LIMIT 1) AS img
                    FROM watches w JOIN brands b ON b.id = w.brand_id WHERE w.brand_id = ? ORDER BY w.year_from, w.model', [$id]);
    page_start($b['name'], 'brands');
    ?>
    <?php if ($editing): ?>
      <div class="edit-head"><h1>Edit <span class="muted"><?= h($b['name']) ?></span></h1><a href="?p=brand&amp;id=<?= $id ?>">← Back</a></div>
      <form method="post" action="?p=brand-save&amp;id=<?= $id ?>" class="panel">
        <?= csrf_field() ?>
        <div class="fields">
          <label>Name <input name="name" value="<?= h($b['name']) ?>" required maxlength="120"></label>
          <label>Country <input name="country" value="<?= h($b['country'] ?? '') ?>" placeholder="e.g. Switzerland" maxlength="80"></label>
          <label>Founded <input name="founded" value="<?= h($b['founded'] ?? '') ?>" placeholder="e.g. 1848" maxlength="40"></label>
          <label>Website <input name="website" value="<?= h($b['website'] ?? '') ?>" placeholder="https://…" maxlength="255"></label>
        </div>
        <label class="wide">Summary <textarea name="summary" rows="3"><?= h($b['summary'] ?? '') ?></textarea></label>
        <label class="wide">History <span class="hint">Blank line = new paragraph; "- " for lists; **bold**.</span><textarea name="history" rows="14"><?= h($b['history'] ?? '') ?></textarea></label>
        <div class="savebar"><button class="btn">Save</button><a class="cancel" href="?p=brand&amp;id=<?= $id ?>">Cancel</a></div>
      </form>
      <form method="post" action="?p=brand-delete&amp;id=<?= $id ?>" class="danger" data-confirm="Delete this brand? Its watches stay, without a brand.">
        <?= csrf_field() ?><button class="btn btn-danger">Delete this brand</button>
      </form>
    <?php else: ?>
      <div class="watch-head">
        <div>
          <a class="eyebrow" href="?p=brands">Brands</a>
          <h1><?= h($b['name']) ?></h1>
          <p class="sub"><?= implode(' <span class="dot">·</span> ', array_map('h', array_filter([$b['country'], $b['founded'] ? 'Founded ' . $b['founded'] : '']))) ?>
            <?php if ($b['website']): ?> <span class="dot">·</span> <a href="<?= h(safe_url($b['website'])) ?>" target="_blank" rel="noopener noreferrer">Website</a><?php endif; ?></p>
        </div>
        <a class="btn btn-ghost" href="?p=brand&amp;id=<?= $id ?>&amp;edit=1">Edit</a>
      </div>
      <?php if (trim((string)$b['summary']) !== ''): ?><div class="summary prose"><?= md($b['summary']) ?></div><?php endif; ?>
      <?php if (trim((string)$b['history']) !== ''): ?><section class="block"><h2>History</h2><div class="prose"><?= md($b['history']) ?></div></section><?php endif; ?>
      <?php if (trim((string)$b['summary'] . $b['history']) === ''): ?>
        <p class="muted">No history written yet. <a href="?p=brand&amp;id=<?= $id ?>&amp;edit=1">Add the brand's story</a>.</p>
      <?php endif; ?>
      <section class="block">
        <div class="list-head"><h2><?= count($watches) ?> watch<?= count($watches) === 1 ? '' : 'es' ?></h2><a class="btn btn-small btn-ghost" href="?p=new&amp;brand=<?= h(urlencode($b['name'])) ?>">+ Add a <?= h($b['name']) ?></a></div>
        <?php if ($watches): ?><div class="grid"><?php foreach ($watches as $w) { echo watch_card($w); } ?></div><?php endif; ?>
      </section>
    <?php endif; ?>
    <?php
    page_end();
}

function action_brand_save(): void
{
    $id = (int)($_GET['id'] ?? 0);
    $name = mb_substr(trim(preg_replace('/\s+/', ' ', post('name'))), 0, 120);
    if ($name === '') {
        flash('A brand needs a name.', 'error');
        redirect($id ? "?p=brand&id=$id&edit=1" : '?p=brands');
    }
    $clash = val('SELECT id FROM brands WHERE LOWER(name) = LOWER(?) AND id <> ?', [$name, $id]);
    if ($clash) {
        flash("There's already a brand called $name.", 'error');
        redirect($id ? "?p=brand&id=$id&edit=1" : '?p=brand&id=' . (int)$clash);
    }
    if (!$id) {
        $id = brand_id_for($name);
        redirect("?p=brand&id=$id&edit=1");
    }
    $nul = fn(string $k, int $len) => ($v = mb_substr(post($k), 0, $len)) === '' ? null : $v;
    q('UPDATE brands SET name = ?, country = ?, founded = ?, website = ?, summary = ?, history = ?, updated_at = ? WHERE id = ?', [
        $name, $nul('country', 80), $nul('founded', 40), $nul('website', 255),
        post('summary') ?: null, post('history') ?: null, now(), $id,
    ]);
    flash('Saved.');
    redirect("?p=brand&id=$id");
}

function action_brand_delete(): void
{
    $id = (int)($_GET['id'] ?? 0);
    q('UPDATE watches SET brand_id = NULL WHERE brand_id = ?', [$id]);
    q('DELETE FROM brands WHERE id = ?', [$id]);
    flash('Brand deleted.');
    redirect('?p=brands');
}
