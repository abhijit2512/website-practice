<?php
/* DigitTech Portal — admin sign-in step 2: one-time code from email */
require __DIR__ . '/lib/app.php';
start_session();
if (current_user()) redirect('portal/index.php');
if (empty($_SESSION['otp_uid'])) redirect('portal/index.php');

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    if (($_POST['action'] ?? '') === 'resend') {
        $u = q('SELECT * FROM users WHERE id = ? AND active = 1', [(int) $_SESSION['otp_uid']])->fetch();
        if ($u && time() - (int) ($_SESSION['otp_sent'] ?? 0) >= 60) {
            otp_send($u);
            flash('A new code has been sent.');
        } else {
            flash('Please wait a minute before asking for a new code.', 'err');
        }
        redirect('portal/verify.php');
    }
    $r = otp_verify((string) ($_POST['code'] ?? ''));
    if ($r === 'ok') redirect('portal/admin/index.php');
    if ($r === 'wrong') $error = 'That code is not correct. Please try again.';
    else {
        unset($_SESSION['otp_uid']);
        flash($r === 'locked' ? 'Too many wrong codes. Please sign in again.' : 'The code has expired. Please sign in again.', 'err');
        redirect('portal/index.php');
    }
}

$u = q('SELECT email FROM users WHERE id = ?', [(int) $_SESSION['otp_uid']])->fetch();
$mail = (string) ($u['email'] ?: cfg('admin_email', ''));
$parts = explode('@', $mail, 2);
$masked = count($parts) === 2 ? mb_substr($parts[0], 0, 1) . str_repeat('•', max(2, mb_strlen($parts[0]) - 1)) . '@' . $parts[1] : 'your email';

portal_head('Verify');
?>
<div class="auth-wrap"><div class="auth-card">
  <img class="logo" src="<?= e(site_url('assets/img/logo-light.png')) ?>" alt="DigitTech">
  <h1>🔐 Enter your code</h1>
  <p class="sub">We emailed a 6-digit code to <b><?= e($masked) ?></b>. It is valid for 10 minutes.</p>
  <?php if ($error): ?><div class="alert alert--err"><?= e($error) ?></div><?php endif; ?>
  <form method="post" class="form">
    <?= csrf_field() ?>
    <div class="field"><label for="code">6-digit code</label>
      <input id="code" name="code" required inputmode="numeric" autocomplete="one-time-code" pattern="[0-9 ]{6,7}" maxlength="7" autofocus
        style="font-size:28px;letter-spacing:10px;text-align:center;font-family:ui-monospace,Menlo,monospace"></div>
    <button class="btn btn--block" type="submit">Verify &amp; sign in</button>
  </form>
  <form method="post" style="margin-top:14px;text-align:center"><?= csrf_field() ?>
    <button class="btn btn--plain btn--sm" name="action" value="resend">Didn't get it? Send a new code</button></form>
  <p class="form-note" style="justify-content:center;margin-top:16px">Check your spam folder too.</p>
</div></div>
<?php portal_foot();
