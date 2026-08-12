<?php
/**
 * Teacher Evaluation SOAP API
 * URL: http://localhost/webdev/api/index.php
 * WSDL: http://localhost/webdev/api/index.php?wsdl
 */

declare(strict_types=1);

// Keep scheduled evaluation token checks aligned with local campus time.
date_default_timezone_set('Asia/Manila');

class ApiException extends Exception
{
    public function __construct(
        string $message,
        private readonly int $statusCode,
        private readonly string $errorKey
    ) {
        parent::__construct($message, $statusCode);
    }

    public function statusCode(): int
    {
        return $this->statusCode;
    }

    public function errorKey(): string
    {
        return $this->errorKey;
    }
}

class AuthenticationException extends ApiException
{
    public function __construct(string $message = 'Authentication required.')
    {
        parent::__construct($message, 401, 'UNAUTHORIZED');
    }
}

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, SOAPAction, Authorization');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['wsdl'])) {
    outputWsdl();
}

$host = 'localhost';
$dbname = 'tevaldb';
$username = 'root';
$password = '';

try {
    $pdo = new PDO("mysql:host={$host};dbname={$dbname};charset=utf8mb4", $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    ensureTokenTable($pdo);
    ensureRateLimitTable($pdo);
    ensureEvaluationTokenTable($pdo);
    ensureStudentNumberTable($pdo);
    ensureStudentTeacherAssignmentTable($pdo);
    ensureStudentSubjectAssignmentTable($pdo);
    ensureStudentEvaluationAttemptTable($pdo);
} catch (PDOException $e) {
    soapFault('Server', 'Database connection failed: ' . $e->getMessage(), 500);
}

$requestBody = file_get_contents('php://input') ?: '';
$responseFormat = ($_SERVER['REQUEST_METHOD'] !== 'POST' || wantsJsonResponse($requestBody)) ? 'json' : 'soap';
try {
    if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], true)) {
        throw new ApiException('Unsupported request method.', 405, 'METHOD_NOT_ALLOWED');
    }

    enforceRateLimit($pdo);

    [$operation, $params, $responseFormat] = parseApiRequest($requestBody, $responseFormat);
    
    if (operationRequiresAuth($operation) && !isAuthenticatedRequest($pdo)) {
        throw new AuthenticationException('Authentication required.');
    }
    ensureOperationAllowed($operation);
    
    $data = dispatchOperation($pdo, $operation, $params);
    
    if ($responseFormat === 'json') {
        jsonResponse($operation, $data);
    }
    
    soapResponse($operation, $data);
} catch (ApiException $e) {
    if ($responseFormat === 'json') {
        jsonFault($e->getMessage(), $e->statusCode(), $e->errorKey());
    }
    soapFault($e->errorKey(), $e->getMessage(), $e->statusCode());
} catch (InvalidArgumentException $e) {
    if ($responseFormat === 'json') {
        jsonFault($e->getMessage(), 400, 'BAD_REQUEST');
    }
    soapFault('Client', $e->getMessage(), 400);
} catch (Exception $e) {
    if ($responseFormat === 'json') {
        jsonFault($e->getMessage(), 500, 'INTERNAL_SERVER_ERROR');
    }
    soapFault('Server', $e->getMessage(), 500);
}

function dispatchOperation(PDO $pdo, string $operation, array $params): array
{
    return match ($operation) {
        'GetHelp' => getHelp(),
        'Login' => loginAdmin($pdo, $params),
        'Logout' => logoutAdmin($pdo),
        'RefreshToken' => refreshApiToken($pdo),
        'TestConnection' => testConnection($pdo),
        'GetStats' => getStats($pdo),
        'GetStudentStats' => getStudentStats($pdo),
        'ListTeachers' => listTeachers($pdo),
        'GetTeacher' => getTeacher($pdo, intParam($params, 'id')),
        'CreateTeacher' => createTeacher($pdo, $params),
        'UpdateTeacher' => updateTeacher($pdo, intParam($params, 'id'), $params),
        'DeleteTeacher' => deleteTeacher($pdo, intParam($params, 'id')),
        'ListSubjects' => listSubjects($pdo),
        'GetSubject' => getSubject($pdo, intParam($params, 'id')),
        'CreateSubject' => createSubject($pdo, $params),
        'UpdateSubject' => updateSubject($pdo, intParam($params, 'id'), $params),
        'DeleteSubject' => deleteSubject($pdo, intParam($params, 'id')),
        'ListQuestionParts' => listQuestionParts($pdo),
        'GetQuestionPart' => getQuestionPart($pdo, intParam($params, 'id')),
        'CreateQuestionPart' => createQuestionPart($pdo, $params),
        'UpdateQuestionPart' => updateQuestionPart($pdo, intParam($params, 'id'), $params),
        'DeleteQuestionPart' => deleteQuestionPart($pdo, intParam($params, 'id')),
        'ListQuestions' => listQuestions($pdo, $params),
        'GetQuestion' => getQuestion($pdo, intParam($params, 'id')),
        'CreateQuestion' => createQuestion($pdo, $params),
        'UpdateQuestion' => updateQuestion($pdo, intParam($params, 'id'), $params),
        'DeleteQuestion' => deleteQuestion($pdo, intParam($params, 'id')),
        'ListSemesters' => listSemesters($pdo),
        'GetSemester' => getSemester($pdo, intParam($params, 'id')),
        'ListStudentNumbers' => listStudentNumbers($pdo),
        'GetStudentNumber' => getStudentNumber($pdo, intParam($params, 'id')),
        'CreateStudentNumber' => createStudentNumber($pdo, $params),
        'UpdateStudentNumber' => updateStudentNumber($pdo, intParam($params, 'id'), $params),
        'DeleteStudentNumber' => deleteStudentNumber($pdo, intParam($params, 'id')),
        'ListEvaluations' => listEvaluations($pdo, $params),
        'GetEvaluation' => getEvaluation($pdo, intParam($params, 'id')),
        'CreateEvaluation' => createEvaluation($pdo, $params),
        default => throw new ApiException("Unknown operation: {$operation}", 404, 'NOT_FOUND'),
    };
}

function getHelp(): array
{
    return [
        'service' => 'Teacher Evaluation SOAP API',
        'version' => '1.0',
        'operations' => [
            'Login',
            'Logout',
            'RefreshToken',
            'TestConnection',
            'GetStats',
            'GetStudentStats',
            'ListTeachers',
            'GetTeacher',
            'CreateTeacher',
            'UpdateTeacher',
            'DeleteTeacher',
            'ListSubjects',
            'GetSubject',
            'CreateSubject',
            'UpdateSubject',
            'DeleteSubject',
            'ListQuestionParts',
            'GetQuestionPart',
            'CreateQuestionPart',
            'UpdateQuestionPart',
            'DeleteQuestionPart',
            'ListQuestions',
            'GetQuestion',
            'CreateQuestion',
            'UpdateQuestion',
            'DeleteQuestion',
            'ListSemesters',
            'GetSemester',
            'ListStudentNumbers',
            'GetStudentNumber',
            'CreateStudentNumber',
            'UpdateStudentNumber',
            'DeleteStudentNumber',
            'ListEvaluations',
            'GetEvaluation',
            'CreateEvaluation',
        ],
    ];
}

function loginAdmin(PDO $pdo, array $params): array
{
    $username = trim((string)($params['username'] ?? ''));
    $password = (string)($params['password'] ?? '');

    if ($username === '' || $password === '') {
        throw new ApiException('Username and password are required', 400, 'VALIDATION_ERROR');
    }

    $stmt = $pdo->prepare('SELECT id, username, email, password, role, profile_picture FROM admin_users WHERE username = ?');
    $stmt->execute([$username]);
    $admin = $stmt->fetch();

    if (!$admin || !passwordMatches($password, (string)$admin['password'])) {
        throw new AuthenticationException('Invalid username or password');
    }

    $token = createApiToken($pdo, (int)$admin['id']);

    return [
        'message' => 'Login successful',
        'token' => $token,
        'token_type' => 'Bearer',
        'idle_timeout_minutes' => 30,
        'user' => [
            'id' => (int)$admin['id'],
            'username' => $admin['username'],
            'email' => $admin['email'],
            'role' => $admin['role'],
            'profile_picture' => $admin['profile_picture'] ?? '',
        ],
    ];
}

function logoutAdmin(PDO $pdo): array
{
    $token = getBearerToken();

    if ($token !== '') {
        $stmt = $pdo->prepare('
            UPDATE api_tokens
            SET revoked_at = NOW()
            WHERE token_hash = ?
              AND revoked_at IS NULL
        ');
        $stmt->execute([hash('sha256', $token)]);
    }

    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            (bool)$params['secure'],
            (bool)$params['httponly']
        );
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }

    return ['message' => 'Logout successful'];
}

function refreshApiToken(PDO $pdo): array
{
    $currentToken = getBearerToken();
    if ($currentToken === '') {
        throw new AuthenticationException('Bearer token is required to refresh the session.');
    }

    $admin = $GLOBALS['authenticated_admin'] ?? null;
    $adminId = is_array($admin) ? (int)($admin['id'] ?? 0) : 0;
    if ($adminId <= 0) {
        throw new AuthenticationException('Authentication required.');
    }

    $stmt = $pdo->prepare('
        UPDATE api_tokens
        SET revoked_at = NOW()
        WHERE token_hash = ?
          AND revoked_at IS NULL
    ');
    $stmt->execute([hash('sha256', $currentToken)]);

    $newToken = createApiToken($pdo, $adminId);

    return [
        'message' => 'Token refreshed successfully',
        'token' => $newToken,
        'token_type' => 'Bearer',
        'idle_timeout_minutes' => 30,
    ];
}

function passwordMatches(string $plainPassword, string $storedPassword): bool
{
    if (str_starts_with($storedPassword, '$2y$')) {
        return password_verify($plainPassword, $storedPassword);
    }

    return hash_equals($storedPassword, md5($plainPassword));
}

function operationRequiresAuth(string $operation): bool
{
    return !in_array($operation, ['Login', 'GetHelp', 'CreateEvaluation'], true);
}

function isAuthenticatedRequest(PDO $pdo): bool
{
    $sessionAdminId = $_SESSION['admin_id'] ?? $_SESSION['user_id'] ?? null;
    if (!empty($sessionAdminId)) {
        $stmt = $pdo->prepare('SELECT id, username, email, role FROM admin_users WHERE id = ? LIMIT 1');
        $stmt->execute([(int)$sessionAdminId]);
        $admin = $stmt->fetch();
        if ($admin) {
            $GLOBALS['authenticated_admin'] = $admin;
            return true;
        }
    }

    $token = getBearerToken();
    if ($token === '') {
        return false;
    }

    return validateApiToken($pdo, $token);
}

function createApiToken(PDO $pdo, int $adminId): string
{
    cleanupExpiredTokens($pdo);

    $token = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $token);

    $stmt = $pdo->prepare('
        INSERT INTO api_tokens (token_hash, admin_user_id, created_at, last_used_at)
        VALUES (?, ?, NOW(), NOW())
    ');
    $stmt->execute([$tokenHash, $adminId]);

    return $token;
}

function validateApiToken(PDO $pdo, string $token): bool
{
    if ($token === '') {
        return false;
    }

    cleanupExpiredTokens($pdo);

    $tokenHash = hash('sha256', $token);
    $stmt = $pdo->prepare('
        SELECT t.id, t.admin_user_id, u.username, u.email, u.role
        FROM api_tokens t
        JOIN admin_users u ON u.id = t.admin_user_id
        WHERE t.token_hash = ?
          AND t.revoked_at IS NULL
          AND t.last_used_at >= (NOW() - INTERVAL 30 MINUTE)
        LIMIT 1
    ');
    $stmt->execute([$tokenHash]);
    $row = $stmt->fetch();

    if (!$row) {
        return false;
    }

    $stmt = $pdo->prepare('UPDATE api_tokens SET last_used_at = NOW() WHERE id = ?');
    $stmt->execute([(int)$row['id']]);
    $GLOBALS['authenticated_admin'] = [
        'id' => (int)$row['admin_user_id'],
        'username' => $row['username'],
        'email' => $row['email'],
        'role' => $row['role'],
    ];

    return true;
}

function ensureOperationAllowed(string $operation): void
{
    if (!operationRequiresAuth($operation)) {
        return;
    }

    $admin = $GLOBALS['authenticated_admin'] ?? null;
    $role = is_array($admin) ? (string)($admin['role'] ?? '') : '';
    $allowedRoles = ['super_admin', 'college_admin', 'shs_admin'];

    if (!in_array($role, $allowedRoles, true)) {
        throw new ApiException('Token is valid but does not have sufficient permissions.', 403, 'FORBIDDEN');
    }
}

function authenticatedAdminRole(): string
{
    $admin = $GLOBALS['authenticated_admin'] ?? null;
    return is_array($admin) ? (string)($admin['role'] ?? '') : '';
}

function teacherDepartmentFilterSql(string $alias = 't'): string
{
    $role = authenticatedAdminRole();
    $department = "{$alias}.department";

    return match ($role) {
        'college_admin' => "({$department} LIKE '%College%' AND {$department} NOT LIKE '%Senior High%' AND {$department} NOT LIKE '%SHS%')",
        'shs_admin' => "({$department} LIKE '%Senior High%' OR {$department} = 'Senior High School' OR {$department} LIKE '%SHS%')",
        default => '1 = 1',
    };
}

function subjectDepartmentFilterSql(string $alias = 's'): string
{
    $role = authenticatedAdminRole();
    $department = "{$alias}.department";

    return match ($role) {
        'college_admin' => "({$department} = 'college' OR {$department} IS NULL OR {$department} = '')",
        'shs_admin' => "({$department} = 'shs' OR {$department} = 'senior high school')",
        default => '1 = 1',
    };
}

function maskStudentNumber(?string $studentNumber): string
{
    $studentNumber = trim((string)$studentNumber);
    if ($studentNumber === '') {
        return 'N/A';
    }

    return substr($studentNumber, 0, 3) . str_repeat('*', max(0, strlen($studentNumber) - 3));
}

function cleanupExpiredTokens(PDO $pdo): void
{
    $pdo->exec('
        UPDATE api_tokens
        SET revoked_at = NOW()
        WHERE revoked_at IS NULL
          AND last_used_at < (NOW() - INTERVAL 30 MINUTE)
    ');
}

function ensureTokenTable(PDO $pdo): void
{
    $pdo->exec('
        CREATE TABLE IF NOT EXISTS api_tokens (
            id INT AUTO_INCREMENT PRIMARY KEY,
            token_hash CHAR(64) NOT NULL UNIQUE,
            admin_user_id INT NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            last_used_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            revoked_at TIMESTAMP NULL DEFAULT NULL,
            INDEX idx_token_hash (token_hash),
            INDEX idx_admin_user_id (admin_user_id),
            INDEX idx_last_used_at (last_used_at),
            CONSTRAINT fk_api_tokens_admin_user
                FOREIGN KEY (admin_user_id) REFERENCES admin_users(id)
                ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
    ');
}

function ensureRateLimitTable(PDO $pdo): void
{
    $pdo->exec('
        CREATE TABLE IF NOT EXISTS api_rate_limits (
            identifier_hash CHAR(64) NOT NULL PRIMARY KEY,
            window_start TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            request_count INT NOT NULL DEFAULT 0,
            INDEX idx_window_start (window_start)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
    ');
}

function ensureEvaluationTokenTable(PDO $pdo): void
{
    $pdo->exec('
        CREATE TABLE IF NOT EXISTS evaluation_tokens (
            id INT AUTO_INCREMENT PRIMARY KEY,
            token_hash CHAR(64) NOT NULL UNIQUE,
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
    ');

    addColumnIfMissing($pdo, 'evaluation_tokens', 'student_number', 'VARCHAR(50) NULL DEFAULT NULL AFTER subject_id');
    addColumnIfMissing($pdo, 'evaluation_tokens', 'opens_at', 'DATETIME NULL DEFAULT NULL AFTER department');
    $pdo->exec('UPDATE evaluation_tokens SET opens_at = created_at WHERE opens_at IS NULL');
    $pdo->exec('ALTER TABLE evaluation_tokens MODIFY teacher_id INT NULL DEFAULT NULL');
    $pdo->exec('ALTER TABLE evaluation_tokens MODIFY subject_id INT NULL DEFAULT NULL');
    $pdo->exec('ALTER TABLE evaluation_tokens MODIFY opens_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP');
    addColumnIfMissing($pdo, 'evaluations', 'student_number', 'VARCHAR(50) NULL DEFAULT NULL AFTER evaluator_email');
}

function ensureStudentNumberTable(PDO $pdo): void
{
    $pdo->exec('
        CREATE TABLE IF NOT EXISTS student_numbers (
            id INT AUTO_INCREMENT PRIMARY KEY,
            student_number VARCHAR(50) NOT NULL UNIQUE,
            student_name VARCHAR(255) NULL DEFAULT NULL,
            department VARCHAR(50) NOT NULL DEFAULT "college",
            created_by_admin_id INT NULL DEFAULT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_student_number (student_number),
            INDEX idx_department (department)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
    ');
    addColumnIfMissing($pdo, 'student_numbers', 'student_name', 'VARCHAR(255) NULL DEFAULT NULL AFTER student_number');
    addColumnIfMissing($pdo, 'student_numbers', 'section', 'VARCHAR(100) NULL DEFAULT NULL AFTER student_name');
    addColumnIfMissing($pdo, 'student_numbers', 'deleted_at', 'DATETIME NULL DEFAULT NULL AFTER updated_at');
    addColumnIfMissing($pdo, 'student_numbers', 'deleted_by_admin_id', 'INT NULL DEFAULT NULL AFTER deleted_at');
    addIndexIfMissing($pdo, 'student_numbers', 'idx_student_lookup_active', '(student_number, department, deleted_at)');
    $pdo->exec('DELETE FROM student_numbers WHERE deleted_at IS NOT NULL AND deleted_at < DATE_SUB(NOW(), INTERVAL 30 DAY)');
}

function ensureStudentTeacherAssignmentTable(PDO $pdo): void
{
    $pdo->exec('
        CREATE TABLE IF NOT EXISTS student_teacher_assignments (
            student_number_id INT NOT NULL,
            teacher_id INT NOT NULL,
            assigned_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (student_number_id, teacher_id),
            INDEX idx_teacher_id (teacher_id),
            CONSTRAINT student_teacher_assignments_student_fk FOREIGN KEY (student_number_id) REFERENCES student_numbers(id) ON DELETE CASCADE,
            CONSTRAINT student_teacher_assignments_teacher_fk FOREIGN KEY (teacher_id) REFERENCES teachers(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
    ');
}

function ensureStudentSubjectAssignmentTable(PDO $pdo): void
{
    $pdo->exec('
        CREATE TABLE IF NOT EXISTS student_subject_assignments (
            student_number_id INT NOT NULL,
            teacher_id INT NOT NULL,
            subject_id INT NOT NULL,
            assigned_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (student_number_id, teacher_id, subject_id),
            INDEX idx_teacher_id (teacher_id),
            INDEX idx_subject_id (subject_id),
            CONSTRAINT student_subject_assignments_student_fk FOREIGN KEY (student_number_id) REFERENCES student_numbers(id) ON DELETE CASCADE,
            CONSTRAINT student_subject_assignments_teacher_fk FOREIGN KEY (teacher_id) REFERENCES teachers(id) ON DELETE CASCADE,
            CONSTRAINT student_subject_assignments_subject_fk FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
    ');
}

function ensureStudentEvaluationAttemptTable(PDO $pdo): void
{
    $pdo->exec('
        CREATE TABLE IF NOT EXISTS student_evaluation_attempts (
            id INT AUTO_INCREMENT PRIMARY KEY,
            student_number VARCHAR(50) NOT NULL,
            token_hash CHAR(64) NULL DEFAULT NULL,
            teacher_id INT NOT NULL,
            subject_id INT NULL DEFAULT NULL,
            department VARCHAR(50) NOT NULL DEFAULT "college",
            evaluation_id INT NULL DEFAULT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_token_student_teacher_subject (token_hash, student_number, teacher_id, subject_id),
            INDEX idx_student_number (student_number),
            INDEX idx_token_hash (token_hash),
            INDEX idx_teacher_id (teacher_id),
            INDEX idx_subject_id (subject_id),
            INDEX idx_department (department)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
    ');

    addColumnIfMissing($pdo, 'student_evaluation_attempts', 'token_hash', 'CHAR(64) NULL DEFAULT NULL AFTER student_number');
    addColumnIfMissing($pdo, 'student_evaluation_attempts', 'subject_id', 'INT NULL DEFAULT NULL AFTER teacher_id');
    $pdo->exec('
        UPDATE student_evaluation_attempts sea
        INNER JOIN evaluations e ON e.id = sea.evaluation_id
        SET sea.subject_id = e.subject_id
        WHERE sea.subject_id IS NULL
    ');
    dropIndexIfExists($pdo, 'student_evaluation_attempts', 'uniq_student_teacher');
    dropIndexIfExists($pdo, 'student_evaluation_attempts', 'uniq_token_student_teacher');
    addUniqueIndexIfMissing($pdo, 'student_evaluation_attempts', 'uniq_token_student_teacher_subject', '(token_hash, student_number, teacher_id, subject_id)');
    addIndexIfMissing($pdo, 'student_evaluation_attempts', 'idx_token_hash', '(token_hash)');
    addIndexIfMissing($pdo, 'student_evaluation_attempts', 'idx_student_token_lookup', '(student_number, token_hash)');
    dropIndexIfExists($pdo, 'student_evaluation_attempts', 'idx_eval_attempt_insert');
    addIndexIfMissing($pdo, 'student_evaluation_attempts', 'idx_eval_attempt_insert', '(student_number, token_hash, teacher_id, subject_id)');
    addIndexIfMissing($pdo, 'student_evaluation_attempts', 'idx_subject_id', '(subject_id)');
}

function addColumnIfMissing(PDO $pdo, string $table, string $column, string $definition): void
{
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = ?
          AND COLUMN_NAME = ?
    ");
    $stmt->execute([$table, $column]);

    if ((int)$stmt->fetchColumn() === 0) {
        $pdo->exec("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$definition}");
    }
}

function dropIndexIfExists(PDO $pdo, string $table, string $index): void
{
    if (indexExists($pdo, $table, $index)) {
        $pdo->exec("ALTER TABLE `{$table}` DROP INDEX `{$index}`");
    }
}

function addUniqueIndexIfMissing(PDO $pdo, string $table, string $index, string $columns): void
{
    if (!indexExists($pdo, $table, $index)) {
        $pdo->exec("ALTER TABLE `{$table}` ADD UNIQUE KEY `{$index}` {$columns}");
    }
}

function addIndexIfMissing(PDO $pdo, string $table, string $index, string $columns): void
{
    if (!indexExists($pdo, $table, $index)) {
        $pdo->exec("ALTER TABLE `{$table}` ADD INDEX `{$index}` {$columns}");
    }
}

function indexExists(PDO $pdo, string $table, string $index): bool
{
    $stmt = $pdo->prepare('
        SELECT COUNT(*)
        FROM INFORMATION_SCHEMA.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = ?
          AND INDEX_NAME = ?
    ');
    $stmt->execute([$table, $index]);
    return (int)$stmt->fetchColumn() > 0;
}

function enforceRateLimit(PDO $pdo): void
{
    $limit = 120;
    $identifier = getBearerToken();

    if ($identifier === '') {
        $identifier = $_SERVER['REMOTE_ADDR'] ?? 'unknown-client';
    }

    $identifierHash = hash('sha256', $identifier);
    $stmt = $pdo->prepare('
        INSERT INTO api_rate_limits (identifier_hash, window_start, request_count)
        VALUES (?, NOW(), 1)
        ON DUPLICATE KEY UPDATE
            request_count = IF(TIMESTAMPDIFF(SECOND, window_start, NOW()) >= 60, 1, request_count + 1),
            window_start = IF(TIMESTAMPDIFF(SECOND, window_start, NOW()) >= 60, NOW(), window_start)
    ');
    $stmt->execute([$identifierHash]);

    $stmt = $pdo->prepare('SELECT request_count FROM api_rate_limits WHERE identifier_hash = ?');
    $stmt->execute([$identifierHash]);
    $requestCount = (int)$stmt->fetchColumn();

    if ($requestCount > $limit) {
        throw new ApiException('Too many requests. Please retry later.', 429, 'RATE_LIMITED');
    }
}

function getBearerToken(): string
{
    $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';

    if ($header === '' && function_exists('apache_request_headers')) {
        $headers = apache_request_headers();
        $header = $headers['Authorization'] ?? $headers['authorization'] ?? '';
    }

    if (preg_match('/Bearer\s+(.+)/i', $header, $matches)) {
        return trim($matches[1]);
    }

    return '';
}

function testConnection(PDO $pdo): array
{
    $dbName = $pdo->query('SELECT DATABASE()')->fetchColumn();
    $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    $counts = [];

    foreach ($tables as $table) {
        $counts[$table] = (int)$pdo->query("SELECT COUNT(*) FROM `{$table}`")->fetchColumn();
    }

    return [
        'database' => $dbName,
        'connection' => 'OK',
        'tables' => $tables,
        'record_counts' => $counts,
    ];
}

function getStats(PDO $pdo): array
{
    $teacherFilter = teacherDepartmentFilterSql('t');
    $subjectFilter = subjectDepartmentFilterSql('s');
    $studentFilter = studentNumberDepartmentFilterSql('sn');

    return [
        'total_students' => (int)$pdo->query("SELECT COUNT(*) FROM student_numbers sn WHERE {$studentFilter} AND sn.deleted_at IS NULL")->fetchColumn(),
        'total_teachers' => (int)$pdo->query("SELECT COUNT(*) FROM teachers t WHERE {$teacherFilter}")->fetchColumn(),
        'total_subjects' => (int)$pdo->query("SELECT COUNT(*) FROM subjects s WHERE {$subjectFilter}")->fetchColumn(),
        'total_evaluations' => (int)$pdo->query("
            SELECT COUNT(*)
            FROM evaluations e
            JOIN teachers t ON e.teacher_id = t.id
            WHERE {$teacherFilter}
        ")->fetchColumn(),
        'average_rating' => round((float)($pdo->query("
            SELECT AVG(a.rating)
            FROM answers a
            JOIN evaluations e ON a.evaluation_id = e.id
            JOIN teachers t ON e.teacher_id = t.id
            WHERE {$teacherFilter}
        ")->fetchColumn() ?: 0), 2),
    ];
}

function getStudentStats(PDO $pdo): array
{
    $studentFilter = studentNumberDepartmentFilterSql('sn');
    $role = authenticatedAdminRole();
    $department = match ($role) {
        'college_admin' => 'college',
        'shs_admin' => 'shs',
        default => 'all',
    };

    return [
        'department' => $department,
        'total_students' => (int)$pdo->query("SELECT COUNT(*) FROM student_numbers sn WHERE {$studentFilter} AND sn.deleted_at IS NULL")->fetchColumn(),
    ];
}

function listTeachers(PDO $pdo): array
{
    $departmentFilter = teacherDepartmentFilterSql('t');
    $teachers = $pdo->query("
        SELECT id, name, department, email, DATE_FORMAT(created_at, '%Y-%m-%d %H:%i:%s') AS created_at
        FROM teachers t
        WHERE {$departmentFilter}
        ORDER BY name
    ")->fetchAll();

    foreach ($teachers as &$teacher) {
        $teacher['subjects'] = getTeacherSubjects($pdo, (int)$teacher['id']);
    }

    return ['count' => count($teachers), 'teachers' => $teachers];
}

function getTeacher(PDO $pdo, int $id): array
{
    $departmentFilter = teacherDepartmentFilterSql('t');
    $stmt = $pdo->prepare("
        SELECT id, name, department, email, DATE_FORMAT(created_at, '%Y-%m-%d %H:%i:%s') AS created_at
        FROM teachers t
        WHERE id = ?
          AND {$departmentFilter}
    ");
    $stmt->execute([$id]);
    $teacher = $stmt->fetch();

    if (!$teacher) {
        throw new ApiException('Teacher not found', 404, 'NOT_FOUND');
    }

    $teacher['subjects'] = getTeacherSubjects($pdo, $id);

    $stmt = $pdo->prepare("
        SELECT COUNT(*) AS eval_count, AVG(a.rating) AS avg_rating
        FROM evaluations e
        JOIN answers a ON e.id = a.evaluation_id
        WHERE e.teacher_id = ?
    ");
    $stmt->execute([$id]);
    $teacher['stats'] = $stmt->fetch();

    return ['teacher' => $teacher];
}

function createTeacher(PDO $pdo, array $params): array
{
    if (empty($params['name'])) {
        throw new ApiException('Teacher name is required', 400, 'VALIDATION_ERROR');
    }
    if (!empty($params['email']) && !filter_var((string)$params['email'], FILTER_VALIDATE_EMAIL)) {
        throw new ApiException('Teacher email format is invalid', 422, 'UNPROCESSABLE');
    }

    $stmt = $pdo->prepare('INSERT INTO teachers (name, department, email, created_at) VALUES (?, ?, ?, NOW())');
    $stmt->execute([
        $params['name'],
        $params['department'] ?? null,
        $params['email'] ?? null,
    ]);

    return ['message' => 'Teacher created successfully', 'id' => (int)$pdo->lastInsertId()];
}

function updateTeacher(PDO $pdo, int $id, array $params): array
{
    ensureExists($pdo, 'teachers', $id, 'Teacher not found');

    $fields = [];
    $values = [];
    foreach (['name', 'department', 'email'] as $field) {
        if (array_key_exists($field, $params)) {
            $fields[] = "{$field} = ?";
            $values[] = $params[$field];
        }
    }

    if (!$fields) {
        return ['message' => 'No changes made', 'id' => $id];
    }

    $values[] = $id;
    $stmt = $pdo->prepare('UPDATE teachers SET ' . implode(', ', $fields) . ' WHERE id = ?');
    $stmt->execute($values);

    return ['message' => 'Teacher updated successfully', 'id' => $id];
}

function deleteTeacher(PDO $pdo, int $id): array
{
    ensureExists($pdo, 'teachers', $id, 'Teacher not found');

    $stmt = $pdo->prepare('SELECT COUNT(*) FROM evaluations WHERE teacher_id = ?');
    $stmt->execute([$id]);
    if ((int)$stmt->fetchColumn() > 0) {
        throw new ApiException('Cannot delete teacher with existing evaluations', 409, 'CONFLICT');
    }

    $pdo->prepare('DELETE FROM teacher_subjects WHERE teacher_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM teachers WHERE id = ?')->execute([$id]);

    return ['message' => 'Teacher deleted successfully', 'id' => $id];
}

function listSubjects(PDO $pdo): array
{
    $departmentFilter = subjectDepartmentFilterSql('s');
    $subjects = $pdo->query("
        SELECT s.*, sem.semester_name
        FROM subjects s
        LEFT JOIN semesters sem ON s.semester_id = sem.id
        WHERE {$departmentFilter}
        ORDER BY s.subject_name
    ")->fetchAll();

    foreach ($subjects as &$subject) {
        $subject['teachers'] = getSubjectTeachers($pdo, (int)$subject['id']);
    }

    return ['count' => count($subjects), 'subjects' => $subjects];
}

function getSubject(PDO $pdo, int $id): array
{
    $departmentFilter = subjectDepartmentFilterSql('s');
    $stmt = $pdo->prepare("
        SELECT s.*, sem.semester_name
        FROM subjects s
        LEFT JOIN semesters sem ON s.semester_id = sem.id
        WHERE s.id = ?
          AND {$departmentFilter}
    ");
    $stmt->execute([$id]);
    $subject = $stmt->fetch();

    if (!$subject) {
        throw new ApiException('Subject not found', 404, 'NOT_FOUND');
    }

    $subject['teachers'] = getSubjectTeachers($pdo, $id);
    return ['subject' => $subject];
}

function createSubject(PDO $pdo, array $params): array
{
    if (empty($params['subject_name'])) {
        throw new ApiException('Subject name is required', 400, 'VALIDATION_ERROR');
    }
    if (!empty($params['department']) && !in_array(strtolower((string)$params['department']), ['college', 'shs', 'senior high school'], true)) {
        throw new ApiException('Subject department is not supported', 422, 'UNPROCESSABLE');
    }

    $stmt = $pdo->prepare("
        INSERT INTO subjects (subject_name, subject_code, semester_id, department, is_active, created_at)
        VALUES (?, ?, ?, ?, ?, NOW())
    ");
    $stmt->execute([
        $params['subject_name'],
        $params['subject_code'] ?? null,
        isset($params['semester_id']) ? (int)$params['semester_id'] : null,
        $params['department'] ?? null,
        isset($params['is_active']) ? (int)$params['is_active'] : 1,
    ]);

    return ['message' => 'Subject created successfully', 'id' => (int)$pdo->lastInsertId()];
}

function updateSubject(PDO $pdo, int $id, array $params): array
{
    ensureExists($pdo, 'subjects', $id, 'Subject not found');
    if (!empty($params['department']) && !in_array(strtolower((string)$params['department']), ['college', 'shs', 'senior high school'], true)) {
        throw new ApiException('Subject department is not supported', 422, 'UNPROCESSABLE');
    }

    $fields = [];
    $values = [];
    foreach (['subject_name', 'subject_code', 'semester_id', 'department', 'is_active'] as $field) {
        if (array_key_exists($field, $params)) {
            $fields[] = "{$field} = ?";
            $values[] = in_array($field, ['semester_id', 'is_active'], true) && $params[$field] !== null ? (int)$params[$field] : $params[$field];
        }
    }

    if (!$fields) {
        return ['message' => 'No changes made', 'id' => $id];
    }

    $values[] = $id;
    $stmt = $pdo->prepare('UPDATE subjects SET ' . implode(', ', $fields) . ' WHERE id = ?');
    $stmt->execute($values);

    return ['message' => 'Subject updated successfully', 'id' => $id];
}

function deleteSubject(PDO $pdo, int $id): array
{
    ensureExists($pdo, 'subjects', $id, 'Subject not found');

    $stmt = $pdo->prepare('SELECT COUNT(*) FROM teacher_subjects WHERE subject_id = ?');
    $stmt->execute([$id]);
    if ((int)$stmt->fetchColumn() > 0) {
        throw new ApiException('Cannot delete subject assigned to teachers', 409, 'CONFLICT');
    }

    $pdo->prepare('DELETE FROM subjects WHERE id = ?')->execute([$id]);

    return ['message' => 'Subject deleted successfully', 'id' => $id];
}

function listQuestionParts(PDO $pdo): array
{
    $parts = $pdo->query('SELECT * FROM question_parts ORDER BY part_order')->fetchAll();
    return ['count' => count($parts), 'question_parts' => $parts];
}

function getQuestionPart(PDO $pdo, int $id): array
{
    $stmt = $pdo->prepare('SELECT * FROM question_parts WHERE id = ?');
    $stmt->execute([$id]);
    $part = $stmt->fetch();

    if (!$part) {
        throw new ApiException('Question part not found', 404, 'NOT_FOUND');
    }

    $stmt = $pdo->prepare('SELECT * FROM questions WHERE part_id = ? ORDER BY question_order');
    $stmt->execute([$id]);
    $part['questions'] = $stmt->fetchAll();

    return ['question_part' => $part];
}

function createQuestionPart(PDO $pdo, array $params): array
{
    foreach (['part_number', 'part_name', 'part_order'] as $field) {
        if (!isset($params[$field]) || $params[$field] === '') {
            throw new ApiException("{$field} is required", 400, 'VALIDATION_ERROR');
        }
    }

    $stmt = $pdo->prepare('
        INSERT INTO question_parts (part_number, part_name, part_description, part_order, created_at)
        VALUES (?, ?, ?, ?, NOW())
    ');
    $stmt->execute([
        (int)$params['part_number'],
        $params['part_name'],
        $params['part_description'] ?? null,
        (int)$params['part_order'],
    ]);

    return ['message' => 'Question part created successfully', 'id' => (int)$pdo->lastInsertId()];
}

function updateQuestionPart(PDO $pdo, int $id, array $params): array
{
    ensureExists($pdo, 'question_parts', $id, 'Question part not found');

    $fields = [];
    $values = [];
    foreach (['part_number', 'part_name', 'part_description', 'part_order'] as $field) {
        if (array_key_exists($field, $params)) {
            $fields[] = "{$field} = ?";
            $values[] = in_array($field, ['part_number', 'part_order'], true) ? (int)$params[$field] : $params[$field];
        }
    }

    if (!$fields) {
        return ['message' => 'No changes made', 'id' => $id];
    }

    $values[] = $id;
    $stmt = $pdo->prepare('UPDATE question_parts SET ' . implode(', ', $fields) . ' WHERE id = ?');
    $stmt->execute($values);

    return ['message' => 'Question part updated successfully', 'id' => $id];
}

function deleteQuestionPart(PDO $pdo, int $id): array
{
    ensureExists($pdo, 'question_parts', $id, 'Question part not found');
    $pdo->prepare('DELETE FROM question_parts WHERE id = ?')->execute([$id]);

    return ['message' => 'Question part deleted successfully', 'id' => $id];
}

function listQuestions(PDO $pdo, array $params): array
{
    $sql = '
        SELECT q.*, qp.part_name
        FROM questions q
        LEFT JOIN question_parts qp ON qp.id = q.part_id
        WHERE 1 = 1
    ';
    $values = [];

    if (!empty($params['part_id'])) {
        $sql .= ' AND q.part_id = ?';
        $values[] = (int)$params['part_id'];
    }
    if (isset($params['is_active']) && $params['is_active'] !== '') {
        $sql .= ' AND q.is_active = ?';
        $values[] = (int)$params['is_active'];
    }

    $sql .= ' ORDER BY q.part_id, q.question_order';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($values);
    $questions = $stmt->fetchAll();

    return ['count' => count($questions), 'questions' => $questions];
}

function getQuestion(PDO $pdo, int $id): array
{
    $stmt = $pdo->prepare('
        SELECT q.*, qp.part_name
        FROM questions q
        LEFT JOIN question_parts qp ON qp.id = q.part_id
        WHERE q.id = ?
    ');
    $stmt->execute([$id]);
    $question = $stmt->fetch();

    if (!$question) {
        throw new ApiException('Question not found', 404, 'NOT_FOUND');
    }

    return ['question' => $question];
}

function createQuestion(PDO $pdo, array $params): array
{
    foreach (['part_id', 'question_text', 'question_order'] as $field) {
        if (!isset($params[$field]) || $params[$field] === '') {
            throw new ApiException("{$field} is required", 400, 'VALIDATION_ERROR');
        }
    }

    ensureExists($pdo, 'question_parts', (int)$params['part_id'], 'Question part not found');

    $stmt = $pdo->prepare('
        INSERT INTO questions (part_id, question_text, question_order, is_active, created_at)
        VALUES (?, ?, ?, ?, NOW())
    ');
    $stmt->execute([
        (int)$params['part_id'],
        $params['question_text'],
        (int)$params['question_order'],
        isset($params['is_active']) ? (int)$params['is_active'] : 1,
    ]);

    return ['message' => 'Question created successfully', 'id' => (int)$pdo->lastInsertId()];
}

function updateQuestion(PDO $pdo, int $id, array $params): array
{
    ensureExists($pdo, 'questions', $id, 'Question not found');
    if (isset($params['part_id'])) {
        ensureExists($pdo, 'question_parts', (int)$params['part_id'], 'Question part not found');
    }

    $fields = [];
    $values = [];
    foreach (['part_id', 'question_text', 'question_order', 'is_active'] as $field) {
        if (array_key_exists($field, $params)) {
            $fields[] = "{$field} = ?";
            $values[] = in_array($field, ['part_id', 'question_order', 'is_active'], true) ? (int)$params[$field] : $params[$field];
        }
    }

    if (!$fields) {
        return ['message' => 'No changes made', 'id' => $id];
    }

    $values[] = $id;
    $stmt = $pdo->prepare('UPDATE questions SET ' . implode(', ', $fields) . ' WHERE id = ?');
    $stmt->execute($values);

    return ['message' => 'Question updated successfully', 'id' => $id];
}

function deleteQuestion(PDO $pdo, int $id): array
{
    ensureExists($pdo, 'questions', $id, 'Question not found');

    $stmt = $pdo->prepare('SELECT COUNT(*) FROM answers WHERE question_id = ?');
    $stmt->execute([$id]);
    if ((int)$stmt->fetchColumn() > 0) {
        throw new ApiException('Cannot delete question with existing answers', 409, 'CONFLICT');
    }

    $pdo->prepare('DELETE FROM questions WHERE id = ?')->execute([$id]);

    return ['message' => 'Question deleted successfully', 'id' => $id];
}

function listSemesters(PDO $pdo): array
{
    $semesters = $pdo->query('SELECT * FROM semesters ORDER BY academic_year DESC, semester_number')->fetchAll();
    $departmentFilter = subjectDepartmentFilterSql('s');

    foreach ($semesters as &$semester) {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM subjects s WHERE semester_id = ? AND {$departmentFilter}");
        $stmt->execute([(int)$semester['id']]);
        $semester['subject_count'] = (int)$stmt->fetchColumn();
    }

    return ['semesters' => $semesters];
}

function getSemester(PDO $pdo, int $id): array
{
    $departmentFilter = subjectDepartmentFilterSql('s');
    $stmt = $pdo->prepare('SELECT * FROM semesters WHERE id = ?');
    $stmt->execute([$id]);
    $semester = $stmt->fetch();

    if (!$semester) {
        throw new ApiException('Semester not found', 404, 'NOT_FOUND');
    }

    $stmt = $pdo->prepare("SELECT * FROM subjects s WHERE semester_id = ? AND {$departmentFilter}");
    $stmt->execute([$id]);
    $semester['subjects'] = $stmt->fetchAll();

    return ['semester' => $semester];
}

function listEvaluations(PDO $pdo, array $params): array
{
    $departmentFilter = teacherDepartmentFilterSql('t');
    $sql = "
        SELECT e.*, t.name AS teacher_name
        FROM evaluations e
        JOIN teachers t ON e.teacher_id = t.id
        WHERE {$departmentFilter}
    ";
    $values = [];

    if (!empty($params['teacher_id'])) {
        $sql .= ' AND e.teacher_id = ?';
        $values[] = (int)$params['teacher_id'];
    }
    if (!empty($params['subject_id'])) {
        $sql .= ' AND e.subject_id = ?';
        $values[] = (int)$params['subject_id'];
    }

    $limit = isset($params['limit']) ? max(1, min((int)$params['limit'], 200)) : 50;
    $sql .= " ORDER BY e.evaluation_date DESC LIMIT {$limit}";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($values);
    $evaluations = $stmt->fetchAll();

    foreach ($evaluations as &$evaluation) {
        $stmt = $pdo->prepare('SELECT AVG(rating) FROM answers WHERE evaluation_id = ?');
        $stmt->execute([(int)$evaluation['id']]);
        $evaluation['average_rating'] = round((float)($stmt->fetchColumn() ?: 0), 2);
        $evaluation['student_number'] = maskStudentNumber($evaluation['student_number'] ?? '');
    }

    return ['count' => count($evaluations), 'evaluations' => $evaluations];
}

function getEvaluation(PDO $pdo, int $id): array
{
    $departmentFilter = teacherDepartmentFilterSql('t');
    $stmt = $pdo->prepare("
        SELECT e.*, t.name AS teacher_name
        FROM evaluations e
        JOIN teachers t ON e.teacher_id = t.id
        WHERE e.id = ?
          AND {$departmentFilter}
    ");
    $stmt->execute([$id]);
    $evaluation = $stmt->fetch();

    if (!$evaluation) {
        throw new ApiException('Evaluation not found', 404, 'NOT_FOUND');
    }
    $evaluation['student_number'] = maskStudentNumber($evaluation['student_number'] ?? '');

    $stmt = $pdo->prepare("
        SELECT a.*, q.question_text
        FROM answers a
        JOIN questions q ON a.question_id = q.id
        WHERE a.evaluation_id = ?
    ");
    $stmt->execute([$id]);
    $evaluation['answers'] = $stmt->fetchAll();

    return ['evaluation' => $evaluation];
}

function createEvaluation(PDO $pdo, array $params): array
{
    $token = trim((string)($params['evaluation_token'] ?? $params['token'] ?? ''));
    if ($token === '') {
        throw new ApiException('A one-time evaluation token is required', 401, 'UNAUTHORIZED');
    }

    $tokenData = validateEvaluationToken($pdo, $token);
    $tokenTeacherId = (int)($tokenData['teacher_id'] ?? 0);
    $tokenSubjectId = (int)($tokenData['subject_id'] ?? 0);
    $teacherId = $tokenTeacherId > 0 ? $tokenTeacherId : (int)($params['teacher_id'] ?? 0);
    $subjectId = $tokenSubjectId > 0 ? $tokenSubjectId : (int)($params['subject_id'] ?? 0);
    $studentNumber = trim((string)($params['student_number'] ?? $tokenData['student_number'] ?? ''));

    if ($teacherId <= 0 || $subjectId <= 0) {
        throw new ApiException('Teacher and subject are required', 422, 'UNPROCESSABLE');
    }
    if ($studentNumber === '') {
        throw new ApiException('Student number is required', 422, 'UNPROCESSABLE');
    }
    if (!isValidStudentNumberForDepartment($studentNumber, (string)$tokenData['department'])) {
        throw new ApiException(studentNumberLengthMessage((string)$tokenData['department']), 422, 'UNPROCESSABLE');
    }
    if ($tokenTeacherId > 0 && isset($params['teacher_id']) && (int)$params['teacher_id'] !== $teacherId) {
        throw new ApiException('Evaluation token does not match the requested teacher', 403, 'FORBIDDEN');
    }
    if ($tokenSubjectId > 0 && isset($params['subject_id']) && $params['subject_id'] !== '' && (int)$params['subject_id'] !== $subjectId) {
        throw new ApiException('Evaluation token does not match the requested subject', 403, 'FORBIDDEN');
    }

    $stmt = $pdo->prepare('SELECT id FROM student_numbers WHERE student_number = ? AND department = ? AND deleted_at IS NULL LIMIT 1');
    $stmt->execute([$studentNumber, (string)$tokenData['department']]);
    if (!$stmt->fetch()) {
        throw new ApiException('Student number is not registered for this department', 403, 'FORBIDDEN');
    }

    $ratings = normalizeRatings($params['ratings'] ?? []);
    foreach ($ratings as $questionId => $rating) {
        if ($rating < 1 || $rating > 5) {
            throw new ApiException("Rating for question {$questionId} must be between 1 and 5", 422, 'UNPROCESSABLE');
        }
    }

    $tokenHash = hash('sha256', $token);
    ensureStudentCanEvaluate($pdo, $studentNumber, $tokenHash, $teacherId, $subjectId);

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("
            INSERT INTO evaluations (teacher_id, subject_id, evaluator_name, evaluator_email, comments, department, student_number, evaluation_date)
            VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
        ");
        $stmt->execute([
            $teacherId,
            $subjectId,
            trim((string)($params['evaluator_name'] ?? '')),
            $params['evaluator_email'] ?? null,
            $params['comments'] ?? null,
            $tokenData['department'],
            $studentNumber,
        ]);

        $evaluationId = (int)$pdo->lastInsertId();

        $stmt = $pdo->prepare('
            INSERT INTO student_evaluation_attempts (student_number, token_hash, teacher_id, subject_id, department, evaluation_id)
            VALUES (?, ?, ?, ?, ?, ?)
        ');
        $stmt->execute([$studentNumber, $tokenHash, $teacherId, $subjectId, $tokenData['department'], $evaluationId]);

        if ($ratings) {
            $placeholders = [];
            $answerParams = [];
            foreach ($ratings as $questionId => $rating) {
                $placeholders[] = '(?, ?, ?)';
                $answerParams[] = $evaluationId;
                $answerParams[] = (int)$questionId;
                $answerParams[] = (int)$rating;
            }
            $stmt = $pdo->prepare('INSERT INTO answers (evaluation_id, question_id, rating) VALUES ' . implode(', ', $placeholders));
            $stmt->execute($answerParams);
        }

        markEvaluationTokenActivity($pdo, $token, $studentNumber);
        $pdo->commit();
        return ['message' => 'Evaluation submitted successfully', 'evaluation_id' => $evaluationId];
    } catch (Exception $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function validateEvaluationToken(PDO $pdo, string $token): array
{
    $stmt = $pdo->prepare('
        SELECT id, teacher_id, subject_id, student_number, department, opens_at, expires_at, used_at
        FROM evaluation_tokens
        WHERE token_hash = ?
        LIMIT 1
    ');
    $stmt->execute([hash('sha256', $token)]);
    $tokenData = $stmt->fetch();

    if (!$tokenData) {
        throw new ApiException('Evaluation token is invalid', 401, 'UNAUTHORIZED');
    }
    if (!empty($tokenData['used_at'])) {
        throw new ApiException('Evaluation token has already been used', 409, 'CONFLICT');
    }
    if (strtotime((string)$tokenData['opens_at']) > time()) {
        throw new ApiException('Evaluation token is not open yet', 403, 'FORBIDDEN');
    }
    if (strtotime((string)$tokenData['expires_at']) < time()) {
        throw new ApiException('Evaluation token is already closed', 410, 'GONE');
    }
    return $tokenData;
}

function ensureStudentCanEvaluate(PDO $pdo, string $studentNumber, string $tokenHash, int $teacherId, int $subjectId): void
{
    $stmt = $pdo->prepare('
        SELECT COUNT(*)
        FROM student_evaluation_attempts
        WHERE student_number = ?
          AND token_hash = ?
          AND teacher_id = ?
          AND subject_id = ?
    ');
    $stmt->execute([$studentNumber, $tokenHash, $teacherId, $subjectId]);
    if ((int)$stmt->fetchColumn() > 0) {
        throw new ApiException('This student number has already evaluated this teacher and subject for the current evaluation link', 409, 'CONFLICT');
    }
}

function markEvaluationTokenActivity(PDO $pdo, string $token, string $studentNumber): void
{
    $stmt = $pdo->prepare('
        UPDATE evaluation_tokens
        SET used_ip = ?,
            used_user_agent = ?
        WHERE token_hash = ?
          AND used_at IS NULL
    ');
    $stmt->execute([
        $_SERVER['REMOTE_ADDR'] ?? '',
        substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
        hash('sha256', $token),
    ]);

    if ($stmt->rowCount() !== 1) {
        throw new ApiException('Evaluation token has already been used', 409, 'CONFLICT');
    }
}

function getTeacherSubjects(PDO $pdo, int $teacherId): array
{
    $departmentFilter = subjectDepartmentFilterSql('s');
    $stmt = $pdo->prepare("
        SELECT s.id, s.subject_name, s.subject_code
        FROM subjects s
        JOIN teacher_subjects ts ON s.id = ts.subject_id
        WHERE ts.teacher_id = ?
          AND {$departmentFilter}
    ");
    $stmt->execute([$teacherId]);
    return $stmt->fetchAll();
}

function getSubjectTeachers(PDO $pdo, int $subjectId): array
{
    $departmentFilter = teacherDepartmentFilterSql('t');
    $stmt = $pdo->prepare("
        SELECT t.id, t.name, t.email
        FROM teachers t
        JOIN teacher_subjects ts ON t.id = ts.teacher_id
        WHERE ts.subject_id = ?
          AND {$departmentFilter}
    ");
    $stmt->execute([$subjectId]);
    return $stmt->fetchAll();
}

function studentNumberDepartmentFilterSql(string $alias = ''): string
{
    $prefix = $alias !== '' ? "{$alias}." : '';
    return match (authenticatedAdminRole()) {
        'college_admin' => "{$prefix}department = 'college'",
        'shs_admin' => "{$prefix}department = 'shs'",
        default => "{$prefix}department IN ('college', 'shs')",
    };
}

function normalizeStudentNumberDepartment(array $params): string
{
    $role = authenticatedAdminRole();
    $requestedDepartment = strtolower(trim((string)($params['department'] ?? '')));

    if ($role === 'college_admin' && $requestedDepartment === 'shs') {
        throw new ApiException('College admin cannot add or update SHS student numbers', 403, 'FORBIDDEN');
    }
    if ($role === 'shs_admin' && $requestedDepartment === 'college') {
        throw new ApiException('SHS admin cannot add or update college student numbers', 403, 'FORBIDDEN');
    }

    if ($role === 'college_admin') {
        return 'college';
    }
    if ($role === 'shs_admin') {
        return 'shs';
    }

    $department = strtolower(trim((string)($params['department'] ?? 'college')));
    return in_array($department, ['college', 'shs'], true) ? $department : 'college';
}

function studentNumberRequiredLength(string $department): int
{
    return strtolower($department) === 'shs' ? 12 : 11;
}

function isValidStudentNumberForDepartment(string $studentNumber, string $department): bool
{
    $length = studentNumberRequiredLength($department);
    return preg_match('/^\d{' . $length . '}$/', $studentNumber) === 1;
}

function studentNumberLengthMessage(string $department): string
{
    return 'Student number must be exactly ' . studentNumberRequiredLength($department) . ' digits';
}

function validateStudentNumberValue(string $studentNumber, ?string $department = null): string
{
    $studentNumber = trim($studentNumber);
    if ($studentNumber === '') {
        throw new ApiException('Student number is required', 422, 'VALIDATION_ERROR');
    }
    $department = $department ?? normalizeStudentNumberDepartment([]);
    if (!isValidStudentNumberForDepartment($studentNumber, $department)) {
        throw new ApiException(studentNumberLengthMessage($department), 422, 'VALIDATION_ERROR');
    }
    return $studentNumber;
}

function normalizeStudentName(array $params, ?string $fallback = null): ?string
{
    $name = trim((string)($params['student_name'] ?? $fallback ?? ''));
    return $name === '' ? null : $name;
}

function normalizeStudentSection(array $params, ?string $fallback = null): ?string
{
    $section = trim((string)($params['section'] ?? $fallback ?? ''));
    return $section === '' ? null : $section;
}

function normalizeStudentTeacherIds(array $params): array
{
    $teacherIds = $params['teacher_ids'] ?? [];
    if (!is_array($teacherIds)) {
        return [];
    }

    return array_values(array_unique(array_filter(array_map('intval', $teacherIds), fn($id) => $id > 0)));
}

function normalizeStudentSubjectIds(array $params): array
{
    $subjectIds = $params['subject_ids'] ?? [];
    if (!is_array($subjectIds)) {
        return [];
    }

    return array_values(array_unique(array_filter(array_map('intval', $subjectIds), fn($id) => $id > 0)));
}

function normalizeStudentTeacherSubjectAssignments(array $params): array
{
    $rawAssignments = $params['teacher_subject_assignments'] ?? $params['assignments'] ?? [];
    if (!is_array($rawAssignments)) {
        return [];
    }

    $assignments = [];
    foreach ($rawAssignments as $assignment) {
        if (!is_array($assignment)) {
            continue;
        }

        $teacherId = (int)($assignment['teacher_id'] ?? 0);
        $subjectId = (int)($assignment['subject_id'] ?? 0);
        if ($teacherId > 0 && $subjectId > 0) {
            $assignments["{$teacherId}:{$subjectId}"] = [
                'teacher_id' => $teacherId,
                'subject_id' => $subjectId,
            ];
        }
    }

    return array_values($assignments);
}

function syncStudentAssignments(PDO $pdo, int $studentNumberId, array $teacherIds, array $subjectIds = [], array $teacherSubjectAssignments = []): void
{
    $pdo->prepare('DELETE FROM student_teacher_assignments WHERE student_number_id = ?')->execute([$studentNumberId]);
    $pdo->prepare('DELETE FROM student_subject_assignments WHERE student_number_id = ?')->execute([$studentNumberId]);

    $teacherIds = array_values(array_unique(array_filter(array_map('intval', $teacherIds), fn($id) => $id > 0)));
    $subjectIds = array_values(array_unique(array_filter(array_map('intval', $subjectIds), fn($id) => $id > 0)));
    if (!$teacherIds && !$subjectIds && !$teacherSubjectAssignments) {
        return;
    }

    $teacherFilter = teacherDepartmentFilterSql('t');
    $subjectFilter = subjectDepartmentFilterSql('s');
    $where = ["{$teacherFilter}", "{$subjectFilter}", 's.is_active = 1'];
    $params = [];

    if ($teacherSubjectAssignments) {
        $pairs = [];
        foreach ($teacherSubjectAssignments as $assignment) {
            $pairs[] = '(ts.teacher_id = ? AND ts.subject_id = ?)';
            $params[] = (int)$assignment['teacher_id'];
            $params[] = (int)$assignment['subject_id'];
        }
        $where[] = '(' . implode(' OR ', $pairs) . ')';
    } else {
        if ($teacherIds) {
            $where[] = 'ts.teacher_id IN (' . implode(',', array_fill(0, count($teacherIds), '?')) . ')';
            array_push($params, ...$teacherIds);
        }
        if ($subjectIds) {
            $where[] = 'ts.subject_id IN (' . implode(',', array_fill(0, count($subjectIds), '?')) . ')';
            array_push($params, ...$subjectIds);
        }
    }

    $stmt = $pdo->prepare("
        SELECT DISTINCT ts.teacher_id, ts.subject_id
        FROM teacher_subjects ts
        JOIN teachers t ON t.id = ts.teacher_id
        JOIN subjects s ON s.id = ts.subject_id
        WHERE " . implode(' AND ', $where) . "
    ");
    $stmt->execute($params);
    $allowedAssignments = $stmt->fetchAll();
    if (!$allowedAssignments) {
        return;
    }

    $assignedTeachers = [];
    $insertTeacher = $pdo->prepare('INSERT IGNORE INTO student_teacher_assignments (student_number_id, teacher_id) VALUES (?, ?)');
    $insertSubject = $pdo->prepare('INSERT IGNORE INTO student_subject_assignments (student_number_id, teacher_id, subject_id) VALUES (?, ?, ?)');
    foreach ($allowedAssignments as $assignment) {
        $teacherId = (int)$assignment['teacher_id'];
        $subjectId = (int)$assignment['subject_id'];
        if (!isset($assignedTeachers[$teacherId])) {
            $insertTeacher->execute([$studentNumberId, $teacherId]);
            $assignedTeachers[$teacherId] = true;
        }
        $insertSubject->execute([$studentNumberId, $teacherId, $subjectId]);
    }
}

function studentTeacherAssignments(PDO $pdo, array $studentIds): array
{
    $studentIds = array_values(array_unique(array_filter(array_map('intval', $studentIds), fn($id) => $id > 0)));
    if (!$studentIds) {
        return [];
    }

    $placeholders = implode(',', array_fill(0, count($studentIds), '?'));
    $filter = teacherDepartmentFilterSql('t');
    $stmt = $pdo->prepare("
        SELECT
            sta.student_number_id,
            t.id,
            t.name,
            t.department,
            s.id AS subject_id,
            s.subject_name,
            s.subject_code
        FROM student_teacher_assignments sta
        JOIN teachers t ON t.id = sta.teacher_id
        LEFT JOIN student_subject_assignments ssa
          ON ssa.student_number_id = sta.student_number_id
         AND ssa.teacher_id = sta.teacher_id
        LEFT JOIN subjects s ON s.id = ssa.subject_id
        WHERE sta.student_number_id IN ({$placeholders})
          AND {$filter}
        ORDER BY t.name, s.subject_name
    ");
    $stmt->execute($studentIds);

    $assignments = [];
    foreach ($stmt->fetchAll() as $row) {
        $studentId = (int)$row['student_number_id'];
        $teacherId = (int)$row['id'];
        if (!isset($assignments[$studentId][$teacherId])) {
            $assignments[$studentId][$teacherId] = [
                'id' => $teacherId,
                'name' => $row['name'],
                'department' => $row['department'],
                'subjects' => [],
            ];
        }
        if (!empty($row['subject_id'])) {
            $assignments[$studentId][$teacherId]['subjects'][] = [
                'id' => (int)$row['subject_id'],
                'subject_name' => $row['subject_name'],
                'subject_code' => $row['subject_code'],
            ];
        }
    }

    foreach ($assignments as $studentId => $teacherMap) {
        $assignments[$studentId] = array_values($teacherMap);
    }

    return $assignments;
}

function listStudentNumbers(PDO $pdo): array
{
    $filter = studentNumberDepartmentFilterSql('sn');
    $stmt = $pdo->query("
        SELECT sn.id, sn.student_number, sn.student_name, sn.section, sn.department, sn.created_at, sn.updated_at
        FROM student_numbers sn
        WHERE {$filter}
          AND sn.deleted_at IS NULL
        ORDER BY COALESCE(NULLIF(sn.section, ''), 'Unassigned Section'), sn.student_name IS NULL, sn.student_name, sn.student_number
    ");

    $students = $stmt->fetchAll();
    $assignments = studentTeacherAssignments($pdo, array_column($students, 'id'));
    foreach ($students as &$student) {
        $student['assigned_teachers'] = $assignments[(int)$student['id']] ?? [];
    }

    return ['student_numbers' => $students];
}

function getStudentNumber(PDO $pdo, int $id): array
{
    $filter = studentNumberDepartmentFilterSql('sn');
    $stmt = $pdo->prepare("
        SELECT sn.id, sn.student_number, sn.student_name, sn.section, sn.department, sn.created_at, sn.updated_at
        FROM student_numbers sn
        WHERE sn.id = ?
          AND {$filter}
          AND sn.deleted_at IS NULL
        LIMIT 1
    ");
    $stmt->execute([$id]);
    $studentNumber = $stmt->fetch();

    if (!$studentNumber) {
        throw new ApiException('Student number not found', 404, 'NOT_FOUND');
    }

    $studentNumber['assigned_teachers'] = studentTeacherAssignments($pdo, [(int)$studentNumber['id']])[(int)$studentNumber['id']] ?? [];

    return ['student_number' => $studentNumber];
}

function createStudentNumber(PDO $pdo, array $params): array
{
    $department = normalizeStudentNumberDepartment($params);
    $studentNumber = validateStudentNumberValue((string)($params['student_number'] ?? ''), $department);
    $studentName = normalizeStudentName($params);
    $section = normalizeStudentSection($params);
    $teacherIds = normalizeStudentTeacherIds($params);
    $subjectIds = normalizeStudentSubjectIds($params);
    $teacherSubjectAssignments = normalizeStudentTeacherSubjectAssignments($params);
    $admin = $GLOBALS['authenticated_admin'] ?? [];
    $adminId = is_array($admin) ? (int)($admin['id'] ?? 0) : 0;

    $stmt = $pdo->prepare('SELECT id FROM student_numbers WHERE student_number = ? AND deleted_at IS NULL LIMIT 1');
    $stmt->execute([$studentNumber]);
    if ($stmt->fetch()) {
        throw new ApiException('Student number already exists', 409, 'CONFLICT');
    }

    $stmt = $pdo->prepare('INSERT INTO student_numbers (student_number, student_name, section, department, created_by_admin_id) VALUES (?, ?, ?, ?, ?)');
    $stmt->execute([$studentNumber, $studentName, $section, $department, $adminId ?: null]);
    $id = (int)$pdo->lastInsertId();
    syncStudentAssignments($pdo, $id, $teacherIds, $subjectIds, $teacherSubjectAssignments);

    return getStudentNumber($pdo, $id);
}

function updateStudentNumber(PDO $pdo, int $id, array $params): array
{
    $existing = getStudentNumber($pdo, $id)['student_number'];
    $department = normalizeStudentNumberDepartment($params + ['department' => $existing['department']]);
    $studentNumber = validateStudentNumberValue((string)($params['student_number'] ?? $existing['student_number']), $department);
    $studentName = normalizeStudentName($params, $existing['student_name'] ?? null);
    $section = normalizeStudentSection($params, $existing['section'] ?? null);
    $updatesAssignments = array_key_exists('teacher_ids', $params)
        || array_key_exists('subject_ids', $params)
        || array_key_exists('teacher_subject_assignments', $params)
        || array_key_exists('assignments', $params);
    $teacherIds = normalizeStudentTeacherIds($params);
    $subjectIds = normalizeStudentSubjectIds($params);
    $teacherSubjectAssignments = normalizeStudentTeacherSubjectAssignments($params);

    $stmt = $pdo->prepare('SELECT id FROM student_numbers WHERE student_number = ? AND id <> ? AND deleted_at IS NULL LIMIT 1');
    $stmt->execute([$studentNumber, $id]);
    if ($stmt->fetch()) {
        throw new ApiException('Student number already exists', 409, 'CONFLICT');
    }

    $filter = studentNumberDepartmentFilterSql();
    $stmt = $pdo->prepare("UPDATE student_numbers SET student_number = ?, student_name = ?, section = ?, department = ? WHERE id = ? AND {$filter}");
    $stmt->execute([$studentNumber, $studentName, $section, $department, $id]);

    if ($updatesAssignments) {
        syncStudentAssignments($pdo, $id, $teacherIds, $subjectIds, $teacherSubjectAssignments);
    }

    return getStudentNumber($pdo, $id);
}

function deleteStudentNumber(PDO $pdo, int $id): array
{
    $filter = studentNumberDepartmentFilterSql();
    $stmt = $pdo->prepare("DELETE FROM student_numbers WHERE id = ? AND {$filter}");
    $stmt->execute([$id]);

    if ($stmt->rowCount() < 1) {
        throw new ApiException('Student number not found', 404, 'NOT_FOUND');
    }

    return ['message' => 'Student number deleted'];
}

function ensureExists(PDO $pdo, string $table, int $id, string $message): void
{
    $stmt = $pdo->prepare("SELECT id FROM `{$table}` WHERE id = ?");
    $stmt->execute([$id]);
    if (!$stmt->fetch()) {
        throw new ApiException($message, 404, 'NOT_FOUND');
    }
}

function intParam(array $params, string $name): int
{
    if (!isset($params[$name]) || !is_numeric($params[$name])) {
        throw new ApiException("Numeric {$name} is required", 400, 'VALIDATION_ERROR');
    }

    return (int)$params[$name];
}

function normalizeRatings(mixed $ratings): array
{
    if (!is_array($ratings)) {
        return [];
    }

    if (isset($ratings['rating']) && is_array($ratings['rating'])) {
        $ratings = $ratings['rating'];
    }

    $normalized = [];
    if (array_is_list($ratings)) {
        foreach ($ratings as $rating) {
            if (is_array($rating) && isset($rating['question_id'], $rating['value'])) {
                $normalized[(int)$rating['question_id']] = (int)$rating['value'];
            }
        }
        return $normalized;
    }

    foreach ($ratings as $questionId => $rating) {
        if (is_array($rating) && isset($rating['question_id'], $rating['value'])) {
            $normalized[(int)$rating['question_id']] = (int)$rating['value'];
        } elseif (is_numeric($questionId) && is_numeric($rating)) {
            $normalized[(int)$questionId] = (int)$rating;
        }
    }

    return $normalized;
}

function parseApiRequest(string $body, string $defaultFormat): array
{
    if ($defaultFormat === 'json' || isJsonBody($body)) {
        return parseJsonRequest($body);
    }

    return [...parseSoapRequest($body), $defaultFormat];
}

function parseJsonRequest(string $body): array
{
    $params = $_GET;
    if (trim($body) !== '') {
        $bodyParams = json_decode($body, true);
        if (!is_array($bodyParams)) {
            throw new ApiException('Invalid JSON request body', 400, 'VALIDATION_ERROR');
        }
        $params = array_merge($params, $bodyParams);
    }

    $operation = '';
    foreach (['operation', 'action', 'method'] as $key) {
        if (!empty($params[$key]) && is_string($params[$key])) {
            $operation = normalizeOperationName($params[$key]);
            unset($params[$key]);
            break;
        }
    }

    if ($operation === '') {
        $operation = inferOperationFromRequest($params);
    }

    if (!isset($params['id'])) {
        $id = idFromPath($_SERVER['REQUEST_URI'] ?? '');
        if ($id !== null) {
            $params['id'] = $id;
        }
    }

    return [$operation, $params, 'json'];
}

function inferOperationFromRequest(array $params): string
{
    $pathOperation = operationFromPath($_SERVER['REQUEST_URI'] ?? '', $_SERVER['REQUEST_METHOD'] ?? 'POST', $params);
    if ($pathOperation !== '') {
        return $pathOperation;
    }

    if (isset($params['username'], $params['password'])) {
        return 'Login';
    }

    $soapAction = trim((string)($_SERVER['HTTP_SOAPACTION'] ?? ''), "\"' ");
    if ($soapAction !== '') {
        return normalizeOperationName(basename($soapAction));
    }

    return 'GetHelp';
}

function operationFromPath(string $requestUri, string $method, array $params): string
{
    $path = trim((string)parse_url($requestUri, PHP_URL_PATH), '/');
    $path = preg_replace('#^webdev/api/?#', '', $path);
    $path = preg_replace('#^api/?#', '', $path);
    $path = preg_replace('#^index\.php/?#', '', $path);
    $segments = array_values(array_filter(explode('/', trim($path, '/'))));
    $resource = strtolower($segments[0] ?? '');
    $id = $segments[1] ?? ($params['id'] ?? null);
    $method = strtoupper($method);

    if ($resource === '' || $resource === 'index.php') {
        return '';
    }

    return match ($resource) {
        'login' => 'Login',
        'auth' => match (strtolower((string)($segments[1] ?? 'login'))) {
            'logout' => 'Logout',
            'refresh', 'token', 'refresh-token', 'refresh_token' => 'RefreshToken',
            default => 'Login',
        },
        'refresh', 'refresh-token', 'refresh_token' => 'RefreshToken',
        'logout' => 'Logout',
        'test' => 'TestConnection',
        'stats', 'statistics' => 'GetStats',
        'student-stats', 'student_stats', 'studentstats', 'students-stats', 'students_stats' => 'GetStudentStats',
        'teachers', 'users' => match ($method) {
            'POST' => 'CreateTeacher',
            'PUT', 'PATCH' => 'UpdateTeacher',
            'DELETE' => 'DeleteTeacher',
            default => $id ? 'GetTeacher' : 'ListTeachers',
        },
        'subjects', 'products' => match ($method) {
            'POST' => 'CreateSubject',
            'PUT', 'PATCH' => 'UpdateSubject',
            'DELETE' => 'DeleteSubject',
            default => $id ? 'GetSubject' : 'ListSubjects',
        },
        'question-parts', 'question_parts', 'question_part', 'questionparts' => match ($method) {
            'POST' => 'CreateQuestionPart',
            'PUT', 'PATCH' => 'UpdateQuestionPart',
            'DELETE' => 'DeleteQuestionPart',
            default => $id ? 'GetQuestionPart' : 'ListQuestionParts',
        },
        'questions', 'question' => match ($method) {
            'POST' => 'CreateQuestion',
            'PUT', 'PATCH' => 'UpdateQuestion',
            'DELETE' => 'DeleteQuestion',
            default => $id ? 'GetQuestion' : 'ListQuestions',
        },
        'student-numbers', 'student_numbers', 'studentnumbers', 'students' => match ($method) {
            'POST' => 'CreateStudentNumber',
            'PUT', 'PATCH' => 'UpdateStudentNumber',
            'DELETE' => 'DeleteStudentNumber',
            default => $id ? 'GetStudentNumber' : 'ListStudentNumbers',
        },
        'semesters' => $id ? 'GetSemester' : 'ListSemesters',
        'evaluations', 'orders' => match ($method) {
            'POST' => 'CreateEvaluation',
            default => $id ? 'GetEvaluation' : 'ListEvaluations',
        },
        default => normalizeOperationName($resource),
    };
}

function idFromPath(string $requestUri): ?int
{
    $path = trim((string)parse_url($requestUri, PHP_URL_PATH), '/');
    $path = preg_replace('#^webdev/api/?#', '', $path);
    $path = preg_replace('#^api/?#', '', $path);
    $path = preg_replace('#^index\.php/?#', '', $path);
    $segments = array_values(array_filter(explode('/', trim($path, '/'))));
    $id = $segments[1] ?? null;

    return is_numeric($id) ? (int)$id : null;
}

function normalizeOperationName(string $value): string
{
    $value = trim($value);
    if ($value === '') {
        return '';
    }

    $aliases = [
        'help' => 'GetHelp',
        'login' => 'Login',
        'auth/login' => 'Login',
        'logout' => 'Logout',
        'auth/logout' => 'Logout',
        'refresh' => 'RefreshToken',
        'refresh-token' => 'RefreshToken',
        'refresh_token' => 'RefreshToken',
        'auth/refresh' => 'RefreshToken',
        'auth/refresh-token' => 'RefreshToken',
        'auth/refresh_token' => 'RefreshToken',
        'test' => 'TestConnection',
        'stats' => 'GetStats',
        'statistics' => 'GetStats',
        'student_stats' => 'GetStudentStats',
        'student-stats' => 'GetStudentStats',
        'studentstats' => 'GetStudentStats',
        'students_stats' => 'GetStudentStats',
        'students-stats' => 'GetStudentStats',
        'teachers' => 'ListTeachers',
        'users' => 'ListTeachers',
        'products' => 'ListSubjects',
        'subjects' => 'ListSubjects',
        'question_parts' => 'ListQuestionParts',
        'question-parts' => 'ListQuestionParts',
        'questionparts' => 'ListQuestionParts',
        'questions' => 'ListQuestions',
        'students' => 'ListStudentNumbers',
        'student_numbers' => 'ListStudentNumbers',
        'student-numbers' => 'ListStudentNumbers',
        'studentnumbers' => 'ListStudentNumbers',
        'orders' => 'ListEvaluations',
    ];

    $key = strtolower(trim($value, '/'));
    if (isset($aliases[$key])) {
        return $aliases[$key];
    }

    return str_replace(' ', '', ucwords(str_replace(['-', '_', '/'], ' ', $value)));
}

function isJsonBody(string $body): bool
{
    $contentType = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? ''));
    $trimmed = ltrim($body);

    return str_contains($contentType, 'application/json')
        || str_contains($contentType, 'text/json')
        || str_starts_with($trimmed, '{')
        || str_starts_with($trimmed, '[');
}

function wantsJsonResponse(string $body): bool
{
    $accept = strtolower((string)($_SERVER['HTTP_ACCEPT'] ?? ''));
    $format = strtolower((string)($_GET['format'] ?? ''));

    return $format === 'json' || isJsonBody($body) || str_contains($accept, 'application/json');
}

function parseSoapRequest(string $xml): array
{
    if (trim($xml) === '') {
        throw new ApiException('Empty SOAP request body', 400, 'VALIDATION_ERROR');
    }

    $previous = libxml_use_internal_errors(true);
    $document = new DOMDocument();
    $loaded = $document->loadXML($xml);
    libxml_use_internal_errors($previous);

    if (!$loaded) {
        throw new ApiException('Invalid SOAP XML', 400, 'VALIDATION_ERROR');
    }

    $xpath = new DOMXPath($document);
    $body = $xpath->query('//*[local-name()="Body"]')->item(0);
    if (!$body) {
        throw new ApiException('SOAP Body is required', 400, 'VALIDATION_ERROR');
    }

    $operationNode = null;
    foreach ($body->childNodes as $child) {
        if ($child instanceof DOMElement) {
            $operationNode = $child;
            break;
        }
    }

    if (!$operationNode) {
        throw new ApiException('SOAP operation is required', 400, 'VALIDATION_ERROR');
    }

    $params = xmlElementToArray($operationNode);
    return [$operationNode->localName, is_array($params) ? $params : []];
}

function xmlElementToArray(DOMElement $element): array|string
{
    $children = [];
    foreach ($element->childNodes as $child) {
        if ($child instanceof DOMElement) {
            $value = xmlElementToArray($child);
            $name = $child->localName;

            if (isset($children[$name])) {
                if (!is_array($children[$name]) || !array_is_list($children[$name])) {
                    $children[$name] = [$children[$name]];
                }
                $children[$name][] = $value;
            } else {
                $children[$name] = $value;
            }
        }
    }

    if ($children) {
        return $children;
    }

    return trim($element->textContent);
}

function jsonResponse(string $operation, array $data): void
{
    http_response_code(200);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode([
        'success' => true,
        'operation' => $operation,
        'data' => $data,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
}

function jsonFault(string $message, int $statusCode, string $errorKey = 'ERROR'): void
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode([
        'success' => false,
        'error_key' => $errorKey,
        'error' => $message,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
}

function soapResponse(string $operation, array $data): void
{
    http_response_code(200);
    header('Content-Type: text/xml; charset=UTF-8');

    $responseName = $operation . 'Response';
    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    echo '<soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/" xmlns:tns="http://localhost/webdev/api">' . "\n";
    echo "  <soap:Body>\n";
    echo "    <tns:{$responseName}>\n";
    echo arrayToXml($data, 3);
    echo "    </tns:{$responseName}>\n";
    echo "  </soap:Body>\n";
    echo '</soap:Envelope>';
    exit;
}

function soapFault(string $code, string $message, int $statusCode = 500): void
{
    http_response_code($statusCode);
    header('Content-Type: text/xml; charset=UTF-8');

    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    echo '<soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/">' . "\n";
    echo "  <soap:Body>\n";
    echo "    <soap:Fault>\n";
    echo "      <faultcode>soap:{$code}</faultcode>\n";
    echo '      <faultstring>' . htmlspecialchars($message, ENT_XML1, 'UTF-8') . "</faultstring>\n";
    echo "    </soap:Fault>\n";
    echo "  </soap:Body>\n";
    echo '</soap:Envelope>';
    exit;
}

function arrayToXml(array $data, int $level = 0): string
{
    $xml = '';
    $indent = str_repeat('  ', $level);

    foreach ($data as $key => $value) {
        $tag = is_numeric($key) ? 'item' : preg_replace('/[^a-zA-Z0-9_-]/', '_', (string)$key);

        if (is_array($value)) {
            $xml .= "{$indent}<{$tag}>\n";
            $xml .= arrayToXml($value, $level + 1);
            $xml .= "{$indent}</{$tag}>\n";
        } else {
            $xml .= "{$indent}<{$tag}>" . htmlspecialchars((string)$value, ENT_XML1, 'UTF-8') . "</{$tag}>\n";
        }
    }

    return $xml;
}

function outputWsdl(): void
{
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $path = strtok($_SERVER['REQUEST_URI'] ?? '/webdev/api/index.php', '?');
    $endpoint = htmlspecialchars("{$scheme}://{$host}{$path}", ENT_XML1, 'UTF-8');
    $operations = [
        'GetHelp',
        'Login',
        'Logout',
        'RefreshToken',
        'TestConnection',
        'GetStats',
        'GetStudentStats',
        'ListTeachers',
        'GetTeacher',
        'CreateTeacher',
        'UpdateTeacher',
        'DeleteTeacher',
        'ListSubjects',
        'GetSubject',
        'CreateSubject',
        'UpdateSubject',
        'DeleteSubject',
        'ListQuestionParts',
        'GetQuestionPart',
        'CreateQuestionPart',
        'UpdateQuestionPart',
        'DeleteQuestionPart',
        'ListQuestions',
        'GetQuestion',
        'CreateQuestion',
        'UpdateQuestion',
        'DeleteQuestion',
        'ListSemesters',
        'GetSemester',
        'ListStudentNumbers',
        'GetStudentNumber',
        'CreateStudentNumber',
        'UpdateStudentNumber',
        'DeleteStudentNumber',
        'ListEvaluations',
        'GetEvaluation',
        'CreateEvaluation',
    ];

    header('Content-Type: text/xml; charset=UTF-8');
    echo "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";
    echo "<definitions xmlns=\"http://schemas.xmlsoap.org/wsdl/\" xmlns:soap=\"http://schemas.xmlsoap.org/wsdl/soap/\" xmlns:tns=\"http://localhost/webdev/api\" xmlns:xsd=\"http://www.w3.org/2001/XMLSchema\" targetNamespace=\"http://localhost/webdev/api\">\n";
    echo "  <types>\n";
    echo "    <xsd:schema targetNamespace=\"http://localhost/webdev/api\">\n";
    foreach ($operations as $operation) {
        echo "      <xsd:element name=\"{$operation}\" type=\"xsd:anyType\"/>\n";
        echo "      <xsd:element name=\"{$operation}Response\" type=\"xsd:anyType\"/>\n";
    }
    echo "    </xsd:schema>\n";
    echo "  </types>\n";
    foreach ($operations as $operation) {
        echo "  <message name=\"{$operation}Request\"><part name=\"parameters\" element=\"tns:{$operation}\"/></message>\n";
        echo "  <message name=\"{$operation}Response\"><part name=\"parameters\" element=\"tns:{$operation}Response\"/></message>\n";
    }
    echo "  <portType name=\"TeacherEvaluationSoapPortType\">\n";
    foreach ($operations as $operation) {
        echo "    <operation name=\"{$operation}\">\n";
        echo "      <input message=\"tns:{$operation}Request\"/>\n";
        echo "      <output message=\"tns:{$operation}Response\"/>\n";
        echo "    </operation>\n";
    }
    echo "  </portType>\n";
    echo "  <binding name=\"TeacherEvaluationSoapBinding\" type=\"tns:TeacherEvaluationSoapPortType\">\n";
    echo "    <soap:binding style=\"document\" transport=\"http://schemas.xmlsoap.org/soap/http\"/>\n";
    foreach ($operations as $operation) {
        echo "    <operation name=\"{$operation}\">\n";
        echo "      <soap:operation soapAction=\"http://localhost/webdev/api/{$operation}\"/>\n";
        echo "      <input><soap:body use=\"literal\"/></input>\n";
        echo "      <output><soap:body use=\"literal\"/></output>\n";
        echo "    </operation>\n";
    }
    echo "  </binding>\n";
    echo "  <service name=\"TeacherEvaluationSoapService\">\n";
    echo "    <documentation>Teacher Evaluation SOAP API. Send SOAP 1.1 envelopes with operations such as ListTeachers, GetTeacher, CreateEvaluation, and GetStats.</documentation>\n";
    echo "    <port name=\"TeacherEvaluationSoapPort\" binding=\"tns:TeacherEvaluationSoapBinding\">\n";
    echo "      <soap:address location=\"{$endpoint}\"/>\n";
    echo "    </port>\n";
    echo "  </service>\n";
    echo "</definitions>";
    exit;
}
