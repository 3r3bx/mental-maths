<?php
/*
 * Reset the password if you've forgotten it:
 *   php bin/set-password.php
 */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    exit("Run this from the command line.\n");
}
define('WV', true);
require dirname(__DIR__) . '/src/bootstrap.php';

echo 'New password (at least 10 characters): ';
system('stty -echo 2>/dev/null');
$pw = trim((string)fgets(STDIN));
system('stty echo 2>/dev/null');
echo "\n";
if (mb_strlen($pw) < 10) {
    fwrite(STDERR, "Too short; nothing changed.\n");
    exit(1);
}
set_setting('password_hash', password_hash($pw, PASSWORD_DEFAULT));
echo "Password changed.\n";
