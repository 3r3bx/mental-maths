<?php
declare(strict_types=1);
defined('WV') or exit;

/*
 * Creates and upgrades the tables. Runs on every request but only does work
 * when something is missing, so a fresh install or a new field in fields.php
 * needs no manual step.
 */
function migrate(PDO $pdo): void
{
    $my   = driver() === 'mysql';
    $pk   = $my ? 'INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $ref  = $my ? 'INT UNSIGNED' : 'INTEGER';
    $blob = $my ? 'LONGBLOB' : 'BLOB';
    $text = $my ? 'MEDIUMTEXT' : 'TEXT';
    $tail = $my ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';

    $pdo->exec("CREATE TABLE IF NOT EXISTS settings (k VARCHAR(64) NOT NULL PRIMARY KEY, v $text)$tail");

    $get = $pdo->prepare('SELECT v FROM settings WHERE k = ?');
    $get->execute(['schema_version']);
    $version = (int)($get->fetchColumn() ?: 0);

    if ($version < 1) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS brands (
            id $pk,
            name VARCHAR(120) NOT NULL UNIQUE,
            country VARCHAR(80) NULL,
            founded VARCHAR(40) NULL,
            website VARCHAR(255) NULL,
            summary $text NULL,
            history $text NULL,
            created_at VARCHAR(19) NOT NULL,
            updated_at VARCHAR(19) NOT NULL
        )$tail");

        $pdo->exec("CREATE TABLE IF NOT EXISTS watches (
            id $pk,
            uid VARCHAR(36) NOT NULL UNIQUE,
            brand_id $ref NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'research',
            summary $text NULL,
            history $text NULL,
            notes $text NULL,
            created_at VARCHAR(19) NOT NULL,
            updated_at VARCHAR(19) NOT NULL,
            FOREIGN KEY (brand_id) REFERENCES brands(id) ON DELETE SET NULL
        )$tail");

        $pdo->exec("CREATE TABLE IF NOT EXISTS watch_images (
            id $pk,
            watch_id $ref NOT NULL,
            caption VARCHAR(255) NULL,
            filename VARCHAR(255) NULL,
            mime VARCHAR(40) NOT NULL,
            width INT NULL,
            height INT NULL,
            bytes INT NOT NULL DEFAULT 0,
            is_primary INT NOT NULL DEFAULT 0,
            sort INT NOT NULL DEFAULT 0,
            created_at VARCHAR(19) NOT NULL,
            data $blob NOT NULL,
            medium $blob NULL,
            thumb $blob NULL,
            FOREIGN KEY (watch_id) REFERENCES watches(id) ON DELETE CASCADE
        )$tail");

        $pdo->exec("CREATE TABLE IF NOT EXISTS watch_events (
            id $pk,
            watch_id $ref NOT NULL,
            happened VARCHAR(40) NULL,
            title VARCHAR(255) NOT NULL,
            details $text NULL,
            FOREIGN KEY (watch_id) REFERENCES watches(id) ON DELETE CASCADE
        )$tail");

        $pdo->exec("CREATE TABLE IF NOT EXISTS watch_links (
            id $pk,
            watch_id $ref NOT NULL,
            title VARCHAR(255) NULL,
            url VARCHAR(1000) NOT NULL,
            note VARCHAR(500) NULL,
            FOREIGN KEY (watch_id) REFERENCES watches(id) ON DELETE CASCADE
        )$tail");

        $pdo->exec("CREATE TABLE IF NOT EXISTS tags (
            id $pk,
            name VARCHAR(60) NOT NULL UNIQUE
        )$tail");

        $pdo->exec("CREATE TABLE IF NOT EXISTS watch_tags (
            watch_id $ref NOT NULL,
            tag_id $ref NOT NULL,
            PRIMARY KEY (watch_id, tag_id),
            FOREIGN KEY (watch_id) REFERENCES watches(id) ON DELETE CASCADE,
            FOREIGN KEY (tag_id) REFERENCES tags(id) ON DELETE CASCADE
        )$tail");

        $pdo->exec('CREATE INDEX idx_images_watch ON watch_images (watch_id)');
        $pdo->exec('CREATE INDEX idx_events_watch ON watch_events (watch_id)');
        $pdo->exec('CREATE INDEX idx_links_watch ON watch_links (watch_id)');

        save_schema_setting($pdo, 'schema_version', '1');
    }

    if ($version < 2) {
        // Folders: a tree of wiki pages that holds watches and other folders.
        $pdo->exec("CREATE TABLE IF NOT EXISTS folders (
            id $pk,
            parent_id $ref NULL,
            name VARCHAR(160) NOT NULL,
            body $text NULL,
            created_at VARCHAR(19) NOT NULL,
            updated_at VARCHAR(19) NOT NULL,
            FOREIGN KEY (parent_id) REFERENCES folders(id) ON DELETE SET NULL
        )$tail");
        $pdo->exec('CREATE INDEX idx_folders_parent ON folders (parent_id)');
        if ($my) {
            $pdo->exec('ALTER TABLE watches ADD COLUMN folder_id INT UNSIGNED NULL,
                ADD CONSTRAINT fk_watches_folder FOREIGN KEY (folder_id) REFERENCES folders(id) ON DELETE SET NULL');
        } else {
            $pdo->exec('ALTER TABLE watches ADD COLUMN folder_id INTEGER NULL REFERENCES folders(id) ON DELETE SET NULL');
            $pdo->exec('CREATE INDEX idx_watches_folder ON watches (folder_id)');
        }
        save_schema_setting($pdo, 'schema_version', '2');
    }

    // Add a column for every spec field that doesn't have one yet.
    $signature = sha1(implode(',', array_keys(watch_fields())));
    $get->execute(['fields_signature']);
    if ($get->fetchColumn() !== $signature) {
        $have = [];
        if ($my) {
            foreach ($pdo->query('SHOW COLUMNS FROM watches') as $c) {
                $have[] = strtolower($c['Field']);
            }
        } else {
            foreach ($pdo->query('PRAGMA table_info(watches)') as $c) {
                $have[] = strtolower($c['name']);
            }
        }
        foreach (array_keys(watch_fields()) as $col) {
            if (!preg_match('/^[a-z][a-z0-9_]*$/', $col)) {
                throw new RuntimeException("Field name \"$col\" in fields.php must be lowercase letters, digits and underscores.");
            }
            if (!in_array($col, $have, true)) {
                $pdo->exec("ALTER TABLE watches ADD COLUMN $col VARCHAR(255) NULL");
            }
        }
        save_schema_setting($pdo, 'fields_signature', $signature);
    }
}

function save_schema_setting(PDO $pdo, string $k, string $v): void
{
    $pdo->prepare('DELETE FROM settings WHERE k = ?')->execute([$k]);
    $pdo->prepare('INSERT INTO settings (k, v) VALUES (?, ?)')->execute([$k, $v]);
}
