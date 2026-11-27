<?php
// ============================================================
//  teacher/dashboard.php
// ============================================================
require_once '../config/db.php';
require_once '../config/session.php';
require_role('teacher', '../auth/login.php');

$teacher_id   = (int)$_SESSION['user_id'];
$teacher_name = clean($_SESSION['user_name']);

// GPA color scale: 1.00-2.25 = green, 2.26-3.00 = orange, 3.01-5.00 = red.
function getGPAColorRGB($gpa) {
    $val = ($gpa === 'INC') ? 5.0 : min(5.0, max(1.0, (float)$gpa));

    if ($val <= 2.25) {
        return 'rgb(34, 197, 94)';
    }

    if ($val <= 3.0) {
        return 'rgb(245, 158, 11)';
    }

    return 'rgb(239, 68, 68)';
}

// ── Handle inline save (AJAX POST) ──────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_save'])) {
    header('Content-Type: application/json');

    try {
        $student_user_id  = (int)$_POST['user_id'];
        $attendance_pct   = min(100, max(0, (float)$_POST['attendance_pct']));
        $year_level       = clean($_POST['year_level']);
        $gpa_input        = strtoupper(trim($_POST['gpa']));

        // ── Handle GPA 1-5 or INC Logic ──────────────────────────
        if ($gpa_input === 'INC' || $gpa_input === '') {
            $gpa_numeric = 5.0;
            $gpa_display = ($gpa_input === 'INC') ? 'INC' : '5.00';
        } else {
            $gpa_numeric = min(5.0, max(1.0, (float)$gpa_input));
            $gpa_display = number_format($gpa_numeric, 2);
        }

        // ── AI Risk Prediction Logic (Max-Pillar Sensitivity) ──────
        // Attendance risk component (1.25 multiplier ensures 60% att = 50 risk/Medium)
        $att_risk_comp = (100 - $attendance_pct) * 1.25; 
        // GPA risk component (1.0 to 5.0 scale: 3.0 GPA = 50 risk/Medium, 4.0 GPA = 75 risk/High)
        $gpa_risk_comp = (($gpa_numeric - 1) / 4) * 100;
        $risk_score = (int)round(min(100, max($att_risk_comp, $gpa_risk_comp)));

        $stmt = $pdo->prepare("UPDATE students 
            SET attendance_pct = :att, gpa = :gpa, year_level = :yl, risk_score = :rs 
            WHERE user_id = :uid");
            
        $stmt->execute([
            ':att' => $attendance_pct,
            ':gpa' => $gpa_display,
            ':yl'  => $year_level,
            ':rs'  => $risk_score,
            ':uid' => $student_user_id,
        ]);

        // Log the edit for audit trail
        $logStmt = $pdo->prepare("INSERT INTO student_edit_log 
            (teacher_id, student_user_id, attendance_pct, gpa, risk_score) 
            VALUES (:tid, :uid, :att, :gpa, :rs)");
            
        $logStmt->execute([
            ':tid' => $teacher_id,
            ':uid' => $student_user_id,
            ':att' => $attendance_pct,
            ':gpa' => $gpa_display,
            ':rs'  => $risk_score,
        ]);

        // ── Automatic AI Intervention Log for High/Medium Risk ───
        if ($risk_score >= 50) {
            // Get student's internal ID for the interventions table
            $stmtIntId = $pdo->prepare("SELECT id FROM students WHERE user_id = ?");
            $stmtIntId->execute([$student_user_id]);
            $student_id = $stmtIntId->fetchColumn();

            if ($student_id) {
                $risk_label_name = ($risk_score >= 75) ? 'High' : 'Medium';

                // AI Prediction Logic: Determine the primary risk driver
                if ($att_risk_comp >= $gpa_risk_comp) {
                    $ai_suggestion = "AI AUTO-INTERVENTION: " . $risk_label_name . " risk detected primarily due to low attendance (" . number_format($attendance_pct, 1) . "%). Recommendation: Immediate follow-up to identify obstacles and schedule a check-in.";
                } else {
                    $ai_suggestion = "AI AUTO-INTERVENTION: " . $risk_label_name . " risk detected primarily due to academic performance (GPA: " . $gpa_display . "). Recommendation: Prioritize academic support, tutoring, or a study plan review.";
                }

                // Prevent spam: Check if an unresolved AI intervention already exists for this specific student
                $checkStmt = $pdo->prepare("SELECT id FROM interventions 
                    WHERE student_id = ? AND notes LIKE 'AI AUTO-INTERVENTION%' AND status != 'resolved' 
                    LIMIT 1");
                $checkStmt->execute([$student_id]);
                
                if (!$checkStmt->fetch()) {
                    $stmtAiInt = $pdo->prepare("INSERT INTO interventions (student_id, teacher_id, notes, status) 
                        VALUES (:sid, :tid, :notes, 'open')");
                    $stmtAiInt->execute([':sid' => $student_id, ':tid' => $teacher_id, ':notes' => $ai_suggestion]);
                }
            }
        }

        echo json_encode([
            'success'    => true,
            'risk_score' => $risk_score,
            'risk_level' => $risk_score >= 75 ? 'high' : ($risk_score >= 50 ? 'medium' : 'low'),
            'gpa_color'  => getGPAColorRGB($gpa_display),
            'gpa_display' => $gpa_display,
            // Performance components for the AI graph
            'att_perf'   => $attendance_pct,
            'gpa_perf'   => max(0, (5 - $gpa_numeric) / 4 * 100)
        ]);
    
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => 'Database error: ' . $e->getMessage()
        ]);
    }
    exit;
}

// ── Stats ────────────────────────────────────────────────────
$total_students = $pdo->query("SELECT COUNT(*) FROM students")->fetchColumn();
$high_risk      = $pdo->query("SELECT COUNT(*) FROM students WHERE risk_score >= 75")->fetchColumn();
$medium_risk    = $pdo->query("SELECT COUNT(*) FROM students WHERE risk_score >= 50 AND risk_score < 75")->fetchColumn();
$safe           = $pdo->query("SELECT COUNT(*) FROM students WHERE risk_score < 50")->fetchColumn();

// ── Student list ─────────────────────────────────────────────
$students = $pdo->query("
    SELECT u.id AS user_id, u.fullname, u.email,
           s.year_level, s.attendance_pct, s.gpa,
           s.risk_score
    FROM students s
    JOIN users u ON u.id = s.user_id
    ORDER BY s.risk_score DESC
    LIMIT 50
")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Instructor Dashboard</title>
<link href="https://fonts.googleapis.com/css2?family=Sora:wght@400;600;700&family=DM+Sans:wght@300;400;500&display=swap" rel="stylesheet">
<style>
*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
:root {
    --bg: #0d1117; --surface: #161b22; --border: #30363d;
    --accent: #3b82f6; --text: #e6edf3; --muted: #8b949e;
    --danger: #f85149; --warning: #f0883e; --success: #3fb950;
    --radius: 10px;
}
/* AI Visualization Styles */
.ai-viz-container { display: flex; align-items: center; gap: 12px; }
.ai-graph {
    display: flex; align-items: flex-end; gap: 3px;
    height: 30px; width: 50px; background: rgba(255,255,255,0.03);
    padding: 4px; border-radius: 4px; border: 1px solid var(--border);
}
.ai-bar { 
    flex: 1; border-radius: 1px; transition: height 0.4s cubic-bezier(0.4, 0, 0.2, 1), background 0.3s; 
    min-height: 2px;
}
.bar-att  { background: var(--accent); opacity: 0.7; }
.bar-gpa  { opacity: 0.7; }
.bar-risk { background: var(--danger); }

body { font-family: 'DM Sans',sans-serif; background: var(--bg); color: var(--text); min-height: 100vh; }

/* ── Header / Nav ── */
.header { background: var(--surface); border-bottom: 1px solid var(--border); padding: 0 24px; display: flex; align-items: center; justify-content: space-between; height: 60px; position: sticky; top: 0; z-index: 100; }
.header-brand { font-family: 'Sora',sans-serif; font-weight: 700; font-size: 16px; }
.header-right { display: flex; align-items: center; gap: 16px; font-size: 14px; color: var(--muted); }
.header-right a { color: var(--accent); text-decoration: none; font-weight: 500; font-size: 13px; }
.nav { background: var(--surface); border-bottom: 1px solid var(--border); padding: 0 24px; display: flex; gap: 4px; }
.nav a { display: block; padding: 12px 16px; font-size: 13px; font-weight: 500; color: var(--muted); text-decoration: none; border-bottom: 2px solid transparent; transition: color .2s, border-color .2s; }
.nav a:hover, .nav a.active { color: var(--text); border-bottom-color: var(--accent); }

/* ── Layout ── */
.content { padding: 28px 24px; max-width: 1280px; margin: 0 auto; }
.page-title { font-family: 'Sora',sans-serif; font-size: 22px; font-weight: 700; margin-bottom: 24px; }

/* ── Stats ── */
.stats { display: grid; grid-template-columns: repeat(4,1fr); gap: 14px; margin-bottom: 28px; }
.stat { background: var(--surface); border: 1px solid var(--border); border-radius: 12px; padding: 20px; }
.stat-label { font-size: 12px; text-transform: uppercase; letter-spacing: .5px; color: var(--muted); margin-bottom: 8px; }
.stat-value { font-family: 'Sora',sans-serif; font-size: 34px; font-weight: 700; }
.stat-value.danger  { color: var(--danger); }
.stat-value.warning { color: var(--warning); }
.stat-value.success { color: var(--success); }

/* ── Toolbar ── */
.toolbar { display: flex; align-items: center; justify-content: space-between; margin-bottom: 14px; }
.section-title { font-family: 'Sora',sans-serif; font-size: 15px; font-weight: 600; }
.search-box { background: var(--surface); border: 1px solid var(--border); border-radius: 8px; padding: 7px 12px; color: var(--text); font-size: 13px; font-family: inherit; width: 220px; outline: none; }
.search-box::placeholder { color: var(--muted); }
.search-box:focus { border-color: var(--accent); }

/* ── Table ── */
.table-card { background: var(--surface); border: 1px solid var(--border); border-radius: 12px; overflow: hidden; }
.table-scroll { overflow-x: auto; }
table { width: 100%; border-collapse: collapse; min-width: 960px; }
thead { background: rgba(255,255,255,.03); }
th { padding: 12px 14px; font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: .5px; color: var(--muted); text-align: left; border-bottom: 1px solid var(--border); white-space: nowrap; }
td { padding: 10px 14px; font-size: 13px; border-bottom: 1px solid rgba(48,54,61,.6); vertical-align: middle; }
tr:last-child td { border-bottom: none; }
tr:hover td { background: rgba(255,255,255,.018); }

/* ── Editable inputs ── */
.edit-input {
    background: rgba(255,255,255,.06);
    border: 1px solid transparent;
    border-radius: 6px;
    color: var(--text);
    font-size: 13px;
    font-family: inherit;
    padding: 5px 8px;
    width: 80px;
    text-align: center;
    transition: border-color .15s, background .15s;
    outline: none;
}
.edit-input:focus { border-color: var(--accent); background: rgba(59,130,246,.08); }
.edit-input.wide { width: 68px; }
.edit-input.grade { width: 100px; text-align: left; }

/* ── Save button ── */
.btn-save {
    background: var(--accent);
    color: #fff;
    border: none;
    border-radius: 7px;
    padding: 6px 14px;
    font-size: 12px;
    font-weight: 600;
    font-family: inherit;
    cursor: pointer;
    transition: opacity .15s, transform .1s;
    white-space: nowrap;
}
.btn-save:hover  { opacity: .85; }
.btn-save:active { transform: scale(.96); }
.btn-save.saving { opacity: .5; pointer-events: none; }
.btn-save.saved  { background: var(--success); }
.btn-save.error  { background: var(--danger); }

/* ── Risk display ── */
.risk-pill { display: inline-block; padding: 3px 10px; border-radius: 20px; font-size: 11px; font-weight: 700; white-space: nowrap; }
.risk-high   { background: rgba(248,81,73,.15); color: #fca5a5; border: 1px solid rgba(248,81,73,.3); }
.risk-medium { background: rgba(240,136,62,.15); color: #fde68a; border: 1px solid rgba(240,136,62,.3); }
.risk-low    { background: rgba(34,197,94,.15); color: #86efac; border: 1px solid rgba(34,197,94,.3); }
.risk-num { font-weight: 700; font-size: 14px; margin-right: 6px; }

/* ── Toast ── */
#toast {
    position: fixed; bottom: 24px; right: 24px; z-index: 999;
    background: #1c2330; border: 1px solid var(--border);
    border-radius: 10px; padding: 12px 18px;
    font-size: 13px; display: flex; align-items: center; gap: 10px;
    opacity: 0; transform: translateY(12px);
    transition: opacity .25s, transform .25s;
    pointer-events: none;
}
#toast.show { opacity: 1; transform: translateY(0); }
#toast .dot { width: 8px; height: 8px; border-radius: 50%; flex-shrink: 0; }

/* Grading Scale Overlay/Legend */
.legend-card { background: var(--surface); border: 1px solid var(--border); border-radius: 12px; padding: 20px; margin-bottom: 24px; }
.legend-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); gap: 10px; margin-top: 15px; }
.legend-item { display: flex; justify-content: space-between; padding: 8px 12px; background: rgba(255,255,255,0.02); border-radius: 6px; font-size: 12px; }
.legend-grade { font-weight: 700; color: var(--accent); }
.legend-pct { color: var(--muted); }

/* ── Legend ── */
.legend { margin-top: 18px; display: flex; gap: 20px; align-items: center; font-size: 12px; color: var(--muted); }
.legend span { display: flex; align-items: center; gap: 6px; }
.legend-dot { width: 8px; height: 8px; border-radius: 50%; }

@media (max-width: 700px) { .stats { grid-template-columns: repeat(2,1fr); } }
</style>
</head>
<body>

<div class="header">
    <div class="header-brand">📊 Instructor Dashboard</div>
    <div class="header-right">
        <a href="edit_profile.php">Edit Profile</a>
        👤 <?= $teacher_name ?>
        <a href="../auth/logout.php">Logout</a>
    </div>
</div>

<nav class="nav">
    <a href="dashboard.php" class="active">Dashboard</a>
    <a href="intervention.php">Interventions</a>
    <a href="../office/exit_interview.php">Exit Interview</a>
</nav>

<div class="content">
    <h1 class="page-title">Student Overview</h1>

    <!-- Grading Scale Legend -->
    <div class="legend-card">
        <div class="section-title" style="margin-bottom:4px;">Grading Scale Summary</div>
        <div style="font-size:12px;color:var(--muted)">Equivalent percentages for manual grade entry</div>
        <div class="legend-grid">
            <div class="legend-item"><span class="legend-grade">1.00</span> <span class="legend-pct">96-100</span></div>
            <div class="legend-item"><span class="legend-grade">1.25</span> <span class="legend-pct">93-95</span></div>
            <div class="legend-item"><span class="legend-grade">1.50</span> <span class="legend-pct">90-92</span></div>
            <div class="legend-item"><span class="legend-grade">1.75</span> <span class="legend-pct">87-89</span></div>
            <div class="legend-item"><span class="legend-grade">2.00</span> <span class="legend-pct">84-86</span></div>
            <div class="legend-item"><span class="legend-grade">2.25</span> <span class="legend-pct">81-83</span></div>
            <div class="legend-item"><span class="legend-grade">2.50</span> <span class="legend-pct">78-80</span></div>
            <div class="legend-item"><span class="legend-grade">2.75</span> <span class="legend-pct">75-77</span></div>
            <div class="legend-item"><span class="legend-grade">3.00</span> <span class="legend-pct">74-75</span></div>
            <div class="legend-item" style="border:1px solid rgba(248,81,73,0.2)"><span class="legend-grade" style="color:var(--danger)">4.00</span> <span class="legend-pct">INC</span></div>
            <div class="legend-item" style="border:1px solid rgba(248,81,73,0.2)"><span class="legend-grade" style="color:var(--danger)">5.00</span> <span class="legend-pct">Below 74</span></div>
        </div>
    </div>

    <!-- Stats -->
    <div class="stats">
        <div class="stat">
            <div class="stat-label">Total Students</div>
            <div class="stat-value" id="stat-total"><?= $total_students ?></div>
        </div> 
        <div class="stat">
            <div class="stat-label">🔴 High Risk</div>
            <div class="stat-value danger" id="stat-high"><?= $high_risk ?></div>
        </div>
        <div class="stat">
            <div class="stat-label">🟡 Medium Risk</div>
            <div class="stat-value warning" id="stat-medium"><?= $medium_risk ?></div>
        </div>
        <div class="stat">
            <div class="stat-label">🟢 Low Risk</div>
            <div class="stat-value success" id="stat-low"><?= $safe ?></div>
        </div>
    </div>

    <!-- Toolbar -->
    <div class="toolbar">
        <div class="section-title">Student Risk List <span style="font-weight:400;color:var(--muted);font-size:12px;margin-left:8px;">— edit cells then click Save to update risk prediction</span></div>
        <input type="text" class="search-box" placeholder="🔍  Search students…" id="searchInput">
    </div>

    <!-- Table -->
    <div class="table-card">
        <div class="table-scroll">
        <table id="studentTable">
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Email</th>
                    <th>Year Level</th>
                    <th>Attendance %</th>
                    <th>GPA (1-5)</th>
                    <th style="width: 140px;">AI Prediction Graph</th>
                    <th>AI Risk Level</th>
                    <th style="text-align:center;">Action</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($students)): ?>
                <tr><td colspan="10" style="text-align:center;color:var(--muted);padding:32px;">No students yet.</td></tr>
            <?php else: ?>
                <?php foreach ($students as $s):
                    $level = $s['risk_score'] >= 75 ? 'high' : ($s['risk_score'] >= 50 ? 'medium' : 'low');
                    $g_val = ($s['gpa'] === 'INC') ? 5.0 : (float)($s['gpa'] ?? 5.0);
                    $g_perf = max(0, (5 - $g_val) / 4 * 100);
                    $a_perf = (float)$s['attendance_pct'];
                    $g_color = getGPAColorRGB($s['gpa'] ?? 5.0);
                ?>
                <tr data-uid="<?= (int)$s['user_id'] ?>" data-risk-score="<?= (int)$s['risk_score'] ?>">
                    <td style="font-weight:500;white-space:nowrap"><?= clean($s['fullname']) ?></td>
                    <td style="color:var(--muted);font-size:12px"><?= clean($s['email']) ?></td>
                    <td>
                        <input class="edit-input grade" type="text"
                               name="year_level" value="<?= clean($s['year_level'] ?? '') ?>"
                               placeholder="e.g. 1st Year">
                    </td>
                    <td>
                        <input class="edit-input" type="number"
                               name="attendance_pct" value="<?= number_format($s['attendance_pct'], 1) ?>"
                               min="0" max="100" step="0.1">
                    </td>
                    <td>
                        <input class="edit-input" type="text"
                               name="gpa" value="<?= clean($s['gpa'] ?? '') ?>" style="color: <?= $g_color ?>; font-weight: bold;"
                               placeholder="1.00-5.00/INC" onblur="formatGPA(this, true)">
                    </td>
                    <td>
                        <div class="ai-viz-container">
                            <div class="ai-graph" title="Blue: Attendance | Green: GPA | Red: Risk">
                                <div class="ai-bar bar-att"  style="height: <?= $a_perf ?>%"></div>
                                <div class="ai-bar bar-gpa"  style="height: <?= $g_perf ?>%; background: <?= $g_color ?>;"></div>
                                <div class="ai-bar bar-risk" style="height: <?= $s['risk_score'] ?>%"></div>
                            </div>
                        </div>
                    </td>
                    <td>
                        <span class="risk-pill risk-display risk-<?= $level ?>">
                            <?= ucfirst($level) ?>
                        </span>
                    </td>
                    <td style="text-align:center">
                        <button class="btn-save" onclick="saveRow(this)">Save</button>
                    </td>
                </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
        </div>
    </div>

    <div class="legend">
        <span><span class="legend-dot" style="background:#f85149"></span> High Risk ≥ 75</span>
        <span><span class="legend-dot" style="background:#f0883e"></span> Medium Risk 50-74</span>
        <span><span class="legend-dot" style="background:#3fb950"></span> Low Risk < 50</span>
        <span style="margin-left:auto;">AI Prediction based on poorest performance metric (Attendance vs GPA)</span>
    </div>
</div>

<!-- Toast -->
<div id="toast">
    <div class="dot" id="toast-dot"></div>
    <span id="toast-msg"></span>
</div>

<script>
// ── GPA Formatter ────────────────────────────────────────────
function getGPAColorJS(val) {
    let n = (val === 'INC' || val === '') ? 5.0 : parseFloat(val);
    if (isNaN(n)) return 'var(--text)';
    n = Math.min(5, Math.max(1, n));

    if (n <= 2.25) return 'rgb(34,197,94)';
    if (n <= 3.0) return 'rgb(245,158,11)';
    return 'rgb(239,68,68)';
}

function formatGPA(input, blur = false) {
    let val = input.value.toUpperCase().trim();
    if (blur && !isNaN(parseFloat(val)) && val !== 'INC') {
        input.value = parseFloat(val).toFixed(2);
    }
    const color = getGPAColorJS(val);
    input.style.color = color;
    
    const row = input.closest('tr');
    let n = (val === 'INC' || val === '') ? 5.0 : parseFloat(val);
    if (!isNaN(n)) {
        n = Math.min(5, Math.max(1, n));
        const perf = Math.max(0, (5 - n) / 4 * 100);
        const bar = row.querySelector('.bar-gpa');
        bar.style.height = perf + '%';
        bar.style.background = color;
    }
    updateLiveRisk(row);
}

function liveUpdateAtt(input) {
    const row = input.closest('tr');
    const val = parseFloat(input.value) || 0;
    row.querySelector('.bar-att').style.height = Math.min(100, Math.max(0, val)) + '%';
    updateLiveRisk(row);
}

function updateLiveRisk(row) {
    const att = parseFloat(row.querySelector('input[name="attendance_pct"]').value) || 0;
    const gpaVal = row.querySelector('input[name="gpa"]').value.toUpperCase().trim();
    let gpaNum = (gpaVal === 'INC' || gpaVal === '') ? 5.0 : parseFloat(gpaVal);
    if (isNaN(gpaNum)) gpaNum = 5.0;
    gpaNum = Math.min(5, Math.max(1, gpaNum));

    const attRisk = (100 - att) * 1.25;
    const gpaRisk = ((gpaNum - 1) / 4) * 100;
    const riskScore = Math.round(Math.min(100, Math.max(attRisk, gpaRisk)));
    
    row.querySelector('.bar-risk').style.height = riskScore + '%';
    const pill = row.querySelector('.risk-display');
    const level = riskScore >= 75 ? 'high' : (riskScore >= 50 ? 'medium' : 'low');
    pill.className = `risk-pill risk-display risk-${level}`;
    pill.textContent = level.charAt(0).toUpperCase() + level.slice(1);
    row.dataset.riskScore = riskScore;
}

// ── Search filter ────────────────────────────────────────────
document.getElementById('searchInput').addEventListener('input', function() {
    const q = this.value.toLowerCase();
    document.querySelectorAll('#studentTable tbody tr').forEach(row => {
        row.style.display = row.textContent.toLowerCase().includes(q) ? '' : 'none';
    });
});

// ── Save row ─────────────────────────────────────────────────
async function saveRow(btn) {
    const row = btn.closest('tr');
    const uid = row.dataset.uid;

    const get = name => row.querySelector(`input[name="${name}"]`).value;

    const payload = new FormData();
    payload.append('ajax_save',       '1');
    payload.append('user_id',         uid);
    payload.append('year_level',      get('year_level'));
    payload.append('attendance_pct',  get('attendance_pct'));
    payload.append('gpa',             get('gpa'));

    btn.classList.add('saving');
    btn.textContent = 'Saving…';

    try {
        const res  = await fetch('dashboard.php', { method: 'POST', body: payload });
        const text = await res.text();
        let data;
        
        try { data = JSON.parse(text); } 
        catch(e) { throw new Error("Invalid server response"); }

        if (res.ok && data.success) {
            row.querySelector('input[name="attendance_pct"]').value = data.att_perf.toFixed(1);
            const gpaInp = row.querySelector('input[name="gpa"]');
            if (gpaInp.value.toUpperCase() !== 'INC') gpaInp.value = data.gpa_display;
            gpaInp.style.color = data.gpa_color;

            row.querySelector('.bar-att').style.height  = data.att_perf + '%';
            row.querySelector('.bar-gpa').style.height  = data.gpa_perf + '%';
            row.querySelector('.bar-gpa').style.background = data.gpa_color;
            row.querySelector('.bar-risk').style.height = data.risk_score + '%';
            
            // Update internal data for sorting
            row.dataset.riskScore = data.risk_score;

            // Update AI Prediction Label
            const pill = row.querySelector('.risk-display');
            pill.className = `risk-pill risk-display risk-${data.risk_level}`;
            pill.textContent = data.risk_level.charAt(0).toUpperCase() + data.risk_level.slice(1);
            btn.classList.remove('saving');
            btn.classList.add('saved');
            btn.textContent = '✓ Saved';
            setTimeout(() => { btn.classList.remove('saved'); btn.textContent = 'Save'; }, 2000);
            reSortTable();
            showToast(`Risk updated to ${data.risk_level.toUpperCase()}`, 'success');
            refreshStats();
        } else {
            throw new Error(data.message || 'Server error');
        }
    } catch (e) {
        btn.classList.remove('saving');
        btn.classList.add('error');
        btn.textContent = '✗ Error';
        setTimeout(() => { btn.classList.remove('error'); btn.textContent = 'Save'; }, 2500);
        showToast(e.message, 'error');
    }
}

function reSortTable() {
    const tbody = document.querySelector('#studentTable tbody');
    const rows = Array.from(tbody.querySelectorAll('tr'));
    rows.sort((a, b) => {
        const scoreA = parseInt(a.dataset.riskScore || 0);
        const scoreB = parseInt(b.dataset.riskScore || 0);
        return scoreB - scoreA; // Descending
    });
    rows.forEach(row => tbody.appendChild(row));
}

// ── Refresh stat cards via a lightweight fetch ───────────────
async function refreshStats() {
    try {
        const r = await fetch('dashboard_stats.php');
        const d = await r.json();
        if (!d) return;
        
        // Update Top Summary Cards
        document.getElementById('stat-total') .textContent = d.total;
        document.getElementById('stat-high')  .textContent = d.high;
        document.getElementById('stat-medium').textContent = d.medium;
        document.getElementById('stat-low')   .textContent = d.low;
    } catch(_) { /* silent */ }
}
// ── Toast helper ─────────────────────────────────────────────
let toastTimer;
function showToast(msg, type) {
    const toast = document.getElementById('toast');
    const dot   = document.getElementById('toast-dot');
    const span  = document.getElementById('toast-msg');
    dot.style.background = type === 'success' ? 'var(--success)' : 'var(--danger)';
    span.textContent = msg;
    toast.classList.add('show');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => toast.classList.remove('show'), 3000);
}

// ── Mark row dirty on any input change ───────────────────────
document.querySelectorAll('.edit-input').forEach(inp => {
    inp.addEventListener('change', () => {
        const btn = inp.closest('tr').querySelector('.btn-save');
        if (!btn.classList.contains('saving')) {
            btn.textContent = 'Save';
            btn.classList.remove('saved','error');
        }
    });
});

// ── Automatic background refresh for stats ──────────────────
setInterval(refreshStats, 5000);
</script>
</body>
</html>