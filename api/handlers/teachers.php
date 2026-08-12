<?php

declare(strict_types=1);

function handleTeachers(PDO $pdo, string $method, ?int $id, ?string $subResource, ?int $subId, array $body, array $params, ?array $user): void
{
    switch ($method) {
        case 'GET':
            if ($id !== null && $subResource === 'subjects') {
                getTeacherSubjects($pdo, $id);
            } elseif ($id !== null) {
                getTeacher($pdo, $id);
            } else {
                listTeachers($pdo, $params);
            }
            break;
            
        case 'POST':
            if ($id !== null && $subResource === 'subjects' && $subId !== null) {
                assignSubjectToTeacher($pdo, $id, $subId);
            } else {
                createTeacher($pdo, $body);
            }
            break;
            
        case 'PUT':
            if ($id === null) respondBadRequest("Teacher ID required");
            updateTeacher($pdo, $id, $body);
            break;
            
        case 'DELETE':
            if ($id !== null && $subResource === 'subjects' && $subId !== null) {
                removeSubjectFromTeacher($pdo, $id, $subId);
            } elseif ($id !== null) {
                deleteTeacher($pdo, $id);
            } else {
                respondBadRequest("Teacher ID required");
            }
            break;
            
        default:
            respond(405, null, "Method not allowed");
    }
}

function listTeachers(PDO $pdo, array $params): void
{
    $limit = isset($params['limit']) ? (int)$params['limit'] : 100;
    $offset = isset($params['offset']) ? (int)$params['offset'] : 0;
    $department = $params['department'] ?? '';
    $search = $params['search'] ?? '';
    
    $where = [];
    $whereParams = [];
    
    if (!empty($department)) {
        $where[] = "department = ?";
        $whereParams[] = $department;
    }
    
    if (!empty($search)) {
        $where[] = "(name LIKE ? OR email LIKE ?)";
        $searchTerm = "%{$search}%";
        $whereParams[] = $searchTerm;
        $whereParams[] = $searchTerm;
    }
    
    $whereClause = !empty($where) ? "WHERE " . implode(" AND ", $where) : "";
    
    $countSql = "SELECT COUNT(*) as total FROM teachers {$whereClause}";
    $stmt = $pdo->prepare($countSql);
    $stmt->execute($whereParams);
    $total = $stmt->fetchColumn();
    
    $sql = "SELECT id, name, department, email, created_at FROM teachers {$whereClause} ORDER BY name LIMIT ? OFFSET ?";
    $stmt = $pdo->prepare($sql);
    $params = array_merge($whereParams, [$limit, $offset]);
    $stmt->execute($params);
    $teachers = $stmt->fetchAll();
    
    foreach ($teachers as &$teacher) {
        $teacher['subjects'] = getTeacherSubjectsList($pdo, $teacher['id']);
    }
    
    setPagination($total, $limit, $offset);
    respondOk($teachers);
}

function getTeacher(PDO $pdo, int $id): void
{
    $stmt = $pdo->prepare("SELECT id, name, department, email, created_at FROM teachers WHERE id = ?");
    $stmt->execute([$id]);
    $teacher = $stmt->fetch();
    
    if (!$teacher) {
        respondNotFound("Teacher not found");
    }
    
    $teacher['subjects'] = getTeacherSubjectsList($pdo, $id);
    
    // Get evaluation stats
    $stmt = $pdo->prepare("
        SELECT 
            COUNT(*) as total_evaluations,
            AVG(a.rating) as avg_rating
        FROM evaluations e
        JOIN answers a ON e.id = a.evaluation_id
        WHERE e.teacher_id = ?
    ");
    $stmt->execute([$id]);
    $stats = $stmt->fetch();
    $teacher['stats'] = $stats;
    
    respondOk($teacher);
}

function getTeacherSubjectsList(PDO $pdo, int $teacherId): array
{
    $stmt = $pdo->prepare("
        SELECT s.id, s.subject_name, s.subject_code, s.department, s.semester_id
        FROM subjects s
        JOIN teacher_subjects ts ON s.id = ts.subject_id
        WHERE ts.teacher_id = ?
    ");
    $stmt->execute([$teacherId]);
    return $stmt->fetchAll();
}

function getTeacherSubjects(PDO $pdo, int $teacherId): void
{
    $stmt = $pdo->prepare("SELECT id FROM teachers WHERE id = ?");
    $stmt->execute([$teacherId]);
    if (!$stmt->fetch()) {
        respondNotFound("Teacher not found");
    }
    
    $subjects = getTeacherSubjectsList($pdo, $teacherId);
    respondOk($subjects);
}

function createTeacher(PDO $pdo, array $data): void
{
    $validated = validateTeacherData($data);
    
    if (!empty($validated['email'])) {
        $stmt = $pdo->prepare("SELECT id FROM teachers WHERE email = ?");
        $stmt->execute([$validated['email']]);
        if ($stmt->fetch()) {
            respondConflict("Email already exists");
        }
    }
    
    $stmt = $pdo->prepare("INSERT INTO teachers (name, department, email, created_at) VALUES (?, ?, ?, NOW())");
    $stmt->execute([$validated['name'], $validated['department'], $validated['email']]);
    
    respondCreated(['id' => $pdo->lastInsertId()], "Teacher created successfully");
}

function updateTeacher(PDO $pdo, int $id, array $data): void
{
    $stmt = $pdo->prepare("SELECT id FROM teachers WHERE id = ?");
    $stmt->execute([$id]);
    if (!$stmt->fetch()) {
        respondNotFound("Teacher not found");
    }
    
    $updates = [];
    $params = [];
    
    if (isset($data['name'])) {
        $updates[] = "name = ?";
        $params[] = sanitizeString($data['name']);
    }
    if (isset($data['department'])) {
        $updates[] = "department = ?";
        $params[] = sanitizeString($data['department']);
    }
    if (isset($data['email'])) {
        $updates[] = "email = ?";
        $params[] = sanitizeString($data['email']);
    }
    
    if (empty($updates)) {
        respondOk(null, "No changes made");
    }
    
    $sql = "UPDATE teachers SET " . implode(", ", $updates) . " WHERE id = ?";
    $params[] = $id;
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    
    respondOk(null, "Teacher updated successfully");
}

function deleteTeacher(PDO $pdo, int $id): void
{
    $stmt = $pdo->prepare("SELECT id FROM teachers WHERE id = ?");
    $stmt->execute([$id]);
    if (!$stmt->fetch()) {
        respondNotFound("Teacher not found");
    }
    
    $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM evaluations WHERE teacher_id = ?");
    $stmt->execute([$id]);
    $count = $stmt->fetchColumn();
    
    if ($count > 0) {
        respondConflict("Cannot delete teacher with existing evaluations");
    }
    
    $stmt = $pdo->prepare("DELETE FROM teacher_subjects WHERE teacher_id = ?");
    $stmt->execute([$id]);
    
    $stmt = $pdo->prepare("DELETE FROM teachers WHERE id = ?");
    $stmt->execute([$id]);
    
    respondOk(null, "Teacher deleted successfully");
}

function assignSubjectToTeacher(PDO $pdo, int $teacherId, int $subjectId): void
{
    $stmt = $pdo->prepare("SELECT id FROM teachers WHERE id = ?");
    $stmt->execute([$teacherId]);
    if (!$stmt->fetch()) {
        respondNotFound("Teacher not found");
    }
    
    $stmt = $pdo->prepare("SELECT id FROM subjects WHERE id = ?");
    $stmt->execute([$subjectId]);
    if (!$stmt->fetch()) {
        respondNotFound("Subject not found");
    }
    
    $stmt = $pdo->prepare("SELECT id FROM teacher_subjects WHERE teacher_id = ? AND subject_id = ?");
    $stmt->execute([$teacherId, $subjectId]);
    if (!$stmt->fetch()) {
        $stmt = $pdo->prepare("INSERT INTO teacher_subjects (teacher_id, subject_id) VALUES (?, ?)");
        $stmt->execute([$teacherId, $subjectId]);
    }
    
    respondCreated(null, "Subject assigned to teacher");
}

function removeSubjectFromTeacher(PDO $pdo, int $teacherId, int $subjectId): void
{
    $stmt = $pdo->prepare("DELETE FROM teacher_subjects WHERE teacher_id = ? AND subject_id = ?");
    $stmt->execute([$teacherId, $subjectId]);
    
    respondOk(null, "Subject removed from teacher");
}