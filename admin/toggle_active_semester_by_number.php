<?php
require_once '../config.php';
requireAdmin();

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $semester_to_activate = isset($_POST['semester_to_activate']) ? intval($_POST['semester_to_activate']) : 0;
    $column = $conn->query("SHOW COLUMNS FROM semesters LIKE 'academic_year'");
    if ($column && $column->num_rows === 0) {
        $conn->query("ALTER TABLE semesters ADD COLUMN academic_year VARCHAR(20) NULL DEFAULT NULL AFTER semester_name");
    }
    
    $conn->begin_transaction();
    
    try {
        // Deactivate all semesters
        $conn->query("UPDATE semesters SET is_active = 0");
        
        // Activate the selected semester
        if ($semester_to_activate > 0) {
            $conn->query("UPDATE semesters SET is_active = 1 WHERE semester_number = '$semester_to_activate'");
            
            // Check if any row was updated, if not, insert the semester
            if ($conn->affected_rows == 0) {
                $semester_name = $semester_to_activate == 1 ? '1st Semester' : '2nd Semester';
                $conn->query("INSERT INTO semesters (semester_number, semester_name, academic_year, is_active) 
                              VALUES ('$semester_to_activate', '$semester_name', '2025-2026', 1)");
            }
        }
        
        $conn->commit();
        echo json_encode(['success' => true]);
        
    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
}
?>
