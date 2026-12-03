<?php
/* DigitTech Portal — approve/reject attendance from the email or WhatsApp link.
   Opening the link only SHOWS the request; the admin must press a button (email scanners can't approve by accident). */
require __DIR__ . '/lib/app.php';

$token = (string) ($_GET['t'] ?? '');
$rec = null;
if (preg_match('/^[a-f0-9]{48}$/', $token)) {
    $rec = q('SELECT a.*, u.name, u.username, u.designation FROM attendance a JOIN users u ON u.id = a.user_id WHERE a.token_hash = ?', [hash('sha256', $token)])->fetch() ?: null;
}
$expired = $rec && strtotime($rec['at']) < time() - 7 * 86400;
$done = '';

if ($rec && !$expired && $_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $decision = ($_POST['decision'] ?? '') === 'approved' ? 'approved' : 'rejected';
    $admin = current_user();
    if (decide_attendance((int) $rec['id'], $decision, $admin && $admin['role'] === 'admin' ? (int) $admin['id'] : null, 'link')) {
        $done = $decision;
    }
}

portal_head('Attendance approval');
?>
<div class="auth-wrap"><div class="auth-card">
  <img class="logo" src="<?= e(site_url('assets/img/logo-light.png')) ?>" alt="DigitTech">
<?php if ($done): ?>
  <h1><?= $done === 'approved' ? '✅ Approved' : '❌ Rejected' ?></h1>
  <p class="sub"><?= e($rec['name']) ?>'s <?= $rec['kind'] === 'in' ? 'check-in' : 'check-out' ?> at <?= e(fmt_dt($rec['at'])) ?> has been <?= e($done) ?>.</p>
<?php elseif (!$rec || $expired): ?>
  <h1>Link not valid</h1>
  <p class="sub">This link was already used, has expired, or is incorrect. Open the Admin panel to see all attendance requests.</p>
  <a class="btn btn--block" href="<?= e(site_url('portal/admin/attendance.php')) ?>">Open Admin panel</a>
<?php else: ?>
  <h1><?= $rec['kind'] === 'in' ? 'Check-in' : 'Check-out' ?> request</h1>
  <p class="sub">Please review and approve or reject.</p>
  <dl class="kv" style="margin-bottom:24px">
    <dt>Employee</dt><dd><b><?= e($rec['name']) ?></b> (<?= e($rec['username']) ?>)</dd>
    <dt>Designation</dt><dd><?= e($rec['designation'] ?: '—') ?></dd>
    <dt>Time</dt><dd><b><?= e(fmt_dt($rec['at'])) ?></b></dd>
    <dt>IP address</dt><dd><?= e($rec['ip'] ?: '—') ?></dd>
    <?php if ($rec['note']): ?><dt>Note</dt><dd><?= e($rec['note']) ?></dd><?php endif; ?>
  </dl>
  <form method="post" style="display:flex;gap:12px">
    <?= csrf_field() ?>
    <button class="btn btn--ok" style="flex:1;justify-content:center" name="decision" value="approved">Approve</button>
    <button class="btn btn--no" style="flex:1;justify-content:center" name="decision" value="rejected">Reject</button>
  </form>
<?php endif; ?>
</div></div>
<?php portal_foot();
