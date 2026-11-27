<?php
require_once '../config/db.php';
require_once '../config/session.php';
require_role('student', '../auth/login.php');

$user_id = (int)$_SESSION['user_id'];

// Fetch student record
$stmt = $pdo->prepare("SELECT * FROM students WHERE user_id = ?");
$stmt->execute([$user_id]);
$student = $stmt->fetch();

if (!$student) {
    echo json_encode(['error' => 'Not found']);
    exit;
}

// Fetch interventions count to detect changes
$int_stmt = $pdo->prepare("SELECT COUNT(*) FROM interventions WHERE student_id = ?");
$int_stmt->execute([$student['id']]);
$int_count = $int_stmt->fetchColumn();

function getGPAColorRGB($gpa) {
    $val = ($gpa === 'INC') ? 5.0 : min(5.0, max(1.0, (float)$gpa));
    if ($val <= 2.0) {
        $r = 63; $g = 185; $b = 80;
    } elseif ($val <= 3.0) {
        $ratio = ($val - 2.0);
        $r = 63 + (240 - 63) * $ratio; $g = 185 + (136 - 185) * $ratio; $b = 80 + (62 - 80) * $ratio;
    } elseif ($val <= 4.0) {
        $r = 240; $g = 136; $b = 62;
    } else {
        $ratio = ($val - 4.0);
        $r = 240 + (248 - 240) * $ratio; $g = 136 + (81 - 136) * $ratio; $b = 62 + (73 - 62) * $ratio;
    }
    return "rgb(".round($r).", ".round($g).", ".round($b).")";
}

$gpa_val = ($student['gpa'] === 'INC') ? 5.0 : (float)($student['gpa'] ?? 5.0);
$g_perf = max(0, (5 - $gpa_val) / 4 * 100);
$gpa_class = ($gpa_val <= 2.0) ? 'success' : ($gpa_val <= 3.5 ? 'warning' : 'danger');
$gpa_color = getGPAColorRGB($student['gpa'] ?? 5.0);

// Risk Logic
$risk_score = (int)$student['risk_score'];
$risk_label = $risk_score >= 75 ? 'High' : ($risk_score >= 50 ? 'Medium' : 'Low');
$risk_class = $risk_score >= 75 ? 'danger' : ($risk_score >= 50 ? 'warning' : 'success');
$risk_color = $risk_score >= 75 ? '#ef4444' : ($risk_score >= 50 ? '#f0883e' : '#10b981');

echo json_encode([
    'attendance_pct' => number_format($student['attendance_pct'], 1),
    'attendance_class' => $student['attendance_pct'] < 75 ? 'danger' : 'success',
    'gpa' => $student['gpa'] ?? '—',
    'gpa_class' => $gpa_class,
    'gpa_color' => $gpa_color,
    'g_perf' => $g_perf,
    'risk_score' => $risk_score,
    'risk_label' => $risk_label,
    'risk_class' => $risk_class,
    'risk_color' => $risk_color,
    'intervention_count' => $int_count
]);