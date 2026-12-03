<?php
/* Public site frame for PHP pages (blog). Header and footer are taken from index.html so they always match the website. */
declare(strict_types=1);

function site_chrome(): array
{
    static $parts = null;
    if ($parts) return $parts;
    $html = (string) file_get_contents(SITE_DIR . '/index.html');
    preg_match('~<header class="site-header">.*?</header>~s', $html, $h);
    preg_match('~<footer class="site-footer">.*?</footer>~s', $html, $f);
    $abs = fn(string $s) => preg_replace_callback('~(href|src)="(?!https?:|#|tel:|mailto:|data:)([^"]*)"~', fn($m) => $m[1] . '="' . e(site_url($m[2])) . '"', $s);
    $parts = [$abs($h[0] ?? ''), $abs($f[0] ?? '')];
    return $parts;
}

function site_header(string $title, string $description, string $canonical, array $opts = []): void
{
    [$header] = site_chrome();
    $header = str_replace('data-page="blog"', 'data-page="blog" class="active" aria-current="page"', $header);
    $ogType = $opts['og_type'] ?? 'website';
    ?><!doctype html>
<html lang="en" class="no-js">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($title) ?></title>
  <meta name="description" content="<?= e($description) ?>">
  <meta name="theme-color" content="#050b1a">
  <link rel="canonical" href="<?= e($canonical) ?>">
  <meta property="og:type" content="<?= e($ogType) ?>">
  <meta property="og:title" content="<?= e($title) ?>">
  <meta property="og:description" content="<?= e($description) ?>">
  <meta property="og:url" content="<?= e($canonical) ?>">
  <meta property="og:image" content="<?= e(site_url('assets/img/logo.png')) ?>">
  <meta name="twitter:card" content="summary">
  <link rel="icon" type="image/png" href="<?= e(site_url('assets/img/favicon-32.png')) ?>">
  <link rel="apple-touch-icon" href="<?= e(site_url('assets/img/favicon.png')) ?>">
  <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Poppins:wght@500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= e(site_url('assets/css/style.css')) ?>">
<?php if (!empty($opts['jsonld'])): ?>
  <script type="application/ld+json"><?= json_encode($opts['jsonld'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?></script>
<?php endif; ?>
</head>
<body>
  <?= $header ?>

  <main>
<?php
}

function site_footer(bool $with3d = false): void
{
    [, $footer] = site_chrome();
    ?>
  </main>

  <?= $footer ?>

  <a class="wa-float" data-wa="Hi DigitTech! I read your blog and would like to know more." aria-label="Chat with DigitTech on WhatsApp"><i data-icon="whatsapp"></i></a>
  <button class="to-top" aria-label="Back to top"><i data-icon="up"></i></button>
<?php if ($with3d): ?>
  <script src="<?= e(site_url('assets/js/three.min.js')) ?>"></script>
  <script src="<?= e(site_url('assets/js/scene.js')) ?>"></script>
<?php endif; ?>
  <script src="<?= e(site_url('assets/js/main.js')) ?>"></script>
</body>
</html>
<?php
}
