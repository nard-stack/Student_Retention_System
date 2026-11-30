<?php
// ============================================================
//  teacher/intervention.php
// ============================================================
require_once '../config/db.php';
require_once '../config/session.php';
require_role('teacher', '../auth/login.php');

$teacher_id   = (int)$_SESSION['user_id'];
$teacher_name = clean($_SESSION['user_name']);
$success = '';
$error   = '';
$interventionTypes = [
    'written_exam' => 'Written Exam',
    'actual_oral_examination' => 'Actual/Oral Examination',
    'question_answer' => 'Question & Answer (Q&A)',
    'case_study_feasibility_study' => 'Case Study/Feasibility Study',
    'uaqtea_tesda' => 'UAQTEA TESDA',
    'tes' => 'TES',
    'tdp' => 'TDP',
    'merit_scholarship' => 'Merit Scholarship',
    'coco_levy_scholarship' => 'Coco Levy Scholarship',
    'sm_scholarship' => 'SM Scholarship',
    'dost_scholarship' => 'DOST Scholarship',
    'tingog_scholarship' => 'Tingog Scholarship',
    'lgu_scholarship' => 'LGU Scholarship',
    'dswd_scholarship' => 'DSWD Scholarship',
];
$interventionTypeClasses = [
    'written_exam' => 'type-written-exam',
    'actual_oral_examination' => 'type-actual-oral-examination',
    'question_answer' => 'type-question-answer',
    'case_study_feasibility_study' => 'type-case-study-feasibility-study',
    'uaqtea_tesda' => 'type-financial-support',
    'tes' => 'type-financial-support',
    'tdp' => 'type-financial-support',
    'merit_scholarship' => 'type-financial-support',
    'coco_levy_scholarship' => 'type-financial-support',
    'sm_scholarship' => 'type-financial-support',
    'dost_scholarship' => 'type-financial-support',
    'tingog_scholarship' => 'type-financial-support',
    'lgu_scholarship' => 'type-financial-support',
    'dswd_scholarship' => 'type-financial-support',
];

// ── ADD INTERVENTION ─────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add') {
    csrf_verify();
    $student_id       = (int)($_POST['student_id'] ?? 0);
    $interventionType = is_string($_POST['type'] ?? '') ? $_POST['type'] : '';
    $notes            = trim($_POST['notes'] ?? '');

    if ($student_id < 1 || !array_key_exists($interventionType, $interventionTypes) || empty($notes)) {
        $error = "Please select a student, intervention type, and enter notes.";
    } else {
        $pdo->prepare("INSERT INTO interventions (student_id, teacher_id, type, notes) VALUES (?,?,?,?)")
            ->execute([$student_id, $teacher_id, $interventionType, $notes]);
        $success = "Intervention logged successfully.";
    }
}

// ── UPDATE STATUS ────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_status') {
    csrf_verify();
    $int_id    = (int)($_POST['intervention_id'] ?? 0);
    $newStatus = $_POST['status'] ?? '';
    $allowed   = ['open', 'in_progress', 'resolved'];
    if (in_array($newStatus, $allowed, true)) {
        $pdo->prepare("UPDATE interventions SET status = ? WHERE id = ? AND teacher_id = ?")
            ->execute([$newStatus, $int_id, $teacher_id]);
        $success = "Status updated.";
    }
}

// ── FETCH STUDENTS ───────────────────────────────────────────
$all_students = $pdo->query("SELECT s.id, u.fullname, s.risk_score FROM students s JOIN users u ON u.id = s.user_id ORDER BY u.fullname")->fetchAll();

// ── FETCH INTERVENTIONS ──────────────────────────────────────
$interventions = $pdo->prepare("
    SELECT i.id, i.type, i.notes, i.status, i.created_at,
           u.fullname AS student_name, s.risk_score
    FROM interventions i
    JOIN students s ON s.id = i.student_id
    JOIN users u ON u.id = s.user_id
    WHERE i.teacher_id = ?
    ORDER BY i.created_at DESC
");
$interventions->execute([$teacher_id]);
$interventions = $interventions->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Interventions — Instructor</title>
<link href="https://fonts.googleapis.com/css2?family=Sora:wght@400;600;700&family=DM+Sans:wght@300;400;500&display=swap" rel="stylesheet">

<style>
*, *::before, *::after { 
    box-sizing: border-box; 
    margin: 0; 
    padding: 0; 
}
:root {
    --bg: #0d1117; 
    --surface: #161b22; 
    --border: #30363d;
    --accent: #3b82f6; 
    --text: #e6edf3; 
    --muted: #8b949e;
    --danger: #f85149; 
    --warning: #f0883e; 
    --success: #3fb950; 
    --radius: 10px;
}
body { 
    font-family: 'DM Sans',sans-serif; 
    background: var(--bg); 
    color: var(--text); 
    min-height: 100vh; 
}
.header { 
    background: var(--surface); 
    border-bottom: 1px solid var(--border); 
    padding: 0 24px; 
    display: flex; 
    align-items: center; 
    justify-content: space-between; 
    height: 60px; 
    position: sticky; 
    top: 0; 
    z-index: 10; 
}
.header-brand { 
    font-family: 'Sora',sans-serif; 
    font-weight: 700; 
    font-size: 16px; 
}
.header-right { 
    display: flex; 
    align-items: center; 
    gap: 16px; 
    font-size: 14px; 
    color: var(--muted); 
}
.header-right a { 
    color: var(--accent); 
    text-decoration: none; 
    font-weight: 500; 
    font-size: 13px; 
}
.nav { 
    background: var(--surface); 
    border-bottom: 1px solid var(--border); 
    padding: 0 24px; 
    display: flex; 
    gap: 4px; 
}
.nav a { 
    display: block; 
    padding: 12px 16px; 
    font-size: 13px; 
    font-weight: 500; 
    color: var(--muted); 
    text-decoration: none; 
    border-bottom: 2px solid transparent; 
    transition: color .2s, border-color .2s; 
}
.nav a:hover, .nav a.active { 
    color: var(--text); 
    border-bottom-color: var(--accent); 
}
.content { 
    padding: 28px 24px; 
    max-width: 1000px; 
    margin: 0 auto; 
}
.page-title { 
    font-family: 'Sora',sans-serif; 
    font-size: 22px; 
    font-weight: 700; 
    margin-bottom: 24px; 
}
.alert { 
    padding: 12px 16px; 
    border-radius: var(--radius); 
    font-size: 14px; 
    margin-bottom: 20px; 
}
.alert-success { 
    background: rgba(63,185,80,.12); 
    border: 1px solid rgba(63,185,80,.3); 
    color: #86efac; 
}
.alert-danger  { 
    background: rgba(248,81,73,.12);  
    border: 1px solid rgba(248,81,73,.3);  
    color: #fca5a5; 
}
.card { 
    background: var(--surface); 
    border: 1px solid var(--border); 
    border-radius: 12px; 
    padding: 22px; 
    margin-bottom: 24px; 
}
.card-title { 
    font-family: 'Sora',sans-serif; 
    font-size: 15px; 
    font-weight: 600; 
    margin-bottom: 16px; 
    color: var(--accent); 
}
.form-row { 
    display: grid; 
    grid-template-columns: 1fr 1fr 2fr auto; 
    gap: 12px; 
    align-items: end; 
}
.form-group { 
    display: flex; 
    flex-direction: column; 
    gap: 6px; 
}
label { 
    font-size: 11px; 
    text-transform: uppercase; 
    letter-spacing: .5px; 
    color: var(--muted); 
    font-weight: 500; 
}
select, textarea {
    width: 100%; padding: 9px 12px;
    background: var(--bg); border: 1px solid var(--border);
    border-radius: var(--radius); color: var(--text);
    font-family: 'DM Sans',sans-serif; font-size: 13px; outline: none;
    transition: border-color .2s;
}
select:focus, textarea:focus { 
    border-color: var(--accent); 
    box-shadow: 0 0 0 3px rgba(59,130,246,.12); 
}
textarea { 
    resize: vertical; 
    min-height: 70px; 
}
.btn { 
    padding: 9px 18px; 
    border: none; 
    border-radius: var(--radius); 
    font-family: 'Sora',sans-serif; 
    font-size: 13px; 
    font-weight: 600; 
    cursor: pointer; 
    white-space: nowrap; 
}
.btn-primary { 
    background: var(--accent); color: #fff; 
}
.btn-primary:hover { 
    opacity: .9; 
}
.int-item { 
    background: var(--bg); 
    border: 1px solid var(--border); 
    border-radius: 10px; 
    padding: 16px; 
    margin-bottom: 12px; 
}
.int-header { 
    display: flex; 
    align-items: center; 
    justify-content: space-between; 
    margin-bottom: 8px; 
    flex-wrap: wrap; 
    gap: 8px; 
}
.int-name { 
    font-weight: 600; 
    font-size: 14px; 
}
.int-date { 
    font-size: 12px; 
    color: var(--muted); 
}
.int-notes { 
    font-size: 13px; 
    color: var(--muted); 
    line-height: 1.6; 
    margin-bottom: 12px; 
}
.int-footer { 
    display: flex; 
    align-items: center; 
    gap: 10px; 
}
.status-pill { 
    display: inline-block; 
    padding: 3px 10px; 
    border-radius: 20px; 
    font-size: 11px; 
    font-weight: 600; 
    text-transform: uppercase; 
    letter-spacing: .3px; 
}
.status-open { 
    background: rgba(248,81,73,.15);  
    color: #fca5a5; 
    border: 1px solid rgba(248,81,73,.3); 
}
.status-in_progress { 
    background: rgba(240,136,62,.15); 
    color: #fde68a; 
    border: 1px solid rgba(240,136,62,.3); 
}
.status-resolved { 
    background: rgba(63,185,80,.15);  
    color: #86efac; 
    border: 1px solid rgba(63,185,80,.3); 
}
.status-select { 
    padding: 4px 8px; 
    font-size: 12px; 
    border-radius: 6px; 
}
.type-pill { 
    display: inline-block; 
    padding: 3px 10px; 
    border-radius: 20px; 
    font-size: 11px; 
    font-weight: 600; 
    text-transform: uppercase; 
    letter-spacing: .3px; 
}
.type-written-exam { 
    background: rgba(59,130,246,.15); 
    color: #93c5fd; 
    border: 1px solid rgba(59,130,246,.3); 
}
.type-actual-oral-examination {
    background: rgba(168,85,247,.15); 
    color: #c4b5fd; 
    border: 1px solid rgba(168,85,247,.3); 
}
.type-question-answer { 
    background: rgba(20,184,166,.15); 
    color: #5eead4; 
    border: 1px solid rgba(20,184,166,.3); 
}
.type-case-study-feasibility-study { 
    background: rgba(245,158,11,.15); 
    color: #fcd34d; 
    border: 1px solid rgba(245,158,11,.3); 
}
.type-financial-support {
    background: rgba(16,185,129,.15);
    color: #6ee7b7;
    border: 1px solid rgba(16,185,129,.3);
}
.type-unknown { 
    background: rgba(139,148,158,.15); 
    color: #cbd5e1; 
    border: 1px solid rgba(139,148,158,.3); 
}
.sugg-btn {
    background: rgba(255,255,255,0.05); 
    border: 1px solid var(--border);
    border-radius: 4px; 
    padding: 4px 8px; 
    font-size: 11px; color: var(--muted);
    cursor: pointer; 
    transition: all 0.2s;
}
.sugg-btn:hover {
    background: var(--accent); 
    color: #fff; 
    border-color: var(--accent); 
}
@media (max-width: 600px) { 
    .form-row { grid-template-columns: 1fr; } 
}
</style>
</head>

<body>
<div class="header">
    <div class="header-brand">⚠️ Interventions</div>
    <div class="header-right">
        <a href="edit_profile.php">Edit Profile</a>
        👤 <?= $teacher_name ?>
        <a href="../auth/logout.php">Logout</a>
    </div>
</div>

<nav class="nav">
    <a href="dashboard.php">Dashboard</a>
    <a href="intervention.php" class="active">Interventions</a>
    <a href="../office/exit_interview.php">Exit Interview</a>
</nav>

<div class="content">
    <h1 class="page-title">Interventions</h1>

    <?php if ($success): ?><div class="alert alert-success">✅ <?= clean($success) ?></div><?php endif; ?>
    <?php if ($error):   ?><div class="alert alert-danger">⚠️ <?= clean($error) ?></div><?php endif; ?>

    <!-- Log Form -->
    <div class="card">
        <div class="card-title">➕ Log New Intervention</div>
        <form method="POST" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="add">
            <div class="form-row">
                <div class="form-group">
                    <label>Student</label>
                    <select name="student_id" required onchange="handleStudentChange(this)">
                        <option value="">— Select student —</option>
                        <?php foreach ($all_students as $st): ?>
                            <option value="<?= $st['id'] ?>" data-risk="<?= (int)$st['risk_score'] ?>"><?= clean($st['fullname']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Intervention Type</label>
                    <select name="type" required>
                        <option value="">— Select type —</option>
                        <?php foreach ($interventionTypes as $value => $label): ?>
                            <option value="<?= $value ?>" <?= (($_POST['type'] ?? '') === $value) ? 'selected' : '' ?>><?= clean($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Notes / Action Taken</label>
                    <textarea name="notes" id="notesArea" placeholder="Describe the intervention..." required></textarea>
                    <div style="margin-top: 8px; display: flex; flex-wrap: wrap; gap: 6px;">
                        <button type="button" class="sugg-btn" id="aiSuggBtn" style="display:none; border-color:var(--accent); color:var(--accent);" onclick="setNote(this.getAttribute('data-note'))">AI Suggestion</button>
                        <button type="button" class="sugg-btn" onclick="setNote('Conducted counseling session regarding attendance.')">Attendance Counseling</button>
                        <button type="button" class="sugg-btn" onclick="setNote('Referred to peer tutoring for academic support.')">Peer Tutoring</button>
                        <button type="button" class="sugg-btn" onclick="setNote('Notified guardian regarding recent performance.')">Guardian Alert</button>
                        <button type="button" class="sugg-btn" onclick="setNote('Provided remedial study materials.')">Remedial Materials</button>
                        <button type="button" class="sugg-btn" onclick="setNote('Discussed study habits and goal setting.')">Goal Setting</button>
                    </div>
                </div>
                <button type="submit" class="btn btn-primary">Log</button>
            </div>
        </form>
    </div>

    <!-- Intervention List -->
    <div class="card-title" style="margin-bottom:14px;">My Interventions (<?= count($interventions) ?>)</div>

    <?php if (empty($interventions)): ?>
        <p style="color:var(--muted);font-size:14px;">No interventions logged yet.</p>
    <?php else: ?>
        <?php foreach ($interventions as $i): ?>
        <div class="int-item">
            <div class="int-header">
                <span class="int-name">👤 <?= clean($i['student_name']) ?></span>
                <?php
                $type = $i['type'] ?? '';
                $typeLabel = $interventionTypes[$type] ?? clean($type);
                $typeClass = $interventionTypeClasses[$type] ?? 'type-unknown';
                ?>
                <span class="type-pill <?= $typeClass ?>"><?= clean($typeLabel) ?></span>
                <span class="int-date"><?= date('M d, Y h:i A', strtotime($i['created_at'])) ?></span>
            </div>
            <div class="int-notes"><?= nl2br(clean($i['notes'])) ?></div>
            <div class="int-footer">
                <span class="status-pill status-<?= $i['status'] ?>"><?= str_replace('_',' ',$i['status']) ?></span>
                <form method="POST" style="display:flex;align-items:center;gap:8px;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="update_status">
                    <input type="hidden" name="intervention_id" value="<?= $i['id'] ?>">
                    <select name="status" class="status-select" onchange="this.form.submit()">
                        <option value="open"        <?= $i['status']==='open'        ? 'selected':'' ?>>Open</option>
                        <option value="in_progress" <?= $i['status']==='in_progress' ? 'selected':'' ?>>In Progress</option>
                        <option value="resolved"    <?= $i['status']==='resolved'    ? 'selected':'' ?>>Resolved</option>
                    </select>
                </form>
            </div>
        </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<script>
function setNote(txt) {
    const area = document.getElementById('notesArea');
    area.value = txt;
    area.focus();
}

function handleStudentChange(sel) {
    const btn = document.getElementById('aiSuggBtn');
    const opt = sel.options[sel.selectedIndex];
    if (!opt.value) {
        btn.style.display = 'none';
        return;
    }
    const risk = parseInt(opt.dataset.risk || 0);
    let msg = "";
    let label = "";
    if (risk >= 75) {
        msg = "Immediate academic intervention is recommended due to poor performance and attendance concerns.";
        label = "High Risk Suggestion";
    } else if (risk >= 50) {
        msg = "The student requires monitoring and additional academic support to prevent further decline.";
        label = "Moderate Risk Suggestion";
    } else {
        msg = "The student is performing well academically and maintaining consistent attendance.";
        label = "Low Risk Suggestion";
    }
    btn.setAttribute('data-note', msg);
    btn.style.display = 'inline-block';
    btn.textContent = "✨ " + label;
}
</script>
</body>
</html>