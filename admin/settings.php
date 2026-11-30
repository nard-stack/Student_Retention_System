<?php
// ============================================================
//  admin/settings.php
// ============================================================
require_once '../config/db.php';
require_once '../config/session.php';
require_once '../config/system_settings.php';
require_once '../config/system_mailer.php';
require_once '../vendor/autoload.php';
require_admin();
ensure_system_settings_table($pdo);

$templatePath = __DIR__ . '/../templates/password_reset_email.html';
$defaultTemplate = file_get_contents($templatePath);
$defaults = [
    'mail_smtp_host' => 'smtp.gmail.com',
    'mail_smtp_port' => '587',
    'mail_smtp_encryption' => 'tls',
    'mail_smtp_username' => '',
    'mail_smtp_password' => '',
    'mail_from_email' => '',
    'mail_from_name' => 'ACLC College Tacloban',
    'mail_subject' => 'ACLC Student Retention System - Password Reset OTP',
    'mail_template' => $defaultTemplate,
];

$settings = $defaults;
$rows = $pdo->query('SELECT setting_key, setting_value FROM system_settings')->fetchAll();
foreach ($rows as $row) {
    if (array_key_exists($row['setting_key'], $settings)) {
        $settings[$row['setting_key']] = $row['setting_value'];
    }
}

$success = '';
$error = '';
$testSuccess = '';
$testError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'send_test_email') {
    csrf_verify();
    $testEmail = trim($_POST['test_email'] ?? '');
    if (!filter_var($testEmail, FILTER_VALIDATE_EMAIL)) {
        $testError = 'Enter a valid email address for the test message.';
    } else {
        $mail = null;
        try {
            $mail = create_system_mailer($settings);
            $mail->addAddress($testEmail);
            $mail->isHTML(true);
            $mail->Subject = 'SMTP configuration test';
            $template = $settings['mail_template'] ?: $defaultTemplate;
            $mail->Body = str_replace(
                ['{{name}}', '{{otp}}', '{{expiry_minutes}}', '{{app_name}}'],
                ['Test Recipient', '123456', '10', htmlspecialchars($settings['mail_from_name'], ENT_QUOTES, 'UTF-8')],
                $template
            );
            $mail->AltBody = 'This is a test email from the Student Retention System SMTP settings.';
            $mail->send();
            $testSuccess = 'Test email sent to ' . $testEmail . '.';
        } catch (Throwable $e) {
            error_log('SMTP Test Mail Error: ' . $e->getMessage() . ' ' . ($mail ? $mail->ErrorInfo : ''));
            $testError = 'Test email failed: ' . $e->getMessage() . ' Check the XAMPP PHP error log for SMTP details.';
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_mail_settings') {
    csrf_verify();

    $values = [
        'mail_smtp_host' => trim($_POST['smtp_host'] ?? ''),
        'mail_smtp_port' => trim($_POST['smtp_port'] ?? ''),
        'mail_smtp_encryption' => trim($_POST['smtp_encryption'] ?? ''),
        'mail_smtp_username' => trim($_POST['smtp_username'] ?? ''),
        'mail_from_email' => trim($_POST['from_email'] ?? ''),
        'mail_from_name' => trim($_POST['from_name'] ?? ''),
        'mail_subject' => trim($_POST['mail_subject'] ?? ''),
        'mail_template' => trim($_POST['mail_template'] ?? ''),
    ];
    $smtpPassword = $_POST['smtp_password'] ?? '';
    $encryptionOptions = ['tls', 'ssl', 'none'];
    $settings = array_merge($settings, $values);

    if (
        $values['mail_smtp_host'] === '' ||
        !ctype_digit($values['mail_smtp_port']) ||
        (int)$values['mail_smtp_port'] < 1 ||
        (int)$values['mail_smtp_port'] > 65535 ||
        !in_array($values['mail_smtp_encryption'], $encryptionOptions, true) ||
        $values['mail_smtp_username'] === '' ||
        !filter_var($values['mail_from_email'], FILTER_VALIDATE_EMAIL) ||
        $values['mail_from_name'] === '' ||
        $values['mail_subject'] === '' ||
        strlen($values['mail_subject']) > 200 ||
        strpos($values['mail_template'], '{{otp}}') === false
    ) {
        $error = 'Complete the SMTP and sender fields, use a valid sender email and port, and include {{otp}} in the template.';
    } elseif ($smtpPassword === '' && empty($settings['mail_smtp_password'])) {
        $error = 'Enter the SMTP password or app password to enable email delivery.';
    } else {
        if ($smtpPassword !== '') {
            $values['mail_smtp_password'] = $smtpPassword;
        }

        $save = $pdo->prepare('
            INSERT INTO system_settings (setting_key, setting_value)
            VALUES (?, ?)
            ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
        ');
        foreach ($values as $key => $value) {
            $save->execute([$key, $value]);
        }

        $settings = array_merge($settings, $values);
        $success = 'Forgot password email settings saved.';
    }
}

$adminName = clean($_SESSION['user_name']);
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Settings — Admin</title>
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
    --muted: #9ca3af; 
    --danger: #ef4444; 
    --success: #10b981; 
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
    color: var(--muted); 
    font-size: 14px; 
}
.header a, .nav a { 
    color: var(--accent); 
    text-decoration: none; 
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
    color: var(--muted); 
    font-size: 13px; 
    border-bottom: 2px solid transparent; 
}
.nav a:hover, .nav a.active { 
    color: var(--text); 
    border-bottom-color: var(--accent); 
}
.content { 
    max-width: 1000px; 
    margin: 0 auto; 
    padding: 28px 24px; 
}
h1 { 
    font-family: 'Sora',sans-serif; 
    font-size: 22px; 
    margin-bottom: 8px; 
}
.intro { 
    color: var(--muted); 
    font-size: 13px; 
    margin-bottom: 22px; 
}
.panel { 
    background: var(--surface); 
    border: 1px solid var(--border); 
    border-radius: 8px; 
    padding: 22px; 
    margin-bottom: 18px; 
}
.panel h2 { 
    font-family: 'Sora',sans-serif; 
    color: var(--accent); 
    font-size: 15px; 
    margin-bottom: 16px; 
}
.form-grid { 
    display: grid; 
    grid-template-columns: repeat(2, minmax(0, 1fr)); 
    gap: 14px; 
}
.form-group { 
    display: flex; 
    flex-direction: column; 
    gap: 6px; 
}
.form-group.full { 
    grid-column: 1 / -1; 
}
label { 
    color: var(--muted); 
    font-size: 11px; 
    font-weight: 600; 
    text-transform: uppercase; 
}
input, select, textarea { 
    width: 100%; 
    padding: 10px 12px; 
    background: var(--bg); 
    color: var(--text); 
    border: 1px solid var(--border); 
    border-radius: 6px; 
    font: inherit; 
    outline: none; 
}
input:focus, select:focus, textarea:focus { 
    border-color: var(--accent); 
}
textarea { 
    min-height: 320px; 
    resize: vertical; 
    font-family: Consolas, monospace; 
    font-size: 12px; 
    line-height: 1.5; 
}
.help { 
    color: var(--muted); 
    font-size: 12px; 
    line-height: 1.5; 
}
.alert { 
    padding: 11px 14px; 
    border-radius: 6px; 
    margin-bottom: 16px; 
    font-size: 13px; 
}
.alert-success { 
    background: rgba(16,185,129,.12);
    border: 1px solid rgba(16,185,129,.3); 
    color: #6ee7b7; 
}
.alert-danger { 
    background: rgba(239,68,68,.12); 
    border: 1px solid rgba(239,68,68,.3); 
    color: #fca5a5; 
}
.button { 
    border: 0; 
    border-radius: 6px; 
    padding: 11px 18px; 
    color: #111; 
    background: var(--accent); 
    font-family: 'Sora',sans-serif; 
    font-weight: 600; 
    cursor: pointer; 
}
@media (max-width: 640px) { 
    .form-grid { grid-template-columns: 1fr; } 
    .form-group.full { grid-column: auto; } 
    .content { padding: 22px 16px; } 
    .panel { padding: 16px; } 
}
</style>
</head>

<body>
<div class="header">
    <div class="header-brand">System Settings</div>
    <div class="header-right">👤 <?= $adminName ?> <a href="logout.php">Logout</a></div>
</div>
<nav class="nav">
    <a href="dashboard.php">Dashboard</a>
    <a href="manage_users.php">Manage Users</a>
    <a href="reports.php">Reports</a>
    <a href="settings.php" class="active">Settings</a>
</nav>
<main class="content">
    <h1>Forgot Password Email</h1>
    <p class="intro">Configure the SMTP sender and edit the OTP email delivered to users.</p>
    <?php if ($success): ?><div class="alert alert-success"><?= clean($success) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-danger"><?= clean($error) ?></div><?php endif; ?>
    <?php if ($testSuccess): ?><div class="alert alert-success"><?= clean($testSuccess) ?></div><?php endif; ?>
    <?php if ($testError): ?><div class="alert alert-danger"><?= clean($testError) ?></div><?php endif; ?>

    <form method="POST">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_mail_settings">
        <section class="panel">
            <h2>SMTP Connection</h2>
            <div class="form-grid">
                <div class="form-group"><label for="smtp-host">SMTP Host</label><input id="smtp-host" name="smtp_host" value="<?= clean($settings['mail_smtp_host']) ?>" required></div>
                <div class="form-group"><label for="smtp-port">SMTP Port</label><input id="smtp-port" name="smtp_port" type="number" min="1" max="65535" value="<?= clean($settings['mail_smtp_port']) ?>" required></div>
                <div class="form-group"><label for="smtp-encryption">Encryption</label><select id="smtp-encryption" name="smtp_encryption"><option value="tls" <?= $settings['mail_smtp_encryption'] === 'tls' ? 'selected' : '' ?>>STARTTLS</option><option value="ssl" <?= $settings['mail_smtp_encryption'] === 'ssl' ? 'selected' : '' ?>>SMTPS</option><option value="none" <?= $settings['mail_smtp_encryption'] === 'none' ? 'selected' : '' ?>>None</option></select></div>
                <div class="form-group"><label for="smtp-username">SMTP Username</label><input id="smtp-username" name="smtp_username" value="<?= clean($settings['mail_smtp_username']) ?>" autocomplete="off" required></div>
                <div class="form-group"><label for="smtp-password">SMTP Password / App Password</label><input id="smtp-password" name="smtp_password" type="password" autocomplete="new-password" placeholder="<?= $settings['mail_smtp_password'] !== '' ? 'Saved; leave blank to keep current' : 'Enter SMTP password' ?>"><span class="help">For Gmail, use a Google App Password (requires 2-Step Verification), not your normal account password. Leave blank to keep the saved password.</span></div>
            </div>
        </section>
        <section class="panel">
            <h2>Sender and Email Template</h2>
            <div class="form-grid">
                <div class="form-group"><label for="from-email">From Email</label><input id="from-email" name="from_email" type="email" value="<?= clean($settings['mail_from_email']) ?>" required><span class="help">For Gmail, use the SMTP account address or one of its verified aliases.</span></div>
                <div class="form-group"><label for="from-name">From Name</label><input id="from-name" name="from_name" value="<?= clean($settings['mail_from_name']) ?>" required></div>
                <div class="form-group full"><label for="mail-subject">Email Subject</label><input id="mail-subject" name="mail_subject" maxlength="200" value="<?= clean($settings['mail_subject']) ?>" required></div>
                <div class="form-group full"><label for="mail-template">HTML Email Template</label><textarea id="mail-template" name="mail_template" required><?= htmlspecialchars($settings['mail_template'], ENT_QUOTES, 'UTF-8') ?></textarea><span class="help">Available placeholders: {{name}}, {{otp}}, {{expiry_minutes}}, {{app_name}}. Keep {{otp}} in the template. The default template is also available at templates/password_reset_email.html.</span></div>
            </div>
        </section>
        <button class="button" type="submit">Save Email Settings</button>
    </form>
    <section class="panel">
        <h2>Test Email Delivery</h2>
        <p class="help" style="margin-bottom:14px;">Save the SMTP settings first, then send a test message to confirm Gmail delivery and template rendering.</p>
        <form method="POST" class="form-grid">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="send_test_email">
            <div class="form-group"><label for="test-email">Send test to</label><input id="test-email" name="test_email" type="email" placeholder="you@example.com" required></div>
            <div class="form-group" style="justify-content:end;"><button class="button" type="submit">Send Test Email</button></div>
        </form>
    </section>
</main>
</body>
</html>