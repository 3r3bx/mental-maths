<?php
/*
 * Write a full export (watches, brands and every photo) from the command line,
 * for scheduled backups:
 *   php bin/export.php /path/to/backups/watch-vault-$(date +%F).jsonl.gz
 */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    exit("Run this from the command line.\n");
}
define('WV', true);
require dirname(__DIR__) . '/src/bootstrap.php';
ini_set('memory_limit', '-1');

$file = $argv[1] ?? ('watch-vault-' . date('Y-m-d') . '.jsonl.gz');
$gz = str_ends_with($file, '.gz');
$fp = $gz ? gzopen($file, 'wb6') : fopen($file, 'wb');
if (!$fp) {
    fwrite(STDERR, "Could not write $file\n");
    exit(1);
}
export_all(fn(string $s) => $gz ? gzwrite($fp, $s) : fwrite($fp, $s));
$gz ? gzclose($fp) : fclose($fp);
echo "Wrote $file (" . human_bytes((int)filesize($file)) . ")\n";
