<?php
// ============================================================
//  office/exit_interview.php
// ============================================================
require_once '../config/db.php';
require_once '../config/session.php';
require_any_role(['teacher', 'guidance', 'sao'], '../auth/login.php');

$user_id = (int)$_SESSION['user_id'];
$user_role = $_SESSION['user_role'];
$user_name = clean($_SESSION['user_name']);
$roleLabels = [
    'teacher' => 'Class Adviser',
];
$reasons = [
    'graduation' => 'Graduation',
    'transfer' => 'Transfer to another school',
    'employment' => 'Employment or livelihood',
    'financial' => 'Financial difficulty',
    'family' => 'Family or personal concern',
    'health' => 'Health concern',
    'academic' => 'Academic concern',
    'other' => 'Other',
];
$outcomes = [
    'completed' => 'Interview completed',
    'referred' => 'Referred for support',
    'follow_up_required' => 'Follow-up required',
];
$success = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add') {
    csrf_verify();
    $student_id = (int)($_POST['student_id'] ?? 0);
    $interview_date = $_POST['interview_date'] ?? date('Y-m-d');
    $reason = $_POST['exit_reason'] ?? '';
    $outcome = $_POST['outcome'] ?? '';
    $notes = trim($_POST['notes'] ?? '');
    $recommendation = trim($_POST['recommendation'] ?? '');

    $validDate = DateTime::createFromFormat('Y-m-d', $interview_date);
    if (
        $student_id < 1 ||
        !$validDate ||
        !array_key_exists($reason, $reasons) ||
        !array_key_exists($outcome, $outcomes) ||
        $notes === ''
    ) {
        $error = 'Please complete the student, date, reason, outcome, and interview notes.';
    } else {
        $studentCheck = $pdo->prepare('SELECT id FROM students WHERE id = ?');
        $studentCheck->execute([$student_id]);
        if (!$studentCheck->fetchColumn()) {
            $error = 'The selected student could not be found.';
        } else {
            $stmt = $pdo->prepare('INSERT INTO exit_interviews (student_id, interviewer_id, interviewer_role, interview_date, exit_reason, outcome, notes, recommendation) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
            $stmt->execute([$student_id, $user_id, $user_role, $interview_date, $reason, $outcome, $notes, $recommendation ?: null]);
            $success = 'Exit interview recorded successfully.';
        }
    }
}

$students = $pdo->query('SELECT s.id, u.fullname, s.student_id_no, s.course, s.year_level FROM students s JOIN users u ON u.id = s.user_id WHERE u.status = \'active\' ORDER BY u.fullname')->fetchAll();
$interviews = $pdo->query('SELECT e.interview_date, e.exit_reason, e.outcome, e.notes, e.recommendation, e.interviewer_role, e.created_at, student_user.fullname AS student_name, student.student_id_no, interviewer.fullname AS interviewer_name FROM exit_interviews e JOIN students student ON student.id = e.student_id JOIN users student_user ON student_user.id = student.user_id JOIN users interviewer ON interviewer.id = e.interviewer_id ORDER BY e.interview_date DESC, e.created_at DESC')->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Exit Interview</title>
<link href="https://fonts.googleapis.com/css2?family=Sora:wght@400;600;700&family=DM+Sans:wght@300;400;500&display=swap" rel="stylesheet">

<style>
*,*::before,*::after{
    box-sizing:border-box;
    margin:0;
    padding:0;
}
:root{
    --bg:#0d1117;
    --surface:#161b22;
    --border:#30363d;
    --accent:#2dd4bf;
    --text:#e6edf3;
    --muted:#8b949e;
    --danger:#f85149;
    --success:#3fb950;
    --radius:10px;
}
body{
    font-family:'DM Sans',sans-serif;
    background:var(--bg);
    color:var(--text);
    min-height:100vh;
}
.header{
    background:var(--surface);
    border-bottom:1px solid var(--border);
    padding:0 24px;
    display:flex;
    align-items:center;
    justify-content:space-between;
    height:60px;
    position:sticky;
    top:0;
    z-index:10;
}
.brand{
    font-family:'Sora',sans-serif;
    font-weight:700;
    font-size:16px;
}
.right{
    display:flex;
    align-items:center;
    gap:16px;
    color:var(--muted);
    font-size:14px;
}
.right a{
    color:var(--accent);
    text-decoration:none;
    font-size:13px;
}
.nav{
    background:var(--surface);
    border-bottom:1px solid var(--border);
    padding:0 24px;
    display:flex;
    gap:4px;
}
.nav a{
    padding:12px 16px;
    color:var(--muted);
    text-decoration:none;
    font-size:13px;
    border-bottom:2px solid transparent;
}
.nav a.active,
.nav a:hover{
    color:var(--text);
    border-bottom-color:var(--accent);
}
.content{
    padding:28px 24px;
    max-width:1180px;
    margin:0 auto;
}
.title{
    font-family:'Sora',sans-serif;
    font-size:22px;
    margin-bottom:6px;
}
.subtitle{
    color:var(--muted);
    font-size:14px;
    margin-bottom:24px;
}
.grid{
    display:grid;
    grid-template-columns:360px 1fr;
    gap:18px;
    align-items:start;
}
.card{
    background:var(--surface);
    border:1px solid var(--border);
    border-radius:12px;
    padding:20px;
}
.card h2{
    font-family:'Sora',sans-serif;
    font-size:15px;
    color:var(--accent);
    margin-bottom:18px;
}
.form-group{
    display:flex;
    flex-direction:column;
    gap:6px;
    margin-bottom:14px;
}
label{
    font-size:11px;
    text-transform:uppercase;
    letter-spacing:.5px;
    color:var(--muted);
    font-weight:600;
}
select,
input,
textarea{
    width:100%;
    padding:10px 12px;
    background:var(--bg);
    border:1px solid var(--border);
    border-radius:var(--radius);
    color:var(--text);
    font:13px 'DM Sans',sans-serif;
    outline:none;
}
textarea{
    min-height:90px;
    resize:vertical;
}
select:focus,
input:focus,
textarea:focus{
    border-color:var(--accent);
    box-shadow:0 0 0 3px rgba(45,212,191,.12);
}
.btn{
    width:100%;
    padding:10px;
    border:0;
    border-radius:var(--radius);
    background:var(--accent);
    color:#06201d;
    font:600 13px 'Sora',sans-serif;
    cursor:pointer;
}
.alert{
    padding:12px 16px;
    border-radius:var(--radius);
    font-size:14px;
    margin-bottom:18px;
}
.success{
    background:rgba(63,185,80,.12);
    border:1px solid rgba(63,185,80,.3);
    color:#86efac;
}
.error{
    background:rgba(248,81,73,.12);
    border:1px solid rgba(248,81,73,.3);
    color:#fca5a5;
}
.table-wrap{
    overflow-x:auto
}
.table{
    width:100%;
    border-collapse:collapse;
}
.table th{
    padding:11px 12px;
    text-align:left;
    color:var(--muted);
    font-size:11px;
    text-transform:uppercase;
    letter-spacing:.4px;
    border-bottom:1px solid var(--border);
}
.table td{
    padding:13px 12px;
    font-size:13px;
    border-bottom:1px solid rgba(48,54,61,.6);
    vertical-align:top;
}
.table tr:last-child td{
    border-bottom:0;
}
.muted{
    color:var(--muted);
    font-size:12px;
    line-height:1.5;
}
.pill{
    display:inline-block;
    padding:3px 8px;
    border-radius:20px;
    font-size:10px;
    text-transform:uppercase;
    font-weight:700;
    white-space:nowrap;
}
.completed{
    background:rgba(63,185,80,.15);
    color:#86efac;
}
.referred,
.follow_up_required{
    background:rgba(245,158,11,.15);
    color:#fde68a;
}
.empty{
    padding:28px 0;
    color:var(--muted);
    font-size:14px;
}
@media(max-width:850px){
    .grid{grid-template-columns:1fr};
    .header{padding:0 16px};
    .right{gap:8px};
    .content{padding:22px 16px};
}
</style>
</head>

<body>
<header class="header"><div class="brand">⛔ Exit Interview</div><div class="right"><span><?= $user_name ?> · <?= clean($roleLabels[$user_role]) ?></span><a href="../auth/logout.php">Logout</a></div></header>
<nav class="nav"><?php if ($user_role === 'teacher'): ?><a href="../teacher/dashboard.php">Dashboard</a><a href="../teacher/intervention.php">Interventions</a><?php endif; ?><a class="active" href="exit_interview.php">Exit Interview</a></nav>
<main class="content">
    <h1 class="title">Student Exit Interview</h1>
    <p class="subtitle">Record student departure information and coordinate follow-up support.</p>
    <?php if ($success): ?><div class="alert success"><?= clean($success) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert error"><?= clean($error) ?></div><?php endif; ?>
    <div class="grid">
        <section class="card">
            <h2>Record Interview</h2>
            <form method="POST">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="add">
                <div class="form-group"><label for="student_id">Student</label><select id="student_id" name="student_id" required><option value="">Select student</option><?php foreach ($students as $student): ?><option value="<?= (int)$student['id'] ?>"><?= clean($student['fullname']) ?><?= $student['student_id_no'] ? ' - ' . clean($student['student_id_no']) : '' ?></option><?php endforeach; ?></select></div>
                <div class="form-group"><label for="interview_date">Interview Date</label><input id="interview_date" type="date" name="interview_date" value="<?= date('Y-m-d') ?>" required></div>
                <div class="form-group"><label for="exit_reason">Reason for Exit</label><select id="exit_reason" name="exit_reason" required><option value="">Select reason</option><?php foreach ($reasons as $value => $label): ?><option value="<?= $value ?>"><?= clean($label) ?></option><?php endforeach; ?></select></div>
                <div class="form-group"><label for="outcome">Outcome</label><select id="outcome" name="outcome" required><?php foreach ($outcomes as $value => $label): ?><option value="<?= $value ?>"><?= clean($label) ?></option><?php endforeach; ?></select></div>
                <div class="form-group"><label for="notes">Interview Notes</label><textarea id="notes" name="notes" placeholder="Summarize the student's feedback and circumstances." required></textarea></div>
                <div class="form-group"><label for="recommendation">Recommendation / Referral</label><textarea id="recommendation" name="recommendation" placeholder="Document services, referrals, or follow-up actions."></textarea></div>
                <button class="btn" type="submit">Save Exit Interview</button>
            </form>
        </section>
        <section class="card">
            <h2>Interview Records</h2>
            <?php if (empty($interviews)): ?><p class="empty">No exit interviews have been recorded yet.</p><?php else: ?><div class="table-wrap"><table class="table"><thead><tr><th>Student</th><th>Date / Reason</th><th>Outcome</th><th>Notes and Recommendation</th><th>Recorded By</th></tr></thead><tbody><?php foreach ($interviews as $interview): ?><tr><td><strong><?= clean($interview['student_name']) ?></strong><div class="muted"><?= clean($interview['student_id_no'] ?? '') ?></div></td><td><?= date('M d, Y', strtotime($interview['interview_date'])) ?><div class="muted"><?= clean($reasons[$interview['exit_reason']] ?? $interview['exit_reason']) ?></div></td><td><span class="pill <?= clean($interview['outcome']) ?>"><?= clean(str_replace('_', ' ', $interview['outcome'])) ?></span></td><td><div><?= nl2br(clean($interview['notes'])) ?></div><?php if ($interview['recommendation']): ?><div class="muted" style="margin-top:6px"><strong>Follow-up:</strong> <?= nl2br(clean($interview['recommendation'])) ?></div><?php endif; ?></td><td><?= clean($interview['interviewer_name']) ?><div class="muted"><?= clean($roleLabels[$interview['interviewer_role']] ?? $interview['interviewer_role']) ?></div></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
        </section>
    </div>
</main>
</body>
</html>