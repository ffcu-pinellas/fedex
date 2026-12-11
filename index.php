<?php
// FedEx Management portal landing (placeholder until the Laravel portal
// is scaffolded - see PORTAL_PLAN.md). Served by the Docker/Apache
// image on Render, and by `php -S` locally. Settings shown are the
// non-secret environment config (full configurability: DB-backed
// settings table + role-gated admin UI, Frontfield pattern).
$appName = getenv('APP_NAME') ?: 'FedEx Management';
$dbName  = getenv('DB_DATABASE') ?: '(TiDB database not configured yet)';
$pagesFile = __DIR__ . '/pages.txt';
$pageCount = is_file($pagesFile) ? count(array_filter(array_map('trim', file($pagesFile)))) : 0;
$cards = [
    ['title' => 'Mirrored FedEx Site', 'desc' => 'Downloaded homepage + subpages with all CSS/JS/images/fonts', 'href' => '/www.fedex.com/en-us/home.html', 'cta' => 'Open homepage'],
    ['title' => 'Shipments / Tracking', 'desc' => 'Officer module (scoped to assigned shipments) - next build step', 'href' => '#', 'cta' => 'Coming next'],
    ['title' => 'Admin Settings', 'desc' => 'Super-Admin only: site, rates, templates, roles - full configurability', 'href' => '#', 'cta' => 'Coming next'],
];
function e($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($appName) ?> — Portal Overview</title>
<style>body{font-family:system-ui,sans-serif;margin:2rem;color:#232323} .grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:1rem} .card{border:1px solid #ddd;border-radius:8px;padding:1rem} .meta{background:#f6f6f6;border-radius:8px;padding:1rem;margin-top:1rem;font-size:.9rem}</style>
</head>
<body>
<h1><?= e($appName) ?> — Portal Overview</h1>
<p>Admin / Officer portal (Docker web service). Roles: <strong>Super-Admin</strong> = full controls &amp; configuration; <strong>Officer</strong> = scoped to own assigned work.</p>
<div class="grid">
<?php foreach ($cards as $c): ?>
  <div class="card">
    <h3><?= e($c['title']) ?></h3><p><?= e($c['desc']) ?></p>
    <a href="<?= e($c['href']) ?>"><?= e($c['cta']) ?> &raquo;</a>
  </div>
<?php endforeach; ?>
</div>
<div class="meta">
  <div>App: <?= e($appName) ?></div>
  <div>Database (TiDB): <?= e($dbName) ?></div>
  <div>Mirrored pages downloaded: <?= (int)$pageCount ?> (see pages.txt when crawl completes)</div>
  <div>Runtime: PHP <?= e(PHP_VERSION) ?> / Apache (Docker on Render)</div>
</div>
</body>
</html>
