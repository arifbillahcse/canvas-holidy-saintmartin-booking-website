<?php
// XML sitemap for search engines, served at sitemap.xml (see .htaccess).
require __DIR__ . '/includes/site.php';
header('Content-Type: application/xml; charset=utf-8');
$root = site_origin() . base_url();
$urls = [[$root, null], [$root . 'hotels.php', null], [$root . 'blog.php', null]];
foreach (db()->query("SELECT id FROM hotels WHERE active = 1 AND status = 'approved' ORDER BY sort_order, id") as $h) {
    $urls[] = [$root . 'hotels.php?h=' . (int)$h['id'], null];
}
$st = db()->prepare('SELECT slug, published_at, updated_at FROM blog_posts WHERE ' . blog_live_sql() . ' ORDER BY published_at DESC');
$st->execute([blog_now()]);
foreach ($st as $p) {
    $urls[] = [$root . blog_url($p['slug']), substr($p['updated_at'] ?: $p['published_at'], 0, 10)];
}
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
foreach ($urls as [$loc, $mod]) {
    echo '  <url><loc>' . htmlspecialchars($loc, ENT_XML1) . '</loc>' . ($mod ? '<lastmod>' . $mod . '</lastmod>' : '') . "</url>\n";
}
echo "</urlset>\n";
