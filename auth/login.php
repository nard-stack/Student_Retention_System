<?php
// ============================================================
//  auth/login.php  —  Instructor & Student login (tabbed)
//  Register tab includes full ACLC College Tacloban fields
// ============================================================
require_once '../config/db.php';
require_once '../config/session.php';

// Already logged in → redirect
if (!empty($_SESSION['user_id'])) {
    $role = $_SESSION['user_role'];
    $destination = in_array($role, ['guidance', 'sao'], true)
        ? '../office/exit_interview.php'
        : "../{$role}/dashboard.php";
    header("Location: $destination");
    exit();
}

$error     = '';
$activeTab = $_GET['tab'] ?? 'login';

// ── PROCESS LOGIN ────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'login') {
    csrf_verify();

    $role     = $_POST['role'] ?? 'teacher';
    $password = $_POST['password'] ?? '';
    $user     = null;

    if ($role === 'student') {
        $sid = trim($_POST['student_id_no'] ?? '');

        if (empty($sid)) {
            $error = "Student ID is required.";
        } else {
            $stmt = $pdo->prepare("
                SELECT u.id, u.fullname, u.password, u.role, u.status
                FROM users u
                JOIN students s ON u.id = s.user_id
                WHERE s.student_id_no = ?
                AND u.role = 'student'
            ");
            $stmt->execute([$sid]);
            $user = $stmt->fetch();
        }

    } else {
        $email = trim($_POST['email'] ?? '');

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = "Please enter a valid email address.";
        } else {
            $stmt = $pdo->prepare("
                SELECT id, fullname, password, role, status
                FROM users
                WHERE email = ?
                AND role IN ('teacher', 'guidance', 'sao')
            ");
            $stmt->execute([$email]);
            $user = $stmt->fetch();
        }
    }

    if (empty($error) && empty($password)) {
        $error = "Password is required.";
    }

    if (empty($error)) {
        if (
            $user &&
            $user['status'] === 'active' &&
            password_verify($password, $user['password'])
        ) {
            session_regenerate_safe();

            $_SESSION['user_id']   = $user['id'];
            $_SESSION['user_name'] = $user['fullname'];
            $_SESSION['user_role'] = $user['role'];

            $destination = in_array($user['role'], ['guidance', 'sao'], true)
                ? '../office/exit_interview.php'
                : "../{$user['role']}/dashboard.php";
            header("Location: $destination");
            exit();

        } else {
            $error = "Invalid credentials or account not active.";
        }
    }

    $activeTab = 'login';
}


// ── PROCESS REGISTRATION ─────────────────────────────────────
$regSuccess = false;
$regError   = '';

function old(string $key): string {
    global $regSuccess;

    if ($regSuccess) {
        return '';
    }

    if (isset($_POST[$key])) {
        return htmlspecialchars(
            trim($_POST[$key]),
            ENT_QUOTES,
            'UTF-8'
        );
    }

    return '';
}

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    ($_POST['action'] ?? '') === 'register'
) {
    csrf_verify();

    $fullname       = trim($_POST['fullname'] ?? '');
    $student_id_no  = trim($_POST['student_id_no'] ?? '');
    $dob            = trim($_POST['dob'] ?? '');
    $age            = trim($_POST['age'] ?? '');
    $email          = trim($_POST['email'] ?? '');
    $phone          = trim($_POST['phone'] ?? '');
    $address        = trim($_POST['address'] ?? '');
    $password       = $_POST['password'] ?? '';
    $confirm        = $_POST['confirm_password'] ?? '';
    $guardian_name  = trim($_POST['guardian_name'] ?? '');
    $guardian_phone = trim($_POST['guardian_phone'] ?? '');
    $course         = trim($_POST['course'] ?? '');
    $year_level     = trim($_POST['year_level'] ?? '');
    $section        = trim($_POST['section'] ?? '');
    $sex            = trim($_POST['sex'] ?? '');
    $role           = trim($_POST['role'] ?? '');
    $inviteCode     = trim($_POST['invite_code'] ?? '');

    $allowedCourses = [
        'BSIT','BSCS','BSBA','BSA','BSHM',
        'PN','BSCRIM','BSTM','BSE'
    ];

    $allowedYears = [
        '1st Year',
        '2nd Year',
        '3rd Year',
        '4th Year'
    ];

    $allowedSex = [
        'Male',
        'Female',
        'prefer not to say'
    ];

    $allowedSec = [
        'A','B','C','D','E','F','G'
    ];

    // ── VALIDATION ────────────────────────────────────────────

    if (empty($fullname) || strlen($fullname) < 2) {

        $regError = "Full name must be at least 2 characters.";

    } elseif (!in_array($role, ['student','teacher'], true)) {

        $regError = "Please select a valid role.";

    } elseif (empty($dob)) {

        $regError = "Date of birth is required.";

    } elseif (
        $role === 'student' &&
        (
            empty($student_id_no) ||
            strlen($student_id_no) < 11 ||
            strlen($student_id_no) > 11
        )
    ) {

        $regError = "Student ID must be exactly 11 digits.";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $regError = "Enter a valid email address.";

    } elseif (
        !empty($phone) &&
        !preg_match('/^09\d{9}$/', $phone)
    ) {

        $regError = "Phone must be 11 digits starting with 09.";

    } elseif (strlen($password) < 8) {

        $regError = "Password must be at least 8 characters.";

    } elseif (
        !preg_match('/[A-Z]/', $password) ||
        !preg_match('/[0-9]/', $password)
    ) {

        $regError = "Password needs at least one uppercase letter and one number.";

    } elseif ($password !== $confirm) {

        $regError = "Passwords do not match.";

    } elseif (
        $role === 'student' &&
        !in_array($course, $allowedCourses, true)
    ) {

        $regError = "Please select a valid course.";

    } elseif (
        $role === 'student' &&
        !in_array($year_level, $allowedYears, true)
    ) {

        $regError = "Please select a valid year level.";

    } elseif (
        $role === 'student' &&
        !in_array($sex, $allowedSex, true)
    ) {

        $regError = "Please select sex.";

    } else {

        $chk = $pdo->prepare(
            "SELECT id FROM users WHERE email = ?"
        );

        $chk->execute([$email]);

        if ($chk->fetch()) {

            $regError = "That email address is already registered.";

        } elseif ($role === 'student') {

            $chkSid = $pdo->prepare(
                "SELECT id FROM students WHERE student_id_no = ?"
            );

            $chkSid->execute([$student_id_no]);

            if ($chkSid->fetch()) {
                $regError = "That Student ID is already registered.";
            }

        } elseif ($role === 'teacher') {

            $stmt = $pdo->prepare("
                SELECT id
                FROM teacher_invites
                WHERE code = ?
                AND is_used = 0
            ");

            $stmt->execute([$inviteCode]);

            if (!$stmt->fetch()) {
                $regError = "Invalid or expired instructor invite code.";
            }
        }

        if (empty($regError)) {

            $hash = password_hash(
                $password,
                PASSWORD_BCRYPT,
                ['cost' => 12]
            );

            try {

            $pdo->beginTransaction();

                $ins = $pdo->prepare("
                    INSERT INTO users
                        (fullname, email, password, role)
                    VALUES
                        (?,?,?,?)
                ");

                $ins->execute([
                    clean($fullname),
                    $email,
                    $hash,
                    $role
                ]);

                $newId = $pdo->lastInsertId();

                if ($role === 'student') {

                    $calcAge = !empty($age)
                        ? (int)$age
                        : (int)date_diff(
                            date_create($dob),
                            date_create('today')
                        )->y;

                    $pdo->prepare("
                        INSERT INTO students
                            (
                                user_id,
                                student_id_no,
                                date_of_birth,
                                age,
                                phone,
                                address,
                                guardian_name,
                                guardian_phone,
                                course,
                                year_level,
                                section,
                                sex
                            )
                        VALUES
                            (?,?,?,?,?,?,?,?,?,?,?,?)
                    ")->execute([
                        $newId,
                        clean($student_id_no),
                        $dob,
                        $calcAge,
                        clean($phone),
                        clean($address),
                        clean($guardian_name),
                        clean($guardian_phone),
                        clean($course),
                        clean($year_level),
                        clean($section),
                        clean($sex)
                    ]);

                } else {

                    $pdo->prepare("
                        UPDATE teacher_invites
                        SET is_used = 1
                        WHERE code = ?
                    ")->execute([$inviteCode]);

                    $pdo->prepare("
                        INSERT INTO teachers
                            (user_id, date_of_birth, phone)
                        VALUES
                            (?,?,?)
                    ")->execute([
                        $newId,
                        $dob,
                        clean($phone)
                    ]);
                }

                $pdo->commit();

                $regSuccess = true;

            } catch (Throwable $e) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                error_log("Registration error: " .$e->getMessage());

                $regError = "Registration failed. Please try again.";
            }
        }
    }

    $activeTab = 'register';
}
?>

<!DOCTYPE html>
<html lang="en">
<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>ACLC College Tacloban — Student Retention System</title>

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
    --accent-h: #2563eb;
    --text: #e6edf3;
    --muted: #8b949e;
    --danger: #f85149;
    --success: #3fb950;
    --input-bg: #0d1117;
    --radius: 10px;
}

body {
    font-family: 'DM Sans', sans-serif;
    background: var(--bg);
    color: var(--text);
    min-height: 100vh;
    display: flex;
    align-items: flex-start;
    justify-content: center;
    padding: 32px 16px 48px;

    background-image:
        radial-gradient(
            ellipse 80% 50% at 50% -20%,
            rgba(59,130,246,.15),
            transparent
        );
}

.card {
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: 16px;
    width: 100%;
    max-width: 580px;
    padding: 36px 32px 32px;
    box-shadow: 0 24px 64px rgba(0,0,0,.55);
}

.brand {
    text-align: center;
    margin-bottom: 26px;
}

.brand-icon {
    font-size: 34px;
    display: block;
    margin-bottom: 6px;
}

.brand-school {
    font-size: 11px;
    color: var(--accent);
    font-weight: 700;
    letter-spacing: 1px;
    text-transform: uppercase;
}

.brand h1 {
    font-family: 'Sora', sans-serif;
    font-size: 18px;
    font-weight: 700;
    margin-top: 4px;
    letter-spacing: -.3px;
}

.brand p {
    font-size: 13px;
    color: var(--muted);
    margin-top: 3px;
}

.tabs {
    display: flex;
    gap: 4px;
    background: var(--bg);
    border-radius: var(--radius);
    padding: 4px;
    margin-bottom: 24px;
}

.tab-btn {
    flex: 1;
    padding: 9px 12px;
    border: none;
    border-radius: 7px;
    font-family: 'DM Sans', sans-serif;
    font-size: 14px;
    font-weight: 500;
    cursor: pointer;
    transition: all .2s;
    background: transparent;
    color: var(--muted);
}

.tab-btn.active {
    background: var(--surface);
    color: var(--text);
    border: 1px solid var(--border);
    box-shadow: 0 2px 8px rgba(0,0,0,.3);
}

.tab-panel {
    display: none;
}

.tab-panel.active {
    display: block;
}

.section-label {
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 1px;
    text-transform: uppercase;
    color: var(--accent);
    margin: 18px 0 12px;
    display: flex;
    align-items: center;
    gap: 8px;
}

.section-label::after {
    content:'';
    flex:1;
    height:1px;
    background: var(--border);
}

.form-group {
    margin-bottom: 12px;
}

.form-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 12px;
}

label {
    display: block;
    font-size: 11px;
    font-weight: 600;
    color: var(--muted);
    margin-bottom: 5px;
    letter-spacing: .5px;
    text-transform: uppercase;
}

input, select {
    width: 100%;
    padding: 9px 12px;
    background: var(--input-bg);
    border: 1px solid var(--border);
    border-radius: var(--radius);
    color: var(--text);
    font-family: 'DM Sans', sans-serif;
    font-size: 13px;
    outline: none;
    transition:
        border-color .2s,
        box-shadow .2s;
}

input:focus, select:focus {
    border-color: var(--accent);
    box-shadow:
        0 0 0 3px rgba(59,130,246,.12);
}

input[type="date"] {
    color-scheme: dark;
}

input[readonly] {
    opacity: .6;
    cursor: default;
}

select option {
    background: var(--surface);
}

.pw-wrap {
    position: relative;
}

.pw-wrap input {
    padding-right: 38px;
}

.pw-eye {
    position: absolute;
    right: 10px;
    top: 50%;
    transform: translateY(-50%);
    background: none;
    border: none;
    cursor: pointer;
    color: var(--muted);
    font-size: 15px;
    padding: 0;
    line-height: 1;
}

.pw-eye:hover {
    color: var(--text);
}

.hint {
    font-size: 11px;
    color: var(--muted);
    margin-top: 4px;
}

.student-only {
    display: none;
}

#invite-row {
    display: none;
}

.btn {
    width: 100%;
    padding: 11px;
    background: var(--accent);
    color: #fff;
    border: none;
    border-radius: var(--radius);
    font-family: 'Sora', sans-serif;
    font-size: 15px;
    font-weight: 600;
    cursor: pointer;
    transition:
        background .2s,
        transform .1s;
    margin-top: 10px;
}

.btn:hover {
    background: var(--accent-h);
}

.btn:active {
    transform: scale(.98);
}

.alert {
    padding: 10px 14px;
    border-radius: var(--radius);
    font-size: 13px;
    margin-bottom: 14px;
    line-height: 1.5;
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

/* FORGOT PASSWORD */

.forgot-password {
    text-align: center;
    margin-top: 8px;
    margin-bottom: 4px;
    font-size: 12px;
}

.forgot-password a {
    color: var(--accent);
    text-decoration: none;
    font-weight: 500;
}

.forgot-password a:hover {
    text-decoration: underline;
}

.admin-link {
    text-align: center;
    margin-top: 20px;
    padding-top: 16px;
    border-top: 1px solid var(--border);
    font-size: 13px;
    color: var(--muted);
}

.admin-link a {
    color: var(--accent);
    text-decoration: none;
    font-weight: 500;
}

.admin-link a:hover {
    text-decoration: underline;
}

@media (max-width: 480px) {

    .form-row {
        grid-template-columns: 1fr;
    }

    .card {
        padding: 24px 16px;
    }
}

</style>
</head>

<body>

<div class="card">

    <div class="brand">
        <span class="brand-icon">🎓</span>

        <div class="brand-school">
            ACLC College Tacloban
        </div>

        <h1>
            Student Retention System
        </h1>

        <p>
            Instructor &amp; Student Portal
        </p>
    </div>

    <div class="tabs">

        <button
            class="tab-btn <?= $activeTab==='login' ? 'active':'' ?>"
            onclick="switchTab('login',event)"
        >
            Sign In
        </button>

        <button
            class="tab-btn <?= $activeTab==='register' ? 'active':'' ?>"
            onclick="switchTab('register',event)"
        >
            Register
        </button>

    </div>


    <!-- ══════════════════════════════════════════════════════
         SIGN IN
    ═══════════════════════════════════════════════════════ -->

    <div
        class="tab-panel <?= $activeTab==='login' ? 'active':'' ?>"
        id="panel-login"
    >

        <?php if ($error): ?>

            <div class="alert alert-danger">
                ⚠️ <?= clean($error) ?>
            </div>

        <?php endif; ?>


        <form
            method="POST"
            action="login.php?tab=login"
            novalidate
        >

            <?= csrf_field() ?>

            <input
                type="hidden"
                name="action"
                value="login"
            >


            <div class="form-group">

                <label>I am a</label>

                <select
                    name="role"
                    id="login-role"
                    required
                    onchange="handleLoginRole(this.value)"
                >

                    <option
                        value=""
                        <?= empty($_POST['role'] ?? '') ? 'selected' : '' ?>
                    >
                        — Select Role —
                    </option>

                    <option
                        value="instructor"
                        <?= ($_POST['role'] ?? '') === 'instructor'
                            ? 'selected'
                            : '' ?>
                    >
                        Instructor
                    </option>

                    <option
                        value="student"
                        <?= ($_POST['role'] ?? '') === 'student'
                            ? 'selected'
                            : '' ?>
                    >
                        Student
                    </option>

                </select>

            </div>


            <div
                class="form-group"
                id="login-email-grp"
            >

                <label>Email Address</label>

                <input
                    type="email"
                    name="email"
                    placeholder="you@school.edu"
                    value="<?= ($_POST['action'] ?? '') === 'login'
                        ? old('email')
                        : '' ?>"
                    autocomplete="email"
                >

            </div>


            <div
                class="form-group"
                id="login-sid-grp"
                style="display:none;"
            >

                <label>Student ID</label>

                <input
                    type="text"
                    name="student_id_no"
                    placeholder="11-digit Student ID"
                    value="<?= ($_POST['action'] ?? '') === 'login'
                        ? old('student_id_no')
                        : '' ?>"
                    maxlength="11"
                    oninput="this.value = this.value.replace(/[^0-9]/g, '')"
                >

            </div>


            <div class="form-group">

                <label>Password</label>

                <div class="pw-wrap">

                    <input
                        type="password"
                        id="login-pw"
                        name="password"
                        placeholder="••••••••"
                        required
                        autocomplete="current-password"
                    >

                    <button
                        type="button"
                        class="pw-eye"
                        onclick="togglePw('login-pw',this)"
                    >
                        👁
                    </button>

                </div>

            </div>


            <!-- FORGOT PASSWORD -->

            <div class="forgot-password">

                <a href="forgot_password.php">
                    Forgot Password?
                </a>

            </div>


            <button
                type="submit"
                class="btn"
            >
                Sign In →
            </button>

        </form>

    </div>


    <!-- ══════════════════════════════════════════════════════
         REGISTER
    ═══════════════════════════════════════════════════════ -->

    <div
        class="tab-panel <?= $activeTab==='register' ? 'active':'' ?>"
        id="panel-register"
    >

        <?php if ($regError): ?>

            <div class="alert alert-danger">
                ⚠️ <?= clean($regError) ?>
            </div>

        <?php endif; ?>


        <?php if ($regSuccess): ?>

            <div class="alert alert-success">
                ✅ Account created successfully!
                You can now sign in.
            </div>

        <?php endif; ?>


        <form
            method="POST"
            action="login.php?tab=register"
            novalidate
        >

            <?= csrf_field() ?>

            <input
                type="hidden"
                name="action"
                value="register"
            >


            <div class="form-group">

                <label>I am a</label>

                <select
                    name="role"
                    id="role-select"
                    required
                    onchange="handleRole(this.value)"
                >

                    <option value="">
                        — Select role —
                    </option>

                    <option
                        value="student"
                        <?= old('role') === 'student'
                            ? 'selected'
                            : '' ?>
                    >
                        Student
                    </option>

                    <option
                        value="teacher"
                        <?= old('role') === 'teacher'
                            ? 'selected'
                            : '' ?>
                    >
                        Instructor
                    </option>

                </select>

            </div>


            <div
                class="form-group"
                id="invite-row"
            >

                <label>Instructor Invite Code</label>

                <input
                    type="text"
                    name="invite_code"
                    placeholder="Ask your administrator"
                    value="<?= old('invite_code') ?>"
                >

            </div>


            <div class="section-label">
                Personal Information
            </div>


            <div class="form-group">

                <label>Full Name</label>

                <input
                    type="text"
                    name="fullname"
                    placeholder="Juan dela Cruz"
                    value="<?= old('fullname') ?>"
                    required
                    oninput="this.value = this.value.replace(/[0-9]/g, '')"
                >

            </div>


            <div
                class="form-group student-only"
                id="field-sid"
            >

                <label>Student ID</label>

                <input
                    type="text"
                    name="student_id_no"
                    placeholder="Enter Student ID (11 digits)"
                    value="<?= old('student_id_no') ?>"
                    minlength="11"
                    maxlength="11"
                    oninput="this.value = this.value.replace(/[^0-9]/g, '')"
                >

            </div>


            <div class="form-row">

                <div class="form-group">

                    <label>Date of Birth</label>

                    <input
                        type="date"
                        name="dob"
                        value="<?= old('dob') ?>"
                        required
                        onchange="calcAge(this)"
                    >

                </div>


                <div class="form-group">

                    <label>Age</label>

                    <input
                        type="number"
                        name="age"
                        id="age-field"
                        placeholder="Auto-filled"
                        min="15"
                        max="80"
                        value="<?= old('age') ?>"
                        readonly
                    >

                </div>

            </div>


            <div class="form-row">

                <div class="form-group">

                    <label>Email Address</label>

                    <input
                        type="email"
                        name="email"
                        placeholder="you@gmail.com"
                        value="<?= old('email') ?>"
                        required
                        autocomplete="email"
                    >

                </div>


                <div class="form-group">

                    <label>Phone (09XXXXXXXXX)</label>

                    <input
                        type="tel"
                        name="phone"
                        placeholder="09XXXXXXXXX"
                        value="<?= old('phone') ?>"
                        maxlength="11"
                        oninput="this.value = this.value.replace(/[^0-9]/g, '')"
                    >

                </div>

            </div>


            <div class="form-group">

                <label>Complete Address</label>

                <input
                    type="text"
                    name="address"
                    placeholder="Barangay, City, Province"
                    value="<?= old('address') ?>"
                >

            </div>


            <div class="section-label">
                Password
            </div>


            <div class="form-row">

                <div class="form-group">

                    <label>Password</label>

                    <div class="pw-wrap">

                        <input
                            type="password"
                            id="reg-pw"
                            name="password"
                            placeholder="Min 8 chars"
                            required
                            autocomplete="new-password"
                        >

                        <button
                            type="button"
                            class="pw-eye"
                            onclick="togglePw('reg-pw',this)"
                        >
                            👁
                        </button>

                    </div>

                    <p class="hint">
                        8+ chars · uppercase · number
                    </p>

                </div>


                <div class="form-group">

                    <label>Confirm Password</label>

                    <div class="pw-wrap">

                        <input
                            type="password"
                            id="reg-pw2"
                            name="confirm_password"
                            placeholder="Repeat password"
                            required
                            autocomplete="new-password"
                        >

                        <button
                            type="button"
                            class="pw-eye"
                            onclick="togglePw('reg-pw2',this)"
                        >
                            👁
                        </button>

                    </div>

                </div>

            </div>


            <div
                class="student-only"
                id="guardian-section"
            >

                <div class="section-label">
                    Guardian Information
                </div>

                <div class="form-row">

                    <div class="form-group">

                        <label>Guardian Name</label>

                        <input
                            type="text"
                            name="guardian_name"
                            placeholder="Maria dela Cruz"
                            value="<?= old('guardian_name') ?>"
                            oninput="this.value = this.value.replace(/[0-9]/g, '')"
                        >

                    </div>


                    <div class="form-group">

                        <label>Guardian Phone</label>

                        <input
                            type="tel"
                            name="guardian_phone"
                            placeholder="09XXXXXXXXX"
                            value="<?= old('guardian_phone') ?>"
                            maxlength="11"
                            oninput="this.value = this.value.replace(/[^0-9]/g, '')"
                        >

                    </div>

                </div>

            </div>


            <div
                class="student-only"
                id="academic-section"
            >

                <div class="section-label">
                    Academic Information
                </div>

                <div class="form-row">

                    <div class="form-group">

                        <label>Select Course</label>

                        <select name="course">

                            <option value="">
                                Select Course
                            </option>

                            <?php foreach (
                                ['BSIT','BSCS','BSBA','BSA','BSHM','PN','BSCRIM','BSTM','BSE','WAD','HRT','OMT']
                                as $c
                            ): ?>

                                <option
                                    value="<?= $c ?>"
                                    <?= old('course') === $c
                                        ? 'selected'
                                        : '' ?>
                                >
                                    <?= $c ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>


                    <div class="form-group">

                        <label>Year Level</label>

                        <select name="year_level">

                            <option value="">
                                Year Level
                            </option>

                            <?php foreach (
                                ['1st Year','2nd Year','3rd Year','4th Year']
                                as $y
                            ): ?>

                                <option
                                    value="<?= $y ?>"
                                    <?= old('year_level') === $y
                                        ? 'selected'
                                        : '' ?>
                                >
                                    <?= $y ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                </div>


                <div class="form-row">

                    <div class="form-group">

                        <label>Section</label>

                        <select name="section">

                            <option value="">
                                Section
                            </option>

                            <?php foreach (
                                ['A','B','C','D','E','F','G']
                                as $s
                            ): ?>

                                <option
                                    value="<?= $s ?>"
                                    <?= old('section') === $s
                                        ? 'selected'
                                        : '' ?>
                                >
                                    <?= $s ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>


                    <div class="form-group">

                        <label>Sex</label>

                        <select name="sex">

                            <option value="">
                                Sex
                            </option>

                            <option
                                value="Male"
                                <?= old('sex') === 'Male'
                                    ? 'selected'
                                    : '' ?>
                            >
                                Male
                            </option>

                            <option
                                value="Female"
                                <?= old('sex') === 'Female'
                                    ? 'selected'
                                    : '' ?>
                            >
                                Female
                            </option>

                            <option
                                value="prefer not to say"
                                <?= old('sex') === 'prefer not to say'
                                    ? 'selected'
                                    : '' ?>
                            >
                                Prefer not to say
                            </option>

                        </select>

                    </div>

                </div>

            </div>


            <button
                type="submit"
                class="btn"
                style="margin-top:16px"
            >
                Register →
            </button>

        </form>

    </div>


    <div class="admin-link">

        Administrator?

        <a href="../admin/login.php">
            Admin Portal →
        </a>

    </div>

</div>


<script>

function switchTab(tab, e) {

    if (e) e.preventDefault();

    document
        .querySelectorAll('.tab-btn')
        .forEach(b => b.classList.remove('active'));

    document
        .querySelectorAll('.tab-panel')
        .forEach(p => p.classList.remove('active'));

    document
        .getElementById('panel-' + tab)
        .classList.add('active');

    if (e) {
        e.currentTarget.classList.add('active');
    }
}


function handleRole(role) {

    document
        .querySelectorAll('.student-only')
        .forEach(el => {

            el.style.display =
                role === 'student'
                    ? 'block'
                    : 'none';

        });

    document
        .getElementById('invite-row')
        .style.display =
            role === 'teacher'
                ? 'block'
                : 'none';


    const requiredForStudent = [
        'student_id_no',
        'course',
        'year_level',
        'sex'
    ];

    document
        .querySelectorAll(
            '.student-only input, .student-only select'
        )
        .forEach(inp => {

            inp.required =
                role === 'student' &&
                requiredForStudent.includes(inp.name);

        });
}


function handleLoginRole(role) {

    const emailGrp =
        document.getElementById('login-email-grp');

    const sidGrp =
        document.getElementById('login-sid-grp');


    if (role === 'student') {

        emailGrp.style.display = 'none';
        sidGrp.style.display = 'block';

    } else {

        emailGrp.style.display = 'block';
        sidGrp.style.display = 'none';

    }
}


function calcAge(input) {

    const dob = new Date(input.value);

    if (isNaN(dob)) return;

    const today = new Date();

    let age =
        today.getFullYear() -
        dob.getFullYear();

    const m =
        today.getMonth() -
        dob.getMonth();

    if (
        m < 0 ||
        (m === 0 && today.getDate() < dob.getDate())
    ) {
        age--;
    }

    document.getElementById('age-field').value =
        age > 0 ? age : '';
}


function togglePw(id, btn) {

    const inp =
        document.getElementById(id);

    if (inp.type === 'password') {

        inp.type = 'text';
        btn.textContent = '🙈';

    } else {

        inp.type = 'password';
        btn.textContent = '👁';

    }
}


(function () {

    const sel =
        document.getElementById('role-select');

    if (sel && sel.value) {
        handleRole(sel.value);
    }

    const loginSel =
        document.getElementById('login-role');

    if (loginSel) {
        handleLoginRole(loginSel.value);
    }

})();

</script>

</body>
</html>