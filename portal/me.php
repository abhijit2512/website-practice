<?php
/* DigitTech Portal — employee dashboard: work Log In/Log Out, shift, tasks, leave, holidays, details */
require __DIR__ . '/lib/app.php';
$me = require_login();
if ($me['role'] === 'admin') redirect('portal/admin/index.php');
$uid = (int) $me['id'];

$todayRecs = q('SELECT * FROM attendance WHERE user_id = ? AND at BETWEEN ? AND ? ORDER BY at', [$uid, today() . ' 00:00:00', today() . ' 23:59:59'])->fetchAll();
$in = null; $out = null;
foreach ($todayRecs as $r) {
    if ($r['kind'] === 'in' && !$in) $in = $r;
    if ($r['kind'] === 'out') $out = $r;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $act = $_POST['action'] ?? '';
    $opens = logout_opens_at($me['shift']);
    if ($act === 'login' || $act === 'logout' || $act === 'urgent_confirm') {
        $kind = $act === 'login' ? 'in' : 'out';
        $urgent = $act === 'urgent_confirm';
        $reason = mb_substr(trim((string) ($_POST['reason'] ?? '')), 0, 250);
        if ($kind === 'in' && $in) flash('You have already logged in for work today.', 'err');
        elseif ($kind === 'out' && (!$in || $out)) flash($out ? 'You have already logged out today.' : 'Please press Log In first.', 'err');
        elseif ($act === 'logout' && $opens && time() < $opens) flash('Log Out opens at ' . date('g:i A', $opens) . ' (end of your shift). For an emergency use Urgent Log Out.', 'err');
        elseif ($urgent && (empty($_SESSION['urgent_lo']) || $_SESSION['urgent_lo'] < time() - 600)) flash('Please start Urgent Log Out again (step 1).', 'err');
        elseif ($urgent && (mb_strlen($reason) < 5 || empty($_POST['sure']))) { flash('Write the reason and tick the confirmation box.', 'err'); redirect('portal/me.php#urgent'); }
        else {
            $at = now();
            $note = $urgent ? $reason : mb_substr(trim((string) ($_POST['note'] ?? '')), 0, 250);
            q('INSERT INTO attendance (user_id, kind, at, status, ip, note, urgent) VALUES (?,?,?,?,?,?,?)', [$uid, $kind, $at, 'pending', client_ip(), $note ?: null, $urgent ? 1 : 0]);
            notify_attendance($me, (int) db()->lastInsertId(), $kind, $at, $urgent);
            unset($_SESSION['urgent_lo']);
            $late = $kind === 'in' ? minutes_late($me['shift'], $at) : 0;
            flash(($kind === 'in' ? 'Logged in' : ($urgent ? 'Urgent Log Out done' : 'Logged out')) . ' at ' . date('h:i A', strtotime($at)) . ($late ? ' (late by ' . fmt_minutes($late) . ')' : '') . '. Sent to admin for approval.');
        }
    } elseif ($act === 'urgent_start') {
        if ($in && !$out) { $_SESSION['urgent_lo'] = time(); redirect('portal/me.php#urgent'); }
    } elseif ($act === 'urgent_cancel') {
        unset($_SESSION['urgent_lo']);
        flash('Urgent Log Out cancelled. You are still logged in.');
    } elseif ($act === 'leave') {
        $from = (string) ($_POST['from_date'] ?? '');
        $to = (string) ($_POST['to_date'] ?? '') ?: $from;
        $type = array_key_exists($_POST['type'] ?? '', leave_types()) ? $_POST['type'] : 'casual';
        $reason = mb_substr(trim((string) ($_POST['reason'] ?? '')), 0, 1000);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) || $to < $from) flash('Please choose valid dates (the end date cannot be before the start date).', 'err');
        elseif ($from < date('Y-m-d', strtotime('-7 days'))) flash('Leave can only be requested from up to 7 days back.', 'err');
        elseif (leave_days($from, $to) > 60) flash('Please request at most 60 days at a time.', 'err');
        elseif ($reason === '') flash('Please write a short reason.', 'err');
        elseif ((int) q("SELECT COUNT(*) FROM leaves WHERE user_id = ? AND status <> 'rejected' AND from_date <= ? AND to_date >= ?", [$uid, $to, $from])->fetchColumn()) flash('You already have a leave request for these dates.', 'err');
        else {
            q('INSERT INTO leaves (user_id, from_date, to_date, type, reason, status, created_at) VALUES (?,?,?,?,?,?,?)', [$uid, $from, $to, $type, $reason, 'pending', now()]);
            notify_leave($me, (int) db()->lastInsertId());
            flash('Leave request sent to admin. You will see the decision here.');
        }
    } elseif ($act === 'cancel_leave') {
        q("DELETE FROM leaves WHERE id = ? AND user_id = ? AND status = 'pending'", [(int) ($_POST['id'] ?? 0), $uid]);
        flash('Leave request cancelled.');
    } elseif ($act === 'password') {
        $cur = (string) ($_POST['current'] ?? '');
        $new = (string) ($_POST['new'] ?? '');
        if (!password_verify($cur, $me['password_hash'])) flash('Your current password is not correct.', 'err');
        elseif (strlen($new) < 8) flash('New password must be at least 8 characters.', 'err');
        elseif ($new !== ($_POST['new2'] ?? '')) flash('The new passwords do not match.', 'err');
        else { q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $uid]); flash('Password changed.'); }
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
$leaves = q('SELECT * FROM leaves WHERE user_id = ? ORDER BY from_date DESC LIMIT 30', [$uid])->fetchAll();
$leaveDaysYear = 0;
foreach ($leaves as $l) if ($l['status'] === 'approved' && substr($l['from_date'], 0, 4) === date('Y')) $leaveDaysYear += leave_days($l['from_date'], $l['to_date']);
$onLeaveToday = (bool) q("SELECT COUNT(*) FROM leaves WHERE user_id = ? AND status = 'approved' AND from_date <= ? AND to_date >= ?", [$uid, today(), today()])->fetchColumn();
$shift = shifts()[$me['shift'] ?? ''] ?? null;
$logoutOpens = logout_opens_at($me['shift']);
$urgentStep = !empty($_SESSION['urgent_lo']) && $_SESSION['urgent_lo'] > time() - 600;

$hour = (int) date('G');
$greet = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
$worked = $in ? (int) floor(((($out ? strtotime($out['at']) : time())) - strtotime($in['at'])) / 60) : 0;

portal_head('My Dashboard', $me, 'me');
?>
<div class="page-title"><div><h1><?= e($greet) ?>, <?= e(explode(' ', $me['name'])[0]) ?> 👋</h1><p><?= date('l, d F Y') ?> · <?= e(shift_label($me['shift'])) ?></p></div>
  <button class="btn btn--plain btn--sm install-app" type="button" hidden>📲 Install app</button></div>

<div class="day-card">
  <div>
<?php if ($onLeaveToday && !$in): ?>
    <h2>You're on approved leave today 🌴</h2><p>Enjoy your day off.</p>
<?php elseif (!$in): ?>
    <h2>Ready to start work?</h2><p>Press <b>Log In</b> when you start<?= $shift ? ' (your shift starts at ' . e(date('g:i A', strtotime($shift['start']))) . ')' : '' ?>. Works from home or anywhere.</p>
<?php elseif (!$out): ?>
    <h2>You're logged in ✅</h2><p>Working for <b><?= e(fmt_minutes($worked)) ?></b>. Press <b>Log Out</b> when you finish<?= $shift ? ' (shift ends ' . e(date('g:i A', strtotime($shift['end']))) . ')' : '' ?>.</p>
<?php else: ?>
    <h2>Day complete 🎉</h2><p>You worked <b><?= e(fmt_minutes($worked)) ?></b> today. Thank you!</p>
<?php endif; ?>
    <div class="times">
      <span>Log In: <b><?= $in ? e(date('h:i A', strtotime($in['at']))) : '—' ?></b> <?= $in ? badge($in['status']) . late_tag($me['shift'], 'in', $in['at']) : '' ?></span>
      <span>Log Out: <b><?= $out ? e(date('h:i A', strtotime($out['at']))) : '—' ?></b> <?= $out ? badge($out['status']) . late_tag($me['shift'], 'out', $out['at']) : '' ?></span>
    </div>
  </div>
<?php if (!$in && !($onLeaveToday)): ?>
  <form method="post" class="inline-form" style="min-width:min(100%,340px)">
    <?= csrf_field() ?>
    <div class="field"><input name="note" maxlength="250" placeholder="Note (optional) e.g. working from home"></div>
    <button class="btn btn--ok" name="action" value="login">Log In</button>
  </form>
<?php elseif ($in && !$out): ?>
  <div class="out-box">
  <?php if (!$logoutOpens || time() >= $logoutOpens): ?>
    <form method="post"><?= csrf_field() ?><button class="btn btn--no btn--block" name="action" value="logout">Log Out</button></form>
  <?php else: ?>
    <button class="btn btn--block btn--locked" type="button" disabled data-opens="<?= $logoutOpens ?>">🔒 Log Out opens at <?= e(date('g:i A', $logoutOpens)) ?></button>
    <?php if (!$urgentStep): ?>
    <form method="post"><?= csrf_field() ?><button class="btn btn--sm btn--urgent btn--block" name="action" value="urgent_start">⚠ Urgent Log Out</button></form>
    <?php endif; ?>
  <?php endif; ?>
  </div>
<?php endif; ?>
</div>
<?php if ($urgentStep && $in && !$out): ?>
<section class="panel urgent-panel" id="urgent">
  <h2>⚠ Urgent Log Out <small>Step 2 of 2</small></h2>
  <p>Your shift ends at <b><?= e(date('g:i A', $logoutOpens)) ?></b>. Leaving now will be marked <b>Urgent</b> and your admin is told straight away.</p>
  <form method="post" class="form">
    <?= csrf_field() ?>
    <div class="field"><label>Reason *</label><textarea name="reason" required minlength="5" maxlength="250" style="min-height:80px" placeholder="e.g. Family emergency, power cut, feeling unwell"></textarea></div>
    <label class="check"><input type="checkbox" name="sure" value="1" required> Yes, I am sure. Log me out now.</label>
    <div style="display:flex;gap:12px;flex-wrap:wrap">
      <button class="btn btn--no" name="action" value="urgent_confirm">Confirm Urgent Log Out</button>
      <button class="btn btn--plain" name="action" value="urgent_cancel" formnovalidate>Cancel, keep me logged in</button>
    </div>
  </form>
</section>
<?php endif; ?>

<div class="stats">
  <div class="stat stat--red"><b><?= count($pending) ?></b><span>Pending tasks</span></div>
  <div class="stat stat--green"><b><?= $doneMonth ?></b><span>Done this month</span></div>
  <div class="stat stat--teal"><b><?= $daysPresent ?></b><span>Days present this month</span></div>
  <div class="stat stat--blue"><b><?= $leaveDaysYear ?></b><span>Leave days taken in <?= date('Y') ?></span></div>
</div>

<div class="cols-21">
  <div>
    <section class="panel">
      <h2>⏳ Pending work <small><?= count($pending) ?> task(s)</small></h2>
      <div class="tbl-wrap"><table class="tbl">
        <thead><tr><th>Task</th><th>Due</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($pending as $t): $lateT = $t['due_date'] && $t['due_date'] < today(); ?>
          <tr><td><b><?= e($t['title']) ?></b><?php if ($t['details']): ?><div class="muted"><?= e($t['details']) ?></div><?php endif; ?></td>
            <td class="muted" style="<?= $lateT ? 'color:#ff8a80' : '' ?>"><?= e(fmt_d($t['due_date'])) ?><?= $lateT ? ' (overdue)' : '' ?></td>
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
    <section class="panel" id="leave">
      <h2>🌴 Leave</h2>
      <form method="post" class="form" style="margin-bottom:22px">
        <?= csrf_field() ?><input type="hidden" name="action" value="leave">
        <div class="form-grid">
          <div class="field"><label>From *</label><input type="date" name="from_date" required min="<?= date('Y-m-d', strtotime('-7 days')) ?>" value="<?= date('Y-m-d', strtotime('+1 day')) ?>"></div>
          <div class="field"><label>To</label><input type="date" name="to_date" min="<?= date('Y-m-d', strtotime('-7 days')) ?>"><small>Leave empty for a single day</small></div>
          <div class="field full"><label>Type</label><select name="type"><?php foreach (leave_types() as $k => $v): ?><option value="<?= e($k) ?>"><?= e($v) ?></option><?php endforeach; ?></select></div>
          <div class="field full"><label>Reason *</label><textarea name="reason" required maxlength="1000" style="min-height:80px" placeholder="Short reason for your admin"></textarea></div>
        </div>
        <button class="btn btn--sm">Request leave</button>
      </form>
      <div class="tbl-wrap"><table class="tbl">
        <thead><tr><th>Dates</th><th>Type</th><th>Status</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($leaves as $l): $d = leave_days($l['from_date'], $l['to_date']); ?>
          <tr><td><b><?= e(fmt_d($l['from_date'])) ?></b><?= $d > 1 ? ' → ' . e(fmt_d($l['to_date'])) : '' ?> <span class="muted">(<?= $d ?> day<?= $d > 1 ? 's' : '' ?>)</span>
              <?php if ($l['admin_note']): ?><div class="muted">Admin: <?= e($l['admin_note']) ?></div><?php endif; ?></td>
            <td class="muted"><?= e(leave_types()[$l['type']] ?? $l['type']) ?></td><td><?= badge($l['status']) ?></td>
            <td><?php if ($l['status'] === 'pending'): ?><form method="post" onsubmit="return confirm('Cancel this leave request?')"><?= csrf_field() ?><input type="hidden" name="action" value="cancel_leave"><input type="hidden" name="id" value="<?= (int) $l['id'] ?>"><button class="btn btn--xs btn--plain">Cancel</button></form><?php endif; ?></td></tr>
        <?php endforeach; if (!$leaves): ?><tr><td colspan="4" class="empty">No leave requests yet.</td></tr><?php endif; ?>
        </tbody></table></div>
    </section>
    <section class="panel">
      <h2>🕘 My attendance <small>latest 40 entries</small></h2>
      <div class="tbl-wrap"><table class="tbl">
        <thead><tr><th>Date</th><th>Type</th><th>Time</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($history as $h): ?>
          <tr><td><?= e(date('d M Y, D', strtotime($h['at']))) ?></td><td><?= kind_label($h['kind'], !empty($h['urgent'])) ?></td><td><?= e(date('h:i A', strtotime($h['at']))) ?><?= late_tag($me['shift'], $h['kind'], $h['at']) ?></td><td><?= badge($h['status']) ?></td></tr>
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
        <dt>Shift</dt><dd><?= e(shift_label($me['shift'])) ?></dd>
        <dt>Designation</dt><dd><?= e($me['designation'] ?: '—') ?></dd>
        <dt>Department</dt><dd><?= e($me['department'] ?: '—') ?></dd>
        <dt>Joined</dt><dd><?= e(fmt_d($me['join_date'])) ?></dd>
        <dt>Phone</dt><dd><?= e($me['phone'] ?: '—') ?></dd>
        <dt>Email</dt><dd><?= e($me['email'] ?: '—') ?></dd>
      </dl>
      <p class="form-note" style="margin-top:14px">Details are managed by your admin. Ask them to correct anything.</p>
    </section>
    <section class="panel">
      <h2>🎉 Holidays <?= date('Y') ?></h2>
      <ul class="list-plain">
      <?php foreach ($holidays as $h): ?>
        <li class="<?= $h['day'] < today() ? 'past' : '' ?>"><span><?= e($h['name']) ?></span><span class="muted"><?= e(date('d M, D', strtotime($h['day']))) ?></span></li>
      <?php endforeach; if (!$holidays): ?><li><span class="muted">Holiday list not added yet.</span></li><?php endif; ?>
      </ul>
      <?php if ($upcoming): ?><p class="form-note" style="margin-top:10px">Next: <b style="color:var(--text)"><?= e($upcoming[0]['name']) ?></b>, <?= e(date('d M', strtotime($upcoming[0]['day']))) ?></p><?php endif; ?>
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
<?php portal_foot('<script>(function(){var b=document.querySelector("[data-opens]");if(!b)return;var t=b.dataset.opens*1000-Date.now();if(t>0&&t<864e5)setTimeout(function(){location.reload()},t+2000);})();</script>');
