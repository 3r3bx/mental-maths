<?php
/*
 * Import a Watch Vault export file from the command line (no upload size limit):
 *   php bin/import.php watch-vault-2026-12-16.jsonl.gz
 */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    exit("Run this from the command line.\n");
}
define('WV', true);
require dirname(__DIR__) . '/src/bootstrap.php';
ini_set('memory_limit', '-1');

$file = $argv[1] ?? '';
if ($file === '' || !is_file($file)) {
    fwrite(STDERR, "Usage: php bin/import.php <export file>\n");
    exit(1);
}
try {
    $s = import_file($file);
} catch (Throwable $e) {
    fwrite(STDERR, 'Nothing was imported: ' . $e->getMessage() . "\n");
    exit(1);
}
printf("Imported %d watches, %d photos, %d new folders, %d new brands. Skipped %d already present.\n", $s['watches'], $s['images'], $s['folders'], $s['brands'], $s['skipped']);
foreach ($s['image_errors'] as $e) {
    fwrite(STDERR, "Photo not imported: $e\n");
}
