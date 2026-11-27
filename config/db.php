<?php
// ============================================================
// MySQL PDO connection for local XAMPP and Railway
// ============================================================

$dbHost = getenv('DB_HOST') ?: (getenv('MYSQLHOST') ?: 'localhost');
$dbPort = getenv('DB_PORT') ?: (getenv('MYSQLPORT') ?: '3306');
$dbUser = getenv('DB_USER') ?: (getenv('MYSQLUSER') ?: 'root');
$dbName = getenv('DB_NAME') ?: (getenv('MYSQLDATABASE') ?: 'retention_system');
$dbPassword = getenv('DB_PASS');
if ($dbPassword === false) {
    $dbPassword = getenv('MYSQLPASSWORD');
}
if ($dbPassword === false) {
    $dbPassword = '';
}

define('DB_HOST', $dbHost);
define('DB_PORT', $dbPort);
define('DB_USER', $dbUser);
define('DB_PASS', $dbPassword);
define('DB_NAME', $dbName);

try {
    $pdo = new PDO(
        "mysql:host=" . DB_HOST .
        ";port=" . DB_PORT .
        ";dbname=" . DB_NAME .
        ";charset=utf8mb4",
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );

} catch (PDOException $e) {
    error_log("DB connection failed: " . $e->getMessage());
    die("A database error occurred. Please try again later.");
}
