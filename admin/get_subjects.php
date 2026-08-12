<?php
require_once '../config.php';
requireAdmin();

header('Content-Type: application/json');

$result = $conn->query("
    SELECT s.*, sem.semester_name, sem.semester_number, sem.academic_year,
           (SELECT COUNT(DISTINCT teacher_id) FROM teacher_subjects WHERE subject_id = s.id) as teacher_count
    FROM subjects s
    LEFT JOIN semesters sem ON s.semester_id = sem.id
    ORDER BY sem.semester_number, s.subject_name
");

$subjects = [];
while($row = $result->fetch_assoc()) {
    $subjects[] = $row;
}

echo json_encode(['success' => true, 'subjects' => $subjects]);
?>