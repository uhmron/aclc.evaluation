<?php
require_once '../config.php';
requireAdmin();

header('Content-Type: application/json');

$column = $conn->query("SHOW COLUMNS FROM semesters LIKE 'academic_year'");
if ($column && $column->num_rows === 0) {
    $conn->query("ALTER TABLE semesters ADD COLUMN academic_year VARCHAR(20) NULL DEFAULT NULL AFTER semester_name");
}

$year = (int)date('Y');
$month = (int)date('n');
$start = $month >= 6 ? $year : $year - 1;
$defaultAcademicYear = $start . '-' . ($start + 1);
$safeDefaultAcademicYear = $conn->real_escape_string($defaultAcademicYear);
$conn->query("UPDATE semesters SET academic_year = '{$safeDefaultAcademicYear}' WHERE academic_year IS NULL OR academic_year = ''");

$result = $conn->query("SELECT id, semester_number, semester_name, academic_year, is_active FROM semesters ORDER BY semester_number");

if (!$result) {
    echo json_encode(['success' => false, 'message' => 'Query failed']);
    exit;
}

$semesters = [];
while($row = $result->fetch_assoc()) {
    $semesters[] = [
        'id' => (int)$row['id'],
        'semester_number' => (int)$row['semester_number'],
        'semester_name' => $row['semester_name'],
        'academic_year' => $row['academic_year'],
        'is_active' => (int)$row['is_active']
    ];
}

echo json_encode(['success' => true, 'semesters' => $semesters]);
?>
