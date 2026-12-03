<?php
/* DigitTech Portal — approve/reject from an email or WhatsApp link (work Log In/Log Out, or leave request).
   Opening the link only SHOWS the request; the admin must press a button (email scanners can't approve by accident). */
require __DIR__ . '/lib/app.php';

$token = (string) ($_GET['t'] ?? '');
$rec = null;
$type = '';
if (preg_match('/^[a-f0-9]{48}$/', $token)) {
    $h = hash('sha256', $token);
    $rec = q('SELECT a.*, u.name, u.username, u.designation, u.shift FROM attendance a JOIN users u ON u.id = a.user_id WHERE a.token_hash = ?', [$h])->fetch() ?: null;
    if ($rec) $type = 'attendance';
    else {
        $rec = q('SELECT l.*, u.name, u.username, u.designation FROM leaves l JOIN users u ON u.id = l.user_id WHERE l.token_hash = ?', [$h])->fetch() ?: null;
        if ($rec) $type = 'leave';
    }
}
$created = $rec ? ($type === 'attendance' ? $rec['at'] : $rec['created_at']) : null;
$expired = $rec && strtotime($created) < time() - 7 * 86400;
$done = '';

if ($rec && !$expired && $_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $decision = ($_POST['decision'] ?? '') === 'approved' ? 'approved' : 'rejected';
    $admin = current_user();
    $by = $admin && $admin['role'] === 'admin' ? (int) $admin['id'] : null;
    $ok = $type === 'attendance'
        ? decide_attendance((int) $rec['id'], $decision, $by, 'link')
        : decide_leave((int) $rec['id'], $decision, $by, 'link', trim((string) ($_POST['note'] ?? '')));
    if ($ok) $done = $decision;
}

$what = $type === 'attendance' ? kind_label($rec['kind'], !empty($rec['urgent'])) : 'Leave request';
portal_head('Approval');
?>
<div class="auth-wrap"><div class="auth-card">
  <img class="logo" src="<?= e(site_url('assets/img/logo-light.png')) ?>" alt="DigitTech">
<?php if ($done): ?>
  <h1><?= $done === 'approved' ? '✅ Approved' : '❌ Rejected' ?></h1>
  <p class="sub"><?= e($rec['name']) ?>'s <?= e(strtolower($what)) ?> has been <?= e($done) ?>.</p>
<?php elseif (!$rec || $expired): ?>
  <h1>Link not valid</h1>
  <p class="sub">This link was already used, has expired, or is incorrect. Open the Admin panel to see all requests.</p>
  <a class="btn btn--block" href="<?= e(site_url('portal/admin/index.php')) ?>">Open Admin panel</a>
<?php else: ?>
  <h1><?= e($what) ?></h1>
  <p class="sub">Please review and approve or reject.</p>
  <dl class="kv" style="margin-bottom:24px">
    <dt>Employee</dt><dd><b><?= e($rec['name']) ?></b> (<?= e($rec['username']) ?>)</dd>
    <dt>Designation</dt><dd><?= e($rec['designation'] ?: '—') ?></dd>
<?php if ($type === 'attendance'): ?>
    <dt>Shift</dt><dd><?= e(shift_label($rec['shift'])) ?></dd>
    <dt>Time</dt><dd><b><?= e(fmt_dt($rec['at'])) ?></b><?= late_tag($rec['shift'], $rec['kind'], $rec['at']) ?></dd>
    <dt>IP address</dt><dd><?= e($rec['ip'] ?: '—') ?></dd>
    <?php if ($rec['note']): ?><dt>Note</dt><dd><?= e($rec['note']) ?></dd><?php endif; ?>
<?php else: $days = leave_days($rec['from_date'], $rec['to_date']); ?>
    <dt>Dates</dt><dd><b><?= e(fmt_d($rec['from_date'])) ?><?= $days > 1 ? ' → ' . e(fmt_d($rec['to_date'])) : '' ?></b> (<?= $days ?> day<?= $days > 1 ? 's' : '' ?>)</dd>
    <dt>Type</dt><dd><?= e(leave_types()[$rec['type']] ?? $rec['type']) ?></dd>
    <dt>Reason</dt><dd><?= nl2br(e($rec['reason'] ?: '—')) ?></dd>
<?php endif; ?>
  </dl>
  <form method="post" class="form">
    <?= csrf_field() ?>
    <?php if ($type === 'leave'): ?><div class="field"><label>Note to employee (optional)</label><input name="note" maxlength="250"></div><?php endif; ?>
    <div style="display:flex;gap:12px">
      <button class="btn btn--ok" style="flex:1;justify-content:center" name="decision" value="approved">Approve</button>
      <button class="btn btn--no" style="flex:1;justify-content:center" name="decision" value="rejected">Reject</button>
    </div>
  </form>
<?php endif; ?>
</div></div>
<?php portal_foot();
