<?php
// ============================================================
//  student/dashboard.php
// ============================================================
require_once '../config/db.php';
require_once '../config/session.php';
require_role('student', '../auth/login.php');

$user_id      = (int)$_SESSION['user_id'];
$student_name = clean($_SESSION['user_name']);

// Helper for Dynamic RGB GPA Color (1.0 Green -> 3.0 Orange -> 5.0 Red)
function getGPAColorRGB($gpa) {
    $val = ($gpa === 'INC') ? 5.0 : min(5.0, max(1.0, (float)$gpa));
    if ($val <= 3.0) {
        $ratio = ($val - 1) / 2;
        $r = 63 + (240 - 63) * $ratio;
        $g = 185 + (136 - 185) * $ratio;
        $b = 80 + (62 - 80) * $ratio;
    } else {
        $ratio = ($val - 3) / 2;
        $r = 240 + (248 - 240) * $ratio;
        $g = 136 + (81 - 136) * $ratio;
        $b = 62 + (73 - 62) * $ratio;
    }
    return "rgb(".round($r).", ".round($g).", ".round($b).")";
}

// Fetch student record
$stmt = $pdo->prepare("SELECT * FROM students WHERE user_id = ?");
$stmt->execute([$user_id]);
$student = $stmt->fetch();

$dashboard_data_warning = false;

// Fetch interventions for this student
$interventions_available = true;
$interventions = [];
try {
    $int_stmt = $pdo->prepare("
        SELECT i.notes, i.status, i.created_at, u.fullname AS teacher_name
        FROM interventions i
        JOIN users u ON u.id = i.teacher_id
        WHERE i.student_id = ?
        ORDER BY i.created_at DESC
    ");
    $int_stmt->execute([$student['id'] ?? 0]);
    $interventions = $int_stmt->fetchAll();
} catch (PDOException $e) {
    if (($e->errorInfo[1] ?? null) !== 1146) {
        throw $e;
    }

    error_log("Student dashboard interventions unavailable: " . $e->getMessage());
    $interventions_available = false;
    $dashboard_data_warning = true;
}
$intervention_results = ['open' => 0, 'in_progress' => 0, 'resolved' => 0];
foreach ($interventions as $intervention) {
    if (isset($intervention_results[$intervention['status']])) {
        $intervention_results[$intervention['status']]++;
    }
}

$risk_score = (int)($student['risk_score'] ?? 0);
$risk_label = $risk_score >= 75 ? 'High' : ($risk_score >= 50 ? 'Medium' : 'Low');
$risk_class = $risk_score >= 75 ? 'danger' : ($risk_score >= 50 ? 'warning' : 'success');
$risk_bar_color = $risk_score >= 75 ? '#ef4444' : ($risk_score >= 50 ? '#f0883e' : '#10b981');

// GPA Color Logic (1.0 = Best, 5.0/INC = Worst)
$student_gpa = $student['gpa'] ?? null;
$gpa_val = ($student_gpa === 'INC') ? 5.0 : (float)($student_gpa ?? 5.0);
$g_perf = max(0, (5 - $gpa_val) / 4 * 100);
$a_perf = (float)($student['attendance_pct'] ?? 0);

$gpa_class = ($gpa_val <= 2.0) ? 'success' : ($gpa_val <= 4.0 ? 'warning' : 'danger');
$g_color_hex = getGPAColorRGB($student_gpa ?? 5.0);

$solution_items = [];
if ($a_perf < 75) {
    $solution_items[] = ['title' => 'Attendance support', 'action' => 'Schedule a check-in with your instructor and identify barriers affecting attendance.', 'result' => number_format($a_perf, 1) . '% attendance', 'class' => 'warning'];
}
if ($gpa_val > 3.0 || $student_gpa === 'INC') {
    $solution_items[] = ['title' => 'Academic recovery plan', 'action' => 'Prioritize tutoring, study-plan review, and completion of incomplete requirements.', 'result' => clean($student_gpa ?? '—') . ' GPA', 'class' => 'danger'];
}
if ($risk_score >= 50) {
    $solution_items[] = ['title' => 'Regular progress monitoring', 'action' => 'Review your progress with your instructor after each assessment or intervention.', 'result' => $risk_label . ' risk', 'class' => 'warning'];
}
if (empty($solution_items)) {
    $solution_items[] = ['title' => 'Maintain current progress', 'action' => 'Keep your attendance and study routine consistent, and ask for support early when needed.', 'result' => 'Low risk', 'class' => 'success'];
}
$attendance_result = min(100, max(0, $a_perf));
$gpa_result = min(100, max(0, $g_perf));
$risk_result = min(100, max(0, 100 - $risk_score));
$max_interventions = max(1, max($intervention_results));
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Student Dashboard</title>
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
.content { 
    padding: 28px 24px; 
    max-width: 900px; 
    margin: 0 auto; 
}
.welcome { 
    font-family: 'Sora',sans-serif; 
    font-size: 22px; 
    font-weight: 700; 
    margin-bottom: 6px; 
}
.welcome-sub { 
    color: var(--muted); 
    font-size: 14px; 
    margin-bottom: 28px; 
}
.stats { 
    display: grid; 
    grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); 
    gap: 14px; 
    margin-bottom: 28px;
}
.stat { 
    background: var(--surface); 
    border: 1px solid var(--border); 
    border-radius: 12px; 
    padding: 20px; 
}
.stat-label { 
    font-size: 12px; 
    text-transform: uppercase; 
    letter-spacing: .5px; 
    color: var(--muted); 
    margin-bottom: 8px; 
}
.stat-value { 
    font-family: 'Sora',sans-serif; 
    font-size: 30px; 
    font-weight: 700; 
}
.stat-value.danger { 
    color: var(--danger); 
}
.stat-value.warning { 
    color: var(--warning); 
}
.stat-value.success { 
    color: var(--success); 
}

/* AI Visualization Styles */
.ai-viz-card { 
    background: var(--surface); 
    border: 1px solid var(--border); 
    border-radius: 12px; 
    padding: 24px; 
    margin-bottom: 28px; 
}
.ai-graph-container { 
    display: flex; 
    align-items: flex-end; 
    gap: 12px; 
    height: 120px; 
    padding-top: 10px; 
    margin-top: 20px; 
    border-bottom: 1px solid var(--border); 
}
.ai-bar-wrap { 
    flex: 1; 
    display: flex; 
    flex-direction: column; 
    align-items: center; 
    gap: 8px; 
    height: 100%; 
    justify-content: flex-end; 
}
.ai-bar { 
    width: 100%; 
    max-width: 60px; 
    border-radius: 6px 6px 0 0; 
    transition: height .6s ease; 
    min-height: 4px; 
}
.bar-att  { 
    background: var(--accent); 
    opacity: 0.8; 
}
.bar-gpa  { 
    opacity: 0.8; 
}
.bar-risk { 
    background: var(--danger); 
}
.ai-bar-label { 
    font-size: 11px; 
    color: var(--muted); 
    text-transform: uppercase; 
    font-weight: 600; 
    padding-bottom: 10px; 
}

/* Interventions */
.section-title { 
    font-family: 'Sora',sans-serif; 
    font-size: 15px; 
    font-weight: 600; 
    margin-bottom: 14px; 
}
.int-item { 
    background: var(--surface); 
    border: 1px solid var(--border); 
    border-radius: 10px; 
    padding: 16px; 
    margin-bottom: 12px; 
}
.int-header { 
    display: flex; 
    justify-content: space-between; 
    align-items: center; 
    margin-bottom: 8px; 
    flex-wrap: wrap; 
    gap: 8px; 
}
.int-teacher { 
    font-weight: 600; 
    font-size: 13px;
}
.int-date { 
    font-size: 12px; 
    color: var(--muted); 
}
.int-notes { 
    font-size: 13px; 
    color: var(--muted); 
    line-height: 1.6; 
}
.status-pill { 
    display: inline-block; 
    padding: 3px 10px; 
    border-radius: 20px; 
    font-size: 11px; 
    font-weight: 600; 
    text-transform: uppercase; 
}
.status-open        { 
    background: rgba(248,81,73,.15);  
    color: #fca5a5; 
    border: 1px solid rgba(248,81,73,.3); 
}
.status-in_progress { 
    background: rgba(240,136,62,.15); 
    color: #fde68a; 
    border: 1px solid rgba(240,136,62,.3); 
}
.status-resolved{ 
    background: rgba(63,185,80,.15);  
    color: #86efac; 
    border: 1px solid rgba(63,185,80,.3); 
}

/* Proposed solutions and results */
.solution-card { 
    background: var(--surface); 
    border: 1px solid var(--border); 
    border-radius: 12px; 
    padding: 24px; 
    margin-bottom: 28px; 
}
.solution-layout { 
    display: grid; 
    grid-template-columns: minmax(0, 1fr) minmax(260px, .9fr); 
    gap: 28px; 
    margin-top: 20px; 
}
.solution-list { 
    display: grid; 
    gap: 12px; 
}
.solution-item { 
    border-left: 3px solid var(--accent); 
    background: rgba(255,255,255,.025); 
    padding: 13px 15px; 
}
.solution-item.warning { 
    border-color: var(--warning); 
}
.solution-item.danger { 
    border-color: var(--danger); 
}
.solution-item.success { 
    border-color: var(--success); 
}
.solution-item-header { 
    display: flex; 
    justify-content: space-between; 
    gap: 12px; 
    align-items: center; 
    margin-bottom: 5px; 
}
.solution-title { 
    font-family: 'Sora', sans-serif; 
    font-size: 13px; 
    font-weight: 600; 
}
.solution-result { 
    color: var(--muted); 
    font-size: 11px; 
    white-space: nowrap; 
}
.solution-action { 
    color: var(--muted); 
    font-size: 12px; 
    line-height: 1.5; 
}
.result-chart { 
    display: grid; 
    gap: 14px; 
}
.result-row { 
    display: grid; 
    grid-template-columns: 88px 1fr 42px; 
    gap: 10px; align-items: center; 
    font-size: 12px; 
}
.result-label { 
    color: var(--muted); 
}
.result-track { 
    height: 9px; 
    background: rgba(255,255,255,.08); 
    border-radius: 5px; 
    overflow: hidden; 
}
.result-bar { 
    height: 100%; 
    border-radius: inherit; 
}
.result-bar.attendance { 
    background: var(--accent); 
}
.result-bar.gpa { 
    background: var(--success); 
}
.result-bar.risk { 
    background: var(--warning); 
}
.result-value { 
    color: var(--text); 
    text-align: right; 
    font-weight: 600; 
}
.intervention-result { 
    margin-top: 24px; 
    padding-top: 18px; 
    border-top: 1px solid var(--border); 
}
.intervention-result-title { 
    color: var(--muted); 
    font-size: 11px; 
    text-transform: uppercase; 
    letter-spacing: .5px; 
    margin-bottom: 12px; 
}
.intervention-bars { 
    display: grid; 
    grid-template-columns: repeat(3, 1fr); 
    gap: 14px; 
    align-items: end; 
    height: 105px; 
}
.intervention-bar-wrap { 
    height: 100%; 
    display: flex; 
    flex-direction: column; 
    justify-content: flex-end; 
    align-items: center; 
    gap: 6px; 
}
.intervention-bar { 
    width: min(42px, 80%); 
    min-height: 4px; 
    border-radius: 5px 5px 0 0; 
}
.intervention-bar.open { 
    background: var(--danger); 
}
.intervention-bar.in-progress { 
    background: var(--warning); 
}
.intervention-bar.resolved { 
    background: var(--success); 
}
.intervention-bar-label { 
    color: var(--muted); 
    font-size: 10px; 
    text-transform: uppercase; 
}
@media (max-width: 700px) { 
    .solution-layout { grid-template-columns: 1fr; 
    gap: 24px; } 
}
</style>
</head>

<body>
<div class="header">
    <div class="header-brand">🎓 Student Portal</div>
    <div class="header-right">
        <a href="edit_profile.php">Edit Profile</a>
        👤 <?= $student_name ?>
        <a href="../auth/logout.php">Logout</a>
    </div>
</div>

<div class="content">
    <div class="welcome">Hello, <?= $student_name ?>!</div>
    <div class="welcome-sub">Here's a summary of your academic standing.</div>
    <?php if ($dashboard_data_warning): ?>
        <p style="color:var(--warning);margin-bottom:20px;">Some dashboard history is unavailable. Please contact your administrator.</p>
    <?php endif; ?>

    <?php if ($student): ?>
    <div class="stats">
        <div class="stat">
            <div class="stat-label">Year Level</div>
            <div class="stat-value" style="font-size:20px;padding-top:6px"><?= clean($student['year_level'] ?? '—') ?></div>
        </div>
        <div class="stat">
            <div class="stat-label">Attendance</div>
            <div id="stat-attendance" class="stat-value <?= $student['attendance_pct'] < 75 ? 'danger' : 'success' ?>">
                <?= number_format($student['attendance_pct'], 1) ?>%
            </div>
        </div>
        <div class="stat">
            <div class="stat-label">GPA</div>
            <div id="stat-gpa" class="stat-value <?= $gpa_class ?>">
                <?= clean($student['gpa'] ?? '—') ?>
            </div>
        </div>
        <div class="stat">
            <div class="stat-label">AI Predicted Risk</div>
            <div id="stat-risk" class="stat-value <?= $risk_class ?>"><?= clean($risk_label) ?></div>
        </div>
    </div>

    <!-- AI Prediction Graph -->
    <div class="ai-viz-card">
        <div class="section-title" style="margin-bottom:4px;">AI Performance Prediction</div>
        <div style="font-size:12px;color:var(--muted)">Visual breakdown of real-time performance metrics</div>
        
        <div class="ai-graph-container">
            <div class="ai-bar-wrap">
                <div id="graph-bar-att" class="ai-bar bar-att" style="height: <?= $a_perf ?>%"></div>
                <div class="ai-bar-label">Attendance</div>
            </div>
            <div class="ai-bar-wrap">
                <div id="graph-bar-gpa" class="ai-bar bar-gpa" style="height: <?= $g_perf ?>%; background: <?= $g_color_hex ?>;"></div>
                <div class="ai-bar-label">GPA Perf</div>
            </div>
            <div class="ai-bar-wrap">
                <div id="graph-bar-risk" class="ai-bar bar-risk" style="height: <?= $risk_score ?>%; background: <?= $risk_bar_color ?>;"></div>
                <div class="ai-bar-label">Risk Level</div>
            </div>
        </div>
    </div>

    <div class="solution-card">
        <div class="section-title" style="margin-bottom:4px;">Proposed Solutions &amp; Results</div>
        <div style="font-size:12px;color:var(--muted)">Recommended actions based on your attendance, GPA, and retention risk indicators.</div>
        <div class="solution-layout">
            <div class="solution-list">
                <?php foreach ($solution_items as $solution): ?>
                    <div class="solution-item <?= $solution['class'] ?>">
                        <div class="solution-item-header">
                            <span class="solution-title"><?= clean($solution['title']) ?></span>
                            <span class="solution-result"><?= clean($solution['result']) ?></span>
                        </div>
                        <div class="solution-action"><?= clean($solution['action']) ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
            <div>
                <div class="section-title" style="font-size:13px;margin-bottom:14px;">Current Results</div>
                <div class="result-chart" aria-label="Current student results chart">
                    <div class="result-row"><span class="result-label">Attendance</span><div class="result-track"><div class="result-bar attendance" style="width: <?= $attendance_result ?>%"></div></div><span class="result-value"><?= number_format($attendance_result, 0) ?>%</span></div>
                    <div class="result-row"><span class="result-label">GPA performance</span><div class="result-track"><div class="result-bar gpa" style="width: <?= $gpa_result ?>%"></div></div><span class="result-value"><?= number_format($gpa_result, 0) ?>%</span></div>
                    <div class="result-row"><span class="result-label">Risk-free score</span><div class="result-track"><div class="result-bar risk" style="width: <?= $risk_result ?>%"></div></div><span class="result-value"><?= number_format($risk_result, 0) ?>%</span></div>
                </div>
                <div class="intervention-result">
                    <div class="intervention-result-title">Intervention results</div>
                    <div class="intervention-bars" aria-label="Intervention status chart">
                        <?php foreach (['open' => 'Open', 'in_progress' => 'In progress', 'resolved' => 'Resolved'] as $status => $label): ?>
                            <div class="intervention-bar-wrap" title="<?= $label ?>: <?= $intervention_results[$status] ?>">
                                <span class="result-value"><?= $intervention_results[$status] ?></span>
                                <div class="intervention-bar <?= str_replace('_', '-', $status) ?>" style="height: <?= max(4, $intervention_results[$status] / $max_interventions * 72) ?>px"></div>
                                <span class="intervention-bar-label"><?= $label ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php else: ?>
        <p style="color:var(--muted);margin-bottom:24px;">Your student profile is being set up. Please contact your instructor.</p>
    <?php endif; ?>

    <!-- Interventions -->
    <div class="section-title">Instructor Interventions (<span id="int-count"><?= count($interventions) ?></span>)</div>

    <?php if (!$interventions_available): ?>
        <p style="color:var(--muted);font-size:14px;">Intervention records are temporarily unavailable.</p>
    <?php elseif (empty($interventions)): ?>
        <p style="color:var(--muted);font-size:14px;">No interventions on record.</p>
    <?php else: ?>
        <?php foreach ($interventions as $i): ?>
        <div class="int-item">
            <div class="int-header">
                <span class="int-teacher">👩‍🏫 <?= clean($i['teacher_name']) ?></span>
                <div style="display:flex;gap:8px;align-items:center;">
                    <span class="status-pill status-<?= $i['status'] ?>"><?= str_replace('_',' ',$i['status']) ?></span>
                    <span class="int-date"><?= date('M d, Y', strtotime($i['created_at'])) ?></span>
                </div>
            </div>
            <div class="int-notes"><?= nl2br(clean($i['notes'])) ?></div>
        </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<script>
let currentIntCount = <?= count($interventions) ?>;

async function updateDashboard() {
    try {
        const res = await fetch('../admin/get_student_data.php');
        const data = await res.json();
        
        if (data.error) return;

        // Update Stats Cards
        const attEl = document.getElementById('stat-attendance');
        attEl.textContent = data.attendance_pct + '%';
        attEl.className = 'stat-value ' + data.attendance_class;

        const gpaEl = document.getElementById('stat-gpa');
        gpaEl.textContent = data.gpa;
        gpaEl.className = 'stat-value ' + data.gpa_class;

        const riskEl = document.getElementById('stat-risk');
        riskEl.textContent = data.risk_label;
        riskEl.className = 'stat-value ' + data.risk_class;

        // Update AI Graph
        document.getElementById('graph-bar-att').style.height = data.attendance_pct + '%';
        document.getElementById('graph-bar-gpa').style.height = data.g_perf + '%';
        document.getElementById('graph-bar-gpa').style.background = data.gpa_color;
        document.getElementById('graph-bar-risk').style.height = data.risk_score + '%';
        document.getElementById('graph-bar-risk').style.background = data.risk_color || '#10b981';

        // If intervention count changes, reload page to show new notes
        if (parseInt(data.intervention_count) !== currentIntCount) {
            location.reload();
        }
    } catch (e) { console.error("Update failed", e); }
}

// Poll every 5 seconds for real-time updates
setInterval(updateDashboard, 5000);
</script>
</body>
</html>