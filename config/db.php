
<?php
// ============================================================
// config/db.php
// Supports both XAMPP localhost and Railway MySQL
// ============================================================

// Detect Railway environment
$isRailway = getenv('RAILWAY_ENVIRONMENT') !== false
          && getenv('RAILWAY_ENVIRONMENT') !== '';

// Get database configuration
if ($isRailway) {

    // RAILWAY MYSQL SETTINGS
    $dbHost = getenv('DB_HOST') ?: getenv('MYSQLHOST');
    $dbPort = getenv('DB_PORT') ?: getenv('MYSQLPORT');
    $dbUser = getenv('DB_USERNAME') ?: getenv('MYSQLUSER');
    $dbName = getenv('DB_DATABASE') ?: getenv('MYSQLDATABASE');
    $dbPassword = getenv('DB_PASSWORD') ?: getenv('MYSQLPASSWORD');

    if ($dbPassword === false) {
        $dbPassword = getenv('MYSQLPASSWORD');
    }

} else {

    // LOCALHOST / XAMPP SETTINGS
    $dbHost = getenv('LOCAL_DB_HOST') ?: 'localhost';
    $dbPort = getenv('LOCAL_DB_PORT') ?: '3306';
    $dbUser = getenv('LOCAL_DB_USER') ?: 'root';
    $dbName = getenv('LOCAL_DB_NAME') ?: 'retention_system';
    $dbPassword = getenv('LOCAL_DB_PASS');

}

// Default empty local password
if ($dbPassword === false) {
    $dbPassword = '';
}

// Validate configuration
if (
    !$dbHost ||
    !$dbPort ||
    !$dbUser ||
    !$dbName ||
    $dbPassword === false ||
    ($isRailway && $dbPassword === '')
) {
    error_log("Database configuration is incomplete. " .
    "Host: " . (empty($dbHost) ? "MISSING" : "OK") .
    ", Port: " . (empty($dbPort) ? "MISSING" : "OK") .
    ", User: " . (empty($dbUser) ? "MISSING" : "OK") .
    ", Name: " . (empty($dbName) ? "MISSING" : "OK") .
    ", Password: " . (($dbPassword === false || ($isRailway && $dbPassword === '')) ? "MISSING" : "OK")
    );
    die("Database configuration error.");
}

// Define database constants
define('DB_HOST', $dbHost);
define('DB_PORT', $dbPort);
define('DB_USER', $dbUser);
define('DB_PASS', $dbPassword);
define('DB_NAME', $dbName);

// Connect using PDO
try {

    $pdo = new PDO(
        "mysql:host=" . $dbHost .
        ";port=" . $dbPort .
        ";dbname=" . $dbName .
        ";charset=utf8mb4",
        $dbUser,
        $dbPassword,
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
