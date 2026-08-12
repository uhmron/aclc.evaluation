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
    
    if ($semester_to_activate == 1 || $semester_to_activate == 2) {
        
        $conn->begin_transaction();
        
        try {
            // 1. Deactivate all semesters
            $conn->query("UPDATE semesters SET is_active = 0");
            
            // 2. Activate the selected semester
            $stmt = $conn->prepare("UPDATE semesters SET is_active = 1 WHERE semester_number = ?");
            $stmt->bind_param("i", $semester_to_activate);
            $stmt->execute();
            
            // 3. Deactivate ALL subjects first
            $conn->query("UPDATE subjects SET is_active = 0");
            
            // 4. Activate subjects that belong to the active semester
            $stmt2 = $conn->prepare("UPDATE subjects SET is_active = 1 WHERE semester_id = ?");
            $stmt2->bind_param("i", $semester_to_activate);
            $stmt2->execute();
            
            $conn->commit();
            
            echo json_encode(['success' => true, 'active_semester' => $semester_to_activate]);
            
        } catch (Exception $e) {
            $conn->rollback();
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'Invalid semester number']);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
}
?>
