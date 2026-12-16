<?php
declare(strict_types=1);
defined('WV') or exit;

const WV_PER_PAGE = 48;

/* ---------- the collection ---------- */

function page_list(): void
{
    $q      = trim((string)($_GET['q'] ?? ''));
    $status = (string)($_GET['status'] ?? '');
    $brand  = (int)($_GET['brand'] ?? 0);
    $tag    = trim((string)($_GET['tag'] ?? ''));
    $sort   = (string)($_GET['sort'] ?? 'updated');
    $page   = max(1, (int)($_GET['page'] ?? 1));
    $unfiled = ($_GET['folder'] ?? '') === 'none';

    $where = [];
    $args = [];
    if ($q !== '') {
        $cols = array_merge(['b.name'], array_map(fn($c) => "w.$c", array_merge(array_keys(watch_fields()), array_keys(watch_text_fields()))));
        foreach (preg_split('/\s+/', $q) as $term) {
            $ors = array_map(fn($c) => "$c LIKE ? ESCAPE '!'", $cols);
            $ors[] = "EXISTS (SELECT 1 FROM watch_tags wt JOIN tags t ON t.id = wt.tag_id WHERE wt.watch_id = w.id AND t.name LIKE ? ESCAPE '!')";
            $ors[] = "EXISTS (SELECT 1 FROM watch_events e WHERE e.watch_id = w.id AND (e.title LIKE ? ESCAPE '!' OR e.details LIKE ? ESCAPE '!'))";
            $ors[] = "EXISTS (SELECT 1 FROM watch_images i WHERE i.watch_id = w.id AND i.caption LIKE ? ESCAPE '!')";
            $where[] = '(' . implode(' OR ', $ors) . ')';
            array_push($args, ...array_fill(0, count($ors) + 1, like($term)));
        }
    }
    if (isset(statuses()[$status])) {
        $where[] = 'w.status = ?';
        $args[] = $status;
    }
    if ($brand) {
        $where[] = 'w.brand_id = ?';
        $args[] = $brand;
    }
    if ($unfiled) {
        $where[] = 'w.folder_id IS NULL';
    }
    if ($tag !== '') {
        $where[] = 'EXISTS (SELECT 1 FROM watch_tags wt JOIN tags t ON t.id = wt.tag_id WHERE wt.watch_id = w.id AND LOWER(t.name) = LOWER(?))';
        $args[] = $tag;
    }
    $sql_where = $where ? 'WHERE ' . implode(' AND ', $where) : '';
    $orders = [
        'updated' => ['Recently updated', 'w.updated_at DESC, w.id DESC'],
        'added'   => ['Recently added', 'w.created_at DESC, w.id DESC'],
        'brand'   => ['Brand and model', 'b.name, w.model, w.reference'],
        'year'    => ['Year', 'w.year_from, b.name, w.model'],
    ];
    $order = $orders[$sort][1] ?? $orders['updated'][1];

    $total = (int)val("SELECT COUNT(*) FROM watches w LEFT JOIN brands b ON b.id = w.brand_id $sql_where", $args);
    $pages = max(1, (int)ceil($total / WV_PER_PAGE));
    $page = min($page, $pages);
    $offset = ($page - 1) * WV_PER_PAGE;
    $rows = all("SELECT w.id, w.model, w.reference, w.nickname, w.status, w.year_from, w.year_to, b.name AS brand,
                   (SELECT i.id FROM watch_images i WHERE i.watch_id = w.id ORDER BY i.is_primary DESC, i.sort, i.id LIMIT 1) AS img
                 FROM watches w LEFT JOIN brands b ON b.id = w.brand_id
                 $sql_where ORDER BY $order LIMIT " . WV_PER_PAGE . " OFFSET $offset", $args);

    $brands = all('SELECT b.id, b.name, COUNT(w.id) AS n FROM brands b JOIN watches w ON w.brand_id = b.id GROUP BY b.id, b.name ORDER BY b.name');
    $tags = all('SELECT t.name, COUNT(*) AS n FROM tags t JOIN watch_tags wt ON wt.tag_id = t.id GROUP BY t.id, t.name ORDER BY n DESC, t.name LIMIT 30');
    $counts = [];
    foreach (all('SELECT status, COUNT(*) AS n FROM watches GROUP BY status') as $r) {
        $counts[$r['status']] = (int)$r['n'];
    }
    $everything = array_sum($counts);

    // Folders: matching ones when searching, the top level on the plain home page.
    $folderRows = [];
    $folderHeading = '';
    if ($q !== '') {
        $fw = [];
        $fa = [];
        foreach (preg_split('/\s+/', $q) as $term) {
            $fw[] = "(name LIKE ? ESCAPE '!' OR body LIKE ? ESCAPE '!')";
            array_push($fa, like($term), like($term));
        }
        $folderRows = array_map('intval', array_column(all('SELECT id FROM folders WHERE ' . implode(' AND ', $fw) . ' ORDER BY name LIMIT 50', $fa), 'id'));
        $folderHeading = 'Folders';
    } elseif ($status === '' && !$brand && $tag === '' && !$unfiled && $page === 1) {
        $folderRows = folder_children()[0] ?? [];
        $folderHeading = 'Folders';
    }

    $link = function (array $change) use ($q, $status, $brand, $tag, $sort, $unfiled): string {
        $p = array_merge(['p' => 'list', 'q' => $q, 'status' => $status, 'brand' => $brand ?: '', 'tag' => $tag, 'folder' => $unfiled ? 'none' : '', 'sort' => $sort === 'updated' ? '' : $sort], $change);
        return '?' . http_build_query(array_filter($p, fn($v) => $v !== '' && $v !== null));
    };

    page_start($q !== '' ? "“$q”" : ($unfiled ? 'Not in a folder' : 'All watches'), 'list');
    $all = folders_all();
    $counts = $folderRows ? folder_watch_counts() : [];
    ?>
    <?php if ($folderRows): ?>
      <section class="home-folders">
        <h2><?= h($folderHeading) ?></h2>
        <div class="folder-tiles">
          <?php foreach ($folderRows as $fid): $path = folder_path($fid); $n = $counts[$fid] ?? 0; ?>
            <a class="folder-tile" href="<?= folder_url($fid) ?>">
              <?= icon_folder() ?>
              <span>
                <?php if (count($path) > 1): ?><span class="small muted"><?= h(implode(' › ', array_column(array_slice($path, 0, -1), 'name'))) ?></span><?php endif; ?>
                <span class="folder-name"><?= h($all[$fid]['name']) ?></span>
                <span class="small muted"><?= $n ?> watch<?= $n === 1 ? '' : 'es' ?></span>
              </span>
            </a>
          <?php endforeach; ?>
          <?php if ($q === ''): ?><a class="folder-tile add" href="?p=folder-new">+ New folder</a><?php endif; ?>
        </div>
      </section>
    <?php elseif ($q === '' && $status === '' && !$brand && $tag === '' && !$unfiled && $everything > 0): ?>
      <section class="home-folders">
        <div class="tip"><strong>Organise with folders.</strong> Make a folder for a brand, then folders inside it for the models and references you're researching. Each folder is a page you can write. <a href="?p=folder-new">Make the first folder</a></div>
      </section>
    <?php endif; ?>
    <div class="list-head">
      <h1><?= $q !== '' ? 'Results for “' . h($q) . '”' : ($unfiled ? 'Not in a folder' : 'All watches') ?></h1>
      <form class="sort" method="get">
        <?php foreach (['p' => 'list', 'q' => $q, 'status' => $status, 'brand' => $brand ?: '', 'tag' => $tag, 'folder' => $unfiled ? 'none' : ''] as $k => $v): if ($v !== '') : ?>
          <input type="hidden" name="<?= h($k) ?>" value="<?= h($v) ?>">
        <?php endif; endforeach; ?>
        <label>Sort <select name="sort" data-autosubmit>
          <?php foreach ($orders as $k => [$label]): ?>
            <option value="<?= $k ?>"<?= $k === $sort ? ' selected' : '' ?>><?= h($label) ?></option>
          <?php endforeach; ?>
        </select></label>
      </form>
    </div>

    <?php if ($everything > 0): ?>
    <div class="filters">
      <div class="chips">
        <a class="chip<?= $status === '' ? ' on' : '' ?>" href="<?= h($link(['status' => ''])) ?>">All <span><?= $everything ?></span></a>
        <?php foreach (statuses() as $k => $label): if (!empty($counts[$k])): ?>
          <a class="chip<?= $status === $k ? ' on' : '' ?>" href="<?= h($link(['status' => $k])) ?>"><?= h($label) ?> <span><?= $counts[$k] ?></span></a>
        <?php endif; endforeach; ?>
      </div>
      <?php if ($brands): ?>
      <form method="get" class="brand-filter">
        <?php foreach (['p' => 'list', 'q' => $q, 'status' => $status, 'tag' => $tag, 'folder' => $unfiled ? 'none' : '', 'sort' => $sort === 'updated' ? '' : $sort] as $k => $v): if ($v !== '') : ?>
          <input type="hidden" name="<?= h($k) ?>" value="<?= h($v) ?>">
        <?php endif; endforeach; ?>
        <select name="brand" data-autosubmit aria-label="Brand">
          <option value="">All brands</option>
          <?php foreach ($brands as $b): ?>
            <option value="<?= (int)$b['id'] ?>"<?= (int)$b['id'] === $brand ? ' selected' : '' ?>><?= h($b['name']) ?> (<?= (int)$b['n'] ?>)</option>
          <?php endforeach; ?>
        </select>
      </form>
      <?php endif; ?>
    </div>
    <?php if ($tags): ?>
      <div class="chips tags">
        <?php foreach ($tags as $t): ?>
          <a class="tag<?= mb_strtolower($t['name']) === mb_strtolower($tag) ? ' on' : '' ?>" href="<?= h($link(['tag' => mb_strtolower($t['name']) === mb_strtolower($tag) ? '' : $t['name']])) ?>">#<?= h($t['name']) ?></a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
    <?php endif; ?>

    <?php if ($everything === 0): ?>
      <div class="empty">
        <div class="empty-glyph"><?= watch_glyph() ?></div>
        <h2>Your vault is empty</h2>
        <p>Add a watch: its photos, its specs, and what you know about its history.</p>
        <p><a class="btn" href="?p=new">+ Add your first watch</a></p>
      </div>
    <?php elseif (!$rows && $folderRows && $q !== ''): ?>
      <p class="muted">No watches match.</p>
    <?php elseif (!$rows): ?>
      <div class="empty"><h2>Nothing matches</h2><p><a href="?p=list">Show the whole collection</a></p></div>
    <?php else: ?>
      <p class="muted count"><?= $total ?> watch<?= $total === 1 ? '' : 'es' ?></p>
      <div class="grid">
        <?php foreach ($rows as $w) { echo watch_card($w); } ?>
      </div>
      <?php if ($pages > 1): ?>
        <nav class="pager">
          <?php if ($page > 1): ?><a href="<?= h($link(['page' => $page - 1])) ?>">← Newer</a><?php endif; ?>
          <span>Page <?= $page ?> of <?= $pages ?></span>
          <?php if ($page < $pages): ?><a href="<?= h($link(['page' => $page + 1])) ?>">More →</a><?php endif; ?>
        </nav>
      <?php endif; ?>
    <?php endif; ?>
    <?php
    page_end();
}

/* ---------- one watch ---------- */

function load_watch(int $id): ?array
{
    $w = one('SELECT w.*, b.name AS brand FROM watches w LEFT JOIN brands b ON b.id = w.brand_id WHERE w.id = ?', [$id]);
    if ($w) {
        $w['tags'] = watch_tags($id);
    }
    return $w;
}

function watch_images(int $id): array
{
    return all('SELECT id, caption, filename, mime, width, height, bytes, is_primary FROM watch_images WHERE watch_id = ? ORDER BY is_primary DESC, sort, id', [$id]);
}

function not_found(): void
{
    http_response_code(404);
    page_start('Not found');
    echo '<div class="empty"><h2>That page isn\'t here</h2><p><a href="?p=list">Back to the collection</a></p></div>';
    page_end();
}

function page_watch(): void
{
    $id = (int)($_GET['id'] ?? 0);
    $w = load_watch($id);
    if (!$w) {
        not_found();
        return;
    }
    $images = watch_images($id);
    $events = all('SELECT * FROM watch_events WHERE watch_id = ? ORDER BY happened, id', [$id]);
    $links = all('SELECT * FROM watch_links WHERE watch_id = ? ORDER BY id', [$id]);
    $brand = $w['brand_id'] ? one('SELECT id, name, country, founded FROM brands WHERE id = ?', [(int)$w['brand_id']]) : null;

    page_start(watch_title($w), 'list', ['watch' => $id]);
    ?>
    <?= $w['folder_id'] ? breadcrumb(folder_path((int)$w['folder_id'])) : '' ?>
    <article class="watch">
      <div class="watch-head">
        <div>
          <?php if ($brand): ?><a class="eyebrow" href="?p=brand&amp;id=<?= (int)$brand['id'] ?>"><?= h($brand['name']) ?></a><?php endif; ?>
          <h1><?= h(($w['model'] ?? '') !== '' ? $w['model'] : ($w['reference'] ?: 'Untitled watch')) ?></h1>
          <p class="sub">
            <?= implode(' <span class="dot">·</span> ', array_map('h', array_filter([
                $w['reference'] ? 'Ref. ' . $w['reference'] : '',
                $w['nickname'] ? '“' . $w['nickname'] . '”' : '',
                years($w),
            ]))) ?>
          </p>
          <p><?= status_badge((string)$w['status']) ?>
            <?php foreach ($w['tags'] as $t): ?><a class="tag" href="?p=list&amp;tag=<?= h(urlencode($t)) ?>">#<?= h($t) ?></a><?php endforeach; ?>
          </p>
        </div>
        <a class="btn btn-ghost" href="?p=edit&amp;id=<?= $id ?>">Edit</a>
      </div>

      <div class="watch-body">
        <div class="gallery">
          <?php if ($images): $main = $images[0]; ?>
            <a class="gallery-main" href="?p=img&amp;s=full&amp;id=<?= (int)$main['id'] ?>" data-lightbox>
              <img id="main-img" src="?p=img&amp;s=medium&amp;id=<?= (int)$main['id'] ?>" alt="<?= h($main['caption'] ?: watch_title($w)) ?>">
            </a>
            <p class="caption" id="main-caption"><?= h($main['caption'] ?? '') ?></p>
            <?php if (count($images) > 1): ?>
              <div class="thumbs">
                <?php foreach ($images as $i => $img): ?>
                  <button type="button" class="thumb<?= $i === 0 ? ' on' : '' ?>" data-id="<?= (int)$img['id'] ?>" data-caption="<?= h($img['caption'] ?? '') ?>" aria-label="Photo <?= $i + 1 ?>">
                    <img src="?p=img&amp;s=thumb&amp;id=<?= (int)$img['id'] ?>" alt="" loading="lazy">
                  </button>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          <?php else: ?>
            <a class="gallery-empty" href="?p=edit&amp;id=<?= $id ?>#photos"><?= watch_glyph() ?><span>Add photos</span></a>
          <?php endif; ?>
        </div>

        <div class="info">
          <?php if (trim((string)$w['summary']) !== ''): ?>
            <div class="summary prose"><?= md($w['summary']) ?></div>
          <?php endif; ?>

          <?php foreach (watch_field_groups() as $group => $fields):
              $filled = array_filter(array_keys($fields), fn($k) => trim((string)($w[$k] ?? '')) !== '' && !in_array($k, ['model', 'reference', 'nickname', 'year_from', 'year_to'], true));
              if (!$filled) { continue; } ?>
            <section class="specs">
              <h2><?= h($group) ?></h2>
              <dl>
                <?php foreach ($filled as $k): ?>
                  <div><dt><?= h($fields[$k]['label']) ?></dt><dd><?= h($w[$k]) ?><?= in_array(($fields[$k]['hint'] ?? ''), ['mm'], true) && is_numeric($w[$k]) ? ' mm' : '' ?></dd></div>
                <?php endforeach; ?>
              </dl>
            </section>
          <?php endforeach; ?>
        </div>
      </div>

      <?php if (trim((string)$w['history']) !== ''): ?>
        <section class="block"><h2>History</h2><div class="prose"><?= md($w['history']) ?></div></section>
      <?php endif; ?>

      <?php if ($events): ?>
        <section class="block">
          <h2>Timeline</h2>
          <ol class="timeline">
            <?php foreach ($events as $e): ?>
              <li><span class="when"><?= h($e['happened'] ?? '') ?></span>
                <div><strong><?= h($e['title']) ?></strong><?php if (trim((string)$e['details']) !== ''): ?><div class="prose"><?= md($e['details']) ?></div><?php endif; ?></div></li>
            <?php endforeach; ?>
          </ol>
        </section>
      <?php endif; ?>

      <?php if (trim((string)$w['notes']) !== ''): ?>
        <section class="block"><h2>Notes</h2><div class="prose"><?= md($w['notes']) ?></div></section>
      <?php endif; ?>

      <?php if ($links): ?>
        <section class="block">
          <h2>Sources and references</h2>
          <ul class="links">
            <?php foreach ($links as $l): ?>
              <li><a href="<?= h(safe_url($l['url'])) ?>" target="_blank" rel="noopener noreferrer"><?= h($l['title'] ?: $l['url']) ?></a>
                <?php if ($l['note']): ?><span class="muted"> · <?= h($l['note']) ?></span><?php endif; ?></li>
            <?php endforeach; ?>
          </ul>
        </section>
      <?php endif; ?>

      <p class="muted small stamp">Added <?= h(substr($w['created_at'], 0, 10)) ?> · updated <?= h(substr($w['updated_at'], 0, 16)) ?></p>
    </article>
    <?php
    page_end();
}

function safe_url(string $u): string
{
    return preg_match('~^https?://~i', $u) ? $u : 'https://' . ltrim($u, '/');
}

/* ---------- add and edit ---------- */

function page_edit(): void
{
    $id = (int)($_GET['id'] ?? 0);
    if ($id) {
        $w = load_watch($id);
        if (!$w) {
            not_found();
            return;
        }
    } else {
        $w = ['status' => 'research', 'tags' => [], 'brand' => (string)($_GET['brand'] ?? ''), 'folder_id' => (int)($_GET['folder'] ?? 0)];
    }
    $suggest = function (string $col, array $preset): array {
        $used = array_column(all("SELECT DISTINCT $col AS v FROM watches WHERE $col IS NOT NULL AND $col <> '' ORDER BY $col LIMIT 200"), 'v');
        $seen = [];
        $out = [];
        foreach (array_merge($preset, $used) as $v) {
            if (!isset($seen[mb_strtolower($v)])) {
                $seen[mb_strtolower($v)] = true;
                $out[] = $v;
            }
        }
        return $out;
    };
    $brandNames = array_column(all('SELECT name FROM brands ORDER BY name'), 'name');
    $allTags = array_column(all('SELECT name FROM tags ORDER BY name'), 'name');
    $maxMb = min((int)config()['max_image_mb'], (int)floor(ini_bytes('upload_max_filesize') / 1048576) ?: 2);

    page_start($id ? 'Edit ' . watch_title($w) : 'Add a watch', 'list', $id ? ['watch' => $id] : ['folder' => (int)$w['folder_id']]);
    ?>
    <div class="edit-head">
      <h1><?= $id ? 'Edit <span class="muted">' . h(watch_title($w)) . '</span>' : 'Add a watch' ?></h1>
      <?php if ($id): ?><a href="?p=watch&amp;id=<?= $id ?>">← Back to the watch</a><?php endif; ?>
    </div>

    <form method="post" action="?p=save<?= $id ? '&amp;id=' . $id : '' ?>" enctype="multipart/form-data" class="watch-form" id="watch-form">
      <?= csrf_field() ?>
      <button class="default-submit" name="go" value="view" tabindex="-1" aria-hidden="true">Save</button>
      <section class="panel">
        <h2>The basics</h2>
        <div class="fields">
          <label>Brand
            <input name="brand" list="dl-brands" value="<?= h($w['brand'] ?? '') ?>" placeholder="e.g. Omega" autocomplete="off" <?= $id ? '' : 'autofocus' ?>>
          </label>
          <?php foreach (['model', 'reference', 'nickname', 'collection', 'year_from', 'year_to', 'limited_edition'] as $k) { echo field_input($k, watch_fields()[$k], $w, $suggest); } ?>
          <label>Folder
            <select name="folder"><?= folder_select_options((int)($w['folder_id'] ?? 0), 0, 'Not in a folder') ?></select>
          </label>
          <label>Status
            <select name="status">
              <?php foreach (statuses() as $k => $label): ?>
                <option value="<?= $k ?>"<?= ($w['status'] ?? '') === $k ? ' selected' : '' ?>><?= h($label) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label class="wide">Tags <span class="hint">separate with commas</span>
            <input name="tags" list="dl-tags" value="<?= h(implode(', ', $w['tags'])) ?>" placeholder="e.g. diver, grail, vintage">
          </label>
        </div>
        <?php $t = watch_text_fields()['summary']; ?>
        <label class="wide">Summary <span class="hint"><?= h($t['hint']) ?></span>
          <textarea name="summary" rows="<?= $t['rows'] ?>"><?= h($w['summary'] ?? '') ?></textarea>
        </label>
      </section>

      <section class="panel" id="photos">
        <h2>Photos</h2>
        <?php if ($id && ($images = watch_images($id))): ?>
          <p class="muted small">The first photo is the main one. Change captions and press Save at the bottom.</p>
          <div class="img-manage">
            <?php foreach ($images as $img): ?>
              <div class="img-tile">
                <a href="?p=img&amp;s=full&amp;id=<?= (int)$img['id'] ?>" data-lightbox><img src="?p=img&amp;s=thumb&amp;id=<?= (int)$img['id'] ?>" alt=""></a>
                <input name="caption[<?= (int)$img['id'] ?>]" value="<?= h($img['caption'] ?? '') ?>" placeholder="Caption" aria-label="Caption">
                <div class="img-meta small muted"><?= $img['width'] ? (int)$img['width'] . '×' . (int)$img['height'] . ' · ' : '' ?><?= h(human_bytes((int)$img['bytes'])) ?></div>
                <div class="img-actions">
                  <?php if ((int)$img['is_primary']): ?>
                    <span class="badge">Main photo</span>
                  <?php else: ?>
                    <button class="linklike" name="primary" value="<?= (int)$img['id'] ?>">Make main</button>
                  <?php endif; ?>
                  <a class="linklike" href="?p=img&amp;s=full&amp;dl=1&amp;id=<?= (int)$img['id'] ?>">Download</a>
                  <label class="del"><input type="checkbox" name="delete_img[]" value="<?= (int)$img['id'] ?>"> Delete</label>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
        <div class="drop" data-drop>
          <input type="file" name="photos[]" id="photos-input" accept="image/jpeg,image/png,image/webp,image/gif,image/avif" multiple>
          <label for="photos-input"><strong>Choose photos</strong> or drop them here</label>
          <p class="small muted">JPEG, PNG, WebP, GIF or AVIF, up to <?= $maxMb ?> MB each. Stored in the database at full size.</p>
          <div class="previews" data-previews></div>
        </div>
        <label class="wide">Caption for new photos <span class="hint">optional</span>
          <input name="new_caption" placeholder="e.g. Dial close-up, case back, on the wrist">
        </label>
      </section>

      <?php foreach (watch_field_groups() as $group => $fields):
          if ($group === 'Identity') { continue; } ?>
        <section class="panel">
          <h2><?= h($group) ?><?= $group === 'My watch' ? ' <span class="hint">if you own or owned it</span>' : '' ?></h2>
          <div class="fields">
            <?php foreach ($fields as $k => $def) { echo field_input($k, $def, $w, $suggest); } ?>
          </div>
        </section>
      <?php endforeach; ?>

      <section class="panel">
        <?php foreach (['history', 'notes'] as $k): $t = watch_text_fields()[$k]; ?>
          <label class="wide"><?= h($t['label']) ?> <span class="hint"><?= h($t['hint']) ?></span>
            <textarea name="<?= $k ?>" rows="<?= $t['rows'] ?>"><?= h($w[$k] ?? '') ?></textarea>
          </label>
        <?php endforeach; ?>
      </section>

      <?php if ($id): ?>
      <section class="panel">
        <h2>Timeline <span class="hint">launches, versions, services, when you bought it</span></h2>
        <?php $events = all('SELECT * FROM watch_events WHERE watch_id = ? ORDER BY happened, id', [$id]); ?>
        <?php foreach ($events as $e): ?>
          <div class="row-edit">
            <input name="event[<?= (int)$e['id'] ?>][happened]" value="<?= h($e['happened'] ?? '') ?>" placeholder="When" class="when" aria-label="When">
            <input name="event[<?= (int)$e['id'] ?>][title]" value="<?= h($e['title']) ?>" placeholder="What happened" aria-label="What happened">
            <textarea name="event[<?= (int)$e['id'] ?>][details]" rows="1" placeholder="Details (optional)" aria-label="Details"><?= h($e['details'] ?? '') ?></textarea>
            <label class="del"><input type="checkbox" name="delete_event[]" value="<?= (int)$e['id'] ?>"> Delete</label>
          </div>
        <?php endforeach; ?>
        <div class="row-edit new">
          <input name="new_event[happened]" placeholder="When, e.g. 1967" class="when" aria-label="When">
          <input name="new_event[title]" placeholder="What happened, e.g. Red text dial introduced" aria-label="What happened">
          <textarea name="new_event[details]" rows="1" placeholder="Details (optional)" aria-label="Details"></textarea>
          <span></span>
        </div>
      </section>

      <section class="panel">
        <h2>Sources and references <span class="hint">articles, forum threads, catalogues, videos</span></h2>
        <?php foreach (all('SELECT * FROM watch_links WHERE watch_id = ? ORDER BY id', [$id]) as $l): ?>
          <div class="row-edit">
            <input name="link[<?= (int)$l['id'] ?>][title]" value="<?= h($l['title'] ?? '') ?>" placeholder="Title" aria-label="Title">
            <input name="link[<?= (int)$l['id'] ?>][url]" value="<?= h($l['url']) ?>" placeholder="https://…" inputmode="url" aria-label="Link">
            <input name="link[<?= (int)$l['id'] ?>][note]" value="<?= h($l['note'] ?? '') ?>" placeholder="Note" aria-label="Note">
            <label class="del"><input type="checkbox" name="delete_link[]" value="<?= (int)$l['id'] ?>"> Delete</label>
          </div>
        <?php endforeach; ?>
        <div class="row-edit new">
          <input name="new_link[title]" placeholder="Title" aria-label="Title">
          <input name="new_link[url]" placeholder="https://…" inputmode="url" aria-label="Link">
          <input name="new_link[note]" placeholder="Note (optional)" aria-label="Note">
          <span></span>
        </div>
      </section>
      <?php else: ?>
        <p class="muted small">You can add a timeline and sources after saving.</p>
      <?php endif; ?>

      <div class="savebar">
        <button class="btn" name="go" value="view">Save</button>
        <?php if ($id): ?><button class="btn btn-ghost" name="go" value="edit">Save and keep editing</button><?php endif; ?>
        <a href="<?= $id ? '?p=watch&amp;id=' . $id : '?p=list' ?>" class="cancel">Cancel</a>
      </div>
    </form>

    <?php if ($id): ?>
      <form method="post" action="?p=delete&amp;id=<?= $id ?>" class="danger" data-confirm="Delete this watch, its photos, timeline and sources? This can't be undone.">
        <?= csrf_field() ?>
        <button class="btn btn-danger">Delete this watch</button>
      </form>
    <?php endif; ?>

    <datalist id="dl-brands"><?php foreach ($brandNames as $b): ?><option value="<?= h($b) ?>"><?php endforeach; ?></datalist>
    <datalist id="dl-tags"><?php foreach ($allTags as $t): ?><option value="<?= h($t) ?>"><?php endforeach; ?></datalist>
    <?php
    page_end();
}

function field_input(string $k, array $def, array $w, callable $suggest): string
{
    $list = '';
    $attr = '';
    if (isset($def['suggest'])) {
        $opts = $suggest($k, $def['suggest']);
        if ($opts) {
            $list = '<datalist id="dl-' . h($k) . '">' . implode('', array_map(fn($o) => '<option value="' . h($o) . '">', $opts)) . '</datalist>';
            $attr = ' list="dl-' . h($k) . '" autocomplete="off"';
        }
    }
    $hint = ($def['hint'] ?? '') !== '' ? ' placeholder="' . h($def['hint']) . '"' : '';
    return '<label>' . h($def['label'])
        . '<input name="' . h($k) . '" value="' . h($w[$k] ?? '') . '" maxlength="255"' . $hint . $attr . '>'
        . $list . '</label>';
}

function action_save(): void
{
    $id = (int)($_GET['id'] ?? 0);
    if ($id && !one('SELECT id FROM watches WHERE id = ?', [$id])) {
        not_found();
        return;
    }
    $data = [];
    foreach (array_keys(watch_fields()) as $k) {
        $v = mb_substr(post($k), 0, 255);
        $data[$k] = $v === '' ? null : $v;
    }
    foreach (array_keys(watch_text_fields()) as $k) {
        $v = post($k);
        $data[$k] = $v === '' ? null : $v;
    }
    $status = post('status');
    $data['status'] = isset(statuses()[$status]) ? $status : 'research';
    $brandName = post('brand');

    if ($brandName === '' && $data['model'] === null && $data['reference'] === null && $data['nickname'] === null) {
        flash('Give the watch at least a brand, a model or a reference.', 'error');
        redirect($id ? "?p=edit&id=$id" : '?p=new');
    }

    db()->beginTransaction();
    $data['brand_id'] = brand_id_for($brandName);
    $folder = (int)post('folder');
    $data['folder_id'] = $folder && isset(folders_all()[$folder]) ? $folder : null;
    $data['updated_at'] = now();
    if ($id) {
        $set = implode(', ', array_map(fn($k) => "$k = ?", array_keys($data)));
        q("UPDATE watches SET $set WHERE id = ?", array_merge(array_values($data), [$id]));
    } else {
        $data['uid'] = new_uid();
        $data['created_at'] = $data['updated_at'];
        q('INSERT INTO watches (' . implode(', ', array_keys($data)) . ') VALUES (' . implode(', ', array_fill(0, count($data), '?')) . ')', array_values($data));
        $id = (int)db()->lastInsertId();
    }
    set_watch_tags($id, parse_tags(post('tags')));

    // Photos: captions, deletions, main photo.
    foreach ((array)($_POST['caption'] ?? []) as $imgId => $cap) {
        q('UPDATE watch_images SET caption = ? WHERE id = ? AND watch_id = ?', [trim((string)$cap) === '' ? null : mb_substr(trim((string)$cap), 0, 255), (int)$imgId, $id]);
    }
    foreach ((array)($_POST['delete_img'] ?? []) as $imgId) {
        q('DELETE FROM watch_images WHERE id = ? AND watch_id = ?', [(int)$imgId, $id]);
    }
    $primary = (int)($_POST['primary'] ?? 0);
    if ($primary && val('SELECT id FROM watch_images WHERE id = ? AND watch_id = ?', [$primary, $id])) {
        q('UPDATE watch_images SET is_primary = CASE WHEN id = ? THEN 1 ELSE 0 END WHERE watch_id = ?', [$primary, $id]);
    }

    // Timeline.
    foreach ((array)($_POST['event'] ?? []) as $eid => $e) {
        $title = trim((string)($e['title'] ?? ''));
        if ($title === '') {
            continue;
        }
        q('UPDATE watch_events SET happened = ?, title = ?, details = ? WHERE id = ? AND watch_id = ?', [
            mb_substr(trim((string)($e['happened'] ?? '')), 0, 40) ?: null, mb_substr($title, 0, 255), trim((string)($e['details'] ?? '')) ?: null, (int)$eid, $id,
        ]);
    }
    foreach ((array)($_POST['delete_event'] ?? []) as $eid) {
        q('DELETE FROM watch_events WHERE id = ? AND watch_id = ?', [(int)$eid, $id]);
    }
    $ne = (array)($_POST['new_event'] ?? []);
    if (trim((string)($ne['title'] ?? '')) !== '') {
        q('INSERT INTO watch_events (watch_id, happened, title, details) VALUES (?, ?, ?, ?)', [
            $id, mb_substr(trim((string)($ne['happened'] ?? '')), 0, 40) ?: null, mb_substr(trim((string)$ne['title']), 0, 255), trim((string)($ne['details'] ?? '')) ?: null,
        ]);
    }

    // Sources.
    foreach ((array)($_POST['link'] ?? []) as $lid => $l) {
        $url = trim((string)($l['url'] ?? ''));
        if ($url === '') {
            continue;
        }
        q('UPDATE watch_links SET title = ?, url = ?, note = ? WHERE id = ? AND watch_id = ?', [
            mb_substr(trim((string)($l['title'] ?? '')), 0, 255) ?: null, mb_substr(safe_url($url), 0, 1000), mb_substr(trim((string)($l['note'] ?? '')), 0, 500) ?: null, (int)$lid, $id,
        ]);
    }
    foreach ((array)($_POST['delete_link'] ?? []) as $lid) {
        q('DELETE FROM watch_links WHERE id = ? AND watch_id = ?', [(int)$lid, $id]);
    }
    $nl = (array)($_POST['new_link'] ?? []);
    if (trim((string)($nl['url'] ?? '')) !== '') {
        q('INSERT INTO watch_links (watch_id, title, url, note) VALUES (?, ?, ?, ?)', [
            $id, mb_substr(trim((string)($nl['title'] ?? '')), 0, 255) ?: null, mb_substr(safe_url(trim((string)$nl['url'])), 0, 1000), mb_substr(trim((string)($nl['note'] ?? '')), 0, 500) ?: null,
        ]);
    }
    db()->commit();

    // New photos, one at a time (each can be large).
    $errors = save_uploaded_images($id, uploaded_files('photos'), post('new_caption'));

    // If the main photo was deleted, promote the next one.
    if (!val('SELECT COUNT(*) FROM watch_images WHERE watch_id = ? AND is_primary = 1', [$id])) {
        $next = val('SELECT id FROM watch_images WHERE watch_id = ? ORDER BY sort, id LIMIT 1', [$id]);
        if ($next) {
            q('UPDATE watch_images SET is_primary = 1 WHERE id = ?', [(int)$next]);
        }
    }

    foreach ($errors as $e) {
        flash($e, 'error');
    }
    if (!$errors) {
        flash('Saved.');
    }
    $keepEditing = post('go') === 'edit' || $primary || $errors;
    redirect($keepEditing ? "?p=edit&id=$id#photos" : "?p=watch&id=$id");
}

function action_delete(): void
{
    $id = (int)($_GET['id'] ?? 0);
    $w = load_watch($id);
    if ($w) {
        q('DELETE FROM watches WHERE id = ?', [$id]);
        q('DELETE FROM tags WHERE id NOT IN (SELECT tag_id FROM watch_tags)');
        flash('Deleted ' . watch_title($w) . '.');
    }
    redirect($w && $w['folder_id'] ? folder_url((int)$w['folder_id']) : '?p=list');
}
