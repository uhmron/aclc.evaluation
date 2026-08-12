<?php
require_once '../config.php';
requireAdmin();

header('Content-Type: application/json');

$subject_id = isset($_GET['subject_id']) ? (int)$_GET['subject_id'] : 0;

if ($subject_id <= 0) {
    echo json_encode([
        'success' => false,
        'message' => 'Valid subject ID is required.',
        'teachers' => [],
    ]);
    exit;
}

$admin_role = getCurrentAdminRole();
$department_filter = '1=1';

if ($admin_role === 'college_admin') {
    $department_filter = "t.department LIKE '%College%' AND t.department NOT LIKE '%Senior High%' AND t.department NOT LIKE '%SHS%'";
} elseif ($admin_role === 'shs_admin') {
    $department_filter = "(t.department LIKE '%Senior High%' OR t.department = 'Senior High School' OR t.department LIKE '%SHS%')";
}

$stmt = $conn->prepare("
    SELECT t.id, t.name, t.department, t.email
    FROM teachers t
    INNER JOIN teacher_subjects ts ON ts.teacher_id = t.id
    WHERE ts.subject_id = ?
      AND {$department_filter}
    ORDER BY t.name
");

if (!$stmt) {
    echo json_encode([
        'success' => false,
        'message' => 'Failed to prepare assigned teachers query.',
        'teachers' => [],
    ]);
    exit;
}

$stmt->bind_param('i', $subject_id);
$stmt->execute();
$result = $stmt->get_result();

$teachers = [];
while ($row = $result->fetch_assoc()) {
    $teachers[] = $row;
}

echo json_encode([
    'success' => true,
    'teachers' => $teachers,
]);
