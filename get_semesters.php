<?php
require_once '../config.php';
requireAdmin();

header('Content-Type: application/json');

$result = $conn->query("SELECT * FROM semesters ORDER BY semester_number");

$semesters = [];
while($row = $result->fetch_assoc()) {
    $semesters[] = $row;
}

echo json_encode(['success' => true, 'semesters' => $semesters]);
?>