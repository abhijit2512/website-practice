<?php
/* Admin dashboard */
require dirname(__DIR__) . '/lib/app.php';
$me = require_login('admin');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $id = (int) ($_POST['id'] ?? 0);
    $d = ($_POST['decision'] ?? '') === 'approved' ? 'approved' : 'rejected';
    flash(decide_attendance($id, $d, (int) $me['id'], 'panel') ? 'Attendance ' . $d . '.' : 'That request was already decided.');
    redirect('portal/admin/index.php');
}

$emp = (int) q("SELECT COUNT(*) FROM users WHERE role = 'employee' AND active = 1")->fetchColumn();
$pendApprovals = q("SELECT a.*, u.name FROM attendance a JOIN users u ON u.id = a.user_id WHERE a.status = 'pending' ORDER BY a.at DESC LIMIT 50")->fetchAll();
$pendTasks = (int) q("SELECT COUNT(*) FROM tasks WHERE status <> 'done'")->fetchColumn();
$doneToday = (int) q("SELECT COUNT(*) FROM tasks WHERE status = 'done' AND completed_at >= ?", [today() . ' 00:00:00'])->fetchColumn();
$todayRows = q("SELECT u.id, u.name, u.designation,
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
  <div class="stat stat--teal"><b><?= $present ?>/<?= $emp ?></b><span>Checked in today</span></div>
  <div class="stat stat--red"><b><?= count($pendApprovals) ?></b><span>Waiting for your approval</span></div>
  <div class="stat stat--blue"><b><?= $pendTasks ?></b><span>Pending tasks (all staff)</span></div>
  <div class="stat stat--green"><b><?= $doneToday ?></b><span>Tasks completed today</span></div>
</div>

<section class="panel">
  <h2>🔔 Attendance waiting for approval</h2>
  <div class="tbl-wrap"><table class="tbl">
    <thead><tr><th>Employee</th><th>Type</th><th>Time</th><th>Note</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($pendApprovals as $a): ?>
      <tr><td><b><?= e($a['name']) ?></b></td><td><?= $a['kind'] === 'in' ? 'Check-in' : 'Check-out' ?></td><td><?= e(fmt_dt($a['at'])) ?></td><td class="muted"><?= e($a['note'] ?: '') ?></td>
        <td style="white-space:nowrap"><form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
          <button class="btn btn--xs btn--ok" name="decision" value="approved">Approve</button>
          <button class="btn btn--xs btn--no" name="decision" value="rejected">Reject</button></form></td></tr>
    <?php endforeach; if (!$pendApprovals): ?><tr><td colspan="5" class="empty">All caught up. Nothing to approve.</td></tr><?php endif; ?>
    </tbody></table></div>
</section>

<section class="panel">
  <h2>👥 Team today</h2>
  <div class="tbl-wrap"><table class="tbl">
    <thead><tr><th>Employee</th><th>Check-in</th><th>Check-out</th><th>Open tasks</th></tr></thead>
    <tbody>
    <?php foreach ($todayRows as $r): ?>
      <tr><td><b><?= e($r['name']) ?></b><div class="muted"><?= e($r['designation'] ?: '') ?></div></td>
        <td><?= $r['cin'] ? e(date('h:i A', strtotime($r['cin']))) : '<span class="muted">Not yet</span>' ?></td>
        <td><?= $r['cout'] ? e(date('h:i A', strtotime($r['cout']))) : '<span class="muted">—</span>' ?></td>
        <td><a class="link-arrow" href="<?= e(site_url('portal/admin/tasks.php?user=' . (int) $r['id'])) ?>"><?= (int) $r['open_tasks'] ?> open</a></td></tr>
    <?php endforeach; if (!$todayRows): ?><tr><td colspan="4" class="empty">No employees yet. <a class="link-arrow" href="<?= e(site_url('portal/admin/employees.php')) ?>">Add your first employee</a></td></tr><?php endif; ?>
    </tbody></table></div>
</section>
<?php portal_foot();
