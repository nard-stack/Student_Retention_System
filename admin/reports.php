<?php
// ============================================================
//  admin/reports.php
// ============================================================
require_once '../config/db.php';
require_once '../config/session.php';
require_admin();

// At-risk students
$at_risk = $pdo->query("
    SELECT u.fullname, u.email, s.year_level, s.attendance_pct, s.gpa, s.risk_score
    FROM students s
    JOIN users u ON u.id = s.user_id
    WHERE s.risk_score >= 50
    ORDER BY s.risk_score DESC
")->fetchAll();

// Risk distribution counts
$high   = $pdo->query("SELECT COUNT(*) FROM students WHERE risk_score >= 75")->fetchColumn();
$medium = $pdo->query("SELECT COUNT(*) FROM students WHERE risk_score >= 50 AND risk_score < 75")->fetchColumn();
$low    = $pdo->query("SELECT COUNT(*) FROM students WHERE risk_score < 50")->fetchColumn();

$admin_name = clean($_SESSION['user_name']);
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Reports — Admin</title>
<link href="https://fonts.googleapis.com/css2?family=Sora:wght@400;600;700&family=DM+Sans:wght@300;400;500&display=swap" rel="stylesheet">

<style>
*, *::before, *::after { 
    box-sizing: border-box; 
    margin: 0; 
    padding: 0; 
}
:root {
    --bg: #0a0f1e; 
    --surface: #111827; 
    --border: #1f2937;
    --accent: #f59e0b; 
    --text: #f9fafb; 
    --muted: #6b7280;
    --danger: #ef4444; 
    --warning: #f59e0b; 
    --success: #10b981; 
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
    display: flex; 
    align-items: center; 
    gap: 10px; 
}
.header-brand span { 
    background: rgba(245,158,11,.15); 
    border: 1px solid rgba(245,158,11,.3); 
    color: var(--accent); 
    font-size: 11px; 
    font-weight: 600; 
    letter-spacing: 1px; 
    text-transform: uppercase; 
    padding: 3px 10px; 
    border-radius: 20px; 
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
    max-width: 1200px; 
    margin: 0 auto; 
}
.page-title { 
    font-family: 'Sora',sans-serif; 
    font-size: 22px; 
    font-weight: 700; 
    margin-bottom: 24px; 
}
.stats { 
    display: grid; 
    grid-template-columns: repeat(3, 1fr); 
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
    font-size: 36px; 
    font-weight: 700; 
}
.stat-value.high { 
    color: var(--success); 
}
.stat-value.medium { 
    color: var(--warning); 
}
.stat-value.low { 
    color: var(--danger); 
}

/* AI Visualization Styles */
.ai-viz-container { 
    display: flex; 
    align-items: center; 
    gap: 12px; 
}
.ai-graph {
    display: flex; 
    align-items: flex-end; 
    gap: 3px;
    height: 24px; 
    width: 40px; 
    background: rgba(255,255,255,0.03);
    padding: 3px; 
    border-radius: 4px; 
    border: 1px solid var(--border);
}
.ai-bar { 
    flex: 1; 
    border-radius: 1px; 
    min-height: 2px; 
}
.bar-att  {
    background: #3b82f6; 
    opacity: 0.7; 
}
.bar-gpa  { 
    background: #10b981; 
    opacity: 0.7; 
}
.bar-risk { 
    background: #ef4444; 
}
.table-card { 
    background: var(--surface); 
    border: 1px solid var(--border); 
    border-radius: 12px; 
    overflow: hidden; 
}
table { 
    width: 100%; 
    border-collapse: collapse; 
}
thead { 
    background: rgba(255,255,255,.03); 
}
th { 
    padding: 12px 16px; 
    font-size: 11px; 
    font-weight: 600; 
    text-transform: uppercase; 
    letter-spacing: .5px; 
    color: var(--muted); 
    text-align: left; 
    border-bottom: 1px solid var(--border); 
}
td { 
    padding: 13px 16px; 
    font-size: 13px; 
    border-bottom: 1px solid rgba(31,41,55,.6); 
    vertical-align: middle; 
}
tr:last-child td { 
    border-bottom: none; 
}
tr:hover td { 
    background: rgba(255,255,255,.02); 
}
.risk-pill { 
    display: inline-block; 
    padding: 3px 10px; 
    border-radius: 20px; 
    font-size: 11px; 
    font-weight: 700; 
}
.risk-high   { 
    background: rgba(16,185,129,.15);  
    color: #6ee7b7; 
    border: 1px solid rgba(16,185,129,.3); 
}
.risk-medium { 
    background: rgba(245,158,11,.15); 
    color: #fde68a; 
    border: 1px solid rgba(245,158,11,.3); 
}
</style>
</head>

<body>
<div class="header">
    <div class="header-brand">📝 Reports <span>Admin</span></div>
    <div class="header-right">👤 <?= $admin_name ?> <a href="logout.php">Logout</a></div>
</div>

<nav class="nav">
    <a href="dashboard.php">Dashboard</a>
    <a href="manage_users.php">Manage Users</a>
    <a href="reports.php" class="active">Reports</a>
    <a href="settings.php">Settings</a>
</nav>

<div class="content">
    <h1 class="page-title">At-Risk Student Reports</h1>

    <div class="stats">
        <div class="stat">
            <div class="stat-label">🟢 High Risk (≥75)</div>
            <div class="stat-value high"><?= $high ?></div>
        </div>
        <div class="stat">
            <div class="stat-label">🟡 Medium Risk (50–74)</div>
            <div class="stat-value medium"><?= $medium ?></div>
        </div>
        <div class="stat">
            <div class="stat-label">🔴 Low Risk (&lt;50)</div>
            <div class="stat-value low"><?= $low ?></div>
        </div>
    </div>

    <div class="table-card">
        <table>
            <thead>
                <tr>
                    <th>Student Name</th>
                    <th>Email</th>
                    <th>Year Level</th>
                    <th>Attendance %</th>
                    <th>GPA</th>
                    <th>AI Analysis</th>
                    <th>AI Risk Prediction</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($at_risk)): ?>
                <tr><td colspan="7" style="text-align:center;color:var(--muted);padding:30px;">No at-risk students found.</td></tr>
            <?php else: ?>
                <?php foreach ($at_risk as $s): 
                    $g_val = ($s['gpa'] === 'INC') ? 5.0 : (float)($s['gpa'] ?? 5.0);
                    $g_perf = max(0, (5 - $g_val) / 4 * 100);
                    $a_perf = (float)$s['attendance_pct'];
                    $g_color_hex = ($g_val <= 1.75) ? '#10b981' : ($g_val <= 3.0 ? '#f59e0b' : '#ef4444');
                    $g_class = ($g_val <= 1.75) ? 'success' : ($g_val <= 3.0 ? 'warning' : 'danger');
                ?>
                <tr>
                    <td style="font-weight:500"><?= clean($s['fullname']) ?></td>
                    <td style="color:var(--muted)"><?= clean($s['email']) ?></td>
                    <td><?= clean($s['year_level'] ?? '—') ?></td>
                    <td><?= number_format($s['attendance_pct'], 1) ?>%</td>
                    <td style="color: var(--<?= $g_class ?>); font-weight: 600;">
                        <?= clean($s['gpa'] ?? '—') ?>
                    </td>
                    <td>
                        <div class="ai-viz-container">
                            <div class="ai-graph" title="Blue: Attendance | Green: GPA | Red: Risk">
                                <div class="ai-bar bar-att"  style="height: <?= $a_perf ?>%"></div>
                                <div class="ai-bar bar-gpa"  style="height: <?= $g_perf ?>%; background: <?= $g_color_hex ?>;"></div>
                                <div class="ai-bar bar-risk" style="height: <?= $s['risk_score'] ?>%"></div>
                            </div>
                        </div>
                    </td>
                    <td>
                        <?php if ($s['risk_score'] >= 75): ?>
                            <span class="risk-pill risk-high">High</span>
                        <?php else: ?>
                            <span class="risk-pill risk-medium">Medium</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
</body>
</html>