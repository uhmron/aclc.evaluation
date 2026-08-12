<?php

declare(strict_types=1);

function handleSubjects(PDO $pdo, string $method, ?int $id, ?string $subResource, ?int $subId, array $body, array $params, ?array $user): void
{
    switch ($method) {
        case 'GET':
            if ($id !== null) {
                getSubject($pdo, $id);
            } else {
                listSubjects($pdo, $params);
            }
            break;
            
        case 'POST':
            createSubject($pdo, $body);
            break;
            
        case 'PUT':
            if ($id === null) respondBadRequest("Subject ID required");
            updateSubject($pdo, $id, $body);
            break;
            
        case 'DELETE':
            if ($id === null) respondBadRequest("Subject ID required");
            deleteSubject($pdo, $id);
            break;
            
        default:
            respond(405, null, "Method not allowed");
    }
}

function listSubjects(PDO $pdo, array $params): void
{
    $limit = isset($params['limit']) ? (int)$params['limit'] : 100;
    $offset = isset($params['offset']) ? (int)$params['offset'] : 0;
    $semesterId = isset($params['semester_id']) ? (int)$params['semester_id'] : null;
    $department = $params['department'] ?? '';
    $isActive = isset($params['is_active']) ? (int)$params['is_active'] : null;
    
    $where = [];
    $whereParams = [];
    
    if ($semesterId !== null) {
        $where[] = "s.semester_id = ?";
        $whereParams[] = $semesterId;
    }
    if (!empty($department)) {
        $where[] = "s.department = ?";
        $whereParams[] = $department;
    }
    if ($isActive !== null) {
        $where[] = "s.is_active = ?";
        $whereParams[] = $isActive;
    }
    
    $whereClause = !empty($where) ? "WHERE " . implode(" AND ", $where) : "";
    
    $countSql = "SELECT COUNT(*) as total FROM subjects s {$whereClause}";
    $stmt = $pdo->prepare($countSql);
    $stmt->execute($whereParams);
    $total = $stmt->fetchColumn();
    
    $sql = "
        SELECT s.*, sem.semester_name, sem.academic_year
        FROM subjects s
        LEFT JOIN semesters sem ON s.semester_id = sem.id
        {$whereClause}
        ORDER BY s.subject_name
        LIMIT ? OFFSET ?
    ";
    
    $stmt = $pdo->prepare($sql);
    $params = array_merge($whereParams, [$limit, $offset]);
    $stmt->execute($params);
    $subjects = $stmt->fetchAll();
    
    foreach ($subjects as &$subject) {
        $stmt = $pdo->prepare("
            SELECT t.id, t.name, t.email
            FROM teachers t
            JOIN teacher_subjects ts ON t.id = ts.teacher_id
            WHERE ts.subject_id = ?
        ");
        $stmt->execute([$subject['id']]);
        $subject['teachers'] = $stmt->fetchAll();
    }
    
    setPagination($total, $limit, $offset);
    respondOk($subjects);
}

function getSubject(PDO $pdo, int $id): void
{
    $stmt = $pdo->prepare("
        SELECT s.*, sem.semester_name, sem.academic_year
        FROM subjects s
        LEFT JOIN semesters sem ON s.semester_id = sem.id
        WHERE s.id = ?
    ");
    $stmt->execute([$id]);
    $subject = $stmt->fetch();
    
    if (!$subject) {
        respondNotFound("Subject not found");
    }
    
    $stmt = $pdo->prepare("
        SELECT t.id, t.name, t.email, t.department
        FROM teachers t
        JOIN teacher_subjects ts ON t.id = ts.teacher_id
        WHERE ts.subject_id = ?
    ");
    $stmt->execute([$id]);
    $subject['teachers'] = $stmt->fetchAll();
    
    respondOk($subject);
}

function createSubject(PDO $pdo, array $data): void
{
    $validated = validateSubjectData($data);
    
    $stmt = $pdo->prepare("
        INSERT INTO subjects (subject_name, subject_code, semester_id, department, is_active, created_at)
        VALUES (?, ?, ?, ?, ?, NOW())
    ");
    $stmt->execute([
        $validated['subject_name'],
        $validated['subject_code'],
        $validated['semester_id'],
        $validated['department'],
        $validated['is_active']
    ]);
    
    respondCreated(['id' => $pdo->lastInsertId()], "Subject created successfully");
}

function updateSubject(PDO $pdo, int $id, array $data): void
{
    $stmt = $pdo->prepare("SELECT id FROM subjects WHERE id = ?");
    $stmt->execute([$id]);
    if (!$stmt->fetch()) {
        respondNotFound("Subject not found");
    }
    
    $updates = [];
    $params = [];
    
    if (isset($data['subject_name'])) {
        $updates[] = "subject_name = ?";
        $params[] = sanitizeString($data['subject_name']);
    }
    if (isset($data['subject_code'])) {
        $updates[] = "subject_code = ?";
        $params[] = sanitizeString($data['subject_code']);
    }
    if (isset($data['semester_id'])) {
        $updates[] = "semester_id = ?";
        $params[] = (int)$data['semester_id'];
    }
    if (isset($data['department'])) {
        $updates[] = "department = ?";
        $params[] = sanitizeString($data['department']);
    }
    if (isset($data['is_active'])) {
        $updates[] = "is_active = ?";
        $params[] = (int)$data['is_active'];
    }
    
    if (empty($updates)) {
        respondOk(null, "No changes made");
    }
    
    $sql = "UPDATE subjects SET " . implode(", ", $updates) . " WHERE id = ?";
    $params[] = $id;
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    
    respondOk(null, "Subject updated successfully");
}

function deleteSubject(PDO $pdo, int $id): void
{
    $stmt = $pdo->prepare("SELECT id FROM subjects WHERE id = ?");
    $stmt->execute([$id]);
    if (!$stmt->fetch()) {
        respondNotFound("Subject not found");
    }
    
    $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM teacher_subjects WHERE subject_id = ?");
    $stmt->execute([$id]);
    if ($stmt->fetchColumn() > 0) {
        respondConflict("Cannot delete subject assigned to teachers");
    }
    
    $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM evaluations WHERE subject_id = ?");
    $stmt->execute([$id]);
    if ($stmt->fetchColumn() > 0) {
        respondConflict("Cannot delete subject with evaluations");
    }
    
    $stmt = $pdo->prepare("DELETE FROM subjects WHERE id = ?");
    $stmt->execute([$id]);
    
    respondOk(null, "Subject deleted successfully");
}