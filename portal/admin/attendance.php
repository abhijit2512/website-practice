<?php
/* Admin: attendance report with approve/reject and CSV download */
require dirname(__DIR__) . '/lib/app.php';
$me = require_login('admin');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $d = ($_POST['decision'] ?? '') === 'approved' ? 'approved' : 'rejected';
    $ids = array_map('intval', (array) ($_POST['ids'] ?? [$_POST['id'] ?? 0]));
    $n = 0;
    foreach ($ids as $id) if ($id && decide_attendance($id, $d, (int) $me['id'], 'panel')) $n++;
    flash("$n record(s) $d.");
    redirect('portal/admin/attendance.php?' . (string) ($_POST['qs'] ?? ''));
}

$from = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['from'] ?? '') ? $_GET['from'] : date('Y-m-01');
$to = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['to'] ?? '') ? $_GET['to'] : today();
$fUser = (int) ($_GET['user'] ?? 0);
$fStatus = in_array($_GET['status'] ?? '', ['pending', 'approved', 'rejected'], true) ? $_GET['status'] : '';
$where = ['a.at BETWEEN ? AND ?'];
$p = [$from . ' 00:00:00', $to . ' 23:59:59'];
if ($fUser) { $where[] = 'a.user_id = ?'; $p[] = $fUser; }
if ($fStatus) { $where[] = 'a.status = ?'; $p[] = $fStatus; }
$rows = q('SELECT a.*, u.name, u.username, u.shift FROM attendance a JOIN users u ON u.id = a.user_id WHERE ' . implode(' AND ', $where) . ' ORDER BY a.at DESC LIMIT 2000', $p)->fetchAll();

if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="attendance_' . $from . '_to_' . $to . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Employee', 'Username', 'Date', 'Type', 'Time', 'Shift', 'Timing', 'Status', 'Decided at', 'Decided via', 'Note', 'IP']);
    foreach ($rows as $r) fputcsv($out, [$r['name'], $r['username'], date('Y-m-d', strtotime($r['at'])), kind_label($r['kind'], !empty($r['urgent'])), date('h:i A', strtotime($r['at'])), shift_label($r['shift']), (trim(strip_tags(late_tag($r['shift'], $r['kind'], $r['at']))) ?: 'On time'), $r['status'], $r['decided_at'], $r['decided_via'], $r['note'], $r['ip']]);
    exit;
}

$emps = q("SELECT id, name FROM users WHERE role = 'employee' ORDER BY name")->fetchAll();
$qs = http_build_query(['from' => $from, 'to' => $to, 'user' => $fUser ?: null, 'status' => $fStatus ?: null]);

portal_head('Attendance', $me, 'attendance');
?>
<div class="page-title"><div><h1>Attendance report</h1><p>Every Log In and Log Out, with shift timing and approval status.</p></div>
  <a class="btn btn--plain" href="?<?= e($qs) ?>&amp;export=csv">⬇ Download Excel (CSV)</a></div>

<section class="panel">
  <form method="get" class="inline-form" style="margin-bottom:18px">
    <div class="field"><label>From</label><input type="date" name="from" value="<?= e($from) ?>"></div>
    <div class="field"><label>To</label><input type="date" name="to" value="<?= e($to) ?>"></div>
    <div class="field"><label>Employee</label><select name="user"><option value="">All</option>
      <?php foreach ($emps as $e): ?><option value="<?= (int) $e['id'] ?>" <?= $fUser === (int) $e['id'] ? 'selected' : '' ?>><?= e($e['name']) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label>Status</label><select name="status"><option value="">All</option>
      <?php foreach (['pending', 'approved', 'rejected'] as $s): ?><option value="<?= $s ?>" <?= $fStatus === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option><?php endforeach; ?></select></div>
    <button class="btn btn--sm">Show</button>
  </form>

  <form method="post" id="bulk"><?= csrf_field() ?><input type="hidden" name="qs" value="<?= e($qs) ?>">
  <div class="tbl-wrap"><table class="tbl">
    <thead><tr><th><input type="checkbox" onclick="document.querySelectorAll('.pick').forEach(c=>c.checked=this.checked)" aria-label="Select all"></th><th>Employee</th><th>Date</th><th>Type</th><th>Time</th><th>Status</th><th>Approved via</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr><td><?php if ($r['status'] === 'pending'): ?><input class="pick" type="checkbox" name="ids[]" value="<?= (int) $r['id'] ?>"><?php endif; ?></td>
        <td><b><?= e($r['name']) ?></b><?php if ($r['note']): ?><div class="muted"><?= e($r['note']) ?></div><?php endif; ?></td>
        <td><?= e(date('d M Y, D', strtotime($r['at']))) ?></td>
        <td><?= kind_label($r['kind'], !empty($r['urgent'])) ?></td>
        <td><?= e(date('h:i A', strtotime($r['at']))) ?><?= late_tag($r['shift'], $r['kind'], $r['at']) ?></td>
        <td><?= badge($r['status']) ?></td>
        <td class="muted"><?= e($r['decided_via'] ?: ($r['notified'] ? 'sent: ' . $r['notified'] : '')) ?></td>
        <td style="white-space:nowrap"><?php if ($r['status'] === 'pending'): ?>
          <button class="btn btn--xs btn--ok" name="decision" value="approved" onclick="this.form.querySelectorAll('.pick').forEach(c=>c.checked=false);this.form.insertAdjacentHTML('beforeend','<input type=hidden name=ids[] value=<?= (int) $r['id'] ?>>')">Approve</button>
          <button class="btn btn--xs btn--no" name="decision" value="rejected" onclick="this.form.querySelectorAll('.pick').forEach(c=>c.checked=false);this.form.insertAdjacentHTML('beforeend','<input type=hidden name=ids[] value=<?= (int) $r['id'] ?>>')">Reject</button>
        <?php endif; ?></td></tr>
    <?php endforeach; if (!$rows): ?><tr><td colspan="8" class="empty">No records for these filters.</td></tr><?php endif; ?>
    </tbody></table></div>
  <?php if (array_filter($rows, fn($r) => $r['status'] === 'pending')): ?>
  <div style="display:flex;gap:10px;margin-top:16px;flex-wrap:wrap"><span class="muted" style="align-self:center">Selected:</span>
    <button class="btn btn--sm btn--ok" name="decision" value="approved">Approve selected</button>
    <button class="btn btn--sm btn--no" name="decision" value="rejected">Reject selected</button></div>
  <?php endif; ?>
  </form>
</section>
<?php portal_foot();
