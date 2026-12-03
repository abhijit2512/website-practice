<?php
/* Admin dashboard */
require dirname(__DIR__) . '/lib/app.php';
$me = require_login('admin');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $id = (int) ($_POST['id'] ?? 0);
    $d = ($_POST['decision'] ?? '') === 'approved' ? 'approved' : 'rejected';
    if (($_POST['what'] ?? '') === 'leave') flash(decide_leave($id, $d, (int) $me['id'], 'panel') ? 'Leave ' . $d . '.' : 'That request was already decided.');
    else flash(decide_attendance($id, $d, (int) $me['id'], 'panel') ? 'Attendance ' . $d . '.' : 'That request was already decided.');
    redirect('portal/admin/index.php');
}

$emp = (int) q("SELECT COUNT(*) FROM users WHERE role = 'employee' AND active = 1")->fetchColumn();
$pendApprovals = q("SELECT a.*, u.name, u.shift FROM attendance a JOIN users u ON u.id = a.user_id WHERE a.status = 'pending' ORDER BY a.at DESC LIMIT 50")->fetchAll();
$pendTasks = (int) q("SELECT COUNT(*) FROM tasks WHERE status <> 'done'")->fetchColumn();
$doneToday = (int) q("SELECT COUNT(*) FROM tasks WHERE status = 'done' AND completed_at >= ?", [today() . ' 00:00:00'])->fetchColumn();
$pendLeaves = q("SELECT l.*, u.name FROM leaves l JOIN users u ON u.id = l.user_id WHERE l.status = 'pending' ORDER BY l.from_date LIMIT 50")->fetchAll();
$onLeave = q("SELECT DISTINCT user_id FROM leaves WHERE status = 'approved' AND from_date <= ? AND to_date >= ?", [today(), today()])->fetchAll(PDO::FETCH_COLUMN);
$todayRows = q("SELECT u.id, u.name, u.designation, u.shift,
        (SELECT MIN(at) FROM attendance a WHERE a.user_id = u.id AND a.kind = 'in' AND a.at >= ?) AS cin,
        (SELECT MAX(at) FROM attendance a WHERE a.user_id = u.id AND a.kind = 'out' AND a.at >= ?) AS cout,
        (SELECT COUNT(*) FROM tasks t WHERE t.user_id = u.id AND t.status <> 'done') AS open_tasks
    FROM users u WHERE u.role = 'employee' AND u.active = 1 ORDER BY u.name", [today() . ' 00:00:00', today() . ' 00:00:00'])->fetchAll();
$present = count(array_filter($todayRows, fn($r) => $r['cin']));

portal_head('Dashboard', $me, 'dashboard');
?>
<div class="page-title">
  <div><h1>Admin Dashboard</h1><p><?= date('l, d F Y') ?></p></div>
  <a class="btn" href="<?= e(site_url('portal/admin/voice.php')) ?>">🎙️ Update tasks by voice</a>
</div>

<div class="stats">
  <div class="stat stat--teal"><b><?= $present ?>/<?= $emp ?></b><span>Logged in today<?= $onLeave ? ' · ' . count($onLeave) . ' on leave' : '' ?></span></div>
  <div class="stat stat--red"><b><?= count($pendApprovals) + count($pendLeaves) ?></b><span>Waiting for your approval</span></div>
  <div class="stat stat--blue"><b><?= $pendTasks ?></b><span>Pending tasks (all staff)</span></div>
  <div class="stat stat--green"><b><?= $doneToday ?></b><span>Tasks completed today</span></div>
</div>

<section class="panel">
  <h2>🔔 Attendance waiting for approval</h2>
  <div class="tbl-wrap"><table class="tbl">
    <thead><tr><th>Employee</th><th>Type</th><th>Time</th><th>Note</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($pendApprovals as $a): ?>
      <tr><td><b><?= e($a['name']) ?></b></td><td><?= kind_label($a['kind'], !empty($a['urgent'])) ?></td><td><?= e(fmt_dt($a['at'])) ?><?= late_tag($a['shift'], $a['kind'], $a['at']) ?></td><td class="muted"><?= e($a['note'] ?: '') ?></td>
        <td style="white-space:nowrap"><form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
          <button class="btn btn--xs btn--ok" name="decision" value="approved">Approve</button>
          <button class="btn btn--xs btn--no" name="decision" value="rejected">Reject</button></form></td></tr>
    <?php endforeach; if (!$pendApprovals): ?><tr><td colspan="5" class="empty">All caught up. Nothing to approve.</td></tr><?php endif; ?>
    </tbody></table></div>
</section>

<?php if ($pendLeaves): ?>
<section class="panel">
  <h2>🌴 Leave requests waiting <small><a class="link-arrow" href="<?= e(site_url('portal/admin/leaves.php')) ?>">All leave</a></small></h2>
  <div class="tbl-wrap"><table class="tbl">
    <thead><tr><th>Employee</th><th>Dates</th><th>Type</th><th>Reason</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($pendLeaves as $l): $d = leave_days($l['from_date'], $l['to_date']); ?>
      <tr><td><b><?= e($l['name']) ?></b></td><td><?= e(fmt_d($l['from_date'])) ?><?= $d > 1 ? ' → ' . e(fmt_d($l['to_date'])) : '' ?> <span class="muted">(<?= $d ?>d)</span></td>
        <td class="muted"><?= e(leave_types()[$l['type']] ?? $l['type']) ?></td><td class="muted"><?= e(mb_strimwidth((string) $l['reason'], 0, 90, '…')) ?></td>
        <td style="white-space:nowrap"><form method="post"><?= csrf_field() ?><input type="hidden" name="what" value="leave"><input type="hidden" name="id" value="<?= (int) $l['id'] ?>">
          <button class="btn btn--xs btn--ok" name="decision" value="approved">Approve</button>
          <button class="btn btn--xs btn--no" name="decision" value="rejected">Reject</button></form></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
</section>
<?php endif; ?>

<section class="panel">
  <h2>👥 Team today</h2>
  <div class="tbl-wrap"><table class="tbl">
    <thead><tr><th>Employee</th><th>Shift</th><th>Log In</th><th>Log Out</th><th>Worked</th><th>Open tasks</th></tr></thead>
    <tbody>
    <?php foreach ($todayRows as $r): ?>
      <tr><td><b><?= e($r['name']) ?></b><div class="muted"><?= e($r['designation'] ?: '') ?></div></td>
        <td class="muted"><?= e($r['shift'] ? (shifts()[$r['shift']]['name'] ?? '') : '—') ?></td>
        <td><?= $r['cin'] ? e(date('h:i A', strtotime($r['cin']))) . late_tag($r['shift'], 'in', $r['cin']) : (in_array($r['id'], $onLeave) ? '<span class="badge badge--approved">On leave</span>' : '<span class="muted">Not yet</span>') ?></td>
        <td><?= $r['cout'] ? e(date('h:i A', strtotime($r['cout']))) . late_tag($r['shift'], 'out', $r['cout']) : '<span class="muted">—</span>' ?></td>
        <td class="muted"><?= $r['cin'] ? e(fmt_minutes((int) floor((($r['cout'] ? strtotime($r['cout']) : time()) - strtotime($r['cin'])) / 60))) : '—' ?></td>
        <td><a class="link-arrow" href="<?= e(site_url('portal/admin/tasks.php?user=' . (int) $r['id'])) ?>"><?= (int) $r['open_tasks'] ?> open</a></td></tr>
    <?php endforeach; if (!$todayRows): ?><tr><td colspan="6" class="empty">No employees yet. <a class="link-arrow" href="<?= e(site_url('portal/admin/employees.php')) ?>">Add your first employee</a></td></tr><?php endif; ?>
    </tbody></table></div>
</section>
<?php portal_foot();
