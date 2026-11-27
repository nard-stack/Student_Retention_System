<?php
// ============================================================
// auth/reset_password.php
// Create a new password after OTP verification
// ============================================================

require_once '../config/db.php';
require_once '../config/session.php';


// Must come from verified OTP
if (
    empty($_SESSION['forgot_user_id']) ||
    empty($_SESSION['forgot_verified']) ||
    empty($_SESSION['forgot_reset_id'])
) {
    header("Location: forgot_password.php");
    exit();
}


$error = '';
$success = false;


// ============================================================
// RESET PASSWORD
// ============================================================

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    ($_POST['action'] ?? '') === 'reset_password'
) {

    csrf_verify();

    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['confirm_password'] ?? '';

    if (strlen($password) < 8) {

        $error =
            "Password must be at least 8 characters.";

    } elseif (
        !preg_match('/[A-Z]/', $password) ||
        !preg_match('/[0-9]/', $password)
    ) {

        $error =
            "Password needs at least one uppercase letter and one number.";

    } elseif ($password !== $confirm) {

        $error =
            "Passwords do not match.";

    } else {

        $userId =
            (int)$_SESSION['forgot_user_id'];

        $resetId =
            (int)$_SESSION['forgot_reset_id'];


        // Check reset record
        $stmt = $pdo->prepare("
            SELECT *
            FROM password_resets
            WHERE id = ?
            AND user_id = ?
            AND used = 0
            LIMIT 1
        ");

        $stmt->execute([
            $resetId,
            $userId
        ]);

        $reset = $stmt->fetch();


        if (!$reset) {

            $error =
                "Password reset request is no longer valid.";

        } elseif (
            strtotime($reset['expires_at']) < time()
        ) {

            $error =
                "Your verification code has expired. Please start again.";

        } else {

            $newHash = password_hash(
                $password,
                PASSWORD_BCRYPT,
                ['cost' => 12]
            );


            $pdo->beginTransaction();

            try {

                // Update password
                $stmt = $pdo->prepare("
                    UPDATE users
                    SET password = ?
                    WHERE id = ?
                ");

                $stmt->execute([
                    $newHash,
                    $userId
                ]);


                // Mark OTP as used
                $stmt = $pdo->prepare("
                    UPDATE password_resets
                    SET used = 1
                    WHERE id = ?
                ");

                $stmt->execute([
                    $resetId
                ]);


                $pdo->commit();


                // Clear reset session
                unset(
                    $_SESSION['forgot_user_id'],
                    $_SESSION['forgot_role'],
                    $_SESSION['forgot_email'],
                    $_SESSION['forgot_verified'],
                    $_SESSION['forgot_reset_id']
                );


                $success = true;

            } catch (Exception $e) {

                $pdo->rollBack();

                error_log(
                    "Password Reset Error: "
                    . $e->getMessage()
                );

                $error =
                    "Unable to update your password. Please try again.";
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

<title>Reset Password — ACLC College Tacloban</title>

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

    box-shadow:
        0 24px 64px rgba(0,0,0,.55);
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

.pw-wrap {
    position: relative;
}

input {
    width: 100%;

    padding: 11px 42px 11px 12px;

    background: #0d1117;

    border: 1px solid #30363d;

    border-radius: 10px;

    color: #e6edf3;

    font-family: inherit;

    outline: none;
}

input:focus {
    border-color: #3b82f6;

    box-shadow:
        0 0 0 3px rgba(59,130,246,.12);
}

.eye {
    position: absolute;

    right: 11px;

    top: 50%;

    transform: translateY(-50%);

    border: none;

    background: transparent;

    cursor: pointer;

    color: #8b949e;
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

    text-align: center;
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

.hint {
    color: #8b949e;

    font-size: 11px;

    margin-top: 5px;
}

</style>

</head>

<body>

<div class="card">

    <div class="logo">
        🔑
    </div>


    <?php if ($success): ?>

        <h1>
            Password Updated
        </h1>

        <p class="subtitle">
            Your password has been successfully changed.
        </p>


        <div class="alert alert-success">

            ✅ Your password has been reset successfully.

        </div>


        <a
            href="login.php"
            style="
                display:block;
                text-align:center;
                text-decoration:none;
            "
        >

            <button
                type="button"
                class="btn"
            >
                Back to Login
            </button>

        </a>


    <?php else: ?>

        <h1>
            Create New Password
        </h1>

        <p class="subtitle">
            Enter your new password below.
        </p>


        <?php if ($error): ?>

            <div class="alert alert-danger">

                ⚠️
                <?= htmlspecialchars($error) ?>

            </div>

        <?php endif; ?>


        <form method="POST">

            <?= csrf_field() ?>

            <input
                type="hidden"
                name="action"
                value="reset_password"
            >


            <div class="form-group">

                <label>
                    New Password
                </label>

                <div class="pw-wrap">

                    <input
                        type="password"
                        id="new-password"
                        name="password"
                        placeholder="Enter new password"
                        autocomplete="new-password"
                        required
                    >

                    <button
                        type="button"
                        class="eye"
                        onclick="togglePassword('new-password',this)"
                    >
                        👁
                    </button>

                </div>

                <div class="hint">
                    Minimum 8 characters, with at least one uppercase letter and one number.
                </div>

            </div>


            <div class="form-group">

                <label>
                    Confirm New Password
                </label>

                <div class="pw-wrap">

                    <input
                        type="password"
                        id="confirm-password"
                        name="confirm_password"
                        placeholder="Repeat new password"
                        autocomplete="new-password"
                        required
                    >

                    <button
                        type="button"
                        class="eye"
                        onclick="togglePassword('confirm-password',this)"
                    >
                        👁
                    </button>

                </div>

            </div>


            <button
                type="submit"
                class="btn"
            >
                Update Password
            </button>

        </form>


        <div class="back">

            <a href="login.php">
                ← Back to Login
            </a>

        </div>

    <?php endif; ?>

</div>


<script>

function togglePassword(id, btn) {

    const input =
        document.getElementById(id);

    if (input.type === 'password') {

        input.type = 'text';

        btn.textContent = '🙈';

    } else {

        input.type = 'password';

        btn.textContent = '👁';

    }
}

</script>

</body>
</html>