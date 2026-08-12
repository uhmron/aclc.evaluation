<?php

declare(strict_types=1);

function handleSemesters(PDO $pdo, string $method, ?int $id, array $body, array $params, ?array $user): void
{
    switch ($method) {
        case 'GET':
            if ($id !== null) {
                getSemester($pdo, $id);
            } else {
                listSemesters($pdo, $params);
            }
            break;
            
        case 'POST':
            createSemester($pdo, $body);
            break;
            
        case 'PUT':
            if ($id === null) respondBadRequest("Semester ID required");
            updateSemester($pdo, $id, $body);
            break;
            
        case 'DELETE':
            if ($id === null) respondBadRequest("Semester ID required");
            deleteSemester($pdo, $id);
            break;
            
        default:
            respond(405, null, "Method not allowed");
    }
}

function listSemesters(PDO $pdo, array $params): void
{
    $isActive = isset($params['is_active']) ? (int)$params['is_active'] : null;
    
    $where = "";
    $whereParams = [];
    
    if ($isActive !== null) {
        $where = "WHERE is_active = ?";
        $whereParams[] = $isActive;
    }
    
    $sql = "SELECT * FROM semesters {$where} ORDER BY academic_year DESC, semester_number";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($whereParams);
    $semesters = $stmt->fetchAll();
    
    foreach ($semesters as &$semester) {
        $stmt = $pdo->prepare("SELECT COUNT(*) as subject_count FROM subjects WHERE semester_id = ?");
        $stmt->execute([$semester['id']]);
        $semester['subject_count'] = $stmt->fetchColumn();
    }
    
    respondOk($semesters);
}

function getSemester(PDO $pdo, int $id): void
{
    $stmt = $pdo->prepare("SELECT * FROM semesters WHERE id = ?");
    $stmt->execute([$id]);
    $semester = $stmt->fetch();
    
    if (!$semester) {
        respondNotFound("Semester not found");
    }
    
    $stmt = $pdo->prepare("SELECT * FROM subjects WHERE semester_id = ?");
    $stmt->execute([$id]);
    $semester['subjects'] = $stmt->fetchAll();
    
    respondOk($semester);
}

function createSemester(PDO $pdo, array $data): void
{
    $required = ['semester_number', 'semester_name', 'academic_year'];
    validateRequiredFields($data, $required);
    
    $stmt = $pdo->prepare("
        INSERT INTO semesters (semester_number, semester_name, academic_year, start_date, end_date, is_active, created_at)
        VALUES (?, ?, ?, ?, ?, ?, NOW())
    ");
    $stmt->execute([
        $data['semester_number'],
        sanitizeString($data['semester_name']),
        sanitizeString($data['academic_year']),
        $data['start_date'] ?? null,
        $data['end_date'] ?? null,
        $data['is_active'] ?? 0
    ]);
    
    respondCreated(['id' => $pdo->lastInsertId()], "Semester created");
}

function updateSemester(PDO $pdo, int $id, array $data): void
{
    $stmt = $pdo->prepare("SELECT id FROM semesters WHERE id = ?");
    $stmt->execute([$id]);
    if (!$stmt->fetch()) {
        respondNotFound("Semester not found");
    }
    
    $updates = [];
    $params = [];
    
    $fields = ['semester_number', 'semester_name', 'academic_year', 'start_date', 'end_date', 'is_active'];
    foreach ($fields as $field) {
        if (isset($data[$field])) {
            $updates[] = "$field = ?";
            $params[] = $data[$field];
        }
    }
    
    if (empty($updates)) {
        respondOk(null, "No changes made");
    }
    
    $sql = "UPDATE semesters SET " . implode(", ", $updates) . " WHERE id = ?";
    $params[] = $id;
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    
    respondOk(null, "Semester updated");
}

function deleteSemester(PDO $pdo, int $id): void
{
    $stmt = $pdo->prepare("SELECT id FROM semesters WHERE id = ?");
    $stmt->execute([$id]);
    if (!$stmt->fetch()) {
        respondNotFound("Semester not found");
    }
    
    $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM subjects WHERE semester_id = ?");
    $stmt->execute([$id]);
    if ($stmt->fetchColumn() > 0) {
        respondConflict("Cannot delete semester with subjects");
    }
    
    $stmt = $pdo->prepare("DELETE FROM semesters WHERE id = ?");
    $stmt->execute([$id]);
    
    respondOk(null, "Semester deleted");
}