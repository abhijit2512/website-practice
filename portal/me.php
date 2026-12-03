<?php
/* DigitTech Portal — employee dashboard: day check-in/out, tasks, details, holidays, attendance */
require __DIR__ . '/lib/app.php';
$me = require_login();
if ($me['role'] === 'admin') redirect('portal/admin/index.php');
$uid = (int) $me['id'];

$dayStart = today() . ' 00:00:00';
$dayEnd = today() . ' 23:59:59';
$todayRecs = q('SELECT * FROM attendance WHERE user_id = ? AND at BETWEEN ? AND ? ORDER BY at', [$uid, $dayStart, $dayEnd])->fetchAll();
$in = null; $out = null;
foreach ($todayRecs as $r) {
    if ($r['kind'] === 'in' && !$in) $in = $r;
    if ($r['kind'] === 'out') $out = $r;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $act = $_POST['action'] ?? '';
    if ($act === 'checkin' || $act === 'checkout') {
        $kind = $act === 'checkin' ? 'in' : 'out';
        if ($kind === 'in' && $in) flash('You have already checked in today.', 'err');
        elseif ($kind === 'out' && (!$in || $out)) flash($out ? 'You have already checked out today.' : 'Please check in first.', 'err');
        else {
            $at = now();
            $note = mb_substr(trim((string) ($_POST['note'] ?? '')), 0, 250);
            q('INSERT INTO attendance (user_id, kind, at, status, ip, note) VALUES (?,?,?,?,?,?)', [$uid, $kind, $at, 'pending', client_ip(), $note ?: null]);
            $attId = (int) db()->lastInsertId();
            notify_attendance($me, $attId, $kind, $at);
            flash(($kind === 'in' ? 'Checked in' : 'Checked out') . ' at ' . date('h:i A', strtotime($at)) . '. Sent to admin for approval.');
        }
    } elseif ($act === 'password') {
        $cur = (string) ($_POST['current'] ?? '');
        $new = (string) ($_POST['new'] ?? '');
        if (!password_verify($cur, $me['password_hash'])) flash('Your current password is not correct.', 'err');
        elseif (strlen($new) < 8) flash('New password must be at least 8 characters.', 'err');
        elseif ($new !== ($_POST['new2'] ?? '')) flash('The new passwords do not match.', 'err');
        else {
            q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $uid]);
            flash('Password changed.');
        }
    }
    redirect('portal/me.php');
}

$pending = q("SELECT * FROM tasks WHERE user_id = ? AND status <> 'done' ORDER BY (due_date IS NULL), due_date, id DESC", [$uid])->fetchAll();
$done = q("SELECT * FROM tasks WHERE user_id = ? AND status = 'done' ORDER BY completed_at DESC LIMIT 50", [$uid])->fetchAll();
$doneMonth = (int) q("SELECT COUNT(*) FROM tasks WHERE user_id = ? AND status = 'done' AND completed_at >= ?", [$uid, date('Y-m-01 00:00:00')])->fetchColumn();
$holidays = q('SELECT * FROM holidays WHERE day >= ? ORDER BY day', [date('Y-01-01')])->fetchAll();
$upcoming = array_values(array_filter($holidays, fn($h) => $h['day'] >= today()));
$history = q('SELECT * FROM attendance WHERE user_id = ? ORDER BY at DESC LIMIT 40', [$uid])->fetchAll();
$daysPresent = (int) q("SELECT COUNT(DISTINCT substr(at,1,10)) FROM attendance WHERE user_id = ? AND kind = 'in' AND status = 'approved' AND at >= ?", [$uid, date('Y-m-01 00:00:00')])->fetchColumn();

$hour = (int) date('G');
$greet = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');

portal_head('My Dashboard', $me, 'me');
?>
<div class="page-title"><div><h1><?= e($greet) ?>, <?= e(explode(' ', $me['name'])[0]) ?> 👋</h1><p><?= date('l, d F Y') ?></p></div></div>

<div class="day-card">
  <div>
<?php if (!$in): ?>
    <h2>You haven't checked in today</h2><p>Press Check In when you start work. Your admin will be notified for approval.</p>
<?php elseif (!$out): ?>
    <h2>You're checked in ✅</h2><p>Don't forget to check out when you finish for the day.</p>
<?php else: ?>
    <h2>Day complete 🎉</h2><p>Thanks for your work today.</p>
<?php endif; ?>
    <div class="times">
      <span>Check-in: <b><?= $in ? e(date('h:i A', strtotime($in['at']))) : '—' ?></b> <?= $in ? badge($in['status']) : '' ?></span>
      <span>Check-out: <b><?= $out ? e(date('h:i A', strtotime($out['at']))) : '—' ?></b> <?= $out ? badge($out['status']) : '' ?></span>
    </div>
  </div>
<?php if (!$in || !$out): ?>
  <form method="post" class="inline-form" style="min-width:min(100%,340px)">
    <?= csrf_field() ?>
    <div class="field"><input name="note" maxlength="250" placeholder="Note (optional) e.g. working from home"></div>
    <button class="btn <?= $in ? 'btn--no' : 'btn--ok' ?>" name="action" value="<?= $in ? 'checkout' : 'checkin' ?>"><?= $in ? 'Check Out' : 'Check In' ?></button>
  </form>
<?php endif; ?>
</div>

<div class="stats">
  <div class="stat stat--red"><b><?= count($pending) ?></b><span>Pending tasks</span></div>
  <div class="stat stat--green"><b><?= $doneMonth ?></b><span>Done this month</span></div>
  <div class="stat stat--teal"><b><?= $daysPresent ?></b><span>Days present this month</span></div>
  <div class="stat stat--blue"><b><?= $upcoming ? e(date('d M', strtotime($upcoming[0]['day']))) : '—' ?></b><span><?= $upcoming ? 'Next holiday: ' . e($upcoming[0]['name']) : 'No upcoming holiday' ?></span></div>
</div>

<div class="cols-21">
  <div>
    <section class="panel">
      <h2>⏳ Pending work <small><?= count($pending) ?> task(s)</small></h2>
      <div class="tbl-wrap"><table class="tbl">
        <thead><tr><th>Task</th><th>Due</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($pending as $t): $late = $t['due_date'] && $t['due_date'] < today(); ?>
          <tr><td><b><?= e($t['title']) ?></b><?php if ($t['details']): ?><div class="muted"><?= e($t['details']) ?></div><?php endif; ?></td>
            <td class="muted" style="<?= $late ? 'color:#ff8a80' : '' ?>"><?= e(fmt_d($t['due_date'])) ?><?= $late ? ' (late)' : '' ?></td>
            <td><?= badge($t['status']) ?></td></tr>
        <?php endforeach; if (!$pending): ?><tr><td colspan="3" class="empty">Nothing pending. Great job! 🎉</td></tr><?php endif; ?>
        </tbody></table></div>
    </section>
    <section class="panel">
      <h2>✅ Completed work <small>latest 50</small></h2>
      <div class="tbl-wrap"><table class="tbl">
        <thead><tr><th>Task</th><th>Completed on</th></tr></thead>
        <tbody>
        <?php foreach ($done as $t): ?>
          <tr><td><?= e($t['title']) ?></td><td class="muted"><?= e(fmt_dt($t['completed_at'])) ?></td></tr>
        <?php endforeach; if (!$done): ?><tr><td colspan="2" class="empty">No completed tasks yet.</td></tr><?php endif; ?>
        </tbody></table></div>
    </section>
    <section class="panel">
      <h2>🕘 My attendance <small>latest 40 entries</small></h2>
      <div class="tbl-wrap"><table class="tbl">
        <thead><tr><th>Date</th><th>Type</th><th>Time</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($history as $h): ?>
          <tr><td><?= e(date('d M Y, D', strtotime($h['at']))) ?></td><td><?= $h['kind'] === 'in' ? 'Check-in' : 'Check-out' ?></td><td><?= e(date('h:i A', strtotime($h['at']))) ?></td><td><?= badge($h['status']) ?></td></tr>
        <?php endforeach; if (!$history): ?><tr><td colspan="4" class="empty">No attendance yet.</td></tr><?php endif; ?>
        </tbody></table></div>
    </section>
  </div>
  <div>
    <section class="panel">
      <h2>👤 My details</h2>
      <dl class="kv">
        <dt>Name</dt><dd><?= e($me['name']) ?></dd>
        <dt>Employee ID</dt><dd>DT-<?= str_pad((string) $uid, 4, '0', STR_PAD_LEFT) ?></dd>
        <dt>Username</dt><dd><?= e($me['username']) ?></dd>
        <dt>Designation</dt><dd><?= e($me['designation'] ?: '—') ?></dd>
        <dt>Department</dt><dd><?= e($me['department'] ?: '—') ?></dd>
        <dt>Joined</dt><dd><?= e(fmt_d($me['join_date'])) ?></dd>
        <dt>Phone</dt><dd><?= e($me['phone'] ?: '—') ?></dd>
        <dt>Email</dt><dd><?= e($me['email'] ?: '—') ?></dd>
      </dl>
      <p class="form-note" style="margin-top:14px">Details are managed by your admin. Ask them to correct anything.</p>
    </section>
    <section class="panel">
      <h2>🌴 Holidays <?= date('Y') ?></h2>
      <ul class="list-plain">
      <?php foreach ($holidays as $h): ?>
        <li class="<?= $h['day'] < today() ? 'past' : '' ?>"><span><?= e($h['name']) ?></span><span class="muted"><?= e(date('d M, D', strtotime($h['day']))) ?></span></li>
      <?php endforeach; if (!$holidays): ?><li><span class="muted">Holiday list not added yet.</span></li><?php endif; ?>
      </ul>
    </section>
    <section class="panel">
      <h2>🔒 Change password</h2>
      <form method="post" class="form">
        <?= csrf_field() ?><input type="hidden" name="action" value="password">
        <div class="field"><label>Current password</label><input type="password" name="current" required autocomplete="current-password"></div>
        <div class="field"><label>New password (min 8)</label><input type="password" name="new" required minlength="8" autocomplete="new-password"></div>
        <div class="field"><label>Repeat new password</label><input type="password" name="new2" required minlength="8" autocomplete="new-password"></div>
        <button class="btn btn--plain btn--block" type="submit">Update password</button>
      </form>
    </section>
  </div>
</div>
<?php portal_foot();
