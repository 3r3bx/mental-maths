<?php
declare(strict_types=1);
defined('WV') or exit;

function page_start(string $title, string $active = ''): void
{
    $app = config()['app_name'];
    $nav = [
        'list'     => 'Collection',
        'brands'   => 'Brands',
        'settings' => 'Settings',
    ];
    ?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= h($title === '' ? $app : "$title · $app") ?></title>
<link rel="stylesheet" href="assets/app.css?v=<?= h(WV_VERSION) ?>">
<link rel="icon" href="assets/icon.svg" type="image/svg+xml">
</head>
<body>
<?php if (logged_in()): ?>
<header class="top">
  <a class="brandmark" href="?p=list"><img src="assets/icon.svg" alt="" width="28" height="28"><span><?= h($app) ?></span></a>
  <form class="search" action="" method="get" role="search">
    <input type="hidden" name="p" value="list">
    <input type="search" name="q" placeholder="Search brand, reference, calibre, history…" value="<?= h($_GET['q'] ?? '') ?>" aria-label="Search">
  </form>
  <nav>
    <?php foreach ($nav as $k => $label): ?>
      <a href="?p=<?= $k ?>"<?= $active === $k ? ' class="on"' : '' ?>><?= h($label) ?></a>
    <?php endforeach; ?>
    <a class="btn btn-small" href="?p=new">+ Add watch</a>
  </nav>
</header>
<?php endif; ?>
<main class="wrap">
<?php foreach (take_flash() as [$kind, $msg]): ?>
  <div class="flash flash-<?= h($kind) ?>"><?= h($msg) ?></div>
<?php endforeach; ?>
<?php
}

function page_end(): void
{
    ?>
</main>
<script src="assets/app.js?v=<?= h(WV_VERSION) ?>"></script>
</body>
</html>
<?php
}

function render_fatal(Throwable $e): void
{
    $app = h(config()['app_name']);
    $msg = h($e->getMessage());
    echo "<!DOCTYPE html><html lang=\"en\"><head><meta charset=\"utf-8\"><meta name=\"viewport\" content=\"width=device-width, initial-scale=1\"><title>$app</title><link rel=\"stylesheet\" href=\"assets/app.css\"></head><body><main class=\"wrap narrow\"><h1>Something needs fixing</h1><p class=\"flash flash-error\">$msg</p><p>Check <code>config.php</code> (copy it from <code>config.sample.php</code>) and the README's install steps.</p></main></body></html>";
}

function status_badge(string $s): string
{
    $label = statuses()[$s] ?? $s;
    return '<span class="badge badge-' . h($s) . '">' . h($label) . '</span>';
}

function watch_title(array $w): string
{
    $t = trim(($w['brand'] ?? '') . ' ' . ($w['model'] ?? ''));
    return $t !== '' ? $t : ($w['reference'] ?: 'Untitled watch');
}

function years(array $w): string
{
    $a = trim((string)($w['year_from'] ?? ''));
    $b = trim((string)($w['year_to'] ?? ''));
    if ($a === '' && $b === '') {
        return '';
    }
    if ($b === '' || $a === $b) {
        return $a !== '' ? $a : $b;
    }
    return ($a !== '' ? $a : '?') . '–' . $b;
}

function watch_card(array $w): string
{
    $img = $w['img']
        ? '<img src="?p=img&amp;s=thumb&amp;id=' . (int)$w['img'] . '" alt="" loading="lazy">'
        : '<div class="noimg" aria-hidden="true">' . watch_glyph() . '</div>';
    $meta = array_filter([$w['reference'] ?? '', years($w)]);
    return '<a class="card" href="?p=watch&amp;id=' . (int)$w['id'] . '">'
        . '<div class="card-img">' . $img . '</div>'
        . '<div class="card-body">'
        . '<div class="card-brand">' . h($w['brand'] ?? '') . '</div>'
        . '<div class="card-title">' . h(($w['model'] ?? '') !== '' ? $w['model'] : ($w['reference'] ?: 'Untitled')) . '</div>'
        . ($w['nickname'] ? '<div class="card-nick">“' . h($w['nickname']) . '”</div>' : '')
        . '<div class="card-meta">' . h(implode(' · ', $meta)) . '</div>'
        . status_badge((string)$w['status'])
        . '</div></a>';
}

function watch_glyph(): string
{
    return '<svg viewBox="0 0 64 64" width="56" height="56" fill="none" stroke="currentColor" stroke-width="2"><rect x="22" y="2" width="20" height="12" rx="2"/><rect x="22" y="50" width="20" height="12" rx="2"/><circle cx="32" cy="32" r="19"/><path d="M32 20v12l8 5"/><path d="M51 30h4v4h-4"/></svg>';
}
