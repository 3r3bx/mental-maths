# Watch Vault

A personal wiki for watches. Organise everything in a folder tree you make yourself, for example *Vacheron Constantin › Overseas › 4500V*. Each folder is a page you write, and each watch has photos, specs, references, history, a timeline and sources. Everything, **photos included**, is stored in a SQL database (SQLite or MySQL/MariaDB).

It is plain PHP with no build step and no dependencies, so it runs on almost any web host: shared hosting, Apache, nginx, or a small VPS.

## What it does

- **Folder tree**: always visible in a sidebar (a drawer on phones). Folders nest as deep as you like and hold watches and other folders.
  - Each folder is also a **wiki page**: write what you know about that brand, model or reference.
  - Add sub-folders right from a folder's page. Move a folder by changing its *Inside* setting.
  - Deleting a folder keeps what was in it: its watches and sub-folders move up one level.
  - The tree remembers which folders you left open.
- **Wiki links**: type `[[Overseas]]` or `[[4500V|the current Overseas]]` in any text. It links to the folder, watch (by reference, model or nickname) or brand with that name. A link to something that doesn't exist yet is red, and clicking it creates that page.
- **All watches**: a photo grid of every watch. Search covers every field, folder page, history, timeline and photo caption. Filter by status (Research, Wishlist, In my collection, Previously owned), brand or tag, and sort by update date, brand or year.
- **Each watch** has:
  - photos: as many as you like, shown in a gallery and full screen, stored at full size, each with a caption and one marked as the main photo;
  - about 40 spec fields in groups: identity, movement, case, dial and strap, value, and "My watch" (serial number, purchase details, condition, box and papers);
  - a summary, a history, and notes, with simple formatting (paragraphs, `- ` lists, `**bold**`, links);
  - a timeline (launches, versions, services, when you bought it);
  - sources and references (articles, forum threads, catalogues);
  - tags.
- **Brands**: each brand has a page with its country, founding year, website, history and all its watches.
- **Back up or move**: one export file holds everything, folders and photos included. Import it on another server, with either database.
- Password-protected, single user. Spec fields suggest values you've used before.

## Requirements

- PHP 8.1 or newer, with the `pdo_sqlite` or `pdo_mysql` extension (both are standard).
- Recommended: `gd` (thumbnails), `exif` (turns phone photos upright) and `zlib` (compressed exports). Without them the app still works, but slower to browse.
- To use MySQL: MySQL 5.7+ or MariaDB 10.3+.

## Install

1. Upload the `watch-vault` folder to your web server, for example as `public_html/watches/`. It works in a subfolder or at the root of a domain.
2. Make the `data/` folder writable by the web server (`chmod 775 data`, or set it in your host's file manager). This step is only for SQLite.
3. Open the site in a browser and choose a password. That's it.

With no `config.php`, the app uses SQLite and stores everything in `data/watchvault.sqlite`.

### Using MySQL or MariaDB instead

1. Create an empty database and a user for it in your host's control panel.
2. Copy `config.sample.php` to `config.php` and set:

   ```php
   <?php
   return [
       'db' => [
           'driver' => 'mysql',
           'host'   => 'localhost',
           'name'   => 'watchvault',
           'user'   => 'your_db_user',
           'pass'   => 'your_db_password',
       ],
   ];
   ```

3. Open the site. The tables are created on first load.

Large photos need MySQL's `max_allowed_packet` to be bigger than the largest photo. The default of 64 MB in current MySQL and MariaDB is fine.

### Photo size limits

Phone photos are often 5 to 15 MB. PHP's default upload limit is 2 MB, so the app raises it for you:

- **Apache with mod_php**: done by `.htaccess`.
- **PHP-FPM / CGI** (most shared hosting): done by `.user.ini`. It can take up to 5 minutes to take effect.
- **Anywhere else**: set `upload_max_filesize = 32M` and `post_max_size = 200M` in `php.ini`.

Settings → *Your vault* shows the limits the server is actually using.

### nginx

nginx ignores `.htaccess`, so block the private folders yourself:

```nginx
location ~ ^/(watches/)?(src|data|bin)/ { deny all; return 404; }
location ~ /(config(\.sample)?\.php|\.user\.ini|.*\.(sqlite|md))$ { deny all; return 404; }
client_max_body_size 200m;
```

Change `watches/` to your folder, or remove it if the app is at the root. Pass `index.php` to PHP-FPM as usual.

**Best practice on any server:** put the SQLite file outside the web root by setting `'sqlite_path' => '/home/you/watchvault.sqlite'` in `config.php`.

### Trying it on your own computer

```sh
cd watch-vault
php -d upload_max_filesize=32M -d post_max_size=200M -S localhost:8000
```

Then open http://localhost:8000.

## Backups and moving servers

- **From the browser**: Settings → *Download export*. This gives you a `.jsonl.gz` file with every watch, brand, timeline, source, tag and full-size photo. To restore it or move to a new server, use Settings → *Import* there.
- **From the command line**, with no upload limits (good for big collections and scheduled backups):

  ```sh
  php bin/export.php /backups/watch-vault-$(date +%F).jsonl.gz
  php bin/import.php /backups/watch-vault-2026-12-16.jsonl.gz
  ```

- Import adds to what's already there. Watches that are already present are skipped, so importing the same file twice is safe. A folder with the same name in the same place is treated as the same folder.
- The export doesn't depend on the database, so you can also use it to move from SQLite to MySQL or back.
- With SQLite, copying `data/watchvault.sqlite` is also a complete backup.

Forgot the password? Run `php bin/set-password.php` on the server.

## Adding your own fields

The spec fields are listed in `src/fields.php`, grouped as they appear on screen. To add one, add a line to that file, for example:

```php
'bracelet_end_links' => ['label' => 'End links', 'suggest' => ['Solid', 'Hollow', 'Folded']],
```

The database column is created automatically the next time the page loads. The new field appears in the form, on the watch page, in search, and in exports.

## How the data is stored

| Table | Holds |
|---|---|
| `folders` | The folder tree (`parent_id`) and each folder's page text |
| `watches` | One row per watch: its folder, status, summary, history, notes, and a column per spec field |
| `watch_images` | Each photo: the original file exactly as uploaded (`data`), a display copy (`medium`), a thumbnail (`thumb`), and its caption, size and type |
| `watch_events` | Timeline entries |
| `watch_links` | Sources and references |
| `brands` | Brand name, country, founding year, website, summary and history |
| `tags`, `watch_tags` | Tags and which watches have them |
| `settings` | The password hash and the schema version |

Photos are only served to someone logged in. The app has no tracking and makes no outside requests.

## Files

```
index.php           every page goes through here
config.sample.php   default settings (copy to config.php to change them)
src/                the app's code (not web-accessible)
data/               the SQLite database (not web-accessible)
bin/                command-line export, import and password reset
assets/             CSS, JavaScript and icon
```
