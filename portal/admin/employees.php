<?php
/* Admin: create and manage employee logins */
require dirname(__DIR__) . '/lib/app.php';
$me = require_login('admin');

$fields = ['name', 'username', 'email', 'phone', 'designation', 'department', 'join_date', 'address'];
$editId = (int) ($_GET['id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $act = $_POST['action'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);
    $v = [];
    foreach ($fields as $f) $v[$f] = trim((string) ($_POST[$f] ?? ''));
    $v['username'] = strtolower($v['username']);
    $role = ($_POST['role'] ?? 'employee') === 'admin' ? 'admin' : 'employee';
    $shift = array_key_exists($_POST['shift'] ?? '', shifts()) ? $_POST['shift'] : null;

    if ($act === 'save') {
        $dupe = (int) q('SELECT COUNT(*) FROM users WHERE LOWER(username) = ? AND id <> ?', [$v['username'], $id])->fetchColumn();
        if ($v['name'] === '' || !preg_match('/^[a-z0-9._-]{3,40}$/', $v['username'])) {
            flash('Name and a valid username (3-40 letters/numbers, no spaces) are required.', 'err');
        } elseif ($dupe) {
            flash('That username is already taken.', 'err');
        } elseif ($role === 'admin' && !filter_var($v['email'], FILTER_VALIDATE_EMAIL) && cfg('admin_otp', true)) {
            flash('Admins need a valid email: their sign-in code (OTP) is sent there.', 'err');
        } elseif ($v['join_date'] !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $v['join_date'])) {
            flash('Joining date is not valid.', 'err');
        } else {
            $vals = array_map(fn($x) => $x === '' ? null : $x, $v);
            if ($id) {
                if ($id === (int) $me['id']) $role = 'admin'; // never demote yourself
                q('UPDATE users SET name=?, username=?, email=?, phone=?, designation=?, department=?, join_date=?, address=?, role=?, shift=? WHERE id=?',
                    [...array_values($vals), $role, $shift, $id]);
                flash('Saved ' . $v['name'] . '.');
            } else {
                $pass = random_password();
                q('INSERT INTO users (name, username, email, phone, designation, department, join_date, address, role, shift, password_hash, active, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,1,?)',
                    [...array_values($vals), $role, $shift, password_hash($pass, PASSWORD_DEFAULT), now()]);
                flash("Login created for {$v['name']}. Username: {$v['username']}  ·  Temporary password: $pass  — share it privately; they can change it after logging in.", 'info');
            }
            redirect('portal/admin/employees.php');
        }
        $editId = $id;
    } elseif ($act === 'reset' && $id) {
        $pass = random_password();
        q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($pass, PASSWORD_DEFAULT), $id]);
        $n = q('SELECT name, username FROM users WHERE id = ?', [$id])->fetch();
        flash("New password for {$n['name']} ({$n['username']}): $pass", 'info');
        redirect('portal/admin/employees.php');
    } elseif ($act === 'toggle' && $id && $id !== (int) $me['id']) {
        q('UPDATE users SET active = 1 - active WHERE id = ?', [$id]);
        flash('Account status changed.');
        redirect('portal/admin/employees.php');
    }
}

$users = q("SELECT u.*, (SELECT COUNT(*) FROM tasks t WHERE t.user_id = u.id AND t.status <> 'done') AS open_tasks FROM users u ORDER BY u.active DESC, u.role, u.name")->fetchAll();
$edit = $editId ? (q('SELECT * FROM users WHERE id = ?', [$editId])->fetch() ?: null) : null;
$val = fn($f) => e($_POST[$f] ?? ($edit[$f] ?? ''));

portal_head('Employees', $me, 'employees');
?>
<div class="page-title"><div><h1>Employees</h1><p>Only you can create logins and change employee details.</p></div></div>

<div class="cols-21">
  <section class="panel">
    <h2>All accounts <small><?= count($users) ?></small></h2>
    <div class="tbl-wrap"><table class="tbl">
      <thead><tr><th>Name</th><th>Username</th><th>Role</th><th>Shift</th><th>Open tasks</th><th>Last login</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($users as $u): ?>
        <tr style="<?= $u['active'] ? '' : 'opacity:.5' ?>">
          <td><b><?= e($u['name']) ?></b><div class="muted"><?= e($u['designation'] ?: '') ?><?= $u['active'] ? '' : ' · Disabled' ?></div></td>
          <td><?= e($u['username']) ?></td>
          <td><?= $u['role'] === 'admin' ? '<span class="badge badge--in_progress">Admin</span>' : 'Employee' ?></td>
          <td class="muted"><?= e($u['shift'] ? (shifts()[$u['shift']]['name'] ?? $u['shift']) : '—') ?></td>
          <td><?= (int) $u['open_tasks'] ?></td>
          <td class="muted"><?= e(fmt_dt($u['last_login_at'])) ?></td>
          <td style="white-space:nowrap">
            <a class="btn btn--xs btn--plain" href="?id=<?= (int) $u['id'] ?>">Edit</a>
            <form method="post" onsubmit="return confirm('Create a new password for <?= e($u['name']) ?>?')"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $u['id'] ?>"><button class="btn btn--xs btn--plain" name="action" value="reset">Reset password</button></form>
            <?php if ((int) $u['id'] !== (int) $me['id']): ?>
            <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $u['id'] ?>"><button class="btn btn--xs <?= $u['active'] ? 'btn--no' : 'btn--ok' ?>" name="action" value="toggle"><?= $u['active'] ? 'Disable' : 'Enable' ?></button></form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody></table></div>
  </section>

  <section class="panel">
    <h2><?= $edit ? 'Edit ' . e($edit['name']) : '➕ Add employee' ?></h2>
    <form method="post" class="form">
      <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int) ($edit['id'] ?? 0) ?>">
      <div class="field"><label>Full name *</label><input name="name" required value="<?= $val('name') ?>"></div>
      <div class="field"><label>Username (login ID) *</label><input name="username" required autocapitalize="off" pattern="[A-Za-z0-9._-]{3,40}" value="<?= $val('username') ?>"><small>e.g. rahul.das — letters, numbers, dot, dash</small></div>
      <div class="form-grid">
        <div class="field"><label>Phone</label><input name="phone" value="<?= $val('phone') ?>"></div>
        <div class="field"><label>Email</label><input name="email" type="email" value="<?= $val('email') ?>"></div>
        <div class="field"><label>Designation</label><input name="designation" value="<?= $val('designation') ?>" placeholder="e.g. SEO Executive"></div>
        <div class="field"><label>Department</label><input name="department" value="<?= $val('department') ?>" placeholder="e.g. Marketing"></div>
        <div class="field"><label>Joining date</label><input name="join_date" type="date" value="<?= $val('join_date') ?>"></div>
        <div class="field"><label>Shift</label><select name="shift"><option value="">No fixed shift</option>
          <?php $curShift = $_POST['shift'] ?? ($edit['shift'] ?? ($edit ? '' : array_key_first(shifts()))); foreach (shifts() as $k => $sh): ?><option value="<?= e($k) ?>" <?= $curShift === $k ? 'selected' : '' ?>><?= e(shift_label($k)) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label>Role</label><select name="role"><option value="employee">Employee</option><option value="admin" <?= ($edit['role'] ?? '') === 'admin' ? 'selected' : '' ?>>Admin</option></select></div>
      </div>
      <div class="field"><label>Address</label><input name="address" value="<?= $val('address') ?>"></div>
      <button class="btn btn--block" type="submit"><?= $edit ? 'Save changes' : 'Create login' ?></button>
      <?php if ($edit): ?><a class="btn btn--plain btn--block" href="employees.php">Cancel</a><?php else: ?>
      <p class="form-note">A temporary password is created and shown to you once.</p><?php endif; ?>
    </form>
  </section>
</div>
<?php portal_foot();
