<?php

declare(strict_types=1);

function validateEmail(string $email): bool
{
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

function validateRequiredFields(array $data, array $requiredFields): void
{
    $missing = [];
    foreach ($requiredFields as $field) {
        if (empty($data[$field]) && $data[$field] !== '0' && $data[$field] !== 0) {
            $missing[] = $field;
        }
    }
    
    if (!empty($missing)) {
        throw new Exception("Missing required fields: " . implode(', ', $missing), 400);
    }
}

function sanitizeString(string $input): string
{
    return htmlspecialchars(trim($input), ENT_QUOTES, 'UTF-8');
}

function validateTeacherData(array $data): array
{
    $errors = [];
    
    if (empty($data['name'])) {
        $errors[] = "Teacher name is required";
    } elseif (strlen($data['name']) < 2) {
        $errors[] = "Name must be at least 2 characters";
    }
    
    if (!empty($data['email']) && !validateEmail($data['email'])) {
        $errors[] = "Invalid email format";
    }
    
    if (!empty($errors)) {
        throw new Exception(implode('; ', $errors), 400);
    }
    
    return [
        'name' => sanitizeString($data['name']),
        'department' => isset($data['department']) ? sanitizeString($data['department']) : null,
        'email' => isset($data['email']) ? sanitizeString($data['email']) : null,
    ];
}

function validateSubjectData(array $data): array
{
    $errors = [];
    
    if (empty($data['subject_name'])) {
        $errors[] = "Subject name is required";
    }
    
    $allowedDepts = ['college', 'shs'];
    if (!empty($data['department']) && !in_array(strtolower($data['department']), $allowedDepts)) {
        $errors[] = "Department must be 'college' or 'shs'";
    }
    
    if (!empty($errors)) {
        throw new Exception(implode('; ', $errors), 400);
    }
    
    return [
        'subject_name' => sanitizeString($data['subject_name']),
        'subject_code' => isset($data['subject_code']) ? sanitizeString($data['subject_code']) : null,
        'semester_id' => isset($data['semester_id']) ? (int)$data['semester_id'] : null,
        'department' => isset($data['department']) ? strtolower(sanitizeString($data['department'])) : null,
        'is_active' => isset($data['is_active']) ? (int)$data['is_active'] : 1,
    ];
}

function validateEvaluationData(array $data): array
{
    $errors = [];
    
    if (empty($data['teacher_id']) || !is_numeric($data['teacher_id'])) {
        $errors[] = "Valid teacher_id is required";
    }
    
    if (isset($data['ratings']) && is_array($data['ratings'])) {
        foreach ($data['ratings'] as $questionId => $rating) {
            if ($rating < 1 || $rating > 5) {
                $errors[] = "Rating for question {$questionId} must be between 1 and 5";
            }
        }
    }
    
    if (!empty($errors)) {
        throw new Exception(implode('; ', $errors), 400);
    }
    
    return [
        'teacher_id' => (int)$data['teacher_id'],
        'subject_id' => isset($data['subject_id']) && $data['subject_id'] ? (int)$data['subject_id'] : null,
        'evaluator_name' => isset($data['evaluator_name']) ? sanitizeString($data['evaluator_name']) : 'Anonymous',
        'evaluator_email' => isset($data['evaluator_email']) ? sanitizeString($data['evaluator_email']) : null,
        'comments' => isset($data['comments']) ? sanitizeString($data['comments']) : null,
        'department' => isset($data['department']) ? sanitizeString($data['department']) : 'college',
        'ratings' => $data['ratings'] ?? []
    ];
}