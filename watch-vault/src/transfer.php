<?php
declare(strict_types=1);
defined('WV') or exit;

/*
 * Export and import of the whole collection, photos included.
 *
 * The file is gzip-compressed JSON Lines: one record per line, so a big
 * collection can be written and read without holding it all in memory.
 * It doesn't depend on the database, so it also moves a collection from
 * SQLite to MySQL or back.
 */

/** Write every record through $write (called with one line of text at a time). */
function export_all(callable $write): void
{
    $line = fn(array $r) => $write(json_encode($r, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) . "\n");

    $line(['type' => 'header', 'app' => 'watch-vault', 'format' => 2, 'version' => WV_VERSION, 'exported_at' => date('c')]);

    foreach (all('SELECT name, country, founded, website, summary, history, created_at, updated_at FROM brands ORDER BY name') as $b) {
        $line(['type' => 'brand'] + $b);
    }

    // Folders, parents before children.
    foreach (folder_flat() as $f) {
        $row = one('SELECT id, parent_id, name, body, created_at, updated_at FROM folders WHERE id = ?', [$f['id']]);
        $line(['type' => 'folder', 'id' => (int)$row['id'], 'parent' => $row['parent_id'] === null ? null : (int)$row['parent_id'],
            'name' => $row['name'], 'body' => $row['body'], 'created_at' => $row['created_at'], 'updated_at' => $row['updated_at']]);
    }

    $cols = implode(', ', array_map(fn($c) => "w.$c", array_merge(array_keys(watch_fields()), array_keys(watch_text_fields()))));
    $ids = array_column(all('SELECT id FROM watches ORDER BY id'), 'id');
    foreach ($ids as $id) {
        $id = (int)$id;
        $w = one("SELECT w.id, w.uid, w.folder_id AS folder, w.status, w.created_at, w.updated_at, b.name AS brand, $cols
                  FROM watches w LEFT JOIN brands b ON b.id = w.brand_id WHERE w.id = ?", [$id]);
        $w['tags'] = watch_tags($id);
        $w['events'] = all('SELECT happened, title, details FROM watch_events WHERE watch_id = ? ORDER BY id', [$id]);
        $w['links'] = all('SELECT title, url, note FROM watch_links WHERE watch_id = ? ORDER BY id', [$id]);
        $line(['type' => 'watch'] + $w);

        foreach (array_column(all('SELECT id FROM watch_images WHERE watch_id = ? ORDER BY sort, id', [$id]), 'id') as $imgId) {
            $img = one('SELECT caption, filename, mime, is_primary, sort, created_at, data FROM watch_images WHERE id = ?', [(int)$imgId]);
            $data = is_resource($img['data']) ? stream_get_contents($img['data']) : $img['data'];
            $img['data'] = base64_encode((string)$data);
            $line(['type' => 'image', 'watch' => $id] + $img);
        }
    }
}

/** Send an export to the browser as a download. */
function export_download(): void
{
    while (ob_get_level()) {
        ob_end_clean();
    }
    @set_time_limit(0);
    $gz = function_exists('deflate_init');
    $name = 'watch-vault-' . date('Y-m-d') . ($gz ? '.jsonl.gz' : '.jsonl');
    header('Content-Type: ' . ($gz ? 'application/gzip' : 'application/x-ndjson'));
    header('Content-Disposition: attachment; filename="' . $name . '"');
    header('Cache-Control: no-store');
    if ($gz) {
        $ctx = deflate_init(ZLIB_ENCODING_GZIP, ['level' => 6]);
        export_all(function (string $s) use ($ctx) {
            echo deflate_add($ctx, $s, ZLIB_NO_FLUSH);
            flush();
        });
        echo deflate_add($ctx, '', ZLIB_FINISH);
    } else {
        export_all(function (string $s) {
            echo $s;
            flush();
        });
    }
}

/**
 * Add everything in an export file to this database.
 * Watches already here (same uid) are skipped, so importing twice is safe.
 */
function import_file(string $path): array
{
    $fp = function_exists('gzopen') ? gzopen($path, 'rb') : fopen($path, 'rb');
    if (!$fp) {
        throw new RuntimeException('Could not open the file.');
    }
    $read = function_exists('gzopen') ? 'gzgets' : 'fgets';
    $close = function_exists('gzopen') ? 'gzclose' : 'fclose';
    @set_time_limit(0);

    $stats = ['folders' => 0, 'brands' => 0, 'watches' => 0, 'skipped' => 0, 'images' => 0, 'image_errors' => []];
    $map = [];       // watch id in the file => new id here (null = skipped)
    $fmap = [];      // folder id in the file => folder id here
    $stamps = [];    // new id => updated_at from the file
    $fields = array_keys(watch_fields());
    $texts = array_keys(watch_text_fields());
    $lineNo = 0;
    $sawHeader = false;

    db()->beginTransaction();
    try {
        while (($raw = $read($fp)) !== false) {
            $lineNo++;
            $raw = trim($raw);
            if ($raw === '') {
                continue;
            }
            $r = json_decode($raw, true);
            if (!is_array($r) || !isset($r['type'])) {
                throw new RuntimeException("Line $lineNo is not a Watch Vault record.");
            }
            if (!$sawHeader) {
                if ($r['type'] !== 'header' || ($r['app'] ?? '') !== 'watch-vault') {
                    throw new RuntimeException('This is not a Watch Vault export file.');
                }
                $sawHeader = true;
                continue;
            }

            if ($r['type'] === 'brand') {
                $existing = one('SELECT * FROM brands WHERE LOWER(name) = LOWER(?)', [(string)$r['name']]);
                if (!$existing) {
                    q('INSERT INTO brands (name, country, founded, website, summary, history, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [
                        (string)$r['name'], $r['country'] ?? null, $r['founded'] ?? null, $r['website'] ?? null,
                        $r['summary'] ?? null, $r['history'] ?? null, $r['created_at'] ?? now(), $r['updated_at'] ?? now(),
                    ]);
                    $stats['brands']++;
                } else {
                    // Fill in anything this copy is missing.
                    foreach (['country', 'founded', 'website', 'summary', 'history'] as $k) {
                        if (($existing[$k] ?? '') === '' && !empty($r[$k])) {
                            q("UPDATE brands SET $k = ? WHERE id = ?", [(string)$r[$k], (int)$existing['id']]);
                        }
                    }
                }
            } elseif ($r['type'] === 'folder') {
                // Same name in the same place = the same folder: reuse it.
                $parent = $r['parent'] === null ? null : ($fmap[(int)$r['parent']] ?? null);
                $name = mb_substr(trim((string)($r['name'] ?? '')), 0, 160);
                if ($name === '') {
                    continue;
                }
                $existing = $parent === null
                    ? one('SELECT id, body FROM folders WHERE parent_id IS NULL AND LOWER(name) = LOWER(?)', [$name])
                    : one('SELECT id, body FROM folders WHERE parent_id = ? AND LOWER(name) = LOWER(?)', [$parent, $name]);
                if ($existing) {
                    $fmap[(int)$r['id']] = (int)$existing['id'];
                    if (trim((string)$existing['body']) === '' && !empty($r['body'])) {
                        q('UPDATE folders SET body = ? WHERE id = ?', [(string)$r['body'], (int)$existing['id']]);
                    }
                } else {
                    q('INSERT INTO folders (parent_id, name, body, created_at, updated_at) VALUES (?, ?, ?, ?, ?)',
                        [$parent, $name, $r['body'] ?? null, $r['created_at'] ?? now(), $r['updated_at'] ?? now()]);
                    $fmap[(int)$r['id']] = (int)db()->lastInsertId();
                    $stats['folders']++;
                }
            } elseif ($r['type'] === 'watch') {
                $src = (int)$r['id'];
                $uid = (string)($r['uid'] ?? new_uid());
                if (val('SELECT id FROM watches WHERE uid = ?', [$uid])) {
                    $map[$src] = null;
                    $stats['skipped']++;
                    continue;
                }
                $cols = ['uid', 'folder_id', 'brand_id', 'status', 'created_at', 'updated_at'];
                $vals = [$uid, isset($r['folder']) ? ($fmap[(int)$r['folder']] ?? null) : null, brand_id_for((string)($r['brand'] ?? '')), isset(statuses()[$r['status'] ?? '']) ? $r['status'] : 'research',
                    $r['created_at'] ?? now(), $r['updated_at'] ?? now()];
                foreach (array_merge($fields, $texts) as $k) {
                    if (array_key_exists($k, $r)) {
                        $cols[] = $k;
                        $vals[] = $r[$k] === null ? null : (string)$r[$k];
                    }
                }
                q('INSERT INTO watches (' . implode(', ', $cols) . ') VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ')', $vals);
                $id = (int)db()->lastInsertId();
                $map[$src] = $id;
                $stamps[$id] = $r['updated_at'] ?? now();
                set_watch_tags($id, parse_tags(implode(',', (array)($r['tags'] ?? []))));
                foreach ((array)($r['events'] ?? []) as $e) {
                    q('INSERT INTO watch_events (watch_id, happened, title, details) VALUES (?, ?, ?, ?)', [$id, $e['happened'] ?? null, (string)($e['title'] ?? ''), $e['details'] ?? null]);
                }
                foreach ((array)($r['links'] ?? []) as $l) {
                    q('INSERT INTO watch_links (watch_id, title, url, note) VALUES (?, ?, ?, ?)', [$id, $l['title'] ?? null, (string)($l['url'] ?? ''), $l['note'] ?? null]);
                }
                $stats['watches']++;
            } elseif ($r['type'] === 'image') {
                $id = $map[(int)($r['watch'] ?? 0)] ?? null;
                if ($id === null) {
                    continue;
                }
                $bytes = base64_decode((string)($r['data'] ?? ''), true);
                if ($bytes === false || $bytes === '') {
                    $stats['image_errors'][] = "Line $lineNo: the photo data is damaged.";
                    continue;
                }
                $err = store_image($id, $bytes, (string)($r['filename'] ?? 'photo'), (string)($r['caption'] ?? ''), null, $r);
                if ($err) {
                    $stats['image_errors'][] = $err;
                } else {
                    $stats['images']++;
                }
            }
        }
        foreach ($stamps as $id => $ts) {
            q('UPDATE watches SET updated_at = ? WHERE id = ?', [$ts, $id]);
        }
        db()->commit();
    } catch (Throwable $e) {
        db()->rollBack();
        $close($fp);
        throw $e;
    }
    $close($fp);
    if (!$sawHeader) {
        throw new RuntimeException('The file is empty.');
    }
    return $stats;
}
