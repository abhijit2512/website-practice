<?php
/* Admin: holiday list (employees see it on their dashboard) */
require dirname(__DIR__) . '/lib/app.php';
$me = require_login('admin');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    if (($_POST['action'] ?? '') === 'add') {
        $day = (string) ($_POST['day'] ?? '');
        $name = trim((string) ($_POST['name'] ?? ''));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) || $name === '') flash('Enter a date and a holiday name.', 'err');
        else { q('INSERT INTO holidays (day, name) VALUES (?, ?)', [$day, mb_substr($name, 0, 150)]); flash('Holiday added.'); }
    } elseif (($_POST['action'] ?? '') === 'delete') {
        q('DELETE FROM holidays WHERE id = ?', [(int) $_POST['id']]);
        flash('Holiday removed.');
    }
    redirect('portal/admin/holidays.php?year=' . (int) ($_POST['year'] ?? date('Y')));
}

$year = (int) ($_GET['year'] ?? date('Y'));
$list = q('SELECT * FROM holidays WHERE day BETWEEN ? AND ? ORDER BY day', ["$year-01-01", "$year-12-31"])->fetchAll();

portal_head('Holidays', $me, 'holidays');
?>
<div class="page-title"><div><h1>Holiday list <?= $year ?></h1><p>Employees see this list on their dashboard.</p></div>
  <div style="display:flex;gap:8px"><a class="btn btn--sm btn--plain" href="?year=<?= $year - 1 ?>">← <?= $year - 1 ?></a><a class="btn btn--sm btn--plain" href="?year=<?= $year + 1 ?>"><?= $year + 1 ?> →</a></div></div>
<div class="cols-21">
  <section class="panel">
    <div class="tbl-wrap"><table class="tbl">
      <thead><tr><th>Date</th><th>Day</th><th>Holiday</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($list as $h): ?>
        <tr style="<?= $h['day'] < today() ? 'opacity:.5' : '' ?>"><td><?= e(date('d M Y', strtotime($h['day']))) ?></td><td class="muted"><?= e(date('l', strtotime($h['day']))) ?></td><td><b><?= e($h['name']) ?></b></td>
          <td><form method="post" onsubmit="return confirm('Remove this holiday?')"><?= csrf_field() ?><input type="hidden" name="year" value="<?= $year ?>"><input type="hidden" name="id" value="<?= (int) $h['id'] ?>"><button class="btn btn--xs btn--plain" name="action" value="delete">✕</button></form></td></tr>
      <?php endforeach; if (!$list): ?><tr><td colspan="4" class="empty">No holidays added for <?= $year ?> yet.</td></tr><?php endif; ?>
      </tbody></table></div>
  </section>
  <section class="panel">
    <h2>➕ Add holiday</h2>
    <form method="post" class="form"><?= csrf_field() ?><input type="hidden" name="action" value="add"><input type="hidden" name="year" value="<?= $year ?>">
      <div class="field"><label>Date</label><input type="date" name="day" required value="<?= $year ?>-01-01"></div>
      <div class="field"><label>Name</label><input name="name" required maxlength="150" placeholder="e.g. Durga Puja (Saptami)"></div>
      <button class="btn btn--block">Add</button>
    </form>
  </section>
</div>
<?php portal_foot();
