<?php
session_start();
include 'db.php';

$message = '';

// ───────────────────────────────────────────
// 1. ADD TEACHER
// ───────────────────────────────────────────
if (isset($_POST['add_teacher'])) {
    $name = trim($_POST['teacher_name']);
    $stmt = $conn->prepare("INSERT INTO teachers (name) VALUES (?)");
    $stmt->bind_param("s", $name);
    $stmt->execute();
    $stmt->close();
    $message = "✅ Teacher added.";
}

// ───────────────────────────────────────────
// 2. ADD SUBJECT
// ───────────────────────────────────────────
if (isset($_POST['add_subject'])) {
    $sub_name = trim($_POST['subject_name']);
    $t_id     = (int)$_POST['teacher_id'];
    $stmt = $conn->prepare("INSERT INTO subjects (subject_name, teacher_id) VALUES (?, ?)");
    $stmt->bind_param("si", $sub_name, $t_id);
    $stmt->execute();
    $stmt->close();
    $message = "✅ Subject added.";
}

// ───────────────────────────────────────────
// 3. ADD SINGLE LECTURE
// ───────────────────────────────────────────
if (isset($_POST['add_lecture'])) {
    $subject_id  = (int)$_POST['subject_id'];
    $topic_name  = trim($_POST['topic_name']);
    $lecture_url = trim($_POST['lecture_url']);
    $pdf_url     = trim($_POST['pdf_url']);
    $json_url    = trim($_POST['json_url']);

    // Duplicate check
    $chk = $conn->prepare("SELECT id FROM lectures WHERE subject_id=? AND topic_name=?");
    $chk->bind_param("is", $subject_id, $topic_name);
    $chk->execute();
    $chk->store_result();

    if ($chk->num_rows > 0) {
        $message = "⚠️ Lecture '$topic_name' already exists for this subject. Skipped.";
    } else {
        $stmt = $conn->prepare("INSERT INTO lectures (subject_id, topic_name, lecture_url, pdf_url, json_url) VALUES (?, ?, ?, ?, ?)");
        $stmt->bind_param("issss", $subject_id, $topic_name, $lecture_url, $pdf_url, $json_url);
        $stmt->execute();
        $stmt->close();
        $message = "✅ Lecture '$topic_name' published.";
    }
    $chk->close();
}

// ───────────────────────────────────────────
// 4. BULK IMPORT (JSON POST from JS fetch)
// ───────────────────────────────────────────
if (isset($_GET['action']) && $_GET['action'] === 'bulk_import') {
    header('Content-Type: application/json');
    $subject_id = (int)($_GET['subject_id'] ?? 0);

    if (!$subject_id) {
        echo json_encode(['error' => 'No subject_id provided']);
        exit;
    }

    $body = file_get_contents('php://input');
    $lectures = json_decode($body, true);

    if (!$lectures || !is_array($lectures)) {
        echo json_encode(['error' => 'Invalid JSON body']);
        exit;
    }

    $inserted  = 0;
    $skipped   = 0;
    $errors    = [];

    $chk  = $conn->prepare("SELECT id FROM lectures WHERE subject_id=? AND topic_name=?");
    $stmt = $conn->prepare("INSERT INTO lectures (subject_id, topic_name, lecture_url, pdf_url, json_url) VALUES (?, ?, ?, ?, ?)");

    foreach ($lectures as $lec) {
        $topic = trim($lec['title']   ?? '');
        $video = trim($lec['webmUrl'] ?? '');
        $pdf   = trim($lec['pdfUrl']  ?? '');
        $json  = trim($lec['jsonUrl'] ?? '');

        if (!$topic || !$video) { $skipped++; continue; }

        // Duplicate check
        $chk->bind_param("is", $subject_id, $topic);
        $chk->execute();
        $chk->store_result();
        if ($chk->num_rows > 0) { $skipped++; continue; }

        $stmt->bind_param("issss", $subject_id, $topic, $video, $pdf, $json);
        if ($stmt->execute()) {
            $inserted++;
        } else {
            $errors[] = $topic;
        }
    }

    $chk->close();
    $stmt->close();

    echo json_encode([
        'inserted' => $inserted,
        'skipped'  => $skipped,
        'errors'   => $errors,
    ]);
    exit;
}

// ───────────────────────────────────────────
// 5. DELETE LECTURE
// ───────────────────────────────────────────
if (isset($_GET['delete_id'])) {
    $del_id = (int)$_GET['delete_id'];
    $conn->query("DELETE FROM lectures WHERE id = $del_id");
    header("Location: index.php?msg=deleted");
    exit();
}

// Flash message from redirect
if (isset($_GET['msg']) && $_GET['msg'] === 'deleted') {
    $message = "🗑️ Lecture deleted.";
}

// ───────────────────────────────────────────
// 6. FETCH DATA FOR UI
// ───────────────────────────────────────────
$teachers          = $conn->query("SELECT * FROM teachers ORDER BY name ASC");
$subjects_dropdown = $conn->query("SELECT s.id, s.subject_name, t.name as teacher_name FROM subjects s JOIN teachers t ON s.teacher_id = t.id ORDER BY s.subject_name ASC");
$lectures_result   = $conn->query("SELECT l.*, s.subject_name, t.name as teacher_name FROM lectures l JOIN subjects s ON l.subject_id = s.id JOIN teachers t ON s.teacher_id = t.id ORDER BY l.id ASC");

// Build subjects array for JS (bulk import subject selector)
$subjects_for_js = [];
$subjects_dropdown->data_seek(0);
while ($s = $subjects_dropdown->fetch_assoc()) {
    $subjects_for_js[] = ['id' => $s['id'], 'name' => $s['subject_name'] . ' (' . $s['teacher_name'] . ')'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Lecture Admin Panel</title>
<style>
* { box-sizing: border-box; }
body { font-family: 'Segoe UI', Arial, sans-serif; background: #f0f2f5; margin: 0; padding: 20px; color: #333; }
.container { max-width: 1200px; margin: auto; }
.grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 20px; }
.card { background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); margin-bottom: 20px; }
h2 { margin-top: 0; color: #1a73e8; }
h3 { margin-top: 0; color: #1a73e8; border-bottom: 1px solid #eee; padding-bottom: 10px; }
input, select, textarea { width: 100%; padding: 10px; margin: 8px 0; border: 1px solid #ddd; border-radius: 4px; font-size: 14px; }
textarea { resize: vertical; font-family: monospace; font-size: 12px; }
button { width: 100%; padding: 12px; border: none; border-radius: 4px; cursor: pointer; font-weight: bold; transition: 0.2s; font-size: 14px; }
button:hover { opacity: 0.88; }
.btn-blue  { background: #1a73e8; color: white; }
.btn-green { background: #28a745; color: white; }
.btn-orange{ background: #fd7e14; color: white; }
.btn-purple{ background: #6f42c1; color: white; }
.extract-box { background: #fff3cd; border: 1px solid #ffeeba; padding: 15px; border-radius: 5px; margin-bottom: 15px; }
.bulk-box { background: #e8f5e9; border: 1px solid #c8e6c9; padding: 15px; border-radius: 5px; margin-bottom: 15px; }
.message { padding: 12px 16px; border-radius: 6px; margin-bottom: 20px; font-weight: bold;
           background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
table { width: 100%; border-collapse: collapse; background: white; border-radius: 8px; overflow: hidden; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
th, td { padding: 12px 15px; text-align: left; border-bottom: 1px solid #eee; font-size: 13px; }
th { background: #f8f9fa; font-size: 12px; text-transform: uppercase; color: #555; }
.badge { text-decoration: none; padding: 4px 9px; border-radius: 4px; font-size: 11px; color: white; margin-right: 4px; display: inline-block; }
.bg-red   { background: #dc3545; }
.bg-blue  { background: #007bff; }
.bg-dark  { background: #343a40; }
.bg-open  { background: #28a745; }
.tabs { display: flex; gap: 5px; margin-bottom: 20px; }
.tab-btn { flex: 1; padding: 10px; border: 2px solid #ddd; background: white; border-radius: 6px; cursor: pointer; font-weight: bold; color: #555; }
.tab-btn.active { border-color: #1a73e8; color: #1a73e8; background: #e8f0fe; }
.tab-pane { display: none; }
.tab-pane.active { display: block; }
#bulk_log { background: #1e1e1e; color: #00ff88; padding: 12px; border-radius: 6px; font-family: monospace; font-size: 13px; min-height: 60px; margin-top: 10px; white-space: pre-wrap; }
.step-label { font-size: 11px; color: #888; font-weight: bold; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 4px; }
</style>
</head>
<body>
<div class="container">
<h2>📚 Lecture Management System</h2>

<?php if ($message): ?>
<div class="message"><?= $message ?></div>
<?php endif; ?>

<!-- ── TABS ── -->
<div class="tabs">
    <button class="tab-btn active" onclick="switchTab('tab_add')">➕ Add Content</button>
    <button class="tab-btn" onclick="switchTab('tab_bulk')">📦 Bulk Import from Unacademy</button>
    <button class="tab-btn" onclick="switchTab('tab_list')">📋 All Lectures</button>
</div>

<!-- ═══════════════════════════════════════ -->
<!--  TAB 1 — ADD CONTENT                   -->
<!-- ═══════════════════════════════════════ -->
<div id="tab_add" class="tab-pane active">

<div class="grid">
<!-- Add Teacher -->
<div class="card">
    <h3>1. Add Teacher</h3>
    <form method="POST">
        <input type="text" name="teacher_name" placeholder="Teacher Name" required>
        <button type="submit" name="add_teacher" class="btn-blue">Save Teacher</button>
    </form>
</div>

<!-- Add Subject -->
<div class="card">
    <h3>2. Add Subject</h3>
    <form method="POST">
        <input type="text" name="subject_name" placeholder="Subject (e.g. Data Structures)" required>
        <select name="teacher_id" required>
            <option value="">-- Assign Teacher --</option>
            <?php $teachers->data_seek(0); while($t = $teachers->fetch_assoc()): ?>
            <option value="<?= $t['id'] ?>"><?= htmlspecialchars($t['name']) ?></option>
            <?php endwhile; ?>
        </select>
        <button type="submit" name="add_subject" class="btn-blue">Save Subject</button>
    </form>
</div>
</div>

<!-- Add Single Lecture -->
<div class="card">
    <h3>3. Add Single Lecture</h3>

    <div class="extract-box">
        <strong>🔗 URL Auto-Extractor:</strong>
        <input type="text" id="raw_url" placeholder="Paste player URL here (e.g. tradeedify.in/ua/player/player.html?video=...)" oninput="extractLinks()">
        <small>Fills Video, PDF, and JSON fields automatically.</small>
    </div>

    <form method="POST">
        <div style="display:grid; grid-template-columns:1fr 1fr; gap:15px;">
            <div>
                <div class="step-label">Subject</div>
                <?php $subjects_dropdown->data_seek(0); ?>
                <select name="subject_id" required>
                    <option value="">-- Select Subject --</option>
                    <?php while($s = $subjects_dropdown->fetch_assoc()): ?>
                    <option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['subject_name']) ?> (<?= htmlspecialchars($s['teacher_name']) ?>)</option>
                    <?php endwhile; ?>
                </select>
            </div>
            <div>
                <div class="step-label">Topic Name</div>
                <input type="text" name="topic_name" placeholder="e.g. Arrays - Part I" required>
            </div>
        </div>
        <div style="display:grid; grid-template-columns:1fr 1fr 1fr; gap:15px;">
            <div>
                <div class="step-label">Video URL (.webm)</div>
                <input type="url" name="lecture_url" id="f_video" placeholder="https://uamedia.uacdn.net/.../output.webm" required>
            </div>
            <div>
                <div class="step-label">PDF URL</div>
                <input type="url" name="pdf_url" id="f_pdf" placeholder="https://player.uacdn.net/slides_pdf/..." required>
            </div>
            <div>
                <div class="step-label">JSON URL</div>
                <input type="url" name="json_url" id="f_json" placeholder="https://uamedia.uacdn.net/.../data.json" required>
            </div>
        </div>
        <button type="submit" name="add_lecture" class="btn-green">📌 Publish Lecture</button>
    </form>
</div>

</div><!-- /tab_add -->


<!-- ═══════════════════════════════════════ -->
<!--  TAB 2 — BULK IMPORT                   -->
<!-- ═══════════════════════════════════════ -->
<div id="tab_bulk" class="tab-pane">
<div class="card">
    <h3>📦 Bulk Import from Unacademy Course Page</h3>

    <div class="bulk-box">
        <strong>Step 1 — Go to the Unacademy course Notes tab.</strong><br>
        Open DevTools → Console and paste this script to extract all lectures:
        <textarea rows="6" readonly onclick="this.select()" id="extract_script"></textarea>
        <button class="btn-blue" style="width:auto;padding:8px 16px;" onclick="copyScript()">📋 Copy Script</button>
    </div>

    <div class="bulk-box" style="background:#e3f2fd; border-color:#90caf9;">
        <strong>Step 2 — Select the target subject here:</strong><br>
        <select id="bulk_subject_id" style="margin-top:8px;">
            <option value="">-- Select Subject --</option>
            <?php foreach($subjects_for_js as $s): ?>
            <option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['name']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>

    <div class="bulk-box" style="background:#fce4ec; border-color:#f48fb1;">
        <strong>Step 3 — Paste the extracted JSON here and click Import:</strong><br>
        <textarea id="bulk_json" rows="8" placeholder='Paste the JSON array here... e.g. [{"title":"Introduction","webmUrl":"...","pdfUrl":"...","jsonUrl":"..."}]'></textarea>
        <button class="btn-orange" onclick="runBulkImport()">🚀 Import All Lectures</button>
    </div>

    <div id="bulk_log">Waiting for import...</div>
</div>
</div><!-- /tab_bulk -->


<!-- ═══════════════════════════════════════ -->
<!--  TAB 3 — ALL LECTURES                  -->
<!-- ═══════════════════════════════════════ -->
<div id="tab_list" class="tab-pane">
<div class="card" style="padding:10px 20px;">
<h3>📋 Published Lectures (<?= $lectures_result->num_rows ?>)</h3>
<input type="text" id="search_input" placeholder="🔍 Search by topic or subject..." oninput="filterTable()" style="margin-bottom:10px;">
</div>
<table id="lectures_table">
<thead>
<tr>
    <th>#</th>
    <th>Subject</th>
    <th>Teacher</th>
    <th>Topic</th>
    <th>Links</th>
    <th>Action</th>
</tr>
</thead>
<tbody>
<?php if ($lectures_result->num_rows > 0): $i = 1; ?>
<?php while($row = $lectures_result->fetch_assoc()): ?>
<tr>
    <td><?= $i++ ?></td>
    <td><strong><?= htmlspecialchars($row['subject_name']) ?></strong></td>
    <td><?= htmlspecialchars($row['teacher_name']) ?></td>
    <td><?= htmlspecialchars($row['topic_name']) ?></td>
    <td>
        <a href="<?= htmlspecialchars($row['lecture_url']) ?>" target="_blank" class="badge bg-red">▶ Video</a>
        <a href="<?= htmlspecialchars($row['pdf_url']) ?>" target="_blank" class="badge bg-blue">📄 PDF</a>
        <a href="<?= htmlspecialchars($row['json_url']) ?>" target="_blank" class="badge bg-dark">{ } JSON</a>
        <a href="player.html?video=<?= urlencode($row['lecture_url']) ?>&pdf=<?= urlencode($row['pdf_url']) ?>&lecture_id=<?= $row['id'] ?>"
           target="_blank" class="badge bg-open">▶ Open</a>
    </td>
    <td>
        <a href="index.php?delete_id=<?= $row['id'] ?>" style="color:red; font-size:12px;"
           onclick="return confirm('Delete \'<?= addslashes($row['topic_name']) ?>\'?')">🗑 Delete</a>
    </td>
</tr>
<?php endwhile; ?>
<?php else: ?>
<tr><td colspan="6" style="text-align:center; color:#888;">No lectures found.</td></tr>
<?php endif; ?>
</tbody>
</table>
</div><!-- /tab_list -->

</div><!-- /container -->

<script>
// ── TAB SWITCHING ──────────────────────────
function switchTab(id) {
    document.querySelectorAll('.tab-pane').forEach(p => p.classList.remove('active'));
    document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
    document.getElementById(id).classList.add('active');
    event.target.classList.add('active');
}

// ── URL EXTRACTOR (single lecture) ─────────
function extractLinks() {
    const raw = document.getElementById('raw_url').value.trim();
    if (!raw) return;
    try {
        const url = new URL(raw);
        const p   = new URLSearchParams(url.search);

        let video = p.get('video') || p.get('playurl') || '';
        let pdf   = p.get('pdf')   || '';
        let json  = video ? video.replace('output.webm', 'data.json') : '';

        if (video) document.getElementById('f_video').value = decodeURIComponent(video);
        if (pdf)   document.getElementById('f_pdf').value   = decodeURIComponent(pdf);
        if (json)  document.getElementById('f_json').value  = json;
    } catch(e) {}
}

// ── BULK IMPORT EXTRACT SCRIPT ─────────────
const extractScript = `
const results = [];

document.querySelectorAll('.content-item[onclick]').forEach(el => {
  const onclick = el.getAttribute('onclick');
  const title   = el.querySelector('.ci-title')?.innerText?.trim() || 'Unknown';

  const pdfMatch   = onclick.match(/'(https[^']*slides_pdf[^']*)'/);
  const videoMatch = onclick.match(/'(https[^']*uid%3D[^']*)'/);

  const pdfUrl   = pdfMatch   ? decodeURIComponent(pdfMatch[1])   : '';
  const videoUrl = videoMatch ? decodeURIComponent(videoMatch[1]) : '';

  let lessonId = (videoUrl.match(/uid=([^&]+)/) || [])[1] || '';
  if (!lessonId && pdfUrl) {
    lessonId = (pdfUrl.match(/slides_pdf\\/([^\\/]+)\\//) || [])[1] || '';
  }

  const webmUrl = lessonId ? \`https://uamedia.uacdn.net/lesson-raw/\${lessonId}/output.webm\` : '';
  const jsonUrl = lessonId ? \`https://uamedia.uacdn.net/lesson-raw/\${lessonId}/data.json\`   : '';

  results.push({ title, pdfUrl, webmUrl, jsonUrl });
});

const seen = new Set();
const deduped = results.filter(r => {
  if (!r.webmUrl || seen.has(r.webmUrl)) return false;
  seen.add(r.webmUrl);
  return true;
});

const titleCount = {};
const final = deduped.map(item => {
  titleCount[item.title] = (titleCount[item.title] || 0) + 1;
  if (titleCount[item.title] > 1) {
    return { ...item, title: \`\${item.title} (\${titleCount[item.title]})\` };
  }
  return item;
});

const blob = new Blob([JSON.stringify(final, null, 2)], { type: 'application/json' });
const a = document.createElement('a');
a.href = URL.createObjectURL(blob);
a.download = 'lectures.json';
a.click();
URL.revokeObjectURL(a.href);

console.log(\`✅ \${final.length} lectures downloaded as lectures.json\`);
console.table(final);
`.trim();

document.getElementById('extract_script').value = extractScript;

function copyScript() {
    navigator.clipboard.writeText(extractScript)
        .then(() => alert('✅ Script copied! Paste it in the Unacademy console.'))
        .catch(() => { document.getElementById('extract_script').select(); document.execCommand('copy'); });
}

// ── BULK IMPORT ────────────────────────────
async function runBulkImport() {
    const subjectId = document.getElementById('bulk_subject_id').value;
    const jsonText  = document.getElementById('bulk_json').value.trim();
    const log       = document.getElementById('bulk_log');

    if (!subjectId) { log.textContent = '❌ Please select a subject first.'; return; }
    if (!jsonText)  { log.textContent = '❌ Please paste the extracted JSON.'; return; }

    let lectures;
    try {
        lectures = JSON.parse(jsonText);
        if (!Array.isArray(lectures)) throw new Error('Not an array');
    } catch(e) {
        log.textContent = '❌ Invalid JSON. Please paste the exact output from the console script.';
        return;
    }

    log.textContent = `⏳ Importing ${lectures.length} lectures into subject #${subjectId}...`;

    try {
        const res  = await fetch(`index.php?action=bulk_import&subject_id=${subjectId}`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(lectures)
        });
        const data = await res.json();

        log.textContent =
            `✅ Done!\n` +
            `   Inserted : ${data.inserted}\n` +
            `   Skipped  : ${data.skipped} (duplicates or empty)\n` +
            (data.errors.length ? `   Errors   : ${data.errors.join(', ')}\n` : '') +
            `\nRefresh the "All Lectures" tab to see them.`;

    } catch(e) {
        log.textContent = '❌ Server error: ' + e.message;
    }
}

// ── TABLE SEARCH ───────────────────────────
function filterTable() {
    const q   = document.getElementById('search_input').value.toLowerCase();
    const rows = document.querySelectorAll('#lectures_table tbody tr');
    rows.forEach(row => {
        row.style.display = row.textContent.toLowerCase().includes(q) ? '' : 'none';
    });
}
</script>
</body>
</html>