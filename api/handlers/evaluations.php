<?php

declare(strict_types=1);

function handleEvaluations(PDO $pdo, string $method, ?int $id, array $body, array $params, ?array $user): void
{
    switch ($method) {
        case 'GET':
            if ($id !== null) {
                getEvaluation($pdo, $id);
            } else {
                listEvaluations($pdo, $params);
            }
            break;
            
        case 'POST':
            createEvaluation($pdo, $body);
            break;
            
        case 'DELETE':
            if ($id === null) respondBadRequest("Evaluation ID required");
            deleteEvaluation($pdo, $id);
            break;
            
        default:
            respond(405, null, "Method not allowed");
    }
}

function listEvaluations(PDO $pdo, array $params): void
{
    $limit = isset($params['limit']) ? (int)$params['limit'] : 100;
    $offset = isset($params['offset']) ? (int)$params['offset'] : 0;
    $teacherId = isset($params['teacher_id']) ? (int)$params['teacher_id'] : null;
    $subjectId = isset($params['subject_id']) ? (int)$params['subject_id'] : null;
    $department = $params['department'] ?? '';
    
    $where = [];
    $whereParams = [];
    
    if ($teacherId !== null) {
        $where[] = "e.teacher_id = ?";
        $whereParams[] = $teacherId;
    }
    if ($subjectId !== null) {
        $where[] = "e.subject_id = ?";
        $whereParams[] = $subjectId;
    }
    if (!empty($department)) {
        $where[] = "e.department = ?";
        $whereParams[] = $department;
    }
    
    $whereClause = !empty($where) ? "WHERE " . implode(" AND ", $where) : "";
    
    $countSql = "SELECT COUNT(*) as total FROM evaluations e {$whereClause}";
    $stmt = $pdo->prepare($countSql);
    $stmt->execute($whereParams);
    $total = $stmt->fetchColumn();
    
    $sql = "
        SELECT e.*, t.name as teacher_name, t.department as teacher_dept,
               s.subject_name, s.subject_code
        FROM evaluations e
        JOIN teachers t ON e.teacher_id = t.id
        LEFT JOIN subjects s ON e.subject_id = s.id
        {$whereClause}
        ORDER BY e.evaluation_date DESC
        LIMIT ? OFFSET ?
    ";
    
    $stmt = $pdo->prepare($sql);
    $params = array_merge($whereParams, [$limit, $offset]);
    $stmt->execute($params);
    $evaluations = $stmt->fetchAll();
    
    foreach ($evaluations as &$eval) {
        $stmt = $pdo->prepare("
            SELECT AVG(rating) as avg_rating, COUNT(*) as answer_count
            FROM answers WHERE evaluation_id = ?
        ");
        $stmt->execute([$eval['id']]);
        $stats = $stmt->fetch();
        $eval['average_rating'] = round($stats['avg_rating'] ?? 0, 2);
        $eval['answer_count'] = $stats['answer_count'] ?? 0;
    }
    
    setPagination($total, $limit, $offset);
    respondOk($evaluations);
}

function getEvaluation(PDO $pdo, int $id): void
{
    $stmt = $pdo->prepare("
        SELECT e.*, t.name as teacher_name, t.department as teacher_dept, t.email as teacher_email,
               s.subject_name, s.subject_code
        FROM evaluations e
        JOIN teachers t ON e.teacher_id = t.id
        LEFT JOIN subjects s ON e.subject_id = s.id
        WHERE e.id = ?
    ");
    $stmt->execute([$id]);
    $evaluation = $stmt->fetch();
    
    if (!$evaluation) {
        respondNotFound("Evaluation not found");
    }
    
    $stmt = $pdo->prepare("
        SELECT a.*, q.question_text, q.question_order, q.part_id, qp.part_name
        FROM answers a
        JOIN questions q ON a.question_id = q.id
        LEFT JOIN question_parts qp ON q.part_id = qp.id
        WHERE a.evaluation_id = ?
        ORDER BY q.question_order
    ");
    $stmt->execute([$id]);
    $evaluation['answers'] = $stmt->fetchAll();
    
    $stmt = $pdo->prepare("SELECT AVG(rating) as avg_rating FROM answers WHERE evaluation_id = ?");
    $stmt->execute([$id]);
    $evaluation['average_rating'] = round($stmt->fetchColumn(), 2);
    
    respondOk($evaluation);
}

function createEvaluation(PDO $pdo, array $data): void
{
    $validated = validateEvaluationData($data);
    
    $stmt = $pdo->prepare("SELECT id FROM teachers WHERE id = ?");
    $stmt->execute([$validated['teacher_id']]);
    if (!$stmt->fetch()) {
        respondNotFound("Teacher not found");
    }
    
    if ($validated['subject_id'] !== null) {
        $stmt = $pdo->prepare("SELECT id FROM subjects WHERE id = ?");
        $stmt->execute([$validated['subject_id']]);
        if (!$stmt->fetch()) {
            respondNotFound("Subject not found");
        }
    }
    
    $pdo->beginTransaction();
    
    try {
        $stmt = $pdo->prepare("
            INSERT INTO evaluations (teacher_id, subject_id, evaluator_name, evaluator_email, comments, department, evaluation_date)
            VALUES (?, ?, ?, ?, ?, ?, NOW())
        ");
        $stmt->execute([
            $validated['teacher_id'],
            $validated['subject_id'],
            $validated['evaluator_name'],
            $validated['evaluator_email'],
            $validated['comments'],
            $validated['department']
        ]);
        
        $evaluationId = $pdo->lastInsertId();
        
        if (!empty($validated['ratings'])) {
            $stmt = $pdo->prepare("INSERT INTO answers (evaluation_id, question_id, rating, comment) VALUES (?, ?, ?, ?)");
            foreach ($validated['ratings'] as $questionId => $ratingData) {
                if (is_array($ratingData)) {
                    $rating = $ratingData['rating'] ?? $ratingData;
                    $comment = $ratingData['comment'] ?? null;
                } else {
                    $rating = $ratingData;
                    $comment = null;
                }
                $stmt->execute([$evaluationId, $questionId, $rating, $comment]);
            }
        }
        
        $pdo->commit();
        
        respondCreated(['id' => $evaluationId], "Evaluation submitted successfully");
        
    } catch (Exception $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function deleteEvaluation(PDO $pdo, int $id): void
{
    $stmt = $pdo->prepare("SELECT id FROM evaluations WHERE id = ?");
    $stmt->execute([$id]);
    if (!$stmt->fetch()) {
        respondNotFound("Evaluation not found");
    }
    
    $pdo->beginTransaction();
    
    try {
        $stmt = $pdo->prepare("DELETE FROM answers WHERE evaluation_id = ?");
        $stmt->execute([$id]);
        
        $stmt = $pdo->prepare("DELETE FROM evaluations WHERE id = ?");
        $stmt->execute([$id]);
        
        $pdo->commit();
        
        respondOk(null, "Evaluation deleted");
        
    } catch (Exception $e) {
        $pdo->rollBack();
        throw $e;
    }
}