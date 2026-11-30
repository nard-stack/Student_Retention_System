<?php
// ============================================================
//  admin/login.php  —  Admin-only login (separate page)
// ============================================================
require_once '../config/db.php';
require_once '../config/session.php';

// Already logged-in admin
if (!empty($_SESSION['user_id']) && $_SESSION['user_role'] === 'admin') {
    header("Location: dashboard.php");
    exit();
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    $email    = trim($_POST['email']    ?? '');
    $password = $_POST['password'] ?? '';

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Enter a valid email address.";
    } elseif (empty($password)) {
        $error = "Password is required.";
    } else {
        $stmt = $pdo->prepare("SELECT id, fullname, password, role, status FROM users WHERE email = ? AND role = 'admin'");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user && $user['status'] === 'active' && password_verify($password, $user['password'])) {
            session_regenerate_safe();
            $_SESSION['user_id']   = $user['id'];
            $_SESSION['user_name'] = $user['fullname'];
            $_SESSION['user_role'] = 'admin';

            header("Location: dashboard.php");
            exit();
        } else {
            $error = "Invalid credentials or account not active.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Admin Portal — Student Retention System</title>
<link href="https://fonts.googleapis.com/css2?family=Sora:wght@300;400;600;700&family=DM+Sans:wght@300;400;500&display=swap" rel="stylesheet">

<style>
*, *::before, *::after { 
    box-sizing: border-box; 
    margin: 0; 
    padding: 0; 
}
:root {
    --bg:       #0a0f1e;
    --surface:  #111827;
    --border:   #1f2937;
    --accent:   #f59e0b;
    --accent-h: #d97706;
    --text:     #f9fafb;
    --muted:    #6b7280;
    --danger:   #ef4444;
    --radius:   10px;
}
body {
    font-family: 'DM Sans', sans-serif;
    background: var(--bg);
    color: var(--text);
    min-height: 100vh;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 24px;
    background-image:
        radial-gradient(ellipse 60% 40% at 50% -10%, rgba(245,158,11,.12), transparent);
}
.card {
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: 16px;
    width: 100%;
    max-width: 400px;
    padding: 40px 32px 32px;
    box-shadow: 0 25px 60px rgba(0,0,0,.6);
}
.brand {
    text-align: center;
    margin-bottom: 32px;
}
.badge {
    display: inline-block;
    background: rgba(245,158,11,.15);
    border: 1px solid rgba(245,158,11,.3);
    color: var(--accent);
    font-size: 11px;
    font-weight: 600;
    letter-spacing: 1.5px;
    text-transform: uppercase;
    padding: 4px 12px;
    border-radius: 20px;
    margin-bottom: 12px;
}
.brand h1 {
    font-family: 'Sora', sans-serif;
    font-size: 22px;
    font-weight: 700;
    letter-spacing: -.4px;
}
.brand p { 
    font-size: 13px; 
    color: var(--muted); 
    margin-top: 5px; 
}
.form-group { 
    margin-bottom: 16px; 
}
label {
    display: block;
    font-size: 12px;
    font-weight: 500;
    color: var(--muted);
    margin-bottom: 7px;
    letter-spacing: .5px;
    text-transform: uppercase;
}
input {
    width: 100%;
    padding: 11px 14px;
    background: var(--bg);
    border: 1px solid var(--border);
    border-radius: var(--radius);
    color: var(--text);
    font-family: 'DM Sans', sans-serif;
    font-size: 14px;
    outline: none;
    transition: border-color .2s, box-shadow .2s;
}
input:focus {
    border-color: var(--accent);
    box-shadow: 0 0 0 3px rgba(245,158,11,.15);
}
.btn {
    width: 100%;
    padding: 12px;
    background: var(--accent);
    color: #000;
    border: none;
    border-radius: var(--radius);
    font-family: 'Sora', sans-serif;
    font-size: 15px;
    font-weight: 700;
    cursor: pointer;
    transition: background .2s, transform .1s;
    margin-top: 6px;
}
.btn:hover  { 
    background: var(--accent-h); 
}
.btn:active { 
    transform: scale(.98);
}
.alert {
    padding: 10px 14px;
    border-radius: var(--radius);
    font-size: 13px;
    margin-bottom: 18px;
    background: rgba(239,68,68,.12);
    border: 1px solid rgba(239,68,68,.3);
    color: #fca5a5;
}
.back-link {
    text-align: center;
    margin-top: 22px;
    padding-top: 18px;
    border-top: 1px solid var(--border);
    font-size: 13px;
    color: var(--muted);
}
.back-link a { 
    color: var(--accent); 
    text-decoration: none; 
    font-weight: 500; 
}
.back-link a:hover { 
    text-decoration: underline; 
}
</style>
</head>

<body>
<div class="card">
    <div class="brand">
        <div class="badge">Admin Portal</div>
        <h1>Administrator Access</h1>
        <p>Student Retention System</p>
    </div>

    <?php if ($error): ?>
        <div class="alert">⚠️ <?= clean($error) ?></div>
    <?php endif; ?>

    <form method="POST" novalidate>
        <?= csrf_field() ?>

        <div class="form-group">
            <label>Admin Email</label>
            <input type="email" name="email" 
                   value="<?= isset($_POST['email']) ? clean($_POST['email']) : '' ?>"
                   required autocomplete="username">
        </div>

        <div class="form-group">
            <label>Password</label>
            <input type="password" name="password" placeholder="••••••••" required autocomplete="current-password">
        </div>

        <button type="submit" class="btn">Access Admin Panel →</button>
    </form>

    <div class="back-link">
        <a href="../auth/forgot_password.php">Forgot your password?</a>
    </div>

    <div class="back-link">
        Not an admin? <a href="../auth/login.php">← Back to Portal</a>
    </div>
</div>
</body>
</html>