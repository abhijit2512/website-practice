<?php
/* DigitTech Portal — login for admin and employees */
require __DIR__ . '/lib/app.php';

$home = fn(array $u) => $u['role'] === 'admin' ? 'portal/admin/index.php' : 'portal/me.php';
if ($u = current_user()) redirect($home($u));

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $ident = (string) ($_POST['username'] ?? '');
    if (login_blocked(strtolower(trim($ident)))) {
        $error = 'Too many wrong attempts. Please wait 15 minutes and try again.';
    } elseif ($u = check_credentials($ident, (string) ($_POST['password'] ?? ''))) {
        if (needs_otp($u)) {
            if (otp_send($u)) redirect('portal/verify.php');
            $error = 'Could not send the sign-in code by email. Check admin_email / mail_from in config.php.';
        } else {
            complete_login($u);
            redirect($home($u));
        }
    } else {
        $error = 'Wrong username or password.';
    }
}

portal_head('Sign in');
?>
<div class="auth-wrap"><div class="auth-card">
  <a href="<?= e(site_url()) ?>"><img class="logo" src="<?= e(site_url('assets/img/logo-light.png')) ?>" alt="DigitTech"></a>
  <h1>Team Sign In</h1>
  <p class="sub">For DigitTech employees and admin</p>
  <?php if ($error): ?><div class="alert alert--err"><?= e($error) ?></div><?php endif; ?>
  <form method="post" class="form" autocomplete="on">
    <?= csrf_field() ?>
    <div class="field"><label for="u">Username or email</label><input id="u" name="username" required autocapitalize="off" autocomplete="username" value="<?= e($_POST['username'] ?? '') ?>"></div>
    <div class="field"><label for="p">Password</label><input id="p" name="password" type="password" required autocomplete="current-password"></div>
    <button class="btn btn--block" type="submit">Sign in</button>
  </form>
  <button class="btn btn--plain btn--block install-app" type="button" hidden style="margin-top:12px">📲 Install the DigitTech app</button>
  <p class="form-note" style="justify-content:center;margin-top:18px">Forgot your password? Ask your admin to reset it.</p>
</div></div>
<?php portal_foot();
