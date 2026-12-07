<?php
// ============================================================
// auth/forgot_password.php
// Forgot Password - Send OTP to registered email
// ============================================================

require_once '../config/db.php';
require_once '../config/session.php';
require_once '../config/system_settings.php';
require_once '../config/system_mailer.php';
require_once '../config/gmail_api.php';
ensure_system_settings_table($pdo);

// Composer autoload check.
$autoloadPath = __DIR__ . '/../vendor/autoload.php';

if (!file_exists($autoloadPath)) {
    error_log("Composer autoload file is missing.");
    die("Email service is temporarily unavailable. Please contact the administrator.");
}

require_once $autoloadPath;

// Already logged in
if (!empty($_SESSION['user_id'])) {
    $role = $_SESSION['user_role'] ?? '';
    if (in_array($role, ['teacher', 'student'], true)) {
        header("Location: ../{$role}/dashboard.php");
        exit();
    }
}
$error = '';
$success = '';
$mailSettings = [];
$settingsStmt = $pdo->query("SELECT setting_key, setting_value FROM system_settings WHERE setting_key LIKE 'mail_%'");
foreach ($settingsStmt->fetchAll() as $setting) {
    $mailSettings[$setting['setting_key']] = $setting['setting_value'];
}

// ============================================================
// SEND OTP
// ============================================================

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    ($_POST['action'] ?? '') === 'send_otp'
) {  
    csrf_verify();
    $role = trim($_POST['role'] ?? '');

    $allowedRoles = ['teacher', 'student', 'admin', 'guidance', 'sao'];
    if ($role === 'student') {
        $identifier = trim($_POST['student_identifier'] ?? '');
    } else {
        $identifier = trim($_POST['email_identifier'] ?? '');
    }
    if (!in_array($role, $allowedRoles, true)) {
        $error = "Please select your account type.";
    } elseif (empty($identifier)) {
        $error =
            $role === 'student'
                ? "Student ID is required."
                : "Email address is required.";
    } else {    
        $user = null;

        if ($role === 'student') {
            if (!preg_match('/^[0-9]{11}$/', $identifier)) {
                $error =
                    "Student ID must be exactly 11 digits.";
            } else {
                $stmt = $pdo->prepare("
                    SELECT
                        u.id,
                        u.fullname,
                        u.email,
                        u.role,
                        u.status,
                        s.student_id_no
                    FROM users u
                    INNER JOIN students s
                        ON u.id = s.user_id
                    WHERE s.student_id_no = ?
                    AND u.role = 'student'
                    LIMIT 1
                ");
                $stmt->execute([$identifier]);
                $user = $stmt->fetch(PDO::FETCH_ASSOC);
            }
        } elseif (!filter_var($identifier, FILTER_VALIDATE_EMAIL)) {
            $error = "Please enter a valid email address.";
        } else {
            $stmt = $pdo->prepare("
                SELECT id, fullname, email, role, status
                FROM users
                WHERE email = ? AND role = ?
                LIMIT 1
            ");
            $stmt->execute([$identifier, $role]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
        }

        // ----------------------------------------------------
        // USER FOUND
        // ----------------------------------------------------

        if (empty($error)) {
            if (!$user) {
                $error =
                    "No account was found with the information provided.";
            } elseif (($user['status'] ?? '') !== 'active') {
                $error =
                    "This account is not active.";
            } elseif (
                empty($user['email']) ||
                !filter_var($user['email'], FILTER_VALIDATE_EMAIL)
            ) {
                $error =
                    "This account does not have a valid email address.";
            } else {

                // --------------------------------------------
                // Delete previous unused OTPs
                // --------------------------------------------

                $delete = $pdo->prepare("
                    DELETE FROM password_resets
                    WHERE user_id = ?
                    AND used = 0
                ");
                $delete->execute([$user['id']]);

                // --------------------------------------------
                // Generate 6-digit OTP
                // --------------------------------------------

                $otp = (string) random_int(100000, 999999);

                // Store HASH, not plain OTP
                
                $otpHash = password_hash(
                    $otp,
                    PASSWORD_DEFAULT
                );

                // --------------------------------------------
                // OTP expires after 10 minutes
                // --------------------------------------------

                $expiresAt = date(
                    'Y-m-d H:i:s',
                    time() + 600
                );

                // --------------------------------------------
                // Save OTP
                // --------------------------------------------

                $stmt = $pdo->prepare("
                    INSERT INTO password_resets
                    (
                        user_id,
                        otp_hash,
                        expires_at,
                        attempts,
                        used
                    )
                    VALUES
                    (?, ?, ?, ?, ?)
                ");
                $stmt->execute([
                    $user['id'],
                    $otpHash,
                    $expiresAt,
                    0,
                    0
                ]);

                // --------------------------------------------
                // Save user ID temporarily
                // --------------------------------------------

                $_SESSION['forgot_user_id'] = $user['id'];
                $_SESSION['forgot_role'] = $user['role'];
                $_SESSION['forgot_email'] = $user['email'];

                // --------------------------------------------
                // SEND EMAIL
                // --------------------------------------------

                try {
                    $subject = preg_replace(
                        '/[\r\n]+/',
                        ' ',
                        $mailSettings['mail_subject'] ?? 'ACLC Student Retention System - Password Reset OTP'
                    );
                    $template = ($mailSettings['mail_template'] ?? '')
                        ?: file_get_contents(__DIR__ . '/../templates/password_reset_email.html');
                    $htmlBody = str_replace(
                        ['{{name}}', '{{otp}}', '{{expiry_minutes}}', '{{app_name}}'],
                        [
                            htmlspecialchars($user['fullname'], ENT_QUOTES, 'UTF-8'),
                            htmlspecialchars($otp, ENT_QUOTES, 'UTF-8'),
                            '10',
                            htmlspecialchars(
                                $mailSettings['mail_from_name'] ?? 'ACLC College Tacloban',
                                ENT_QUOTES,
                                'UTF-8'
                            ),
                        ],
                        $template
                    );
                    $plainBody =
                        "Your ACLC password reset OTP is: "
                        . $otp
                        . ". This code expires in 10 minutes.";

                    $googleApiConfigured = false;
                    foreach ([
                        'GOOGLE_CLIENT_ID',
                        'GOOGLE_CLIENT_SECRET',
                        'GOOGLE_REFRESH_TOKEN',
                        'GOOGLE_SENDER_EMAIL',
                    ] as $variable) {
                        $value = getenv($variable);
                        if ($value !== false && trim($value) !== '') {
                            $googleApiConfigured = true;
                            break;
                        }
                    }

                    if ($googleApiConfigured) {
                        send_gmail_api_email(
                            $user['email'],
                            $subject,
                            $htmlBody,
                            $plainBody
                        );
                    } else {
                        $mail = create_system_mailer($mailSettings);
                        $mail->addAddress($user['email'], $user['fullname']);
                        $mail->isHTML(true);
                        $mail->Subject = $subject;
                        $mail->Body = $htmlBody;
                        $mail->AltBody = $plainBody;
                        $mail->send();
                    }

                    $success =
                        "A 6-digit verification code has been sent to your registered email address.";

                } catch (Throwable $e) {
                    // Remove OTP if email sending fails.
                    $pdo->prepare("
                        DELETE FROM password_resets
                        WHERE user_id = ?
                        AND used = 0
                    ")->execute([$user['id']]);

                    unset(
                        $_SESSION['forgot_user_id'],
                        $_SESSION['forgot_role'],
                        $_SESSION['forgot_email']
                    );

                    error_log(
                        "Forgot Password Email Error: " . $e->getMessage()
                    );

                    $error =
                        "Unable to send the verification code. Please contact the administrator.";

                }
            }
        }
    }
}

// ============================================================
// VERIFY OTP
// ============================================================

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    ($_POST['action'] ?? '') === 'verify_otp'
) {
    csrf_verify();
    if (empty($_SESSION['forgot_user_id'])) {
        $error =
            "Your password reset session has expired. Please start again.";
    } else {
        $userId = (int) $_SESSION['forgot_user_id'];
        $otp = trim($_POST['otp'] ?? '');
        if (!preg_match('/^[0-9]{6}$/', $otp)) {
            $error =
                "Please enter the 6-digit verification code.";
        } else {
            $stmt = $pdo->prepare("
                SELECT *
                FROM password_resets
                WHERE user_id = ?
                AND used = 0
                ORDER BY id DESC
                LIMIT 1
            ");
            $stmt->execute([$userId]);
            $reset = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$reset) {
                $error =
                    "No active verification code was found.";
            } elseif (
                strtotime($reset['expires_at']) < time()
            ) {
                $error =
                    "The verification code has expired. Please request a new one.";
            } elseif (
                (int) $reset['attempts'] >= 5
            ) {
                $error =
                    "Too many incorrect attempts. Please request a new code.";
            } elseif (
                !password_verify(
                    $otp,
                    $reset['otp_hash']
                )
            ) {
                $pdo->prepare("
                    UPDATE password_resets
                    SET attempts = attempts + 1
                    WHERE id = ?
                ")->execute([$reset['id']]);
                $error =
                    "Incorrect verification code.";
            } else {

                // --------------------------------------------
                // OTP VERIFIED
                // --------------------------------------------

                $_SESSION['forgot_verified'] = true;
                $_SESSION['forgot_reset_id'] = $reset['id'];
                header("Location: reset_password.php");
                exit();
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta
    name="viewport"
    content="width=device-width, initial-scale=1.0"
>
<title>Forgot Password — ACLC College Tacloban</title>
<link
    href="https://fonts.googleapis.com/css2?family=Sora:wght@400;600;700&family=DM+Sans:wght@300;400;500&display=swap"
    rel="stylesheet"
>

<style>
* {
    box-sizing: border-box;
}
body {
    margin: 0;
    min-height: 100vh;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 20px;
    font-family: 'DM Sans', sans-serif;
    background: #0d1117;
    color: #e6edf3;
}
.card {
    width: 100%;
    max-width: 440px;
    padding: 32px;
    background: #161b22;
    border: 1px solid #30363d;
    border-radius: 16px;
    box-shadow: 0 24px 64px rgba(0,0,0,.55);
}
.logo {
    text-align: center;
    font-size: 34px;
    margin-bottom: 8px;
}
h1 {
    text-align: center;
    font-family: 'Sora', sans-serif;
    font-size: 21px;
    margin: 0 0 6px;
}
.subtitle {
    text-align: center;
    color: #8b949e;
    font-size: 13px;
    margin-bottom: 25px;
}
label {
    display: block;
    font-size: 11px;
    font-weight: 600;
    color: #8b949e;
    text-transform: uppercase;
    margin-bottom: 6px;
}
.form-group {
    margin-bottom: 14px;
}
input,
select {
    width: 100%;
    padding: 11px 12px;
    background: #0d1117;
    border: 1px solid #30363d;
    border-radius: 10px;
    color: #e6edf3;
    font-family: inherit;
    outline: none;
}
input:focus,
select:focus {
    border-color: #3b82f6;
    box-shadow:
        0 0 0 3px rgba(59,130,246,.12);
}
.btn {
    width: 100%;
    padding: 11px;
    border: none;
    border-radius: 10px;
    background: #3b82f6;
    color: white;
    font-family: 'Sora', sans-serif;
    font-weight: 600;
    cursor: pointer;
    margin-top: 5px;
}
.btn:hover {
    background: #2563eb;
}
.alert {
    padding: 11px 13px;
    border-radius: 10px;
    font-size: 13px;
    margin-bottom: 15px;
}
.alert-danger {
    background: rgba(248,81,73,.1);
    border: 1px solid rgba(248,81,73,.3);
    color: #fca5a5;
}
.alert-success {
    background: rgba(63,185,80,.1);
    border: 1px solid rgba(63,185,80,.3);
    color: #86efac;
}
.back {
    text-align: center;
    margin-top: 18px;
    font-size: 13px;
}
.back a {
    color: #3b82f6;
    text-decoration: none;
}
.back a:hover {
    text-decoration: underline;
}
.info {
    font-size: 12px;
    color: #8b949e;
    margin-top: 6px;
    line-height: 1.5;
}
</style>
</head>

<body>
<div class="card">
    <div class="logo">
        🔐
    </div>
    <h1>Forgot Password</h1>
    <p class="subtitle"> Reset your ACLC account password</p>

    <?php if ($error): ?>
        <div class="alert alert-danger">
            ⚠️ <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>
    <?php if ($success): ?>
        <div class="alert alert-success">
            ✅ <?= htmlspecialchars($success) ?>
        </div>
    <?php endif; ?>

    <!-- =====================================================
         SEND OTP FORM
         ===================================================== -->

    <?php if (empty($success)): ?>
        <form method="POST">
            <?= csrf_field() ?>
            <input
                type="hidden"
                name="action"
                value="send_otp"
            >
            <div class="form-group">
                <label>
                    Account Type
                </label>
                <select
                    name="role"
                    id="forgot-role"
                    onchange="changeForgotRole(this.value)"
                    required
                >
                    <option value="">
                        — Select Role —
                    </option>
                    <option value="student">
                        Student
                    </option>
                    <option value="teacher">Instructor</option>
                    <option value="admin">Administrator</option>
                    <option value="guidance">Guidance Office</option>
                    <option value="sao">SAO</option>
                </select>
            </div>

            <!-- TEACHER INPUT -->

            <div
                class="form-group"
                id="email-input"
                hidden
            >
                <label>
                    Email Address
                </label>
                <input
                    type="email"
                    name="email_identifier"
                    id="email-identifier"
                    placeholder="Enter your account email"
                    autocomplete="email"
                    disabled
                >
                <div class="info">
                    Enter the email address registered to this account.
                </div>
            </div>

            <!-- STUDENT INPUT -->

            <div
                class="form-group"
                id="student-input"
                hidden
            >
                <label>Student ID</label>
                <input
                    type="text"
                    name="student_identifier"
                    id="student-identifier"
                    placeholder="Enter your 11-digit Student ID"
                    maxlength="11"
                    inputmode="numeric"
                    autocomplete="off"
                    disabled
                    oninput="this.value=this.value.replace(/[^0-9]/g,'')"
                >
                <div class="info">
                    The verification code will be sent to the email registered to your student account.
                </div>
            </div>

            <button
                type="submit"
                class="btn"
            >
                Send Verification Code
            </button>
        </form>

    <?php else: ?>

        <!-- =================================================
             VERIFY OTP FORM
             ================================================= -->

        <form method="POST">
            <?= csrf_field() ?>
            <input
                type="hidden"
                name="action"
                value="verify_otp"
            >
            <div class="form-group">
                <label>Verification Code</label>
                <input
                    type="text"
                    name="otp"
                    placeholder="Enter 6-digit OTP"
                    maxlength="6"
                    inputmode="numeric"
                    autocomplete="one-time-code"
                    required
                    oninput="this.value=this.value.replace(/[^0-9]/g,'')"
                >
                <div class="info">
                    Check your registered Gmail inbox.
                    The code expires after 10 minutes.
                </div>
            </div>

            <button
                type="submit"
                class="btn"
            >
                Verify Code
            </button>
        </form>

    <?php endif; ?>
    <div class="back">
        <a href="login.php">
            ← Back to Login
        </a>
    </div>
</div>

<script>
function changeForgotRole(role) {
    const email =
        document.getElementById('email-input');
    const student =
        document.getElementById('student-input');
    const emailInput =
        document.getElementById('email-identifier');
    const studentInput =
        document.getElementById('student-identifier');
    const isStudent = role === 'student';
    const hasRole = role !== '';

    email.hidden = !hasRole || isStudent;
    student.hidden = !isStudent;
    emailInput.disabled = email.hidden;
    studentInput.disabled = student.hidden;
    emailInput.required = !email.hidden;
    studentInput.required = !student.hidden;
}

changeForgotRole(document.getElementById('forgot-role').value);
</script>
</body>
</html>