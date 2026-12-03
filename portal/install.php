<?php
/* DigitTech Portal — one-time setup: creates tables, the first admin and starter blog posts */
require __DIR__ . '/lib/app.php';

$error = '';
try {
    install_schema();
} catch (Throwable $ex) {
    portal_head('Setup');
    echo '<div class="auth-wrap"><div class="auth-card"><h1>Database problem</h1><p class="sub">Could not connect to or set up the database. Check db_name, db_user and db_pass in portal/config.php.</p>';
    if (cfg('debug')) echo '<p class="alert alert--err">' . e($ex->getMessage()) . '</p>';
    echo '</div></div>';
    portal_foot();
    exit;
}

$hasAdmin = (int) q("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn() > 0;

if (!$hasAdmin && $_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $name = trim($_POST['name'] ?? '');
    $user = strtolower(trim($_POST['username'] ?? ''));
    $email = trim($_POST['email'] ?? '');
    $pass = (string) ($_POST['password'] ?? '');
    if ($name === '' || !preg_match('/^[a-z0-9._-]{3,40}$/', $user)) $error = 'Enter your name and a username (3-40 letters/numbers, no spaces).';
    elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) $error = 'Enter a real email address. Your admin sign-in code (OTP) is sent there.';
    elseif (strlen($pass) < 10) $error = 'Admin password must be at least 10 characters.';
    elseif ($pass !== ($_POST['password2'] ?? '')) $error = 'The two passwords do not match.';
    else {
        q('INSERT INTO users (name, username, email, role, designation, password_hash, active, created_at) VALUES (?,?,?,?,?,?,1,?)',
            [$name, $user, $email ?: null, 'admin', 'Administrator', password_hash($pass, PASSWORD_DEFAULT), now()]);
        require __DIR__ . '/lib/seed_posts.php';
        seed_posts();
        flash('Setup complete! Sign in with your new admin account. For safety, delete install.php from the portal folder now.');
        redirect('portal/index.php');
    }
}

portal_head('Setup');
?>
<div class="auth-wrap"><div class="auth-card">
  <img class="logo" src="<?= e(site_url('assets/img/logo-light.png')) ?>" alt="DigitTech">
<?php if ($hasAdmin): ?>
  <h1>Already set up</h1>
  <p class="sub">The portal is installed. For safety, delete <b>portal/install.php</b> from your hosting.</p>
  <a class="btn btn--block" href="<?= e(site_url('portal/index.php')) ?>">Go to login</a>
<?php else: ?>
  <h1>Create admin account</h1>
  <p class="sub">Database is ready. Create the main admin who controls everything.</p>
  <?php if ($error): ?><div class="alert alert--err"><?= e($error) ?></div><?php endif; ?>
  <form method="post" class="form">
    <?= csrf_field() ?>
    <div class="field"><label>Your name</label><input name="name" required value="<?= e($_POST['name'] ?? '') ?>"></div>
    <div class="field"><label>Username (for login)</label><input name="username" required autocapitalize="off" value="<?= e($_POST['username'] ?? '') ?>"></div>
    <div class="field"><label>Your email *</label><input name="email" type="email" required value="<?= e($_POST['email'] ?? '') ?>"><small>Every admin sign-in sends a 6-digit code here (extra security).</small></div>
    <div class="field"><label>Password (min 10 characters)</label><input name="password" type="password" required minlength="10" autocomplete="new-password"></div>
    <div class="field"><label>Repeat password</label><input name="password2" type="password" required minlength="10" autocomplete="new-password"></div>
    <button class="btn btn--block" type="submit">Finish setup</button>
  </form>
<?php endif; ?>
</div></div>
<?php portal_foot();
