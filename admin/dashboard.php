<?php
// ============================================================
//  admin/dashboard.php
// ============================================================
require_once '../config/db.php';
require_once '../config/session.php';
require_admin();

// Ensure $pdo is available
if (!isset($pdo) || !$pdo instanceof PDO) {
    die('Database connection not established. Check db.php.');
}

try {
    $total_students = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'student'")->fetchColumn();
    $total_teachers = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'teacher'")->fetchColumn();
    $total_admins   = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn();

    $recent_interventions = $pdo->query("
        SELECT i.type, i.notes, i.status, i.created_at,
               student_user.fullname AS student_name,
               teacher.fullname AS teacher_name
        FROM interventions i
        JOIN students s ON s.id = i.student_id
        JOIN users student_user ON student_user.id = s.user_id
        JOIN users teacher ON teacher.id = i.teacher_id
        ORDER BY i.created_at DESC
        LIMIT 8
    ")->fetchAll();

    $recommendations = $pdo->query("
        SELECT u.fullname, s.attendance_pct, s.gpa, s.risk_score
        FROM students s
        JOIN users u ON u.id = s.user_id
        WHERE s.risk_score >= 50
        ORDER BY s.risk_score DESC, s.attendance_pct ASC
        LIMIT 6
    ")->fetchAll();
} catch (PDOException $e) {
    die('Query failed: ' . $e->getMessage());
}

$admin_name = clean($_SESSION['user_name']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Admin Dashboard</title>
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
    --success: #10b981;
}
body { 
    font-family: 'DM Sans',sans-serif; 
    background: var(--bg); 
    color: var(--text); 
    min-height: 100vh; 
}

/* Header */
.header {
    background: var(--surface);
    border-bottom: 1px solid var(--border);
    padding: 0 24px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    height: 60px;
    position: sticky; top: 0; z-index: 10;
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
.header-right a:hover { 
    text-decoration: underline; 
}

/* Nav */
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

/* Content */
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

/* Stats grid */
.stats { 
    display: grid; 
    grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); 
    gap: 16px; 
    margin-bottom: 28px; 
}
.stat {
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: 12px;
    padding: 20px;
    transition: border-color .2s;
}
.stat:hover { 
    border-color: var(--accent); 
}
.stat-label { 
    font-size: 12px; 
    text-transform: uppercase; 
    letter-spacing: .5px; 
    color: var(--muted); 
    margin-bottom: 10px; 
}
.stat-value { 
    font-family: 'Sora',sans-serif; 
    font-size: 36px; 
    font-weight: 700; 
}
.stat-value.danger { 
    color: var(--danger); 
}
.stat-value.warning { 
    color: var(--accent); 
}

/* Quick links */
.quick { 
    display: grid; 
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); 
    gap: 14px; 
}
.quick-card {
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: 12px;
    padding: 20px;
    text-decoration: none;
    color: var(--text);
    transition: border-color .2s, transform .15s;
    display: flex; 
    align-items: center; 
    gap: 14px;
}
.quick-card:hover { 
    border-color: var(--accent); 
    transform: translateY(-2px); 
}
.quick-icon {
    font-size: 26px; 
}
.quick-card h3 { 
    font-size: 14px; 
    font-weight: 600; 
    margin-bottom: 4px; 
}
.quick-card p { 
    font-size: 12px; 
    color: var(--muted); 
}

/* Intervention and recommendation panels */
.dashboard-grid { 
    display: grid; 
    grid-template-columns: 1.2fr .8fr; 
    gap: 16px; 
    margin-top: 28px; 
}
.panel { 
    background: var(--surface); 
    border: 1px solid var(--border); 
    border-radius: 12px; 
    overflow: hidden; 
}
.panel-header { 
    padding: 18px 20px; 
    border-bottom: 1px solid var(--border); 
    display: flex; 
    align-items: center; 
    justify-content: space-between; 
    gap: 12px; 
}
.panel-title { 
    font-family: 'Sora',sans-serif; 
    font-size: 15px; 
    font-weight: 600; 
}
.panel-link { 
    color: var(--accent); 
    font-size: 12px; 
    text-decoration: none; 
    white-space: nowrap; 
}
.panel-link:hover {
    text-decoration: underline; 
}
.panel-body { 
    padding: 4px 20px; 
}
.feed-item { 
    padding: 14px 0; 
    border-bottom: 1px solid rgba(31,41,55,.7); 
}
.feed-item:last-child { 
    border-bottom: none; 
}
.feed-top { 
    display: flex; 
    align-items: center; 
    justify-content: space-between; 
    gap: 10px; 
    margin-bottom: 5px; 
}
.feed-name { 
    font-size: 13px; 
    font-weight: 600; 
}
.feed-date { 
    font-size: 11px; 
    color: var(--muted); 
    white-space: nowrap; 
}
.feed-meta { 
    color: var(--muted); 
    font-size: 12px; 
    margin-bottom: 5px; 
}
.feed-notes { 
    color: var(--muted); 
    font-size: 12px; 
    line-height: 1.45; 
}
.status-pill, .risk-pill { 
    display: inline-block; 
    padding: 3px 8px; 
    border-radius: 20px; 
    font-size: 10px; 
    font-weight: 600; 
    text-transform: uppercase; 
    letter-spacing: .3px; 
}
.status-open { 
    background: rgba(239,68,68,.15); 
    color: #fca5a5; 
    border: 1px solid rgba(239,68,68,.3); 
}
.status-in_progress { 
    background: rgba(245,158,11,.15); 
    color: #fde68a; 
    border: 1px solid rgba(245,158,11,.3); 
}
.status-resolved {
    background: rgba(16,185,129,.15); 
    color: #6ee7b7; 
    border: 1px solid rgba(16,185,129,.3); 
}
.risk-high { 
    background: rgba(239,68,68,.15); 
    color: #fca5a5; 
    border: 1px solid rgba(239,68,68,.3); 
}
.risk-medium { 
    background: rgba(245,158,11,.15); 
    color: #fde68a; 
    border: 1px solid rgba(245,158,11,.3); 
}
.recommendation { 
    padding: 14px 0; 
    border-bottom: 1px solid rgba(31,41,55,.7); 
}
.recommendation:last-child { 
    border-bottom: none; 
}
.recommendation-head { 
    display: flex; 
    align-items: center; 
    justify-content: space-between; 
    gap: 8px; 
    margin-bottom: 6px; 
}
.recommendation-name { 
    font-size: 13px; 
    font-weight: 600; 
}
.recommendation p { 
    color: var(--muted); 
    font-size: 12px; 
    line-height: 1.45; 
}
.empty-panel { 
    padding: 22px 0; 
    color: var(--muted); 
    font-size: 13px; 
}
@media (max-width: 760px) { .dashboard-grid { grid-template-columns: 1fr; } }
</style>
</head>
<body>

<div class="header">
    <div class="header-brand">
        📊 Dashboard <span>Admin</span>
    </div>
    <div class="header-right">
        👤 <?= $admin_name ?>
        <a href="logout.php">Logout</a>
    </div>
</div>

<nav class="nav">
    <a href="dashboard.php" class="active">Dashboard</a>
    <a href="manage_users.php">Manage Users</a>
    <a href="reports.php">Reports</a>
    <a href="settings.php">Settings</a>
</nav>

<div class="content">
    <h1 class="page-title">Overview</h1>

    <div class="stats">
        <div class="stat">
            <div class="stat-label">Total Students</div>
            <div class="stat-value"><?= $total_students ?></div>
        </div>
        <div class="stat">
            <div class="stat-label">Total Instructors</div>
            <div class="stat-value"><?= $total_teachers ?></div>
        </div>
        <div class="stat">
            <div class="stat-label">Administrators</div>
            <div class="stat-value"><?= $total_admins ?></div>
        </div>
    </div>

    <div class="quick">
        <a href="manage_users.php" class="quick-card">
            <div class="quick-icon">👥</div>
            <div>
                <h3>Manage Users</h3>
                <p>Add, remove, or toggle admin status</p>
            </div>
        </a>
        <a href="reports.php" class="quick-card">
            <div class="quick-icon">📊</div>
            <div>
                <h3>Reports</h3>
                <p>View at-risk student reports</p>
            </div>
        </a>
        <a href="settings.php" class="quick-card">
            <div class="quick-icon">✉️</div>
            <div>
                <h3>Email Settings</h3>
                <p>Configure forgot password email delivery</p>
            </div>
        </a>
    </div>

    <div class="dashboard-grid">
        <section class="panel">
            <div class="panel-header">
                <h2 class="panel-title">Recent Interventions</h2>
                <a class="panel-link" href="reports.php">View reports</a>
            </div>
            <div class="panel-body">
                <?php if (empty($recent_interventions)): ?>
                    <p class="empty-panel">No interventions have been logged yet.</p>
                <?php else: ?>
                    <?php foreach ($recent_interventions as $intervention): ?>
                        <div class="feed-item">
                            <div class="feed-top">
                                <span class="feed-name"><?= clean($intervention['student_name']) ?></span>
                                <span class="feed-date"><?= date('M d, Y h:i A', strtotime($intervention['created_at'])) ?></span>
                            </div>
                            <div class="feed-meta">
                                <?= clean(ucwords(str_replace('_', ' ', $intervention['type'] ?? 'Intervention'))) ?>
                                by <?= clean($intervention['teacher_name']) ?>
                                <span class="status-pill status-<?= clean($intervention['status']) ?>"><?= clean(str_replace('_', ' ', $intervention['status'])) ?></span>
                            </div>
                            <p class="feed-notes"><?= clean($intervention['notes']) ?></p>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </section>

        <section class="panel">
            <div class="panel-header">
                <h2 class="panel-title">Recommendations</h2>
                <a class="panel-link" href="reports.php">View at-risk</a>
            </div>
            <div class="panel-body">
                <?php if (empty($recommendations)): ?>
                    <p class="empty-panel">No recommendations at this time.</p>
                <?php else: ?>
                    <?php foreach ($recommendations as $recommendation):
                        $recommendationRisk = (int)$recommendation['risk_score'];
                        $riskClass = $recommendationRisk >= 75 ? 'risk-high' : 'risk-medium';
                        if ((float)$recommendation['attendance_pct'] < 75) {
                            $recommendationText = 'Schedule an attendance follow-up and identify barriers to regular participation.';
                        } else {
                            $recommendationText = 'Prioritize academic support, tutoring, or a study plan review.';
                        }
                    ?>
                        <div class="recommendation">
                            <div class="recommendation-head">
                                <span class="recommendation-name"><?= clean($recommendation['fullname']) ?></span>
                                <span class="risk-pill <?= $riskClass ?>"><?= $recommendationRisk >= 75 ? 'High' : 'Medium' ?> risk</span>
                            </div>
                            <p><?= clean($recommendationText) ?></p>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </section>
    </div>
</div>
</body>
</html>