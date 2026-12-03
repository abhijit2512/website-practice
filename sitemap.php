<?php
/* sitemap.xml for Google (served at /sitemap.xml via .htaccess) */
require __DIR__ . '/portal/lib/bootstrap.php';
header('Content-Type: application/xml; charset=utf-8');

$static = ['' => '1.0', 'about.html' => '0.8', 'services.html' => '0.9', 'blog' => '0.8', 'internship.html' => '0.6', 'contact.html' => '0.8'];
if (!cfg('pretty_urls', true)) { $static['blog.php'] = $static['blog']; unset($static['blog']); }
$posts = q("SELECT slug, updated_at FROM posts WHERE status = 'published' ORDER BY published_at DESC")->fetchAll();

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
foreach ($static as $path => $prio) {
    $file = SITE_DIR . '/' . ($path === '' ? 'index.html' : ($path === 'blog' ? 'blog.php' : $path));
    $mod = is_file($file) ? date('Y-m-d', filemtime($file)) : date('Y-m-d');
    echo '  <url><loc>' . e(site_url($path)) . "</loc><lastmod>$mod</lastmod><priority>$prio</priority></url>\n";
}
foreach ($posts as $p) {
    echo '  <url><loc>' . e(post_url($p['slug'])) . '</loc><lastmod>' . date('Y-m-d', strtotime($p['updated_at'])) . "</lastmod><priority>0.7</priority></url>\n";
}
echo '</urlset>' . "\n";
