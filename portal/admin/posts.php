<?php
/* Admin: blog posts (for Google ranking) */
require dirname(__DIR__) . '/lib/app.php';
$me = require_login('admin');

if (($_GET['api'] ?? '') === 'draft') {
    check_csrf();
    $in = json_decode((string) file_get_contents('php://input'), true) ?: [];
    $topic = trim((string) ($in['topic'] ?? ''));
    if ($topic === '') json_out(['error' => 'Enter a topic or keyword first.'], 422);
    try { json_out(ai_draft_post(mb_substr($topic, 0, 300))); } catch (Throwable $ex) { json_out(['error' => $ex->getMessage()], 500); }
}

$editId = (int) ($_GET['id'] ?? 0);
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $act = $_POST['action'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);
    if ($act === 'delete') {
        q('DELETE FROM posts WHERE id = ?', [$id]);
        flash('Post deleted.');
        redirect('portal/admin/posts.php');
    }
    $title = trim((string) ($_POST['title'] ?? ''));
    $slug = slugify((string) ($_POST['slug'] ?? '') ?: $title);
    $body = trim((string) ($_POST['body'] ?? ''));
    $status = ($_POST['status'] ?? '') === 'published' ? 'published' : 'draft';
    if ($title === '' || $body === '') $error = 'Title and article text are required.';
    elseif ((int) q('SELECT COUNT(*) FROM posts WHERE slug = ? AND id <> ?', [$slug, $id])->fetchColumn()) $error = 'Another post already uses this web address (slug). Change it a little.';
    else {
        $vals = [$slug, mb_substr($title, 0, 200), trim((string) ($_POST['excerpt'] ?? '')), $body, mb_substr(trim((string) ($_POST['meta_description'] ?? '')), 0, 300), $status];
        if ($id) {
            $old = q('SELECT status, published_at FROM posts WHERE id = ?', [$id])->fetch();
            $pub = $status === 'published' ? ($old['published_at'] ?: now()) : $old['published_at'];
            q('UPDATE posts SET slug=?, title=?, excerpt=?, body=?, meta_description=?, status=?, published_at=?, updated_at=? WHERE id=?', [...$vals, $pub, now(), $id]);
        } else {
            q('INSERT INTO posts (slug, title, excerpt, body, meta_description, status, published_at, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?)', [...$vals, $status === 'published' ? now() : null, now(), now()]);
            $id = (int) db()->lastInsertId();
        }
        flash($status === 'published' ? 'Published! It is live on your blog.' : 'Saved as draft.');
        redirect('portal/admin/posts.php?id=' . $id);
    }
    $editId = $id;
}

$posts = q('SELECT id, slug, title, status, published_at, updated_at FROM posts ORDER BY COALESCE(published_at, updated_at) DESC')->fetchAll();
$edit = $editId ? (q('SELECT * FROM posts WHERE id = ?', [$editId])->fetch() ?: []) : [];
$new = isset($_GET['new']) || $edit || $error;
$v = fn($f) => e($_POST[$f] ?? ($edit[$f] ?? ''));

portal_head('Blog', $me, 'posts');
?>
<div class="page-title"><div><h1>Blog posts</h1><p>Regular, helpful articles help your website rank on Google.</p></div>
  <div style="display:flex;gap:8px;flex-wrap:wrap"><a class="btn btn--plain" href="<?= e(site_url('blog.php')) ?>" target="_blank">View blog ↗</a><a class="btn" href="?new=1">➕ New post</a></div></div>
<?php if ($error): ?><div class="alert alert--err"><?= e($error) ?></div><?php endif; ?>

<?php if ($new): ?>
<div class="cols-21">
  <section class="panel">
    <h2><?= $edit ? 'Edit post' : 'New post' ?><?php if (($edit['status'] ?? '') === 'published'): ?> <a class="link-arrow" style="font-size:14px" target="_blank" href="<?= e(post_url($edit['slug'])) ?>">open ↗</a><?php endif; ?></h2>
    <form method="post" class="form" id="postForm">
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) ($edit['id'] ?? 0) ?>">
      <div class="field"><label>Title * <small style="display:inline">(best under 65 characters, include the keyword)</small></label><input name="title" id="f_title" required maxlength="200" value="<?= $v('title') ?>"></div>
      <div class="field"><label>Web address (slug)</label><input name="slug" id="f_slug" value="<?= $v('slug') ?>" placeholder="created from the title if empty"></div>
      <div class="field"><label>Google description (meta) <small style="display:inline">— shown under the title in Google, max ~155 characters</small></label><input name="meta_description" id="f_meta" maxlength="300" value="<?= $v('meta_description') ?>"></div>
      <div class="field"><label>Short summary (shown on the blog list)</label><textarea name="excerpt" id="f_excerpt" style="min-height:70px"><?= $v('excerpt') ?></textarea></div>
      <div class="field"><label>Article *</label><textarea name="body" id="f_body" required style="min-height:420px;font-family:ui-monospace,Menlo,monospace;font-size:14px"><?= $v('body') ?></textarea>
        <small>Formatting: <b>## Heading</b> · <b>### Sub-heading</b> · <b>- bullet</b> · <b>1. step</b> · <b>**bold**</b> · <b>[link text](https://…)</b> · leave an empty line between paragraphs.</small></div>
      <div style="display:flex;gap:10px;flex-wrap:wrap">
        <button class="btn btn--ok" name="status" value="published">Publish</button>
        <button class="btn btn--plain" name="status" value="draft">Save draft</button>
        <?php if ($edit): ?><button class="btn btn--no" name="action" value="delete" formnovalidate onclick="return confirm('Delete this post permanently?')">Delete</button><?php endif; ?>
      </div>
    </form>
  </section>
  <section class="panel">
    <h2>✨ Write with AI</h2>
    <p class="muted" style="font-size:14px">Give a topic or keyword. AI writes a first draft into the form. Always read and edit it before publishing: add your own experience and check every fact.</p>
    <div class="field"><textarea id="topic" style="min-height:90px" placeholder="e.g. website design cost factors for small business in Kolkata"></textarea></div>
    <button class="btn btn--block" id="draftBtn" type="button" <?= cfg('ai_api_key') ? '' : 'disabled title="Add ai_api_key in config.php"' ?>>Draft article</button>
    <h2 style="margin-top:26px">SEO tips</h2>
    <ul class="checklist" style="margin:0;font-size:14px">
      <li>✔ One clear topic per post, keyword in the title</li>
      <li>✔ 700+ words that genuinely help the reader</li>
      <li>✔ Use ## headings to organise sections</li>
      <li>✔ Link to your Services or Contact page</li>
      <li>✔ Post regularly, e.g. 1–2 per week</li>
    </ul>
  </section>
</div>
<script>
document.getElementById('draftBtn').onclick = function () {
  var b = this, topic = document.getElementById('topic').value.trim();
  if (!topic) return alert('Enter a topic first.');
  if (document.getElementById('f_body').value.trim() && !confirm('Replace the current text with an AI draft?')) return;
  b.disabled = true; b.textContent = 'Writing… (30-60 seconds)';
  fetch(<?= json_encode(site_url('portal/admin/posts.php?api=draft')) ?>, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': <?= json_encode(csrf_token()) ?> }, body: JSON.stringify({ topic: topic }) })
    .then(function (r) { return r.json(); })
    .then(function (d) {
      if (d.error) throw new Error(d.error);
      document.getElementById('f_title').value = d.title; document.getElementById('f_meta').value = d.meta_description;
      document.getElementById('f_excerpt').value = d.excerpt; document.getElementById('f_body').value = d.body; document.getElementById('f_slug').value = '';
    }).catch(function (e) { alert(e.message); }).finally(function () { b.disabled = false; b.textContent = 'Draft article'; });
};
</script>
<?php endif; ?>

<section class="panel">
  <h2>All posts <small><?= count($posts) ?></small></h2>
  <div class="tbl-wrap"><table class="tbl">
    <thead><tr><th>Title</th><th>Status</th><th>Published</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($posts as $p): ?>
      <tr><td><b><?= e($p['title']) ?></b><div class="muted">/blog/<?= e($p['slug']) ?></div></td><td><?= badge($p['status']) ?></td><td class="muted"><?= e(fmt_d($p['published_at'])) ?></td>
        <td style="white-space:nowrap"><a class="btn btn--xs btn--plain" href="?id=<?= (int) $p['id'] ?>">Edit</a><?php if ($p['status'] === 'published'): ?> <a class="btn btn--xs btn--plain" target="_blank" href="<?= e(post_url($p['slug'])) ?>">View ↗</a><?php endif; ?></td></tr>
    <?php endforeach; if (!$posts): ?><tr><td colspan="4" class="empty">No posts yet.</td></tr><?php endif; ?>
    </tbody></table></div>
</section>
<?php portal_foot();
