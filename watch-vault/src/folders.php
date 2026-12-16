<?php
declare(strict_types=1);
defined('WV') or exit;

/*
 * The folder tree. Folders nest without limit, sort by name, and each is
 * also a wiki page (its body). A watch lives in at most one folder.
 */

/** Every folder: id => [id, parent_id, name]. */
function folders_all(): array
{
    static $all = null;
    if ($all === null) {
        $all = [];
        foreach (all('SELECT id, parent_id, name FROM folders') as $f) {
            $f['id'] = (int)$f['id'];
            $f['parent_id'] = $f['parent_id'] === null ? 0 : (int)$f['parent_id'];
            $all[$f['id']] = $f;
        }
    }
    return $all;
}

/** parent id (0 = top level) => child folder ids, sorted by name. */
function folder_children(): array
{
    static $kids = null;
    if ($kids === null) {
        $all = folders_all();
        $kids = [];
        foreach ($all as $f) {
            $p = isset($all[$f['parent_id']]) ? $f['parent_id'] : 0;
            $kids[$p][] = $f['id'];
        }
        foreach ($kids as &$ids) {
            usort($ids, fn($a, $b) => strnatcasecmp($all[$a]['name'], $all[$b]['name']));
        }
    }
    return $kids;
}

/** Folders from the top down to $id (inclusive). */
function folder_path(int $id): array
{
    $all = folders_all();
    $path = [];
    $seen = [];
    while ($id && isset($all[$id]) && !isset($seen[$id])) {
        $seen[$id] = true;
        array_unshift($path, $all[$id]);
        $id = $all[$id]['parent_id'];
    }
    return $path;
}

/** $id and every folder inside it, at any depth. */
function folder_descendants(int $id): array
{
    $kids = folder_children();
    $out = [];
    $stack = [$id];
    while ($stack) {
        $f = array_pop($stack);
        if (in_array($f, $out, true)) {
            continue;
        }
        $out[] = $f;
        foreach ($kids[$f] ?? [] as $k) {
            $stack[] = $k;
        }
    }
    return $out;
}

/** Folders in tree order, with depth, skipping $exclude and everything inside it. */
function folder_flat(int $exclude = 0): array
{
    $all = folders_all();
    $kids = folder_children();
    $out = [];
    $walk = function (int $parent, int $depth) use (&$walk, &$out, $all, $kids, $exclude) {
        foreach ($kids[$parent] ?? [] as $id) {
            if ($id === $exclude) {
                continue;
            }
            $out[] = ['id' => $id, 'name' => $all[$id]['name'], 'depth' => $depth];
            $walk($id, $depth + 1);
        }
    };
    $walk(0, 0);
    return $out;
}

/** <option>s for choosing a folder. */
function folder_select_options(int $selected, int $exclude = 0, string $none = 'Library (top level)'): string
{
    $html = '<option value="0">' . h($none) . '</option>';
    foreach (folder_flat($exclude) as $f) {
        $html .= '<option value="' . $f['id'] . '"' . ($f['id'] === $selected ? ' selected' : '') . '>'
            . str_repeat('  ', $f['depth']) . ($f['depth'] ? '└ ' : '') . h($f['name']) . '</option>';
    }
    return $html;
}

/** Number of watches in each folder, counting everything inside it. */
function folder_watch_counts(): array
{
    $direct = [];
    foreach (all('SELECT folder_id, COUNT(*) AS n FROM watches WHERE folder_id IS NOT NULL GROUP BY folder_id') as $r) {
        $direct[(int)$r['folder_id']] = (int)$r['n'];
    }
    $kids = folder_children();
    $total = [];
    $sum = function (int $id, array $seen = []) use (&$sum, &$total, $direct, $kids) {
        if (isset($total[$id])) {
            return $total[$id];
        }
        if (isset($seen[$id])) {
            return 0;
        }
        $seen[$id] = true;
        $n = $direct[$id] ?? 0;
        foreach ($kids[$id] ?? [] as $k) {
            $n += $sum($k, $seen);
        }
        return $total[$id] = $n;
    };
    foreach (array_keys(folders_all()) as $id) {
        $sum($id);
    }
    return $total;
}

function folder_url(int $id): string
{
    return '?p=folder&id=' . $id;
}

function breadcrumb(array $path, bool $linkLast = true): string
{
    $parts = ['<a href="?p=list">Library</a>'];
    foreach ($path as $i => $f) {
        $last = $i === count($path) - 1;
        $parts[] = $last && !$linkLast
            ? '<span>' . h($f['name']) . '</span>'
            : '<a href="' . folder_url($f['id']) . '">' . h($f['name']) . '</a>';
    }
    return '<nav class="crumbs" aria-label="Folders">' . implode('<span class="sep">›</span>', $parts) . '</nav>';
}

function tree_watch_label(array $w): string
{
    $label = trim(($w['model'] ?? '') . ' ' . ($w['reference'] ?? ''));
    if ($label === '') {
        $label = $w['nickname'] ?: ($w['brand'] ?: 'Untitled watch');
    }
    return $label;
}

/** The sidebar: every folder, with its watches as leaves. */
function render_folder_tree(int $currentFolder = 0, int $currentWatch = 0): string
{
    $all = folders_all();
    $kids = folder_children();
    $counts = folder_watch_counts();
    $watches = [];
    foreach (all('SELECT w.id, w.folder_id, w.model, w.reference, w.nickname, b.name AS brand
                   FROM watches w LEFT JOIN brands b ON b.id = w.brand_id WHERE w.folder_id IS NOT NULL') as $w) {
        $watches[(int)$w['folder_id']][] = $w + ['label' => tree_watch_label($w)];
    }
    foreach ($watches as &$list) {
        usort($list, fn($a, $b) => strnatcasecmp($a['label'], $b['label']));
    }
    unset($list);

    // Open the folders on the way to the current page.
    $open = [];
    if ($currentWatch) {
        $fid = (int)val('SELECT folder_id FROM watches WHERE id = ?', [$currentWatch]);
        foreach (folder_path($fid) as $f) {
            $open[$f['id']] = true;
        }
    }
    foreach (folder_path($currentFolder) as $f) {
        $open[$f['id']] = true;
    }

    $render = function (int $parent) use (&$render, $all, $kids, $watches, $counts, $open, $currentFolder, $currentWatch): string {
        $html = '';
        foreach ($kids[$parent] ?? [] as $id) {
            $f = $all[$id];
            $hasInside = !empty($kids[$id]) || !empty($watches[$id]);
            $count = $counts[$id] ?? 0;
            $row = '<a href="' . folder_url($id) . '"' . ($id === $currentFolder ? ' class="on" aria-current="page"' : '') . '>'
                . icon_folder() . '<span class="label">' . h($f['name']) . '</span>'
                . ($count ? '<span class="n">' . $count . '</span>' : '') . '</a>';
            if (!$hasInside) {
                $html .= '<li class="node bare">' . $row . '</li>';
                continue;
            }
            $html .= '<li class="node"><details data-fid="' . $id . '"' . (isset($open[$id]) ? ' open data-forced' : '') . '>'
                . '<summary>' . $row . '</summary><ul>' . $render($id);
            foreach ($watches[$id] ?? [] as $w) {
                $html .= '<li class="leaf"><a href="?p=watch&amp;id=' . (int)$w['id'] . '"'
                    . ((int)$w['id'] === $currentWatch ? ' class="on" aria-current="page"' : '') . '>'
                    . icon_watch() . '<span class="label">' . h($w['label']) . '</span></a></li>';
            }
            $html .= '</ul></details></li>';
        }
        return $html;
    };

    $total = (int)val('SELECT COUNT(*) FROM watches');
    $unfiled = (int)val('SELECT COUNT(*) FROM watches WHERE folder_id IS NULL');
    $tree = $render(0);
    $p = (string)($_GET['p'] ?? 'list');
    $listOn = $p === 'list' && ($_GET['folder'] ?? '') === '' && !$currentFolder;

    return '<div class="side-head"><span>Library</span>'
        . '<a class="side-add" href="?p=folder-new" title="New folder">+ Folder</a></div>'
        . '<ul class="tree root">'
        . '<li class="node root-item"><a href="?p=list"' . ($listOn ? ' class="on"' : '') . '>' . icon_all() . '<span class="label">All watches</span><span class="n">' . $total . '</span></a></li>'
        . ($tree !== '' ? $tree : '<li class="hint-row">No folders yet. Make one for a brand, a model, or anything you are researching.</li>')
        . ($unfiled && $tree !== '' ? '<li class="node root-item unfiled"><a href="?p=list&amp;folder=none"' . (($_GET['folder'] ?? '') === 'none' ? ' class="on"' : '') . '>' . icon_inbox() . '<span class="label">Not in a folder</span><span class="n">' . $unfiled . '</span></a></li>' : '')
        . '</ul>';
}

function icon_folder(): string
{
    return '<svg class="ico" viewBox="0 0 20 20" aria-hidden="true"><path d="M2 5.5A1.5 1.5 0 0 1 3.5 4h4l2 2h7A1.5 1.5 0 0 1 18 7.5v7a1.5 1.5 0 0 1-1.5 1.5h-13A1.5 1.5 0 0 1 2 14.5z" fill="currentColor"/></svg>';
}

function icon_watch(): string
{
    return '<svg class="ico" viewBox="0 0 20 20" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.6"><rect x="7" y="1.5" width="6" height="4" rx="1"/><rect x="7" y="14.5" width="6" height="4" rx="1"/><circle cx="10" cy="10" r="5.2"/><path d="M10 7.5V10l1.8 1.2"/></svg>';
}

function icon_all(): string
{
    return '<svg class="ico" viewBox="0 0 20 20" aria-hidden="true" fill="currentColor"><rect x="2.5" y="2.5" width="6.5" height="6.5" rx="1.5"/><rect x="11" y="2.5" width="6.5" height="6.5" rx="1.5"/><rect x="2.5" y="11" width="6.5" height="6.5" rx="1.5"/><rect x="11" y="11" width="6.5" height="6.5" rx="1.5"/></svg>';
}

function icon_inbox(): string
{
    return '<svg class="ico" viewBox="0 0 20 20" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M3 11l2-7h10l2 7v5H3z"/><path d="M3 11h4l1 2h4l1-2h4"/></svg>';
}
