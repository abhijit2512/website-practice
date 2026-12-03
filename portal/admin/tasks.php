<?php
/* Admin: tasks for all employees */
require dirname(__DIR__) . '/lib/app.php';
$me = require_login('admin');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $act = $_POST['action'] ?? '';
    if ($act === 'add') {
        $uid = (int) ($_POST['user_id'] ?? 0);
        $title = trim((string) ($_POST['title'] ?? ''));
        $due = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_POST['due_date'] ?? '')) ? $_POST['due_date'] : null;
        $status = in_array($_POST['status'] ?? '', ['pending', 'in_progress', 'done'], true) ? $_POST['status'] : 'pending';
        $ok = (int) q("SELECT COUNT(*) FROM users WHERE id = ? AND role = 'employee' AND active = 1", [$uid])->fetchColumn();
        if (!$ok || $title === '') flash('Choose an employee and enter the task.', 'err');
        else {
            q('INSERT INTO tasks (user_id, title, details, due_date, status, source, created_by, created_at, updated_at, completed_at) VALUES (?,?,?,?,?,?,?,?,?,?)',
                [$uid, mb_substr($title, 0, 250), trim((string) ($_POST['details'] ?? '')) ?: null, $due, $status, 'manual', $me['id'], now(), now(), $status === 'done' ? now() : null]);
            flash('Task added.');
        }
    } elseif ($act === 'status') {
        set_task_status((int) $_POST['id'], (string) $_POST['status']);
        flash('Status updated.');
    } elseif ($act === 'delete') {
        q('DELETE FROM tasks WHERE id = ?', [(int) $_POST['id']]);
        flash('Task deleted.');
    }
    redirect('portal/admin/tasks.php?' . http_build_query(array_filter(['user' => $_POST['f_user'] ?? '', 'status' => $_POST['f_status'] ?? ''])));
}

$fUser = (int) ($_GET['user'] ?? 0);
$fStatus = in_array($_GET['status'] ?? '', ['open', 'done', 'all'], true) ? $_GET['status'] : 'open';
$where = [];
$p = [];
if ($fUser) { $where[] = 't.user_id = ?'; $p[] = $fUser; }
if ($fStatus === 'open') $where[] = "t.status <> 'done'";
if ($fStatus === 'done') $where[] = "t.status = 'done'";
$sql = 'SELECT t.*, u.name FROM tasks t JOIN users u ON u.id = t.user_id' . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
    . " ORDER BY (t.status = 'done'), (t.due_date IS NULL), t.due_date, t.id DESC LIMIT 300";
$tasks = q($sql, $p)->fetchAll();
$emps = q("SELECT id, name FROM users WHERE role = 'employee' AND active = 1 ORDER BY name")->fetchAll();
$hidden = '<input type="hidden" name="f_user" value="' . ($fUser ?: '') . '"><input type="hidden" name="f_status" value="' . e($fStatus) . '">';

portal_head('Tasks', $me, 'tasks');
?>
<div class="page-title"><div><h1>Tasks</h1><p>Add work for your team, or update it by voice.</p></div>
  <a class="btn" href="<?= e(site_url('portal/admin/voice.php')) ?>">🎙️ Voice Assistant</a></div>

<div class="cols-21">
  <section class="panel">
    <form method="get" class="inline-form" style="margin-bottom:16px">
      <div class="field"><select name="user" onchange="this.form.submit()"><option value="">All employees</option>
        <?php foreach ($emps as $e): ?><option value="<?= (int) $e['id'] ?>" <?= $fUser === (int) $e['id'] ? 'selected' : '' ?>><?= e($e['name']) ?></option><?php endforeach; ?></select></div>
      <div class="field"><select name="status" onchange="this.form.submit()">
        <option value="open" <?= $fStatus === 'open' ? 'selected' : '' ?>>Pending &amp; in progress</option>
        <option value="done" <?= $fStatus === 'done' ? 'selected' : '' ?>>Done</option>
        <option value="all" <?= $fStatus === 'all' ? 'selected' : '' ?>>All</option></select></div>
    </form>
    <div class="tbl-wrap"><table class="tbl">
      <thead><tr><th>Task</th><th>Employee</th><th>Due</th><th>Status</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($tasks as $t): ?>
        <tr><td><b><?= e($t['title']) ?></b><?= $t['source'] === 'voice' ? ' <span class="muted" title="Added by voice">🎙️</span>' : '' ?><?php if ($t['details']): ?><div class="muted"><?= e($t['details']) ?></div><?php endif; ?></td>
          <td><?= e($t['name']) ?></td>
          <td class="muted"><?= e(fmt_d($t['due_date'])) ?></td>
          <td><form method="post"><?= csrf_field() . $hidden ?><input type="hidden" name="action" value="status"><input type="hidden" name="id" value="<?= (int) $t['id'] ?>">
            <select class="inline-select" name="status" onchange="this.form.submit()">
              <?php foreach (['pending' => 'Pending', 'in_progress' => 'In progress', 'done' => 'Done'] as $k => $l): ?><option value="<?= $k ?>" <?= $t['status'] === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?>
            </select></form></td>
          <td><form method="post" onsubmit="return confirm('Delete this task?')"><?= csrf_field() . $hidden ?><input type="hidden" name="id" value="<?= (int) $t['id'] ?>"><button class="btn btn--xs btn--plain" name="action" value="delete" title="Delete">✕</button></form></td></tr>
      <?php endforeach; if (!$tasks): ?><tr><td colspan="5" class="empty">No tasks here.</td></tr><?php endif; ?>
      </tbody></table></div>
  </section>
  <section class="panel">
    <h2>➕ Add task</h2>
    <form method="post" class="form">
      <?= csrf_field() . $hidden ?><input type="hidden" name="action" value="add">
      <div class="field"><label>Employee *</label><select name="user_id" required><option value="">Choose…</option>
        <?php foreach ($emps as $e): ?><option value="<?= (int) $e['id'] ?>" <?= $fUser === (int) $e['id'] ? 'selected' : '' ?>><?= e($e['name']) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label>Task *</label><input name="title" required maxlength="250" placeholder="e.g. Write 2 blog posts for client X"></div>
      <div class="field"><label>Details</label><textarea name="details" style="min-height:90px"></textarea></div>
      <div class="form-grid">
        <div class="field"><label>Due date</label><input type="date" name="due_date"></div>
        <div class="field"><label>Status</label><select name="status"><option value="pending">Pending</option><option value="in_progress">In progress</option><option value="done">Done</option></select></div>
      </div>
      <button class="btn btn--block">Add task</button>
    </form>
  </section>
</div>
<?php portal_foot();
