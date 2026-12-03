<?php
/* DigitTech Portal — page frame */
declare(strict_types=1);

function portal_head(string $title, ?array $user = null, string $active = ''): void
{
    $css = site_url('assets/css/style.css');
    $pcss = site_url('portal/assets/portal.css');
    $nav = [];
    if ($user && $user['role'] === 'admin') {
        $nav = ['dashboard' => ['Dashboard', 'portal/admin/index.php'], 'voice' => ['Voice Assistant', 'portal/admin/voice.php'],
            'tasks' => ['Tasks', 'portal/admin/tasks.php'], 'employees' => ['Employees', 'portal/admin/employees.php'],
            'attendance' => ['Attendance', 'portal/admin/attendance.php'], 'leaves' => ['Leave', 'portal/admin/leaves.php'], 'holidays' => ['Holidays', 'portal/admin/holidays.php'],
            'posts' => ['Blog', 'portal/admin/posts.php']];
    } elseif ($user) {
        $nav = ['me' => ['My Dashboard', 'portal/me.php']];
    }
    ?><!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title><?= e($title) ?> | DigitTech Portal</title>
  <link rel="icon" type="image/png" href="<?= e(site_url('assets/img/favicon-32.png')) ?>">
  <link rel="manifest" href="<?= e(site_url('portal/manifest.json')) ?>">
  <meta name="theme-color" content="#050b1a">
  <meta name="mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
  <meta name="apple-mobile-web-app-title" content="DigitTech">
  <link rel="apple-touch-icon" href="<?= e(site_url('portal/assets/icon-192.png')) ?>">
  <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Poppins:wght@500;600;700&family=Noto+Sans+Bengali:wght@400;600&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= e($css) ?>">
  <link rel="stylesheet" href="<?= e($pcss) ?>">
</head>
<body class="portal">
<?php if ($user): ?>
  <header class="app-top">
    <div class="app-top-in">
      <a class="app-brand" href="<?= e(site_url($user['role'] === 'admin' ? 'portal/admin/index.php' : 'portal/me.php')) ?>">
        <img src="<?= e(site_url('assets/img/logo-light.png')) ?>" alt="DigitTech" width="999" height="339"><span><?= $user['role'] === 'admin' ? 'Admin' : 'Employee' ?></span>
      </a>
      <button class="app-menu-btn" type="button" aria-label="Menu" onclick="document.body.classList.toggle('app-nav-open')">☰</button>
      <nav class="app-nav">
        <?php foreach ($nav as $k => [$label, $href]): ?>
          <a href="<?= e(site_url($href)) ?>" class="<?= $k === $active ? 'on' : '' ?>"><?= e($label) ?></a>
        <?php endforeach; ?>
        <span class="app-user"><?= e($user['name']) ?></span>
        <form method="post" action="<?= e(site_url('portal/logout.php')) ?>"><?= csrf_field() ?><button class="app-logout" type="submit">Sign out</button></form>
      </nav>
    </div>
  </header>
<?php endif; ?>
  <main class="app-main">
<?php foreach (flash() as [$type, $msg]): ?>
    <div class="alert alert--<?= e($type) ?>"><?= e($msg) ?></div>
<?php endforeach;
}

function portal_foot(string $extraJs = ''): void
{
    ?>
  </main>
  <footer class="app-foot">© <?= date('Y') ?> DigitTech · <a href="<?= e(site_url()) ?>">Back to website</a></footer>
<div class="ios-tip" id="iosTip" hidden><button type="button" aria-label="Close" onclick="this.parentNode.hidden=true">×</button>
    <b>Install on iPhone:</b> tap the Share button <span aria-hidden="true">⬆️</span> in Safari, then <b>“Add to Home Screen”</b>.</div>
  <script>
  (function () {
    if ('serviceWorker' in navigator) navigator.serviceWorker.register(<?= json_encode(site_url('portal/sw.js')) ?>, { scope: <?= json_encode(site_url('portal/')) ?> }).catch(function () {});
    var btns = document.querySelectorAll('.install-app'), deferred = null;
    var standalone = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone;
    if (standalone) return;
    var ios = /iphone|ipad|ipod/i.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    function show() { btns.forEach(function (b) { b.hidden = false; }); }
    window.addEventListener('beforeinstallprompt', function (ev) { ev.preventDefault(); deferred = ev; show(); });
    if (ios) show();
    btns.forEach(function (b) { b.addEventListener('click', function () {
      if (deferred) { deferred.prompt(); deferred.userChoice.finally(function () { deferred = null; btns.forEach(function (x) { x.hidden = true; }); }); }
      else if (ios) document.getElementById('iosTip').hidden = false;
    }); });
    window.addEventListener('appinstalled', function () { btns.forEach(function (x) { x.hidden = true; }); });
  })();
  </script>
<?= $extraJs ?>
</body>
</html>
<?php
}
