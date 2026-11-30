<?php
// ============================================================
//  admin/manage_users.php
// ============================================================
require_once '../config/db.php';
require_once '../config/session.php';
require_admin();

$success = '';
$error   = '';

// ── ADD ADMIN ────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add_admin') {
    csrf_verify();
    $fullname = trim($_POST['fullname'] ?? '');
    $email    = trim($_POST['email']    ?? '');
    $password = $_POST['password']      ?? '';

    if (empty($fullname) || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8) {
        $error = "All fields required. Password must be at least 8 characters.";
    } else {
        $chk = $pdo->prepare("SELECT id FROM users WHERE email = ?");
        $chk->execute([$email]);
        if ($chk->fetch()) {
            $error = "That email is already registered.";
        } else {
            $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
            $ins  = $pdo->prepare("INSERT INTO users (fullname, email, password, role) VALUES (?, ?, ?, 'admin')");
            $ins->execute([clean($fullname), $email, $hash]);
            $success = "Admin account created successfully.";
        }
    }
}

// ── REMOVE / DEACTIVATE USER ─────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'remove_user') {
    csrf_verify();
    $target_id = (int)($_POST['user_id'] ?? 0);

    // Prevent self-removal
    if ($target_id === (int)$_SESSION['user_id']) {
        $error = "You cannot remove your own account.";
    } else {
        $pdo->prepare("UPDATE users SET status = 'inactive' WHERE id = ?")->execute([$target_id]);
        $success = "User deactivated.";
    }
}

// ── REACTIVATE USER ──────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'activate_user') {
    csrf_verify();
    $target_id = (int)($_POST['user_id'] ?? 0);
    $pdo->prepare("UPDATE users SET status = 'active' WHERE id = ?")->execute([$target_id]);
    $success = "User reactivated.";
}

// ── DELETE USER ──────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_user') {
    csrf_verify();
    $target_id = (int)($_POST['user_id'] ?? 0);

    if ($target_id === (int)$_SESSION['user_id']) {
        $error = "You cannot delete your own account.";
    } else {
        $pdo->prepare("DELETE FROM users WHERE id = ?")->execute([$target_id]);
        $success = "User permanently deleted.";
    }
}

// ── PROMOTE TO ADMIN ─────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'make_admin') {
    csrf_verify();
    $target_id = (int)($_POST['user_id'] ?? 0);
    $pdo->prepare("UPDATE users SET role = 'admin' WHERE id = ? AND role = 'teacher'")->execute([$target_id]);
    $success = "User promoted to admin.";
}

// ── DEMOTE ADMIN ─────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'demote_admin') {
    csrf_verify();
    $target_id = (int)($_POST['user_id'] ?? 0);
    if ($target_id === (int)$_SESSION['user_id']) {
        $error = "You cannot demote yourself.";
    } else {
        $pdo->prepare("UPDATE users SET role = 'teacher' WHERE id = ? AND role = 'admin'")->execute([$target_id]);
        $success = "Admin demoted to instructor.";
    }
}

// ── ASSIGN OFFICE ROLE ──────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'change_role') {
    csrf_verify();
    $target_id = (int)($_POST['user_id'] ?? 0);
    $new_role = $_POST['role'] ?? '';
    $allowedRoles = ['teacher'];

    if ($target_id === (int)$_SESSION['user_id']) {
        $error = "You cannot change your own role.";
    } elseif (!in_array($new_role, $allowedRoles, true)) {
        $error = "Please select a valid office role.";
    } else {
        $stmt = $pdo->prepare("UPDATE users SET role = ? WHERE id = ? AND role IN ('teacher')");
        $stmt->execute([$new_role, $target_id]);
        $success = "User role updated.";
    }
}

// ── GENERATE INSTRUCTOR INVITE ──────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'generate_invite') {
    csrf_verify();
    $code = strtoupper(bin2hex(random_bytes(4)));
    $stmt = $pdo->prepare("INSERT INTO teacher_invites (code, is_used) VALUES (?, 0)");
    $stmt->execute([$code]);
    $success = "New invite code generated: <strong>$code</strong>";
}

// ── EDIT USER ─────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'edit_user') {
    csrf_verify();

    $target_id = (int)($_POST['user_id'] ?? 0);
    $fullname = trim($_POST['fullname'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $role = $_POST['role'] ?? 'student';
    $status = $_POST['status'] ?? 'active';
    $allowedRoles = ['admin', 'teacher', 'student'];
    $allowedStatus = ['active', 'inactive'];

    if (empty($fullname) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Name and valid email are required.";
    } elseif (!in_array($role, $allowedRoles, true) || !in_array($status, $allowedStatus, true)) {
        $error = "Please select valid user details.";
    } else {
        $dup = $pdo->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
        $dup->execute([$email, $target_id]);
        if ($dup->fetch()) {
            $error = "That email address is already in use.";
        } else {
            $pdo->beginTransaction();
            try {
                $userStmt = $pdo->prepare("UPDATE users SET fullname = ?, email = ?, role = ?, status = ? WHERE id = ?");
                $userStmt->execute([clean($fullname), $email, $role, $status, $target_id]);

                $student_id_no = trim($_POST['student_id_no'] ?? '');
                $phone = trim($_POST['phone'] ?? '');
                $address = trim($_POST['address'] ?? '');
                $guardian_name = trim($_POST['guardian_name'] ?? '');
                $guardian_phone = trim($_POST['guardian_phone'] ?? '');
                $course = trim($_POST['course'] ?? '');
                $year_level = trim($_POST['year_level'] ?? '');
                $section = trim($_POST['section'] ?? '');
                $sex = trim($_POST['sex'] ?? '');
                $age = trim($_POST['age'] ?? '');
                $gpa = trim($_POST['gpa'] ?? '');
                $risk_score = trim($_POST['risk_score'] ?? '');
                $date_of_birth = trim($_POST['date_of_birth'] ?? '');

                if ($role === 'student') {
                    $studentStmt = $pdo->prepare("INSERT INTO students (user_id, student_id_no, phone, address, guardian_name, guardian_phone, course, year_level, section, sex, age, gpa, risk_score)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                        ON DUPLICATE KEY UPDATE
                            student_id_no = VALUES(student_id_no),
                            phone = VALUES(phone),
                            address = VALUES(address),
                            guardian_name = VALUES(guardian_name),
                            guardian_phone = VALUES(guardian_phone),
                            course = VALUES(course),
                            year_level = VALUES(year_level),
                            section = VALUES(section),
                            sex = VALUES(sex),
                            age = VALUES(age),
                            gpa = VALUES(gpa),
                            risk_score = VALUES(risk_score)");
                    $studentStmt->execute([
                        $target_id,
                        $student_id_no !== '' ? clean($student_id_no) : null,
                        $phone !== '' ? clean($phone) : null,
                        $address !== '' ? clean($address) : null,
                        $guardian_name !== '' ? clean($guardian_name) : null,
                        $guardian_phone !== '' ? clean($guardian_phone) : null,
                        $course !== '' ? clean($course) : null,
                        $year_level !== '' ? clean($year_level) : null,
                        $section !== '' ? clean($section) : null,
                        $sex !== '' ? clean($sex) : null,
                        $age !== '' ? (int)$age : null,
                        $gpa !== '' ? clean($gpa) : null,
                        $risk_score !== '' ? (int)$risk_score : null,
                    ]);
                } elseif ($role === 'teacher') {
                    $teacherStmt = $pdo->prepare("INSERT INTO teachers (user_id, phone, date_of_birth)
                        VALUES (?, ?, ?)
                        ON DUPLICATE KEY UPDATE
                            phone = VALUES(phone),
                            date_of_birth = VALUES(date_of_birth)");
                    $teacherStmt->execute([
                        $target_id,
                        $phone !== '' ? clean($phone) : null,
                        $date_of_birth !== '' ? clean($date_of_birth) : null,
                    ]);
                }

                $pdo->commit();
                $success = "User information updated successfully.";
            } catch (Exception $e) {
                $pdo->rollBack();
                $error = "An error occurred while updating the user.";
            }
        }
    }
}

// ── FETCH ALL USERS ──────────────────────────────────────────
$filter = $_GET['role'] ?? 'all';
$allowedFilters = ['all', 'admin', 'teacher', 'guidance', 'sao', 'student'];
if (!in_array($filter, $allowedFilters)) $filter = 'all';

if ($filter === 'all') {
    $users = $pdo->query("SELECT u.*, s.student_id_no, s.date_of_birth AS student_dob, s.age, s.phone AS student_phone, s.address, s.guardian_name, s.guardian_phone, s.course, s.year_level, s.section, s.sex, s.attendance_pct, s.gpa, s.risk_score, t.date_of_birth AS teacher_dob, t.phone AS teacher_phone FROM users u LEFT JOIN students s ON s.user_id = u.id LEFT JOIN teachers t ON t.user_id = u.id ORDER BY u.role, u.fullname")->fetchAll();
} else {
    $stmt = $pdo->prepare("SELECT u.*, s.student_id_no, s.date_of_birth AS student_dob, s.age, s.phone AS student_phone, s.address, s.guardian_name, s.guardian_phone, s.course, s.year_level, s.section, s.sex, s.attendance_pct, s.gpa, s.risk_score, t.date_of_birth AS teacher_dob, t.phone AS teacher_phone FROM users u LEFT JOIN students s ON s.user_id = u.id LEFT JOIN teachers t ON t.user_id = u.id WHERE u.role = ? ORDER BY u.fullname");
    $stmt->execute([$filter]);
    $users = $stmt->fetchAll();
}

// Fetch active invite codes
$active_invites = $pdo->query("SELECT code FROM teacher_invites WHERE is_used = 0 ORDER BY created_at DESC")->fetchAll();

$admin_name = clean($_SESSION['user_name']);
$roleLabels = [
    'admin' => 'Admin',
    'teacher' => 'Instructor',
    'student' => 'Student',
];
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Manage Users — Admin</title>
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
.page-header { 
    display: flex; 
    align-items: center; 
    justify-content: space-between; 
    margin-bottom: 24px; 
    flex-wrap: wrap; 
    gap: 12px; 
}
.page-title { 
    font-family: 'Sora',sans-serif; 
    font-size: 22px; 
    font-weight: 700; 
}
.alert { 
    padding: 12px 16px; 
    border-radius: var(--radius); 
    font-size: 14px; 
    margin-bottom: 20px; 
}
.alert-success { 
    background: rgba(16,185,129,.12); 
    border: 1px solid rgba(16,185,129,.3); 
    color: #6ee7b7; 
}
.alert-danger  { 
    background: rgba(239,68,68,.12);  
    border: 1px solid rgba(239,68,68,.3);  
    color: #fca5a5; 
}
/* Add admin form */
.add-admin-card {
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: 12px;
    padding: 22px;
    margin-bottom: 28px;
}
.add-admin-card h2 { 
    font-family: 'Sora',sans-serif; 
    font-size: 15px; 
    font-weight: 600; 
    margin-bottom: 16px; 
    color: var(--accent); 
}
.form-row { 
    display: grid; 
    grid-template-columns: 1fr 1fr 1fr auto; 
    gap: 12px; 
    align-items: end; 
}
.form-group { 
    display: flex; 
    flex-direction: column; 
    gap: 6px; 
}
.form-group label { 
    font-size: 11px; 
    text-transform: uppercase; 
    letter-spacing: .5px; color: var(--muted); 
    font-weight: 500; 
}
input {
    padding: 9px 12px;
    background: var(--bg);
    border: 1px solid var(--border);
    border-radius: var(--radius);
    color: var(--text);
    font-family: 'DM Sans',sans-serif;
    font-size: 13px;
    outline: none;
    transition: border-color .2s;
}
input:focus { 
    border-color: var(--accent); 
    box-shadow: 0 0 0 3px rgba(245,158,11,.12); 
}
.btn { 
    padding: 9px 18px; 
    border: none; 
    border-radius: var(--radius); 
    font-family: 'Sora',sans-serif; 
    font-size: 13px; 
    font-weight: 600; 
    cursor: pointer; 
    transition: opacity .2s, transform .1s; 
    white-space: nowrap; 
}
.btn:active { 
    transform: scale(.97); 
}
.btn-primary { 
    background: var(--accent); 
    color: #000; 
}
.btn-primary:hover { 
    opacity: .9; 
}
.btn-danger  { 
    background: rgba(239,68,68,.15); 
    color: #fca5a5; 
    border: 1px solid rgba(239,68,68,.3); 
}
.btn-danger:hover { 
    background: rgba(239,68,68,.25); 
}
.btn-success { 
    background: rgba(16,185,129,.15); 
    color: #6ee7b7; 
    border: 1px solid rgba(16,185,129,.3); 
}
.btn-success:hover { 
    background: rgba(16,185,129,.25); 
}
.btn-muted   { 
    background: rgba(107,114,128,.15); 
    color: var(--muted); 
    border: 1px solid rgba(107,114,128,.2); 
}
.btn-muted:hover { 
    background: rgba(107,114,128,.25); 
}
.btn-sm { 
    padding: 5px 12px; 
    font-size: 12px; 
}

/* Filter tabs */
.filter-tabs { 
    display: flex; 
    gap: 4px; 
    margin-bottom: 16px; 
}
.filter-tab { 
    padding: 7px 16px; 
    border-radius: 20px; 
    font-size: 13px; 
    font-weight: 500; 
    text-decoration: none; 
    color: var(--muted); 
    border: 1px solid transparent; 
    transition: all .2s; 
}
.filter-tab:hover { 
    color: var(--text); 
}
.filter-tab.active { 
    background: var(--surface); 
    border-color: var(--border); 
    color: var(--text); 
}

/* Table */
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
.role-badge { 
    display: inline-block; 
    padding: 3px 10px; 
    border-radius: 20px; 
    font-size: 11px; 
    font-weight: 600; 
    text-transform: uppercase; 
    letter-spacing: .5px; 
}
.role-admin   { 
    background: rgba(245,158,11,.15); 
    color: var(--accent); 
    border: 1px solid rgba(245,158,11,.25); 
}
.role-teacher { 
    background: rgba(59,130,246,.15); 
    color: #93c5fd; 
    border: 1px solid rgba(59,130,246,.25); 
}
.role-guidance, .role-sao { 
    background: rgba(45,212,191,.15); 
    color: #99f6e4; 
    border: 1px solid rgba(45,212,191,.25); 
}
.role-student { 
    background: rgba(16,185,129,.15); 
    color: #6ee7b7; 
    border: 1px solid rgba(16,185,129,.25); 
}
.status-badge { 
    display: inline-block; 
    padding: 2px 8px; 
    border-radius: 20px; 
    font-size: 11px; 
    font-weight: 500; 
}
.status-active   { 
    background: rgba(16,185,129,.12); 
    color: #6ee7b7; 
}
.status-inactive { 
    background: rgba(239,68,68,.12);  
    color: #fca5a5; 
}
.actions { 
    display: flex; 
    gap: 6px; 
    flex-wrap: wrap; 
}
.user-detail-btn,
.user-edit-btn { 
    background: rgba(148,163,184,.12); 
    color: #cbd5e1; 
    border: 1px solid rgba(148,163,184,.2); 
}
.user-detail-btn:hover,
.user-edit-btn:hover { 
    background: rgba(148,163,184,.22); 
}
.modal { 
    position: fixed; 
    inset: 0; 
    background: rgba(2,6,23,.7); 
    display: none; 
    align-items: center; 
    justify-content: center; 
    padding: 20px; 
    z-index: 50; 
}
.modal.active { 
    display: flex; 
}
.modal-dialog { 
    width: min(700px, 100%); 
    max-height: calc(100vh - 40px); 
    display: flex; 
    flex-direction: column; 
    background: var(--surface); 
    border: 1px solid var(--border); 
    border-radius: 12px; 
    overflow: hidden; 
}
.modal-header { 
    display: flex; 
    align-items: center; 
    justify-content: space-between; 
    gap: 12px;
    border-bottom: 1px solid var(--border); 
    padding: 16px 18px; 
}
.modal-header h3 { 
    font-family: 'Sora',sans-serif; 
    font-size: 18px; 
}
.modal-close { 
    background: none; 
    border: none; 
    color: var(--muted); 
    font-size: 24px; 
    cursor: pointer; 
}
.modal-body { 
    min-height: 0; 
    padding: 18px; 
    display: grid; 
    gap: 12px; 
    overflow-y: auto; 
    overscroll-behavior: contain; 
    scrollbar-width: none; 
}
.modal-body::-webkit-scrollbar { 
    display: none; 
}
.detail-grid { 
    display: grid; 
    grid-template-columns: repeat(2, minmax(0, 1fr)); 
    gap: 12px; 
}
.detail-item { 
    background: var(--bg); 
    border: 1px solid var(--border); 
    border-radius: 8px; 
    padding: 10px 12px; 
}
.detail-item label {
    display: block; 
    color: var(--muted); 
    font-size: 11px; 
    text-transform: uppercase; 
    letter-spacing: .5px; 
    margin-bottom: 4px; 
}
.detail-item strong { 
    font-size: 14px; 
    word-break: break-word; 
}
.empty-detail { 
    color: var(--muted); 
    font-style: italic; 
}
.form-grid { 
    display: grid; 
    grid-template-columns: repeat(2, minmax(0, 1fr)); 
    gap: 12px; 
}
.modal-form .form-group { 
    display: flex; 
    flex-direction: column; 
    gap: 6px; 
}
.modal-form label { 
    font-size: 11px; 
    text-transform: uppercase; 
    letter-spacing: .5px; 
    color: var(--muted); 
    font-weight: 500; 
}
.modal-form input,
.modal-form select { 
    width: 100%; 
    padding: 9px 10px; 
    background: var(--bg); 
    border: 1px solid var(--border); 
    border-radius: 8px; 
    color: var(--text); 
    font-family: 'DM Sans',sans-serif; 
}
.modal-form input:focus,
.modal-form select:focus { 
    border-color: var(--accent); 
    outline: none; 
}
@media (max-width: 768px) {
    .form-row { grid-template-columns: 1fr; 
}
    .detail-grid,
    .form-grid { 
        grid-template-columns: 1fr; 
}
    .table-card { 
        overflow-x: auto; 
}
}
</style>
</head>

<body>
<div class="header">
    <div class="header-brand">👤 Manage Users <span>Admin</span></div>
    <div class="header-right">👤 <?= $admin_name ?> <a href="logout.php">Logout</a></div>
</div>

<nav class="nav">
    <a href="dashboard.php">Dashboard</a>
    <a href="manage_users.php" class="active">Manage Users</a>
    <a href="reports.php">Reports</a>
    <a href="settings.php">Settings</a>
</nav>

<div class="content">
    <div class="page-header">
        <h1 class="page-title">Manage Users</h1>
    </div>

    <?php if ($success): ?>
        <div class="alert alert-success">✅ <?= clean($success) ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="alert alert-danger">⚠️ <?= clean($error) ?></div>
    <?php endif; ?>

    <!-- Add Admin Form -->
    <div class="add-admin-card">
        <h2>➕ Add New Administrator</h2>
        <form method="POST" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="add_admin">
            <div class="form-row">
                <div class="form-group">
                    <label>Full Name</label>
                    <input type="text" name="fullname" placeholder="Juan dela Cruz" required>
                </div>
                <div class="form-group">
                    <label>Email Address</label>
                    <input type="email" name="email" placeholder="admin@school.edu" required>
                </div>
                <div class="form-group">
                    <label>Temporary Password</label>
                    <input type="password" name="password" placeholder="Min 8 characters" required>
                </div>
                <button type="submit" class="btn btn-primary">Create Admin</button>
            </div>
        </form>
    </div>

    <!-- Instructor Invites Section -->
    <div class="add-admin-card" style="border-color: var(--accent);">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
            <h2 style="margin: 0;">🔑 Instructor Invite Codes</h2>
            <form method="POST">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="generate_invite">
                <button type="submit" class="btn btn-primary btn-sm">Generate New Code</button>
            </form>
        </div>
        
        <div style="display: flex; flex-wrap: wrap; gap: 10px;">
            <?php if (empty($active_invites)): ?>
                <p style="font-size: 13px; color: var(--muted);">No active codes. Generate one for new instructors.</p>
            <?php else: ?>
                <?php foreach ($active_invites as $inv): ?>
                    <div style="background: var(--bg); border: 1px solid var(--border); padding: 6px 12px; border-radius: 6px; display: flex; align-items: center; gap: 8px;">
                        <code style="color: var(--accent); font-weight: 700; font-size: 14px;"><?= $inv['code'] ?></code>
                        <button title="Copy Code" style="background: none; border: none; cursor: pointer; color: var(--muted); font-size: 12px;" 
                                onclick="navigator.clipboard.writeText('<?= $inv['code'] ?>'); alert('Copied!')">📋</button>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
        <p style="font-size: 11px; color: var(--muted); margin-top: 12px;">These codes are unique and can only be used once for registration.</p>
    </div>

    <!-- Filter Tabs -->
    <div class="filter-tabs">
        <a href="?role=all"     class="filter-tab <?= $filter === 'all'     ? 'active' : '' ?>">All Users</a>
        <a href="?role=admin"   class="filter-tab <?= $filter === 'admin'   ? 'active' : '' ?>">Admins</a>
        <a href="?role=teacher" class="filter-tab <?= $filter === 'teacher' ? 'active' : '' ?>">Instructors</a>
        <a href="?role=student" class="filter-tab <?= $filter === 'student' ? 'active' : '' ?>">Students</a>
    </div>

    <!-- Users Table -->
    <div class="table-card">
        <table>
            <thead>
                <tr>
                    <th>#</th>
                    <th>Full Name</th>
                    <th>Email</th>
                    <th>Role</th>
                    <th>Status</th>
                    <th>Created</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($users)): ?>
                <tr><td colspan="7" style="text-align:center;color:var(--muted);padding:30px;">No users found.</td></tr>
            <?php else: ?>
                <?php foreach ($users as $u): ?>
                    <tr>
                        <td style="color:var(--muted)"><?= $u['id'] ?></td>
                        <td style="font-weight:500"><?= clean($u['fullname']) ?></td>
                        <td style="color:var(--muted)"><?= clean($u['email']) ?></td>
                        <td><span class="role-badge role-<?= $u['role'] ?>"><?= clean($roleLabels[$u['role']] ?? $u['role']) ?></span></td>
                        <td><span class="status-badge status-<?= $u['status'] ?>"><?= $u['status'] ?></span></td>
                        <td style="color:var(--muted)"><?= date('M d, Y', strtotime($u['created_at'])) ?></td>
                        <td>
                            <div class="actions">
                                <?php
                                    $detailData = [
                                        'id' => (int)$u['id'],
                                        'fullname' => clean($u['fullname']),
                                        'email' => clean($u['email']),
                                        'role' => $u['role'],
                                        'status' => $u['status'],
                                        'created_at' => date('F d, Y h:i A', strtotime($u['created_at'])),
                                        'student_id_no' => $u['student_id_no'] ?? '',
                                        'course' => $u['course'] ?? '',
                                        'year_level' => $u['year_level'] ?? '',
                                        'section' => $u['section'] ?? '',
                                        'phone' => $u['student_phone'] ?? $u['teacher_phone'] ?? '',
                                        'address' => $u['address'] ?? '',
                                        'guardian_name' => $u['guardian_name'] ?? '',
                                        'guardian_phone' => $u['guardian_phone'] ?? '',
                                        'sex' => $u['sex'] ?? '',
                                        'age' => $u['age'] ?? '',
                                        'gpa' => $u['gpa'] ?? '',
                                        'attendance_pct' => $u['attendance_pct'] ?? '',
                                        'risk_score' => $u['risk_score'] ?? '',
                                        'date_of_birth' => $u['student_dob'] ?? $u['teacher_dob'] ?? '',
                                    ];
                                ?>
                                <button type="button" class="btn btn-sm user-detail-btn" data-user-detail='<?= htmlspecialchars(json_encode($detailData, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT), ENT_QUOTES, 'UTF-8') ?>'>View Details</button>
                                <button type="button" class="btn btn-sm user-edit-btn" data-user-edit='<?= htmlspecialchars(json_encode($detailData, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT), ENT_QUOTES, 'UTF-8') ?>'>Edit</button>
                                <?php if ((int)$u['id'] !== (int)$_SESSION['user_id']): ?>
                                    <?php if ($u['status'] === 'active'): ?>
                                        <form method="POST">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="remove_user">
                                            <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                            <button class="btn btn-sm btn-danger" onclick="return confirm('Deactivate this user?')">Deactivate</button>
                                        </form>
                                    <?php else: ?>
                                        <form method="POST">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="activate_user">
                                            <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                            <button class="btn btn-sm btn-success">Reactivate</button>
                                        </form>
                                    <?php endif; ?>

                                    <?php if ($u['role'] === 'teacher'): ?>
                                        <form method="POST">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="make_admin">
                                            <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                            <button class="btn btn-sm btn-muted" onclick="return confirm('Promote to admin?')">Make Admin</button>
                                        </form>
                                    <?php elseif ($u['role'] === 'admin'): ?>
                                        <form method="POST">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="demote_admin">
                                            <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                            <button class="btn btn-sm btn-danger" onclick="return confirm('Demote this admin to instructor?')">Demote</button>
                                        </form>
                                    <?php endif; ?>

                                    <form method="POST">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete_user">
                                        <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                        <button class="btn btn-sm btn-danger" onclick="return confirm('Permanently delete this user? This action cannot be undone.')">Delete</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div id="userDetailModal" class="modal" aria-hidden="true">
    <div class="modal-dialog" role="dialog" aria-modal="true" aria-labelledby="detailUserTitle">
        <div class="modal-header">
            <h3 id="detailUserTitle">User Details</h3>
            <button type="button" class="modal-close" id="closeUserDetail" aria-label="Close details">&times;</button>
        </div>
        <div class="modal-body">
            <div id="detailUserContent" class="detail-grid"></div>
        </div>
    </div>
</div>

<div id="editUserModal" class="modal" aria-hidden="true">
    <div class="modal-dialog" role="dialog" aria-modal="true" aria-labelledby="editUserTitle">
        <div class="modal-header">
            <h3 id="editUserTitle">Edit User</h3>
            <button type="button" class="modal-close" id="closeEditUser" aria-label="Close edit form">&times;</button>
        </div>
        <div class="modal-body">
            <form id="editUserForm" class="modal-form" method="POST">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="edit_user">
                <input type="hidden" name="user_id" id="editUserId">
                <div class="form-grid">
                    <div class="form-group">
                        <label for="editFullname">Full Name</label>
                        <input type="text" id="editFullname" name="fullname" required>
                    </div>
                    <div class="form-group">
                        <label for="editEmail">Email</label>
                        <input type="email" id="editEmail" name="email" required>
                    </div>
                    <div class="form-group">
                        <label for="editRole">Role</label>
                        <select id="editRole" name="role">
                            <option value="admin">Admin</option>
                            <option value="teacher">Instructor</option>
                            <option value="student">Student</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="editStatus">Status</label>
                        <select id="editStatus" name="status">
                            <option value="active">Active</option>
                            <option value="inactive">Inactive</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="editStudentIdNo">Student ID</label>
                        <input type="text" id="editStudentIdNo" name="student_id_no">
                    </div>
                    <div class="form-group">
                        <label for="editPhone">Phone</label>
                        <input type="text" id="editPhone" name="phone">
                    </div>
                    <div class="form-group">
                        <label for="editAddress">Address</label>
                        <input type="text" id="editAddress" name="address">
                    </div>
                    <div class="form-group">
                        <label for="editGuardianName">Guardian Name</label>
                        <input type="text" id="editGuardianName" name="guardian_name">
                    </div>
                    <div class="form-group">
                        <label for="editGuardianPhone">Guardian Phone</label>
                        <input type="text" id="editGuardianPhone" name="guardian_phone">
                    </div>
                    <div class="form-group">
                        <label for="editCourse">Course</label>
                        <input type="text" id="editCourse" name="course">
                    </div>
                    <div class="form-group">
                        <label for="editYearLevel">Year Level</label>
                        <input type="text" id="editYearLevel" name="year_level">
                    </div>
                    <div class="form-group">
                        <label for="editSection">Section</label>
                        <input type="text" id="editSection" name="section">
                    </div>
                    <div class="form-group">
                        <label for="editSex">Sex</label>
                        <input type="text" id="editSex" name="sex">
                    </div>
                    <div class="form-group">
                        <label for="editAge">Age</label>
                        <input type="number" id="editAge" name="age" min="0">
                    </div>
                    <div class="form-group">
                        <label for="editGpa">GPA</label>
                        <input type="text" id="editGpa" name="gpa">
                    </div>
                    <div class="form-group">
                        <label for="editRiskScore">Risk Score</label>
                        <input type="number" id="editRiskScore" name="risk_score" min="0" max="100">
                    </div>
                    <div class="form-group">
                        <label for="editDob">Date of Birth</label>
                        <input type="date" id="editDob" name="date_of_birth">
                    </div>
                </div>
                <div style="display:flex; justify-content:flex-end; margin-top: 16px;">
                    <button type="submit" class="btn btn-primary">Save Changes</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    const detailModal = document.getElementById('userDetailModal');
    const editModal = document.getElementById('editUserModal');
    const detailUserTitle = document.getElementById('detailUserTitle');
    const detailUserContent = document.getElementById('detailUserContent');
    const closeUserDetail = document.getElementById('closeUserDetail');
    const closeEditUser = document.getElementById('closeEditUser');
    const editForm = document.getElementById('editUserForm');

    function escapeHtml(value) {
        return String(value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function openDetailModal(user) {
        detailUserTitle.textContent = user.fullname + ' — ' + user.role;

        const rawFields = [
            ['Email', user.email],
            ['Role', user.role],
            ['Status', user.status],
            ['Created', user.created_at],
            ['Student ID', user.student_id_no],
            ['Course', user.course],
            ['Year Level', user.year_level],
            ['Section', user.section],
            ['Phone', user.phone],
            ['Address', user.address],
            ['Guardian', user.guardian_name],
            ['Guardian Phone', user.guardian_phone],
            ['Sex', user.sex],
            ['Age', user.age],
            ['GPA', user.gpa],
            ['Attendance', user.attendance_pct ? user.attendance_pct + '%' : ''],
            ['Risk Score', user.risk_score],
            ['Date of Birth', user.date_of_birth],
        ];

        const fields = rawFields.filter(([, value]) => value !== null && value !== undefined && value !== '');

        if (fields.length === 0) {
            detailUserContent.innerHTML = '<div class="detail-item" style="grid-column: 1 / -1;"><span class="empty-detail">No additional profile information available for this user.</span></div>';
        } else {
            detailUserContent.innerHTML = fields.map(([label, value]) => `
                <div class="detail-item">
                    <label>${escapeHtml(label)}</label>
                    <strong>${escapeHtml(value)}</strong>
                </div>
            `).join('');
        }

        detailModal.classList.add('active');
        detailModal.setAttribute('aria-hidden', 'false');
    }

    function populateEditForm(user) {
        const form = editForm;
        form.user_id.value = user.id || '';
        form.fullname.value = user.fullname || '';
        form.email.value = user.email || '';
        form.role.value = user.role || 'student';
        form.status.value = user.status || 'active';
        form.student_id_no.value = user.student_id_no || '';
        form.phone.value = user.phone || '';
        form.address.value = user.address || '';
        form.guardian_name.value = user.guardian_name || '';
        form.guardian_phone.value = user.guardian_phone || '';
        form.course.value = user.course || '';
        form.year_level.value = user.year_level || '';
        form.section.value = user.section || '';
        form.sex.value = user.sex || '';
        form.age.value = user.age || '';
        form.gpa.value = user.gpa || '';
        form.risk_score.value = user.risk_score || '';
        form.date_of_birth.value = user.date_of_birth || '';
    }

    document.querySelectorAll('[data-user-detail]').forEach((button) => {
        button.addEventListener('click', () => {
            const user = JSON.parse(button.getAttribute('data-user-detail'));
            openDetailModal(user);
        });
    });

    document.querySelectorAll('[data-user-edit]').forEach((button) => {
        button.addEventListener('click', () => {
            const user = JSON.parse(button.getAttribute('data-user-edit'));
            populateEditForm(user);
            editModal.classList.add('active');
            editModal.setAttribute('aria-hidden', 'false');
        });
    });

    closeUserDetail.addEventListener('click', () => {
        detailModal.classList.remove('active');
        detailModal.setAttribute('aria-hidden', 'true');
    });

    closeEditUser.addEventListener('click', () => {
        editModal.classList.remove('active');
        editModal.setAttribute('aria-hidden', 'true');
    });

    window.addEventListener('click', (event) => {
        if (event.target === detailModal) {
            detailModal.classList.remove('active');
            detailModal.setAttribute('aria-hidden', 'true');
        }
        if (event.target === editModal) {
            editModal.classList.remove('active');
            editModal.setAttribute('aria-hidden', 'true');
        }
    });
</script>
</body>
</html>