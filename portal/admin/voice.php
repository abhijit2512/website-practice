<?php
/* Admin: voice assistant — speak (Bengali/Hindi/English), AI prepares task updates, admin confirms */
require dirname(__DIR__) . '/lib/app.php';
$me = require_login('admin');

$api = $_GET['api'] ?? '';
if ($api !== '') {
    check_csrf();
    $in = json_decode((string) file_get_contents('php://input'), true) ?: [];
    try {
        if ($api === 'parse') {
            $text = trim((string) ($in['text'] ?? ''));
            if (mb_strlen($text) < 3) json_out(['error' => 'Please say or type what was done.'], 422);
            $res = ai_parse_tasks(mb_substr($text, 0, 4000));
            q('INSERT INTO voice_logs (admin_id, transcript, result, applied, created_at) VALUES (?,?,?,0,?)', [$me['id'], $text, json_encode($res, JSON_UNESCAPED_UNICODE), now()]);
            json_out($res);
        }
        if ($api === 'apply') {
            $clean = validate_task_actions(['actions' => $in['actions'] ?? []]);
            $n = apply_task_actions($clean['actions'], (int) $me['id']);
            q('UPDATE voice_logs SET applied = ? WHERE id = (SELECT id FROM (SELECT MAX(id) AS id FROM voice_logs WHERE admin_id = ?) x)', [$n, $me['id']]);
            json_out(['saved' => $n]);
        }
        json_out(['error' => 'Unknown request'], 404);
    } catch (Throwable $ex) {
        json_out(['error' => $ex->getMessage()], 500);
    }
}

$aiReady = (string) cfg('ai_api_key', '') !== '';
$recent = q("SELECT t.title, t.status, t.updated_at, u.name FROM tasks t JOIN users u ON u.id = t.user_id WHERE t.source = 'voice' OR t.updated_at >= ? ORDER BY t.updated_at DESC LIMIT 12", [today() . ' 00:00:00'])->fetchAll();

portal_head('Voice Assistant', $me, 'voice');
?>
<div class="page-title"><div><h1>🎙️ Voice Assistant</h1><p>Tell the system what your team did today. Speak in Bengali, Hindi or English.</p></div></div>
<?php if (!$aiReady): ?><div class="alert alert--info">AI key is not added yet. Add <b>ai_api_key</b> in portal/config.php to switch on the assistant (see PORTAL-SETUP.txt).</div><?php endif; ?>

<div class="cols-21">
  <div>
    <section class="panel">
      <div style="display:flex;justify-content:center;gap:10px;flex-wrap:wrap;margin-bottom:6px">
        <select id="lang" class="inline-select" aria-label="Speaking language">
          <option value="bn-IN">বাংলা (Bengali)</option><option value="hi-IN">हिन्दी (Hindi)</option><option value="en-IN">English (India)</option>
        </select>
      </div>
      <button class="mic" id="mic" type="button" aria-label="Start speaking"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><rect x="9" y="2" width="6" height="12" rx="3"/><path d="M5 11a7 7 0 0 0 14 0M12 18v4M8 22h8"/></svg></button>
      <p class="mic-status" id="micStatus">Tap the mic and speak. Tap again to stop.</p>
      <div class="field"><label for="text">What you said (you can also type or correct it)</label>
        <textarea id="text" placeholder="উদাহরণ: রাহুল আজকে ক্লায়েন্টের ওয়েবসাইটের হোমপেজ শেষ করেছে। প্রিয়া দুটো ব্লগ লিখবে, শুক্রবারের মধ্যে। SEO রিপোর্টটা এখনো পেন্ডিং।"></textarea></div>
      <button class="btn btn--block" id="parse" type="button" <?= $aiReady ? '' : 'disabled' ?>>✨ Understand &amp; prepare updates</button>
    </section>

    <section class="panel" id="review" hidden>
      <h2>Check before saving</h2>
      <p class="muted" id="summary" style="margin-bottom:14px"></p>
      <div id="questions"></div>
      <div class="actions-list" id="actions"></div>
      <div style="display:flex;gap:10px;margin-top:16px;flex-wrap:wrap">
        <button class="btn btn--ok" id="apply" type="button">✔ Save selected</button>
        <button class="btn btn--plain" id="cancel" type="button">Discard</button>
      </div>
    </section>
  </div>
  <section class="panel">
    <h2>Updated today</h2>
    <ul class="list-plain">
    <?php foreach ($recent as $r): ?>
      <li><span><b><?= e($r['name']) ?></b> · <?= e($r['title']) ?></span><?= badge($r['status']) ?></li>
    <?php endforeach; if (!$recent): ?><li><span class="muted">No updates yet today.</span></li><?php endif; ?>
    </ul>
    <p class="form-note" style="margin-top:14px">Nothing is saved until you press <b>Save selected</b>.</p>
  </section>
</div>

<script>
(function () {
  var CSRF = <?= json_encode(csrf_token()) ?>, API = <?= json_encode(site_url('portal/admin/voice.php?api=')) ?>;
  var mic = document.getElementById('mic'), status = document.getElementById('micStatus'), text = document.getElementById('text');
  var lang = document.getElementById('lang'), parseBtn = document.getElementById('parse'), review = document.getElementById('review');
  var list = document.getElementById('actions'), current = [];
  try { lang.value = localStorage.getItem('dt_voice_lang') || 'bn-IN'; } catch (e) {}
  lang.onchange = function () { try { localStorage.setItem('dt_voice_lang', lang.value); } catch (e) {} };

  var SR = window.SpeechRecognition || window.webkitSpeechRecognition, rec = null, on = false, base = '';
  if (!SR) { status.textContent = 'Voice typing needs Google Chrome (or Edge). You can still type below.'; mic.disabled = true; mic.style.opacity = .4; }
  mic.onclick = function () {
    if (!SR) return;
    if (on) { rec.stop(); return; }
    rec = new SR(); rec.lang = lang.value; rec.continuous = true; rec.interimResults = true;
    base = text.value ? text.value.trim() + ' ' : '';
    rec.onresult = function (ev) {
      var fin = '', tmp = '';
      for (var i = 0; i < ev.results.length; i++) { (ev.results[i].isFinal ? (fin += ev.results[i][0].transcript + ' ') : (tmp += ev.results[i][0].transcript)); }
      text.value = base + fin + tmp;
    };
    rec.onerror = function (ev) { status.textContent = ev.error === 'not-allowed' ? 'Please allow microphone access in your browser.' : 'Mic error: ' + ev.error; };
    rec.onend = function () { on = false; mic.classList.remove('rec'); if (status.textContent.indexOf('error') < 0 && status.textContent.indexOf('allow') < 0) status.textContent = 'Stopped. Check the text, then press Understand.'; };
    rec.start(); on = true; mic.classList.add('rec'); status.textContent = 'Listening… speak now';
  };

  function post(api, body) {
    return fetch(API + api, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF }, body: JSON.stringify(body) })
      .then(function (r) { return r.json().then(function (j) { if (!r.ok || j.error) throw new Error(j.error || 'Request failed'); return j; }); });
  }
  function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : s; return d.innerHTML; }
  var label = { pending: 'Pending', in_progress: 'In progress', done: 'Done' };

  parseBtn.onclick = function () {
    if (on) rec.stop();
    parseBtn.disabled = true; parseBtn.textContent = 'Thinking…';
    post('parse', { text: text.value }).then(function (res) {
      current = res.actions || [];
      document.getElementById('summary').textContent = res.summary || '';
      document.getElementById('questions').innerHTML = (res.questions || []).map(function (q) { return '<div class="alert alert--info">❓ ' + esc(q) + '</div>'; }).join('');
      list.innerHTML = current.length ? current.map(function (a, i) {
        var head = a.type === 'add_task' ? '<span class="tag-new">NEW TASK</span> · ' + esc(a.employee) : '<span class="tag-upd">UPDATE</span> · ' + esc(a.employee);
        var body = a.type === 'add_task'
          ? esc(a.title) + (a.due_date ? ' — due ' + esc(a.due_date) : '') + ' → <b>' + label[a.status] + '</b>'
          : esc(a.title) + ': ' + label[a.from] + ' → <b>' + label[a.status] + '</b>';
        return '<label class="action-item"><input type="checkbox" checked data-i="' + i + '"><div><div class="m">' + head + '</div><div class="t">' + body + '</div></div></label>';
      }).join('') : '<p class="empty">No clear task updates found. Try naming the employee and the work.</p>';
      document.getElementById('apply').disabled = !current.length;
      review.hidden = false; review.scrollIntoView({ behavior: 'smooth' });
    }).catch(function (e) { alert(e.message); }).finally(function () { parseBtn.disabled = false; parseBtn.textContent = '✨ Understand & prepare updates'; });
  };
  document.getElementById('apply').onclick = function () {
    var chosen = [].filter.call(list.querySelectorAll('input:checked'), Boolean).map(function (c) { return current[+c.dataset.i]; });
    if (!chosen.length) return alert('Nothing selected.');
    this.disabled = true;
    post('apply', { actions: chosen }).then(function (r) { alert(r.saved + ' update(s) saved. Employees can see them now.'); location.reload(); })
      .catch(function (e) { alert(e.message); this.disabled = false; }.bind(this));
  };
  document.getElementById('cancel').onclick = function () { review.hidden = true; current = []; };
})();
</script>
<?php portal_foot();
