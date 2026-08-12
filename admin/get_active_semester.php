<?php
require_once '../config.php';
requireAdmin();

header('Content-Type: application/json');

$result = $conn->query("SELECT semester_number FROM semesters WHERE is_active = 1 LIMIT 1");

if ($result && $result->num_rows > 0) {
    $row = $result->fetch_assoc();
    echo json_encode(['success' => true, 'active_semester' => $row['semester_number']]);
} else {
    echo json_encode(['success' => true, 'active_semester' => 1]);
}

$conn->close();
?>