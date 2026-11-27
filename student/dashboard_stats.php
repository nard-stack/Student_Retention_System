<?php
require_once '../config/db.php';
require_once '../config/session.php';
require_role('teacher', '../auth/login.php');

$total  = $pdo->query("SELECT COUNT(*) FROM students")->fetchColumn();
$high   = $pdo->query("SELECT COUNT(*) FROM students WHERE risk_score >= 75")->fetchColumn();
$medium = $pdo->query("SELECT COUNT(*) FROM students WHERE risk_score >= 50 AND risk_score < 75")->fetchColumn();
$safe   = $pdo->query("SELECT COUNT(*) FROM students WHERE risk_score < 50")->fetchColumn();

header('Content-Type: application/json');
echo json_encode([
    'total'  => (int)$total,
    'high'   => (int)$high,
    'medium' => (int)$medium,
    'safe'   => (int)$safe
]);