<?php
// ============================================================
//  teacher/edit_profile.php
// ============================================================
require_once '../config/db.php';
require_once '../config/session.php';
require_role('teacher', '../auth/login.php');

$user_id      = (int)$_SESSION['user_id'];
$teacher_name = clean($_SESSION['user_name']);
$success      = '';
$error        = '';

// Fetch teacher record
$stmt = $pdo->prepare("
    SELECT u.fullname, u.email, t.* 
    FROM users u 
    JOIN teachers t ON u.id = t.user_id 
    WHERE u.id = ?
");
$stmt->execute([$user_id]);
$teacher = $stmt->fetch();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email address.";
    } elseif (!empty($phone) && !preg_match('/^09\d{9}$/', $phone)) {
        $error = "Phone must be 11 digits starting with 09.";
    } else {
        // Check duplicate email
        $chk = $pdo->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
        $chk->execute([$email, $user_id]);
        if ($chk->fetch()) {
            $error = "That email address is already in use.";
        } else {
            $pdo->beginTransaction();
            try {
                $pdo->prepare("UPDATE users SET email = ? WHERE id = ?")->execute([$email, $user_id]);
                $pdo->prepare("UPDATE teachers SET phone = ? WHERE user_id = ?")
                    ->execute([clean($phone), $user_id]);
                $pdo->commit();
                $success = "Profile updated successfully.";
                
                // Refresh local data for display
                $teacher['email'] = $email;
                $teacher['phone'] = $phone;
            } catch (Exception $e) {
                $pdo->rollBack();
                $error = "An error occurred while saving changes.";
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Edit Profile - Instructor</title>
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
    max-width: 500px; 
    margin: 0 auto; 
}
.page-title { 
    font-family: 'Sora',sans-serif; 
    font-size: 22px; 
    font-weight: 700; 
    margin-bottom: 24px; 
    text-align: center; 
}
.alert { 
    padding: 12px 16px; 
    border-radius: var(--radius); 
    font-size: 14px; 
    margin-bottom: 20px; 
    text-align: center; 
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
    padding: 32px; 
    box-shadow: 0 8px 32px rgba(0,0,0,0.3); 
}
.form-group { 
    margin-bottom: 20px; 
}
label { 
    display: block; 
    font-size: 11px; 
    text-transform: uppercase; 
    letter-spacing: .5px; 
    color: var(--muted); 
    font-weight: 600; 
    margin-bottom: 8px;
}
input { 
    width: 100%; 
    padding: 12px;
    background: var(--bg); 
    border: 1px solid var(--border); 
    border-radius: 8px; 
    color: var(--text); 
    font-family: inherit; 
    font-size: 14px; 
    outline: none; 
    transition: border-color 0.2s; 
}
input:focus { 
    border-color: var(--accent); 
}
input[readonly] { 
    opacity: 0.6; 
    cursor: not-allowed; 
    border-style: dashed; 
}
.btn-save { 
    background: var(--accent); 
    color: #fff; 
    border: none; 
    border-radius: 8px; 
    padding: 14px; 
    width: 100%; 
    font-family: 'Sora', sans-serif; 
    font-weight: 700; 
    font-size: 15px; 
    cursor: pointer; 
    transition: opacity 0.2s, transform 0.1s;
    margin-top: 10px; 
}
.btn-save:hover { 
    opacity: 0.9; 
}
.btn-save:active { 
    transform: scale(0.98); 
}
.back-link { 
    display: block; 
    margin-top: 24px; 
    text-align: center; 
    color: var(--muted); 
    text-decoration: none; 
    font-size: 13px; 
    font-weight: 500; 
}
.back-link:hover { 
    color: var(--accent); 
    }
</style>
</head>

<body>
<div class="header">
    <div class="header-brand">📊 Instructor Portal</div>
    <div class="header-right">👤 <?= $teacher_name ?> <a href="../auth/logout.php">Logout</a></div>
</div>
<div class="content">
    <h1 class="page-title">Edit Profile</h1>
    <?php if ($success): ?><div class="alert alert-success">✅ <?= $success ?></div><?php endif; ?>
    <?php if ($error):   ?><div class="alert alert-danger">⚠️ <?= $error ?></div><?php endif; ?>
    <div class="card">
        <form method="POST">
            <?= csrf_field() ?>
            <div class="form-group"><label>Full Name (Permanent)</label><input type="text" value="<?= clean($teacher['fullname'] ?? '') ?>" readonly></div>
            <div class="form-group"><label>Email Address</label><input type="email" name="email" placeholder="you@school.edu" value="<?= clean($teacher['email'] ?? '') ?>" required></div>
            <div class="form-group"><label>Phone Number</label><input type="tel" name="phone" placeholder="09XXXXXXXXX" value="<?= clean($teacher['phone'] ?? '') ?>" maxlength="11"></div>
            <button type="submit" class="btn-save">Save Changes</button>
        </form>
        <a href="dashboard.php" class="back-link">← Return to Dashboard</a>
    </div>
</div>
</body>
</html>