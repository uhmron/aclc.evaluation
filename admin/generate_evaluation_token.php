<?php
require_once '../config.php';
requireAdmin();

header('Content-Type: application/json');

ensureEvaluationTokensTable($conn);
ensureSemestersSchoolYear($conn);

$expires_days = isset($_POST['expires_days']) ? max(1, min((int)$_POST['expires_days'], 30)) : 7;
$opens_at_input = trim((string)($_POST['opens_at'] ?? ''));
$expires_at_input = trim((string)($_POST['expires_at'] ?? ''));
$opens_at = normalizeScheduleDateTime($opens_at_input);
$expires_at = normalizeScheduleDateTime($expires_at_input);

if ($opens_at_input !== '' && $opens_at === '') {
    echo json_encode(['success' => false, 'message' => 'Open time must be a valid date and time.']);
    exit;
}
if ($expires_at_input !== '' && $expires_at === '') {
    echo json_encode(['success' => false, 'message' => 'Close time must be a valid date and time.']);
    exit;
}
if ($opens_at === '') {
    $opens_at = date('Y-m-d H:i:s');
}
if ($expires_at === '') {
    $expires_at = date('Y-m-d H:i:s', strtotime("+{$expires_days} days"));
}
if (strtotime($expires_at) <= strtotime($opens_at)) {
    echo json_encode(['success' => false, 'message' => 'Close time must be later than open time.']);
    exit;
}

$admin_role = getCurrentAdminRole();
$department = 'college';
if ($admin_role === 'shs_admin') {
    $department = 'shs';
}
$academic_year = activeSchoolYear($conn);

$active_token = $conn->prepare("
    SELECT token_value, opens_at, expires_at, academic_year
    FROM evaluation_tokens
    WHERE department = ?
      AND used_at IS NULL
      AND expires_at > NOW()
    ORDER BY created_at DESC
    LIMIT 1
");
$active_token->bind_param('s', $department);
$active_token->execute();
$active_token_data = $active_token->get_result()->fetch_assoc();

if ($active_token_data) {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $base_path = rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '/webdev/admin/generate_evaluation_token.php')), '/\\');
    $active_link = !empty($active_token_data['token_value']) ? "{$scheme}://{$host}{$base_path}/index.php?token={$active_token_data['token_value']}" : '';

    echo json_encode([
        'success' => false,
        'message' => 'A token is already open or scheduled for this department. Generate a new token after the current token is closed or finished.',
        'link' => $active_link,
        'opens_at' => $active_token_data['opens_at'],
        'expires_at' => $active_token_data['expires_at'],
    ]);
    exit;
}

$raw_token = bin2hex(random_bytes(32));
$token_hash = hash('sha256', $raw_token);
$admin_id = getCurrentAdminId();

$insert = $conn->prepare("
    INSERT INTO evaluation_tokens (token_hash, token_value, teacher_id, subject_id, student_number, department, academic_year, opens_at, expires_at, created_by_admin_id)
    VALUES (?, ?, NULL, NULL, NULL, ?, ?, ?, ?, ?)
");
$insert->bind_param('ssssssi', $token_hash, $raw_token, $department, $academic_year, $opens_at, $expires_at, $admin_id);
$insert->execute();

$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$base_path = rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '/webdev/admin/generate_evaluation_token.php')), '/\\');
$link = "{$scheme}://{$host}{$base_path}/index.php?token={$raw_token}";

echo json_encode([
    'success' => true,
    'link' => $link,
    'opens_at' => $opens_at,
    'expires_at' => $expires_at,
    'academic_year' => $academic_year,
]);

function ensureEvaluationTokensTable(mysqli $conn): void
{
    $conn->query("
        CREATE TABLE IF NOT EXISTS evaluation_tokens (
            id INT AUTO_INCREMENT PRIMARY KEY,
            token_hash CHAR(64) NOT NULL UNIQUE,
            token_value VARCHAR(128) NULL DEFAULT NULL,
            teacher_id INT NULL DEFAULT NULL,
            subject_id INT NULL DEFAULT NULL,
            student_number VARCHAR(50) NULL DEFAULT NULL,
            department VARCHAR(50) NOT NULL,
            opens_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            expires_at DATETIME NOT NULL,
            used_at DATETIME NULL DEFAULT NULL,
            used_ip VARCHAR(45) NULL DEFAULT NULL,
            used_user_agent VARCHAR(255) NULL DEFAULT NULL,
            created_by_admin_id INT NULL DEFAULT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_token_hash (token_hash),
            INDEX idx_teacher_subject (teacher_id, subject_id),
            INDEX idx_expires_at (expires_at),
            INDEX idx_used_at (used_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
    ");

    addColumnIfMissing($conn, 'evaluation_tokens', 'student_number', "VARCHAR(50) NULL DEFAULT NULL AFTER subject_id");
    addColumnIfMissing($conn, 'evaluation_tokens', 'token_value', "VARCHAR(128) NULL DEFAULT NULL AFTER token_hash");
    backfillMissingTokenValues($conn);
    addColumnIfMissing($conn, 'evaluation_tokens', 'academic_year', "VARCHAR(20) NULL DEFAULT NULL AFTER department");
    addColumnIfMissing($conn, 'evaluation_tokens', 'opens_at', "DATETIME NULL DEFAULT NULL AFTER department");
    backfillTokenAcademicYears($conn);
    $conn->query("UPDATE evaluation_tokens SET opens_at = created_at WHERE opens_at IS NULL");
    $conn->query("ALTER TABLE evaluation_tokens MODIFY teacher_id INT NULL DEFAULT NULL");
    $conn->query("ALTER TABLE evaluation_tokens MODIFY subject_id INT NULL DEFAULT NULL");
    $conn->query("ALTER TABLE evaluation_tokens MODIFY opens_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP");
    addColumnIfMissing($conn, 'evaluations', 'student_number', "VARCHAR(50) NULL DEFAULT NULL AFTER evaluator_email");
    addColumnIfMissing($conn, 'evaluations', 'academic_year', "VARCHAR(20) NULL DEFAULT NULL AFTER department");
}

function ensureSemestersSchoolYear(mysqli $conn): void
{
    $conn->query("
        CREATE TABLE IF NOT EXISTS semesters (
            id INT AUTO_INCREMENT PRIMARY KEY,
            semester_number INT NOT NULL UNIQUE,
            semester_name VARCHAR(50) NOT NULL,
            academic_year VARCHAR(20) NULL DEFAULT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 0,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
    ");
    addColumnIfMissing($conn, 'semesters', 'academic_year', "VARCHAR(20) NULL DEFAULT NULL AFTER semester_name");
    $defaultYear = $conn->real_escape_string(defaultAcademicYear());
    $conn->query("UPDATE semesters SET academic_year = '{$defaultYear}' WHERE academic_year IS NULL OR academic_year = ''");
}

function activeSchoolYear(mysqli $conn): string
{
    $result = $conn->query("SELECT academic_year FROM semesters WHERE is_active = 1 LIMIT 1");
    $row = $result ? $result->fetch_assoc() : null;
    $academicYear = trim((string)($row['academic_year'] ?? ''));
    return preg_match('/^\d{4}-\d{4}$/', $academicYear) ? $academicYear : defaultAcademicYear();
}

function defaultAcademicYear(): string
{
    $year = (int)date('Y');
    $month = (int)date('n');
    $start = $month >= 6 ? $year : $year - 1;
    return $start . '-' . ($start + 1);
}

function schoolYearFromDate(string $date): string
{
    $timestamp = strtotime($date);
    if ($timestamp === false) {
        return defaultAcademicYear();
    }

    $year = (int)date('Y', $timestamp);
    $month = (int)date('n', $timestamp);
    $start = $month >= 6 ? $year : $year - 1;
    return $start . '-' . ($start + 1);
}

function backfillTokenAcademicYears(mysqli $conn): void
{
    $tokens = $conn->query("
        SELECT id, created_at
        FROM evaluation_tokens
        WHERE academic_year IS NULL OR academic_year = ''
    ");
    if (!$tokens) {
        return;
    }

    $update = $conn->prepare('UPDATE evaluation_tokens SET academic_year = ? WHERE id = ?');
    while ($token = $tokens->fetch_assoc()) {
        $academicYear = schoolYearFromDate((string)($token['created_at'] ?? 'now'));
        $id = (int)$token['id'];
        $update->bind_param('si', $academicYear, $id);
        $update->execute();
    }
}

function backfillMissingTokenValues(mysqli $conn): void
{
    $tokens = $conn->query("
        SELECT id
        FROM evaluation_tokens
        WHERE (token_value IS NULL OR token_value = '')
          AND used_at IS NULL
          AND expires_at > NOW()
    ");

    if (!$tokens) {
        return;
    }

    $update = $conn->prepare('UPDATE evaluation_tokens SET token_value = ?, token_hash = ? WHERE id = ?');
    while ($token = $tokens->fetch_assoc()) {
        $rawToken = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $rawToken);
        $id = (int)$token['id'];
        $update->bind_param('ssi', $rawToken, $tokenHash, $id);
        $update->execute();
    }
}

function normalizeScheduleDateTime(string $value): string
{
    $value = trim($value);
    if ($value === '') {
        return '';
    }

    $timestamp = strtotime($value);
    if ($timestamp === false) {
        return '';
    }

    return date('Y-m-d H:i:s', $timestamp);
}

function addColumnIfMissing(mysqli $conn, string $table, string $column, string $definition): void
{
    $safeTable = $conn->real_escape_string($table);
    $safeColumn = $conn->real_escape_string($column);
    $exists = $conn->query("SHOW COLUMNS FROM `{$safeTable}` LIKE '{$safeColumn}'");

    if ($exists && $exists->num_rows === 0) {
        $conn->query("ALTER TABLE `{$safeTable}` ADD COLUMN {$column} {$definition}");
    }
}
