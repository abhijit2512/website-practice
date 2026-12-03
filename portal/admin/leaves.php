<?php
/* Admin: leave requests — approve/reject, history, add leave on behalf of an employee */
require dirname(__DIR__) . '/lib/app.php';
$me = require_login('admin');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $act = $_POST['action'] ?? '';
    if ($act === 'decide') {
        $d = ($_POST['decision'] ?? '') === 'approved' ? 'approved' : 'rejected';
        $ok = decide_leave((int) ($_POST['id'] ?? 0), $d, (int) $me['id'], 'panel', trim((string) ($_POST['note'] ?? '')));
        flash($ok ? "Leave $d." : 'That request was already decided.');
    } elseif ($act === 'add') {
        $uid = (int) ($_POST['user_id'] ?? 0);
        $from = (string) ($_POST['from_date'] ?? '');
        $to = (string) ($_POST['to_date'] ?? '') ?: $from;
        $type = array_key_exists($_POST['type'] ?? '', leave_types()) ? $_POST['type'] : 'casual';
        $exists = (int) q("SELECT COUNT(*) FROM users WHERE id = ? AND role = 'employee'", [$uid])->fetchColumn();
        if (!$exists || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) || $to < $from) flash('Choose an employee and valid dates.', 'err');
        else {
            q('INSERT INTO leaves (user_id, from_date, to_date, type, reason, status, created_at, decided_at, decided_by, decided_via) VALUES (?,?,?,?,?,?,?,?,?,?)',
                [$uid, $from, $to, $type, mb_substr(trim((string) ($_POST['reason'] ?? '')), 0, 1000) ?: 'Added by admin', 'approved', now(), now(), (int) $me['id'], 'panel']);
            flash('Leave added and approved.');
        }
    } elseif ($act === 'delete') {
        q('DELETE FROM leaves WHERE id = ?', [(int) ($_POST['id'] ?? 0)]);
        flash('Leave record deleted.');
    }
    redirect('portal/admin/leaves.php?' . (string) ($_POST['qs'] ?? ''));
}

$year = (int) ($_GET['year'] ?? date('Y'));
$fUser = (int) ($_GET['user'] ?? 0);
$emps = q("SELECT id, name FROM users WHERE role = 'employee' AND active = 1 ORDER BY name")->fetchAll();
$pending = q("SELECT l.*, u.name FROM leaves l JOIN users u ON u.id = l.user_id WHERE l.status = 'pending' ORDER BY l.from_date")->fetchAll();
$p = ["$year-01-01", "$year-12-31"];
$w = '';
if ($fUser) { $w = ' AND l.user_id = ?'; $p[] = $fUser; }
$history = q("SELECT l.*, u.name FROM leaves l JOIN users u ON u.id = l.user_id WHERE l.status <> 'pending' AND l.from_date BETWEEN ? AND ?$w ORDER BY l.from_date DESC LIMIT 500", $p)->fetchAll();
$totals = [];
foreach ($history as $l) if ($l['status'] === 'approved') $totals[$l['name']] = ($totals[$l['name']] ?? 0) + leave_days($l['from_date'], $l['to_date']);
arsort($totals);
$qs = http_build_query(['year' => $year, 'user' => $fUser ?: null]);

portal_head('Leave', $me, 'leaves');
?>
<div class="page-title"><div><h1>Leave requests</h1><p>Employees apply from their dashboard. You get an email/WhatsApp link too.</p></div>
  <div style="display:flex;gap:8px"><a class="btn btn--sm btn--plain" href="?year=<?= $year - 1 ?>">← <?= $year - 1 ?></a><a class="btn btn--sm btn--plain" href="?year=<?= $year + 1 ?>"><?= $year + 1 ?> →</a></div></div>

<section class="panel">
  <h2>⏳ Waiting for your decision <small><?= count($pending) ?></small></h2>
  <div class="tbl-wrap"><table class="tbl">
    <thead><tr><th>Employee</th><th>Dates</th><th>Type</th><th>Reason</th><th>Decision</th></tr></thead>
    <tbody>
    <?php foreach ($pending as $l): $d = leave_days($l['from_date'], $l['to_date']); ?>
      <tr><td><b><?= e($l['name']) ?></b><div class="muted">Asked <?= e(fmt_dt($l['created_at'])) ?></div></td>
        <td><?= e(fmt_d($l['from_date'])) ?><?= $d > 1 ? ' → ' . e(fmt_d($l['to_date'])) : '' ?> <span class="muted">(<?= $d ?> day<?= $d > 1 ? 's' : '' ?>)</span></td>
        <td class="muted"><?= e(leave_types()[$l['type']] ?? $l['type']) ?></td>
        <td><?= nl2br(e((string) $l['reason'])) ?></td>
        <td><form method="post" class="inline-form" style="gap:6px"><?= csrf_field() ?><input type="hidden" name="action" value="decide"><input type="hidden" name="qs" value="<?= e($qs) ?>"><input type="hidden" name="id" value="<?= (int) $l['id'] ?>">
          <input name="note" maxlength="250" placeholder="Note (optional)" style="min-width:140px">
          <button class="btn btn--xs btn--ok" name="decision" value="approved">Approve</button>
          <button class="btn btn--xs btn--no" name="decision" value="rejected">Reject</button></form></td></tr>
    <?php endforeach; if (!$pending): ?><tr><td colspan="5" class="empty">No leave requests waiting.</td></tr><?php endif; ?>
    </tbody></table></div>
</section>

<div class="cols-21">
  <section class="panel">
    <h2>📒 Leave history <?= $year ?></h2>
    <form method="get" class="inline-form" style="margin-bottom:16px"><input type="hidden" name="year" value="<?= $year ?>">
      <div class="field"><label>Employee</label><select name="user"><option value="">All</option>
        <?php foreach ($emps as $e): ?><option value="<?= (int) $e['id'] ?>" <?= $fUser === (int) $e['id'] ? 'selected' : '' ?>><?= e($e['name']) ?></option><?php endforeach; ?></select></div>
      <button class="btn btn--sm">Show</button></form>
    <div class="tbl-wrap"><table class="tbl">
      <thead><tr><th>Employee</th><th>Dates</th><th>Type</th><th>Status</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($history as $l): $d = leave_days($l['from_date'], $l['to_date']); ?>
        <tr><td><b><?= e($l['name']) ?></b><?php if ($l['admin_note']): ?><div class="muted"><?= e($l['admin_note']) ?></div><?php endif; ?></td>
          <td><?= e(fmt_d($l['from_date'])) ?><?= $d > 1 ? ' → ' . e(fmt_d($l['to_date'])) : '' ?> <span class="muted">(<?= $d ?>d)</span></td>
          <td class="muted"><?= e(leave_types()[$l['type']] ?? $l['type']) ?></td><td><?= badge($l['status']) ?></td>
          <td><form method="post" onsubmit="return confirm('Delete this leave record?')"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="qs" value="<?= e($qs) ?>"><input type="hidden" name="id" value="<?= (int) $l['id'] ?>"><button class="btn btn--xs btn--plain">Delete</button></form></td></tr>
      <?php endforeach; if (!$history): ?><tr><td colspan="5" class="empty">No leave records for <?= $year ?>.</td></tr><?php endif; ?>
      </tbody></table></div>
  </section>
  <div>
    <section class="panel">
      <h2>📊 Approved days <?= $year ?></h2>
      <ul class="list-plain">
      <?php foreach ($totals as $n => $days): ?><li><span><?= e($n) ?></span><b><?= $days ?> day<?= $days > 1 ? 's' : '' ?></b></li><?php endforeach; ?>
      <?php if (!$totals): ?><li><span class="muted">No approved leave yet.</span></li><?php endif; ?>
      </ul>
    </section>
    <section class="panel">
      <h2>➕ Add leave for an employee</h2>
      <form method="post" class="form"><?= csrf_field() ?><input type="hidden" name="action" value="add"><input type="hidden" name="qs" value="<?= e($qs) ?>">
        <div class="field"><label>Employee *</label><select name="user_id" required><option value="">Choose…</option>
          <?php foreach ($emps as $e): ?><option value="<?= (int) $e['id'] ?>"><?= e($e['name']) ?></option><?php endforeach; ?></select></div>
        <div class="form-grid">
          <div class="field"><label>From *</label><input type="date" name="from_date" required></div>
          <div class="field"><label>To</label><input type="date" name="to_date"></div>
        </div>
        <div class="field"><label>Type</label><select name="type"><?php foreach (leave_types() as $k => $v): ?><option value="<?= e($k) ?>"><?= e($v) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label>Reason</label><input name="reason" maxlength="250"></div>
        <button class="btn btn--block">Add approved leave</button>
      </form>
    </section>
  </div>
</div>
<?php portal_foot();
