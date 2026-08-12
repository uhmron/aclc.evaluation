<?php

declare(strict_types=1);

function handleQuestions(PDO $pdo, string $method, ?int $id, ?string $subResource, array $body, array $params, ?array $user): void
{
    switch ($method) {
        case 'GET':
            if ($subResource === 'parts') {
                getQuestionParts($pdo, $id);
            } elseif ($id !== null) {
                getQuestion($pdo, $id);
            } else {
                listQuestions($pdo, $params);
            }
            break;
            
        default:
            respond(405, null, "Method not allowed");
    }
}

function listQuestions(PDO $pdo, array $params): void
{
    $partId = isset($params['part_id']) ? (int)$params['part_id'] : null;
    $isActive = isset($params['is_active']) ? (int)$params['is_active'] : null;
    
    $where = [];
    $whereParams = [];
    
    if ($partId !== null) {
        $where[] = "q.part_id = ?";
        $whereParams[] = $partId;
    }
    if ($isActive !== null) {
        $where[] = "q.is_active = ?";
        $whereParams[] = $isActive;
    }
    
    $whereClause = !empty($where) ? "WHERE " . implode(" AND ", $where) : "";
    
    $sql = "
        SELECT q.*, qp.part_number, qp.part_name
        FROM questions q
        LEFT JOIN question_parts qp ON q.part_id = qp.id
        {$whereClause}
        ORDER BY qp.part_order, q.question_order
    ";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($whereParams);
    $questions = $stmt->fetchAll();
    
    // Group by part
    $grouped = [];
    foreach ($questions as $q) {
        $partId = $q['part_id'] ?? 0;
        if (!isset($grouped[$partId])) {
            $grouped[$partId] = [
                'part_id' => $q['part_id'],
                'part_number' => $q['part_number'],
                'part_name' => $q['part_name'],
                'questions' => []
            ];
        }
        $grouped[$partId]['questions'][] = $q;
    }
    
    respondOk(array_values($grouped));
}

function getQuestion(PDO $pdo, int $id): void
{
    $stmt = $pdo->prepare("
        SELECT q.*, qp.part_number, qp.part_name, qp.part_description
        FROM questions q
        LEFT JOIN question_parts qp ON q.part_id = qp.id
        WHERE q.id = ?
    ");
    $stmt->execute([$id]);
    $question = $stmt->fetch();
    
    if (!$question) {
        respondNotFound("Question not found");
    }
    
    respondOk($question);
}

function getQuestionParts(PDO $pdo, ?int $id = null): void
{
    if ($id !== null) {
        $stmt = $pdo->prepare("
            SELECT qp.*, COUNT(q.id) as question_count
            FROM question_parts qp
            LEFT JOIN questions q ON qp.id = q.part_id AND q.is_active = 1
            WHERE qp.id = ?
            GROUP BY qp.id
        ");
        $stmt->execute([$id]);
        $part = $stmt->fetch();
        
        if (!$part) {
            respondNotFound("Question part not found");
        }
        
        $stmt = $pdo->prepare("SELECT * FROM questions WHERE part_id = ? AND is_active = 1 ORDER BY question_order");
        $stmt->execute([$id]);
        $part['questions'] = $stmt->fetchAll();
        
        respondOk($part);
    } else {
        $stmt = $pdo->prepare("
            SELECT qp.*, COUNT(q.id) as question_count
            FROM question_parts qp
            LEFT JOIN questions q ON qp.id = q.part_id AND q.is_active = 1
            GROUP BY qp.id
            ORDER BY qp.part_order
        ");
        $stmt->execute();
        $parts = $stmt->fetchAll();
        
        respondOk($parts);
    }
}