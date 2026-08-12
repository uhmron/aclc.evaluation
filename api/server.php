<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../config.php';

// Set headers for XML
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/xml; charset=UTF-8");
header("Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Access-Control-Allow-Headers, Authorization");

// Handle preflight OPTIONS request
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

try {
    // Check database connection
    if (!isset($conn) || !$conn) {
        throw new Exception("Database connection failed", 500);
    }
    
    // Get request method and parameters
    $method = $_SERVER['REQUEST_METHOD'];
    $action = isset($_GET['action']) ? $_GET['action'] : '';
    $id = isset($_GET['id']) ? intval($_GET['id']) : null;
    
    // Get POST/PUT/PATCH data
    $input_data = [];
    $content_type = $_SERVER['CONTENT_TYPE'] ?? '';
    
    if (strpos($content_type, 'application/xml') !== false) {
        // Parse XML input
        $xml_input = file_get_contents('php://input');
        if (!empty($xml_input)) {
            $input_data = xmlToArray($xml_input);
        }
    } elseif (strpos($content_type, 'application/json') !== false) {
        // Parse JSON input (for backward compatibility)
        $input_data = json_decode(file_get_contents('php://input'), true) ?? [];
    } else {
        // Parse form data
        $input_data = $_POST;
    }
    
    // Route based on method and action
    switch ($method) {
        case 'GET':
            handleGet($conn, $action, $id);
            break;
        case 'POST':
            handlePost($conn, $action, $input_data);
            break;
        case 'PUT':
            handlePut($conn, $action, $id, $input_data);
            break;
        case 'PATCH':
            handlePatch($conn, $action, $id, $input_data);
            break;
        case 'DELETE':
            handleDelete($conn, $action, $id);
            break;
        default:
            throw new Exception("Method not supported: $method", 405);
    }
    
} catch (Exception $e) {
    http_response_code($e->getCode() ?: 500);
    echo xmlError($e->getMessage());
}

// ==================== XML Helper Functions ====================

function xmlHeader() {
    return '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
}

function xmlSuccess($data) {
    $xml = xmlHeader();
    $xml .= "<response>\n";
    $xml .= "  <success>true</success>\n";
    $xml .= $data;
    $xml .= "</response>";
    return $xml;
}

function xmlError($message) {
    $xml = xmlHeader();
    $xml .= "<response>\n";
    $xml .= "  <success>false</success>\n";
    $xml .= "  <error>" . htmlspecialchars($message) . "</error>\n";
    $xml .= "</response>";
    return $xml;
}

function arrayToXml($data, $level = 0) {
    $xml = '';
    $indent = str_repeat('  ', $level);
    
    foreach ($data as $key => $value) {
        if (is_numeric($key)) {
            $key = 'item';
        }
        
        if (is_array($value)) {
            $xml .= $indent . "<{$key}>\n";
            $xml .= arrayToXml($value, $level + 1);
            $xml .= $indent . "</{$key}>\n";
        } else {
            $xml .= $indent . "<{$key}>" . htmlspecialchars((string)$value) . "</{$key}>\n";
        }
    }
    return $xml;
}

function xmlToArray($xml_string) {
    $xml = simplexml_load_string($xml_string);
    if ($xml === false) {
        return [];
    }
    $json = json_encode($xml);
    return json_decode($json, true);
}

function showHelp() {
    $xml = xmlHeader();
    $xml .= "<response>\n";
    $xml .= "  <success>true</success>\n";
    $xml .= "  <message>Teacher Evaluation API</message>\n";
    $xml .= "  <endpoints>\n";
    $xml .= "    <endpoint method=\"GET\">?action=teachers - Get all teachers</endpoint>\n";
    $xml .= "    <endpoint method=\"GET\">?action=teachers&amp;id=1 - Get teacher by ID</endpoint>\n";
    $xml .= "    <endpoint method=\"GET\">?action=subjects - Get all subjects</endpoint>\n";
    $xml .= "    <endpoint method=\"GET\">?action=subjects&amp;id=1 - Get subject by ID</endpoint>\n";
    $xml .= "    <endpoint method=\"GET\">?action=semesters - Get all semesters</endpoint>\n";
    $xml .= "    <endpoint method=\"GET\">?action=stats - Get statistics</endpoint>\n";
    $xml .= "    <endpoint method=\"GET\">?action=test - Test database connection</endpoint>\n";
    $xml .= "    <endpoint method=\"POST\">?action=teachers - Create teacher (XML body)</endpoint>\n";
    $xml .= "    <endpoint method=\"POST\">?action=subjects - Create subject (XML body)</endpoint>\n";
    $xml .= "    <endpoint method=\"POST\">?action=evaluations - Submit evaluation (XML body)</endpoint>\n";
    $xml .= "    <endpoint method=\"PUT\">?action=teachers&amp;id=1 - Update teacher (XML body)</endpoint>\n";
    $xml .= "    <endpoint method=\"PUT\">?action=subjects&amp;id=1 - Update subject (XML body)</endpoint>\n";
    $xml .= "    <endpoint method=\"PATCH\">?action=teachers&amp;id=1 - Partial update teacher (XML body)</endpoint>\n";
    $xml .= "    <endpoint method=\"DELETE\">?action=teachers&amp;id=1 - Delete teacher</endpoint>\n";
    $xml .= "    <endpoint method=\"DELETE\">?action=subjects&amp;id=1 - Delete subject</endpoint>\n";
    $xml .= "  </endpoints>\n";
    $xml .= "</response>";
    echo $xml;
}

// ==================== GET Handlers ====================

function handleGet($conn, $action, $id) {
    switch ($action) {
        case 'teachers':
            getTeachers($conn, $id);
            break;
        case 'subjects':
            getSubjects($conn, $id);
            break;
        case 'semesters':
            getSemesters($conn, $id);
            break;
        case 'evaluations':
            getEvaluations($conn, $id);
            break;
        case 'stats':
            getStats($conn);
            break;
        case 'test':
            testConnection($conn);
            break;
        default:
            showHelp();
    }
}

function getTeachers($conn, $id) {
    if ($id) {
        $stmt = $conn->prepare("SELECT id, name, department, email FROM teachers WHERE id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $result = $stmt->get_result();
        $teacher = $result->fetch_assoc();
        
        if (!$teacher) {
            throw new Exception("Teacher not found", 404);
        }
        
        $xml = "  <teacher>\n";
        $xml .= arrayToXml($teacher, 2);
        $xml .= "  </teacher>\n";
        echo xmlSuccess($xml);
    } else {
        $result = $conn->query("SELECT id, name, department, email FROM teachers ORDER BY name");
        
        $xml = "  <teachers>\n";
        while ($row = $result->fetch_assoc()) {
            $xml .= "    <teacher>\n";
            $xml .= arrayToXml($row, 3);
            $xml .= "    </teacher>\n";
        }
        $xml .= "  </teachers>\n";
        echo xmlSuccess($xml);
    }
}

function getSubjects($conn, $id) {
    if ($id) {
        $stmt = $conn->prepare("SELECT id, subject_name, subject_code, semester_id, is_active FROM subjects WHERE id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $result = $stmt->get_result();
        $subject = $result->fetch_assoc();
        
        if (!$subject) {
            throw new Exception("Subject not found", 404);
        }
        
        $xml = "  <subject>\n";
        $xml .= arrayToXml($subject, 2);
        $xml .= "  </subject>\n";
        echo xmlSuccess($xml);
    } else {
        $result = $conn->query("SELECT id, subject_name, subject_code, semester_id, is_active FROM subjects ORDER BY subject_name");
        
        $xml = "  <subjects>\n";
        while ($row = $result->fetch_assoc()) {
            $xml .= "    <subject>\n";
            $xml .= arrayToXml($row, 3);
            $xml .= "    </subject>\n";
        }
        $xml .= "  </subjects>\n";
        echo xmlSuccess($xml);
    }
}

function getSemesters($conn, $id) {
    if ($id) {
        $stmt = $conn->prepare("SELECT id, semester_number, semester_name, is_active FROM semesters WHERE id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $result = $stmt->get_result();
        $semester = $result->fetch_assoc();
        
        if (!$semester) {
            throw new Exception("Semester not found", 404);
        }
        
        $xml = "  <semester>\n";
        $xml .= arrayToXml($semester, 2);
        $xml .= "  </semester>\n";
        echo xmlSuccess($xml);
    } else {
        $result = $conn->query("SELECT id, semester_number, semester_name, is_active FROM semesters ORDER BY semester_number");
        
        $xml = "  <semesters>\n";
        while ($row = $result->fetch_assoc()) {
            $xml .= "    <semester>\n";
            $xml .= arrayToXml($row, 3);
            $xml .= "    </semester>\n";
        }
        $xml .= "  </semesters>\n";
        echo xmlSuccess($xml);
    }
}

function getEvaluations($conn, $id) {
    if ($id) {
        $stmt = $conn->prepare("
            SELECT e.*, t.name as teacher_name, s.subject_name, s.subject_code
            FROM evaluations e
            JOIN teachers t ON e.teacher_id = t.id
            LEFT JOIN subjects s ON e.subject_id = s.id
            WHERE e.id = ?
        ");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $result = $stmt->get_result();
        $evaluation = $result->fetch_assoc();
        
        if (!$evaluation) {
            throw new Exception("Evaluation not found", 404);
        }
        
        // Get answers
        $ans_stmt = $conn->prepare("
            SELECT a.*, q.question_text 
            FROM answers a
            JOIN questions q ON a.question_id = q.id
            WHERE a.evaluation_id = ?
            ORDER BY q.question_order
        ");
        $ans_stmt->bind_param("i", $id);
        $ans_stmt->execute();
        $ans_result = $ans_stmt->get_result();
        
        $answers = [];
        while ($answer = $ans_result->fetch_assoc()) {
            $answers[] = $answer;
        }
        $evaluation['answers'] = $answers;
        
        $xml = "  <evaluation>\n";
        $xml .= arrayToXml($evaluation, 2);
        $xml .= "  </evaluation>\n";
        echo xmlSuccess($xml);
    } else {
        $teacher_id = isset($_GET['teacher_id']) ? intval($_GET['teacher_id']) : null;
        $subject_id = isset($_GET['subject_id']) ? intval($_GET['subject_id']) : null;
        $limit = isset($_GET['limit']) ? intval($_GET['limit']) : 100;
        
        $sql = "
            SELECT e.*, t.name as teacher_name, s.subject_name, s.subject_code
            FROM evaluations e
            JOIN teachers t ON e.teacher_id = t.id
            LEFT JOIN subjects s ON e.subject_id = s.id
            WHERE 1=1
        ";
        
        if ($teacher_id) $sql .= " AND e.teacher_id = $teacher_id";
        if ($subject_id) $sql .= " AND e.subject_id = $subject_id";
        
        $sql .= " ORDER BY e.evaluation_date DESC LIMIT $limit";
        
        $result = $conn->query($sql);
        
        $xml = "  <evaluations>\n";
        while ($row = $result->fetch_assoc()) {
            $xml .= "    <evaluation>\n";
            $xml .= arrayToXml($row, 3);
            $xml .= "    </evaluation>\n";
        }
        $xml .= "  </evaluations>\n";
        echo xmlSuccess($xml);
    }
}

function getStats($conn) {
    $result = $conn->query("SELECT COUNT(*) as total FROM evaluations");
    $total_evals = $result->fetch_assoc()['total'];
    
    $result = $conn->query("SELECT AVG(rating) as avg FROM answers");
    $avg_rating = round($result->fetch_assoc()['avg'] ?? 0, 2);
    
    $result = $conn->query("SELECT COUNT(*) as total FROM teachers");
    $total_teachers = $result->fetch_assoc()['total'];
    
    $result = $conn->query("SELECT COUNT(*) as total FROM subjects");
    $total_subjects = $result->fetch_assoc()['total'];
    
    $stats = [
        'total_evaluations' => $total_evals,
        'average_rating' => $avg_rating,
        'total_teachers' => $total_teachers,
        'total_subjects' => $total_subjects
    ];
    
    $xml = "  <statistics>\n";
    $xml .= arrayToXml($stats, 2);
    $xml .= "  </statistics>\n";
    
    echo xmlSuccess($xml);
}

function testConnection($conn) {
    $result = $conn->query("SELECT DATABASE() as db");
    $db_name = $result->fetch_assoc()['db'];
    
    $result = $conn->query("SHOW TABLES");
    $tables = [];
    while ($row = $result->fetch_array()) {
        $tables[] = $row[0];
    }
    
    $info = [
        'database' => $db_name,
        'connection' => 'successful',
        'tables' => $tables,
        'timestamp' => date('Y-m-d H:i:s')
    ];
    
    $xml = "  <info>\n";
    $xml .= arrayToXml($info, 2);
    $xml .= "  </info>\n";
    
    echo xmlSuccess($xml);
}

// ==================== POST Handlers (Create) ====================

function handlePost($conn, $action, $data) {
    switch ($action) {
        case 'teachers':
            createTeacher($conn, $data);
            break;
        case 'subjects':
            createSubject($conn, $data);
            break;
        case 'evaluations':
            createEvaluation($conn, $data);
            break;
        default:
            throw new Exception("POST not supported for action: $action", 405);
    }
}

function createTeacher($conn, $data) {
    if (empty($data['name']) || empty($data['email'])) {
        throw new Exception("name and email are required", 400);
    }
    
    // Escape values for safety
    $name = $conn->real_escape_string($data['name']);
    $department = isset($data['department']) ? $conn->real_escape_string($data['department']) : '';
    $email = $conn->real_escape_string($data['email']);
    
    $sql = "INSERT INTO teachers (name, department, email) VALUES ('$name', '$department', '$email')";
    
    if ($conn->query($sql)) {
        $new_id = $conn->insert_id;
        
        // Assign subjects if provided
        if (isset($data['subject_ids']) && is_array($data['subject_ids'])) {
            foreach ($data['subject_ids'] as $subject_id) {
                $subject_id = intval($subject_id);
                $conn->query("INSERT INTO teacher_subjects (teacher_id, subject_id) VALUES ($new_id, $subject_id)");
            }
        }
        
        $xml = "  <message>Teacher created successfully</message>\n";
        $xml .= "  <id>{$new_id}</id>\n";
        
        http_response_code(201);
        echo xmlSuccess($xml);
    } else {
        throw new Exception("Database error: " . $conn->error, 500);
    }
}

function createSubject($conn, $data) {
    if (empty($data['subject_name'])) {
        throw new Exception("subject_name is required", 400);
    }
    
    // Get active semester if not provided
    $semester_id = isset($data['semester_id']) ? intval($data['semester_id']) : null;
    if (!$semester_id) {
        $sem_result = $conn->query("SELECT id FROM semesters WHERE is_active = 1 LIMIT 1");
        $sem = $sem_result->fetch_assoc();
        $semester_id = $sem ? $sem['id'] : 1;
    }
    
    $is_active = isset($data['is_active']) ? ($data['is_active'] ? 1 : 0) : 1;
    $subject_name = $conn->real_escape_string($data['subject_name']);
    $subject_code = isset($data['subject_code']) ? $conn->real_escape_string($data['subject_code']) : '';
    
    $sql = "INSERT INTO subjects (subject_name, subject_code, semester_id, is_active) VALUES ('$subject_name', '$subject_code', $semester_id, $is_active)";
    
    if ($conn->query($sql)) {
        $new_id = $conn->insert_id;
        
        $xml = "  <message>Subject created successfully</message>\n";
        $xml .= "  <id>{$new_id}</id>\n";
        
        http_response_code(201);
        echo xmlSuccess($xml);
    } else {
        throw new Exception("Database error: " . $conn->error, 500);
    }
}

function createEvaluation($conn, $data) {
    if (empty($data['teacher_id']) || empty($data['ratings'])) {
        throw new Exception("teacher_id and ratings are required", 400);
    }
    
    $teacher_id = intval($data['teacher_id']);
    $subject_id = isset($data['subject_id']) ? intval($data['subject_id']) : null;
    $evaluator_name = isset($data['evaluator_name']) ? $conn->real_escape_string($data['evaluator_name']) : 'Anonymous';
    $evaluator_email = isset($data['evaluator_email']) ? $conn->real_escape_string($data['evaluator_email']) : null;
    $comments = isset($data['comments']) ? $conn->real_escape_string($data['comments']) : null;
    $ratings = $data['ratings'];
    
    $conn->begin_transaction();
    
    try {
        $sql = "INSERT INTO evaluations (teacher_id, subject_id, evaluator_name, evaluator_email, comments) VALUES ($teacher_id, " . ($subject_id ?: 'NULL') . ", '$evaluator_name', " . ($evaluator_email ? "'$evaluator_email'" : 'NULL') . ", " . ($comments ? "'$comments'" : 'NULL') . ")";
        
        if ($conn->query($sql)) {
            $evaluation_id = $conn->insert_id;
            
            foreach ($ratings as $question_id => $rating_value) {
                $question_id = intval($question_id);
                $rating_value = intval($rating_value);
                $conn->query("INSERT INTO answers (evaluation_id, question_id, rating) VALUES ($evaluation_id, $question_id, $rating_value)");
            }
            
            $conn->commit();
            
            $xml = "  <message>Evaluation submitted successfully</message>\n";
            $xml .= "  <evaluation_id>{$evaluation_id}</evaluation_id>\n";
            
            http_response_code(201);
            echo xmlSuccess($xml);
        } else {
            throw new Exception("Database error: " . $conn->error);
        }
    } catch (Exception $e) {
        $conn->rollback();
        throw $e;
    }
}

// ==================== PUT Handlers (Full Update) ====================

function handlePut($conn, $action, $id, $data) {
    if (!$id) {
        throw new Exception("ID required for PUT request", 400);
    }
    
    switch ($action) {
        case 'teachers':
            updateTeacher($conn, $id, $data);
            break;
        case 'subjects':
            updateSubject($conn, $id, $data);
            break;
        default:
            throw new Exception("PUT not supported for action: $action", 405);
    }
}

function updateTeacher($conn, $id, $data) {
    // Check if teacher exists
    $check = $conn->query("SELECT id FROM teachers WHERE id = $id");
    if ($check->num_rows === 0) {
        throw new Exception("Teacher not found", 404);
    }
    
    // Validate required fields
    if (empty($data['name']) || empty($data['email'])) {
        throw new Exception("name and email are required", 400);
    }
    
    // Escape values
    $name = $conn->real_escape_string($data['name']);
    $department = isset($data['department']) ? $conn->real_escape_string($data['department']) : '';
    $email = $conn->real_escape_string($data['email']);
    
    // Update teacher
    $sql = "UPDATE teachers SET name = '$name', department = '$department', email = '$email' WHERE id = $id";
    
    if ($conn->query($sql)) {
        // Update subject assignments if provided
        if (isset($data['subject_ids']) && is_array($data['subject_ids'])) {
            // Remove old assignments
            $conn->query("DELETE FROM teacher_subjects WHERE teacher_id = $id");
            
            // Add new assignments
            foreach ($data['subject_ids'] as $subject_id) {
                $subject_id = intval($subject_id);
                $conn->query("INSERT INTO teacher_subjects (teacher_id, subject_id) VALUES ($id, $subject_id)");
            }
        }
        
        $xml = "  <message>Teacher updated successfully</message>\n";
        $xml .= "  <id>{$id}</id>\n";
        echo xmlSuccess($xml);
    } else {
        throw new Exception("Database error: " . $conn->error, 500);
    }
}

function updateSubject($conn, $id, $data) {
    // Check if subject exists
    $check = $conn->query("SELECT id FROM subjects WHERE id = $id");
    if ($check->num_rows === 0) {
        throw new Exception("Subject not found", 404);
    }
    
    // Validate required fields
    if (empty($data['subject_name'])) {
        throw new Exception("subject_name is required", 400);
    }
    
    // Escape values
    $subject_name = $conn->real_escape_string($data['subject_name']);
    $subject_code = isset($data['subject_code']) ? $conn->real_escape_string($data['subject_code']) : '';
    $semester_id = isset($data['semester_id']) ? intval($data['semester_id']) : 1;
    $is_active = isset($data['is_active']) ? ($data['is_active'] ? 1 : 0) : 1;
    
    // Update subject
    $sql = "UPDATE subjects SET subject_name = '$subject_name', subject_code = '$subject_code', semester_id = $semester_id, is_active = $is_active WHERE id = $id";
    
    if ($conn->query($sql)) {
        $xml = "  <message>Subject updated successfully</message>\n";
        $xml .= "  <id>{$id}</id>\n";
        echo xmlSuccess($xml);
    } else {
        throw new Exception("Database error: " . $conn->error, 500);
    }
}

// ==================== PATCH Handlers (Partial Update) ====================

function handlePatch($conn, $action, $id, $data) {
    if (!$id) {
        throw new Exception("ID required for PATCH request", 400);
    }
    
    switch ($action) {
        case 'teachers':
            patchTeacher($conn, $id, $data);
            break;
        case 'subjects':
            patchSubject($conn, $id, $data);
            break;
        default:
            throw new Exception("PATCH not supported for action: $action", 405);
    }
}

function patchTeacher($conn, $id, $data) {
    // Check if teacher exists
    $check = $conn->query("SELECT id FROM teachers WHERE id = $id");
    if ($check->num_rows === 0) {
        throw new Exception("Teacher not found", 404);
    }
    
    $updates = [];
    
    if (isset($data['name'])) {
        $updates[] = "name = '" . $conn->real_escape_string($data['name']) . "'";
    }
    if (isset($data['department'])) {
        $updates[] = "department = '" . $conn->real_escape_string($data['department']) . "'";
    }
    if (isset($data['email'])) {
        $updates[] = "email = '" . $conn->real_escape_string($data['email']) . "'";
    }
    
    if (!empty($updates)) {
        $sql = "UPDATE teachers SET " . implode(", ", $updates) . " WHERE id = $id";
        
        if (!$conn->query($sql)) {
            throw new Exception("Database error: " . $conn->error, 500);
        }
    }
    
    // Update subject assignments if provided
    if (isset($data['subject_ids']) && is_array($data['subject_ids'])) {
        // Remove old assignments
        $conn->query("DELETE FROM teacher_subjects WHERE teacher_id = $id");
        
        // Add new assignments
        foreach ($data['subject_ids'] as $subject_id) {
            $subject_id = intval($subject_id);
            $conn->query("INSERT INTO teacher_subjects (teacher_id, subject_id) VALUES ($id, $subject_id)");
        }
    }
    
    $xml = "  <message>Teacher updated successfully</message>\n";
    $xml .= "  <id>{$id}</id>\n";
    echo xmlSuccess($xml);
}

function patchSubject($conn, $id, $data) {
    // Check if subject exists
    $check = $conn->query("SELECT id FROM subjects WHERE id = $id");
    if ($check->num_rows === 0) {
        throw new Exception("Subject not found", 404);
    }
    
    $updates = [];
    
    if (isset($data['subject_name'])) {
        $updates[] = "subject_name = '" . $conn->real_escape_string($data['subject_name']) . "'";
    }
    if (isset($data['subject_code'])) {
        $updates[] = "subject_code = '" . $conn->real_escape_string($data['subject_code']) . "'";
    }
    if (isset($data['semester_id'])) {
        $updates[] = "semester_id = " . intval($data['semester_id']);
    }
    if (isset($data['is_active'])) {
        $updates[] = "is_active = " . ($data['is_active'] ? 1 : 0);
    }
    
    if (!empty($updates)) {
        $sql = "UPDATE subjects SET " . implode(", ", $updates) . " WHERE id = $id";
        
        if (!$conn->query($sql)) {
            throw new Exception("Database error: " . $conn->error, 500);
        }
    }
    
    $xml = "  <message>Subject updated successfully</message>\n";
    $xml .= "  <id>{$id}</id>\n";
    echo xmlSuccess($xml);
}

// ==================== DELETE Handlers ====================

function handleDelete($conn, $action, $id) {
    if (!$id) {
        throw new Exception("ID required for DELETE request", 400);
    }
    
    switch ($action) {
        case 'teachers':
            deleteTeacher($conn, $id);
            break;
        case 'subjects':
            deleteSubject($conn, $id);
            break;
        case 'evaluations':
            deleteEvaluation($conn, $id);
            break;
        default:
            throw new Exception("DELETE not supported for action: $action", 405);
    }
}

function deleteTeacher($conn, $id) {
    $check = $conn->query("SELECT id FROM teachers WHERE id = $id");
    if ($check->num_rows === 0) {
        throw new Exception("Teacher not found", 404);
    }
    
    $conn->query("DELETE FROM teachers WHERE id = $id");
    
    $xml = "  <message>Teacher deleted successfully</message>\n";
    $xml .= "  <id>{$id}</id>\n";
    echo xmlSuccess($xml);
}

function deleteSubject($conn, $id) {
    $check = $conn->query("SELECT id FROM subjects WHERE id = $id");
    if ($check->num_rows === 0) {
        throw new Exception("Subject not found", 404);
    }
    
    // Check if subject has teacher assignments
    $assign_check = $conn->query("SELECT COUNT(*) as count FROM teacher_subjects WHERE subject_id = $id");
    $assign_count = $assign_check->fetch_assoc()['count'];
    
    if ($assign_count > 0) {
        throw new Exception("Cannot delete subject that is assigned to teachers", 409);
    }
    
    $conn->query("DELETE FROM subjects WHERE id = $id");
    
    $xml = "  <message>Subject deleted successfully</message>\n";
    $xml .= "  <id>{$id}</id>\n";
    echo xmlSuccess($xml);
}

function deleteEvaluation($conn, $id) {
    $check = $conn->query("SELECT id FROM evaluations WHERE id = $id");
    if ($check->num_rows === 0) {
        throw new Exception("Evaluation not found", 404);
    }
    
    $conn->query("DELETE FROM evaluations WHERE id = $id");
    
    $xml = "  <message>Evaluation deleted successfully</message>\n";
    $xml .= "  <id>{$id}</id>\n";
    echo xmlSuccess($xml);
}
?>