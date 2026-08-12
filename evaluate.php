<?php
require_once 'config.php';

$success = $error = $student_number_error = $student_profile_message = $student_profile_error = '';
$evaluator_name = '';
ensureSemestersSchoolYear($conn);
$should_run_schema_checks = $_SERVER['REQUEST_METHOD'] !== 'POST' && !isset($_GET['success']);
if ($should_run_schema_checks) {
    ensureEvaluationTokensTable($conn);
    ensureStudentNumbersTable($conn);
    ensureStudentTeacherAssignmentsTable($conn);
    ensureStudentSubjectAssignmentsTable($conn);
    ensureStudentEvaluationAttemptsTable($conn);
    ensureEvaluationPerformanceIndexes($conn);
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    ensureEvaluationTokensTable($conn);
    ensureStudentEvaluationAttemptsTable($conn);
}

// Get department filter from URL
$department_filter = isset($_GET['department']) ? $_GET['department'] : '';
$evaluation_token = trim((string)($_POST['evaluation_token'] ?? $_GET['token'] ?? ''));
$evaluation_token_data = null;
$token_locks_selection = false;
$needs_student_number_modal = false;
$token_hash = $evaluation_token !== '' ? hash('sha256', $evaluation_token) : '';
$verified_student_number = '';
$verified_student = null;
$is_success_page = isset($_GET['success']);
$post_action = $_POST['action'] ?? '';
$is_final_evaluation_submit = $_SERVER['REQUEST_METHOD'] === 'POST' && !in_array($post_action, ['set_student_number', 'update_student_profile'], true);

// Get current active semester
$active_semester_result = $conn->query("SELECT semester_number, academic_year FROM semesters WHERE is_active = 1 LIMIT 1");
$active_semester_row = ($active_semester_result && $active_semester_result->num_rows > 0) ? $active_semester_result->fetch_assoc() : null;
$active_semester = $active_semester_row ? (int)$active_semester_row['semester_number'] : 1;
$active_school_year = trim((string)($active_semester_row['academic_year'] ?? '')) ?: defaultAcademicYear();

// Get the semester ID for the active semester
$semester_id_result = $conn->query("SELECT id FROM semesters WHERE semester_number = '$active_semester'");
$active_semester_id = ($semester_id_result && $semester_id_result->num_rows > 0) ? $semester_id_result->fetch_assoc()['id'] : 1;

$teacher_subjects = [];
$teachers = [];
$parts = null;
$questions_by_part = [];
$total_parts = 1;

if (!$is_final_evaluation_submit && !$is_success_page) {
    loadEvaluationFormData($conn, $department_filter, $active_semester_id, $teachers, $teacher_subjects, $parts, $questions_by_part, $total_parts);
}

if ($evaluation_token === '' && !isset($_GET['success'])) {
    $error = 'A valid one-time evaluation link is required.';
} elseif ($evaluation_token !== '' && !$is_success_page) {
    $stmt = $conn->prepare("
        SELECT et.*, t.name AS teacher_name, t.department AS teacher_department,
               s.subject_name, s.subject_code
        FROM evaluation_tokens et
        LEFT JOIN teachers t ON t.id = et.teacher_id
        LEFT JOIN subjects s ON s.id = et.subject_id
        WHERE et.token_hash = ?
        LIMIT 1
    ");
    $stmt->bind_param('s', $token_hash);
    $stmt->execute();
    $token_result = $stmt->get_result();
    $evaluation_token_data = $token_result ? $token_result->fetch_assoc() : null;

    if (!$evaluation_token_data) {
        $error = 'This evaluation link is invalid.';
    } else {
        $department_filter = (string)$evaluation_token_data['department'];
        if (!empty($evaluation_token_data['academic_year']) && preg_match('/^\d{4}-\d{4}$/', (string)$evaluation_token_data['academic_year'])) {
            $active_school_year = (string)$evaluation_token_data['academic_year'];
        }
    }

    if (!$error && !empty($evaluation_token_data['used_at'])) {
        $error = 'This evaluation link has already been closed.';
    } elseif (!$error && strtotime((string)$evaluation_token_data['opens_at']) > time()) {
        $error = 'This evaluation link is not open yet. Please come back after ' . date('F j, Y g:i A', strtotime((string)$evaluation_token_data['opens_at'])) . '.';
    } elseif (!$error && strtotime((string)$evaluation_token_data['expires_at']) < time()) {
        $error = 'This evaluation link is already closed.';
    } elseif (!$error) {
        $needs_student_number_modal = true;
        $token_locks_selection = !empty($evaluation_token_data['teacher_id']) && !empty($evaluation_token_data['subject_id']);
        if ($is_final_evaluation_submit) {
            // Final submits do not need teacher/subject list hydration.
        } elseif ($token_locks_selection) {
            $teachers = [[
                'id' => (int)$evaluation_token_data['teacher_id'],
                'name' => $evaluation_token_data['teacher_name'],
                'department' => $evaluation_token_data['teacher_department'],
            ]];
            $teacher_subjects = [
                (int)$evaluation_token_data['teacher_id'] => [[
                    'id' => (int)$evaluation_token_data['subject_id'],
                    'subject_name' => $evaluation_token_data['subject_name'],
                    'subject_code' => $evaluation_token_data['subject_code'],
                    'semester_number' => $active_semester,
                ]],
            ];
        } else {
            $teachers = array_values(array_filter($teachers, function ($teacher) use ($department_filter) {
                $department = strtolower((string)($teacher['department'] ?? ''));
                if ($department_filter === 'shs') {
                    return str_contains($department, 'senior high') || str_contains($department, 'shs');
                }
                if ($department_filter === 'college') {
                    return str_contains($department, 'college') && !str_contains($department, 'senior high') && !str_contains($department, 'shs');
                }

                return true;
            }));
        }
    }
}

if (
    !$error
    && $evaluation_token_data
    && !$is_final_evaluation_submit
    && ($_POST['action'] ?? '') !== 'set_student_number'
    && ($_POST['action'] ?? '') !== 'update_student_profile'
    && ($_POST['action'] ?? '') !== 'logout_student'
    && !empty($_SESSION['student_eval'][$token_hash])
) {
    $session_student_number = (string)$_SESSION['student_eval'][$token_hash];
    $student_department = (string)($evaluation_token_data['department'] ?? 'college');
    $session_student = findActiveStudent($conn, $session_student_number, $student_department);
    if ($session_student) {
        $verified_student_number = $session_student_number;
        $verified_student = $session_student;
        $evaluation_token_data['student_number'] = $session_student_number;
        filterTeachersForStudentAssignments($conn, $teachers, $teacher_subjects, (int)$session_student['id'], $session_student_number, $active_school_year);
        $needs_student_number_modal = false;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'logout_student') {
    unset($_SESSION['student_eval'][$token_hash]);
    $verified_student_number = '';
    $verified_student = null;
    $needs_student_number_modal = !$error && $evaluation_token_data;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'set_student_number') {
    if (!$evaluation_token_data || $error !== '') {
        $error = $error ?: 'A valid unused evaluation link is required.';
    } else {
        $submitted_student_number = trim((string)($_POST['student_number'] ?? ''));
        $submitted_student_password = (string)($_POST['student_password'] ?? '');

        if ($submitted_student_number === '') {
            $student_number_error = 'Student number is required.';
        } elseif ($submitted_student_password === '') {
            $student_number_error = 'Password is required.';
        } else {
            $student_department = (string)($evaluation_token_data['department'] ?? 'college');
            if (!isValidStudentNumberForDepartment($submitted_student_number, $student_department)) {
                $student_number_error = studentNumberLengthMessage($student_department);
            } else {
            $valid_student = $conn->prepare('SELECT id, student_number, student_name, section, password_hash, profile_picture FROM student_numbers WHERE student_number = ? AND department = ? AND deleted_at IS NULL LIMIT 1');
            $valid_student->bind_param('ss', $submitted_student_number, $student_department);
            $valid_student->execute();
            $student_row = $valid_student->get_result()->fetch_assoc();
            if (!$student_row) {
                $student_number_error = 'This student number is not registered for this department.';
            } elseif (!verifyStudentPassword($conn, $student_row, $submitted_student_password)) {
                $student_number_error = 'Student number or password is incorrect.';
            } else {
            $verified_student_number = $submitted_student_number;
            $verified_student = $student_row;
            $_SESSION['student_eval'][$token_hash] = $submitted_student_number;
            $evaluation_token_data['student_number'] = $submitted_student_number;
            filterTeachersForStudentAssignments($conn, $teachers, $teacher_subjects, (int)$student_row['id'], $submitted_student_number, $active_school_year);
            $needs_student_number_modal = false;
            }
            }
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_student_profile') {
    if (!$evaluation_token_data || $error !== '') {
        $error = $error ?: 'A valid unused evaluation link is required.';
    } else {
        $submitted_student_number = trim((string)($_POST['student_number'] ?? ''));
        $student_department = (string)($evaluation_token_data['department'] ?? 'college');
        $student = findActiveStudent($conn, $submitted_student_number, $student_department);

        if (!$student) {
            $student_profile_error = 'Please sign in again before updating your profile.';
            $needs_student_number_modal = true;
        } elseif (($_SESSION['student_eval'][$token_hash] ?? '') !== $submitted_student_number) {
            $student_profile_error = 'Please sign in again before updating your profile.';
            $needs_student_number_modal = true;
        } else {
            $verified_student_number = $submitted_student_number;
            $verified_student = $student;
            $_SESSION['student_eval'][$token_hash] = $submitted_student_number;
            $needs_student_number_modal = false;

            try {
                updateStudentProfile($conn, (int)$student['id'], $_POST, $_FILES);
                $student_profile_message = 'Profile updated successfully.';
                $verified_student = findActiveStudent($conn, $submitted_student_number, $student_department);
            } catch (Exception $e) {
                $student_profile_error = $e->getMessage();
            }

            filterTeachersForStudentAssignments($conn, $teachers, $teacher_subjects, (int)$student['id'], $submitted_student_number, $active_school_year);
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (in_array(($_POST['action'] ?? ''), ['set_student_number', 'update_student_profile', 'logout_student'], true)) {
        // Student number setup errors are rendered by the page below.
    } elseif (!$evaluation_token_data || $error !== '') {
        $error = $error ?: 'A valid unused evaluation link is required.';
    } elseif (trim((string)($_POST['student_number'] ?? '')) === '') {
        $error = 'Please enter your student number before starting the evaluation.';
    } else {
    $teacher_id = $token_locks_selection ? (int)$evaluation_token_data['teacher_id'] : (int)($_POST['teacher_id'] ?? 0);
    $subject_id = $token_locks_selection ? (int)$evaluation_token_data['subject_id'] : (int)($_POST['subject_id'] ?? 0);
    if ($teacher_id <= 0 || $subject_id <= 0) {
        $error = 'Please select a teacher and subject.';
    } elseif ($token_locks_selection && ((int)($_POST['teacher_id'] ?? 0) !== $teacher_id || (int)($_POST['subject_id'] ?? 0) !== $subject_id)) {
        $error = 'This evaluation link does not match the selected teacher and subject.';
    } else {
    $department = strtolower((string)($evaluation_token_data['department'] ?? 'college'));
    $student_number = trim((string)($_POST['student_number'] ?? ''));
    $evaluator_name = trim((string)($_POST['evaluator_name'] ?? ''));
    $evaluator_email = (string)($_POST['evaluator_email'] ?? '');
    $comments = (string)($_POST['comments'] ?? '');
    
    $conn->begin_transaction();
    try {
        if ($student_number !== '') {
            $student_department = (string)($evaluation_token_data['department'] ?? 'college');
            if (!isValidStudentNumberForDepartment($student_number, $student_department)) {
                throw new Exception(studentNumberLengthMessage($student_department));
            }

            $valid_student = $conn->prepare('SELECT id FROM student_numbers WHERE student_number = ? AND department = ? AND deleted_at IS NULL LIMIT 1');
            $valid_student->bind_param('ss', $student_number, $student_department);
            $valid_student->execute();
            $student_row = $valid_student->get_result()->fetch_assoc();
            if (!$student_row) {
                throw new Exception('This student number is not registered for this department.');
            }
            if (($_SESSION['student_eval'][$token_hash] ?? '') !== $student_number) {
                throw new Exception('Please sign in again before submitting this evaluation.');
            }

            ensureStudentCanSubmitSelection($conn, (int)$student_row['id'], $teacher_id, $subject_id);
        }

        $student_number_value = $student_number !== '' ? $student_number : null;
        $insert_evaluation = $conn->prepare('
            INSERT INTO evaluations
                (teacher_id, subject_id, evaluator_name, evaluator_email, comments, department, student_number, academic_year)
            VALUES
                (?, ?, ?, ?, ?, ?, ?, ?)
        ');
        $insert_evaluation->bind_param(
            'iissssss',
            $teacher_id,
            $subject_id,
            $evaluator_name,
            $evaluator_email,
            $comments,
            $department,
            $student_number_value,
            $active_school_year
        );
        $insert_evaluation->execute();
        $evaluation_id = $conn->insert_id;

        if ($student_number !== '') {
            $attempt_check = $conn->prepare('
                SELECT id
                FROM student_evaluation_attempts
                WHERE student_number = ?
                  AND academic_year = ?
                  AND teacher_id = ?
                  AND subject_id = ?
                LIMIT 1
            ');
            $attempt_check->bind_param('ssii', $student_number, $active_school_year, $teacher_id, $subject_id);
            $attempt_check->execute();
            if ($attempt_check->get_result()->fetch_assoc()) {
                throw new Exception('This student number has already evaluated this teacher and subject for this school year.');
            }

            $track_attempt = $conn->prepare('
                INSERT INTO student_evaluation_attempts (student_number, token_hash, academic_year, teacher_id, subject_id, department, evaluation_id)
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ');
            $track_attempt->bind_param('sssiisi', $student_number, $token_hash, $active_school_year, $teacher_id, $subject_id, $department, $evaluation_id);
            if (!$track_attempt->execute()) {
                throw new Exception('This student number has already evaluated this teacher and subject for this school year.');
            }
        }
        
        $answer_rows = [];
        foreach ($_POST['rating'] as $qid => $rating) {
            $answer_rows[] = '(' . (int)$evaluation_id . ', ' . (int)$qid . ', ' . (int)$rating . ')';
        }
        if ($answer_rows) {
            $conn->query('INSERT INTO answers (evaluation_id, question_id, rating) VALUES ' . implode(',', $answer_rows));
        }

        $conn->commit();

        renderFastEvaluationSuccess($evaluator_name, $evaluation_token);
    } catch (Exception $e) {
        $conn->rollback();
        $error = 'Error: ' . $e->getMessage();
    }
    }
    }
}

if ($is_final_evaluation_submit && $error !== '') {
    loadEvaluationFormData($conn, $department_filter, $active_semester_id, $teachers, $teacher_subjects, $parts, $questions_by_part, $total_parts);
}

if (isset($_GET['success']) && isset($_SESSION['evaluation_success'])) {
    $success = true;
    $evaluator_name = $_SESSION['evaluator_name'] ?? '';
    unset($_SESSION['evaluation_success'], $_SESSION['evaluator_name']);
}

if ($department_filter !== 'shs') {
    $department_filter = 'college';
}

function loadEvaluationFormData(
    mysqli $conn,
    string $departmentFilter,
    int $activeSemesterId,
    array &$teachers,
    array &$teacherSubjects,
    ?mysqli_result &$parts,
    array &$questionsByPart,
    int &$totalParts
): void {
    $teacherQuery = "
        SELECT
            t.*,
            s.id AS subject_id,
            s.subject_name,
            s.subject_code,
            s.semester_id,
            sem.semester_number
        FROM teachers t
        INNER JOIN teacher_subjects ts ON t.id = ts.teacher_id
        INNER JOIN subjects s ON s.id = ts.subject_id
        LEFT JOIN semesters sem ON s.semester_id = sem.id
        WHERE s.is_active = 1
          AND s.semester_id = ?
    ";
    $types = 'i';
    $params = [$activeSemesterId];
    if ($departmentFilter === 'college') {
        $teacherQuery .= " AND (t.department LIKE ? OR t.department = ?)";
        $types .= 'ss';
        $params[] = '%College%';
        $params[] = 'College';
    } elseif ($departmentFilter === 'shs') {
        $teacherQuery .= " AND (t.department LIKE ? OR t.department = ? OR t.department = ? OR t.department LIKE ?)";
        $types .= 'ssss';
        $params[] = '%Senior High%';
        $params[] = 'Senior High School';
        $params[] = 'SHS';
        $params[] = '%SHS%';
    }
    $teacherQuery .= " ORDER BY t.name, s.subject_name";

    $teachersStmt = $conn->prepare($teacherQuery);
    $teachersStmt->bind_param($types, ...$params);
    $teachersStmt->execute();
    $teachersResult = $teachersStmt->get_result();
    $teacherSubjects = [];
    $teachers = [];

    if ($teachersResult && $teachersResult->num_rows > 0) {
        while ($row = $teachersResult->fetch_assoc()) {
            $teacherId = (int)$row['id'];
            if (!isset($teacherSubjects[$teacherId])) {
                $teacher = $row;
                unset(
                    $teacher['subject_id'],
                    $teacher['subject_name'],
                    $teacher['subject_code'],
                    $teacher['semester_id'],
                    $teacher['semester_number']
                );
                $teacherSubjects[$teacherId] = [];
                $teachers[] = $teacher;
            }
            $teacherSubjects[$teacherId][] = [
                'id' => (int)$row['subject_id'],
                'subject_name' => $row['subject_name'],
                'subject_code' => $row['subject_code'],
                'semester_id' => $row['semester_id'],
                'semester_number' => $row['semester_number'],
            ];
        }
    }

    $parts = $conn->query("SELECT * FROM question_parts ORDER BY part_order");
    $questionsByPart = [];
    if ($parts) {
        while ($part = $parts->fetch_assoc()) {
            $q = $conn->query("SELECT * FROM questions WHERE part_id = {$part['id']} AND is_active = 1 ORDER BY question_order");
            $questionsByPart[$part['id']] = [];
            while ($row = $q->fetch_assoc()) {
                $questionsByPart[$part['id']][] = $row;
            }
        }
        $totalParts = $parts->num_rows + 1;
    } else {
        $totalParts = 1;
    }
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

function backfillEvaluationAcademicYears(mysqli $conn): void
{
    $evaluations = $conn->query("
        SELECT id, evaluation_date
        FROM evaluations
        WHERE academic_year IS NULL OR academic_year = ''
    ");
    if (!$evaluations) {
        return;
    }

    $update = $conn->prepare('UPDATE evaluations SET academic_year = ? WHERE id = ?');
    while ($evaluation = $evaluations->fetch_assoc()) {
        $academicYear = schoolYearFromDate((string)($evaluation['evaluation_date'] ?? 'now'));
        $id = (int)$evaluation['id'];
        $update->bind_param('si', $academicYear, $id);
        $update->execute();
    }
}

function backfillAttemptAcademicYears(mysqli $conn): void
{
    $attempts = $conn->query("
        SELECT sea.id, COALESCE(e.academic_year, '') AS evaluation_year, COALESCE(e.evaluation_date, sea.created_at) AS attempt_date
        FROM student_evaluation_attempts sea
        LEFT JOIN evaluations e ON e.id = sea.evaluation_id
        WHERE sea.academic_year IS NULL OR sea.academic_year = ''
    ");
    if (!$attempts) {
        return;
    }

    $update = $conn->prepare('UPDATE student_evaluation_attempts SET academic_year = ? WHERE id = ?');
    while ($attempt = $attempts->fetch_assoc()) {
        $academicYear = (string)($attempt['evaluation_year'] ?? '');
        if (!preg_match('/^\d{4}-\d{4}$/', $academicYear)) {
            $academicYear = schoolYearFromDate((string)($attempt['attempt_date'] ?? 'now'));
        }
        $id = (int)$attempt['id'];
        $update->bind_param('si', $academicYear, $id);
        $update->execute();
    }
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

function ensureEvaluationTokensTable(mysqli $conn): void
{
    $conn->query("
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
    ");

    addColumnIfMissing($conn, 'evaluation_tokens', 'student_number', "VARCHAR(50) NULL DEFAULT NULL AFTER subject_id");
    addColumnIfMissing($conn, 'evaluation_tokens', 'academic_year', "VARCHAR(20) NULL DEFAULT NULL AFTER department");
    addColumnIfMissing($conn, 'evaluation_tokens', 'opens_at', "DATETIME NULL DEFAULT NULL AFTER department");
    backfillTokenAcademicYears($conn);
    $conn->query("UPDATE evaluation_tokens SET opens_at = created_at WHERE opens_at IS NULL");
    $conn->query("ALTER TABLE evaluation_tokens MODIFY teacher_id INT NULL DEFAULT NULL");
    $conn->query("ALTER TABLE evaluation_tokens MODIFY subject_id INT NULL DEFAULT NULL");
    $conn->query("ALTER TABLE evaluation_tokens MODIFY opens_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP");
    addColumnIfMissing($conn, 'evaluations', 'student_number', "VARCHAR(50) NULL DEFAULT NULL AFTER evaluator_email");
    addColumnIfMissing($conn, 'evaluations', 'academic_year', "VARCHAR(20) NULL DEFAULT NULL AFTER department");
    backfillEvaluationAcademicYears($conn);
}

function ensureStudentNumbersTable(mysqli $conn): void
{
    $conn->query("
        CREATE TABLE IF NOT EXISTS student_numbers (
            id INT AUTO_INCREMENT PRIMARY KEY,
            student_number VARCHAR(50) NOT NULL UNIQUE,
            student_name VARCHAR(255) NULL DEFAULT NULL,
            department VARCHAR(50) NOT NULL DEFAULT 'college',
            created_by_admin_id INT NULL DEFAULT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_student_number (student_number),
            INDEX idx_department (department)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
    ");
    addColumnIfMissing($conn, 'student_numbers', 'student_name', "VARCHAR(255) NULL DEFAULT NULL AFTER student_number");
    addColumnIfMissing($conn, 'student_numbers', 'section', "VARCHAR(100) NULL DEFAULT NULL AFTER student_name");
    addColumnIfMissing($conn, 'student_numbers', 'password_hash', "VARCHAR(255) NULL DEFAULT NULL AFTER department");
    addColumnIfMissing($conn, 'student_numbers', 'profile_picture', "VARCHAR(255) NULL DEFAULT NULL AFTER password_hash");
    addColumnIfMissing($conn, 'student_numbers', 'deleted_at', "DATETIME NULL DEFAULT NULL AFTER updated_at");
    addColumnIfMissing($conn, 'student_numbers', 'deleted_by_admin_id', "INT NULL DEFAULT NULL AFTER deleted_at");
    addIndexIfMissing($conn, 'student_numbers', 'idx_student_lookup_active', '(student_number, department, deleted_at)');
    $conn->query("DELETE FROM student_numbers WHERE deleted_at IS NOT NULL AND deleted_at < DATE_SUB(NOW(), INTERVAL 30 DAY)");
}

function findActiveStudent(mysqli $conn, string $studentNumber, string $department): ?array
{
    if ($studentNumber === '') {
        return null;
    }

    $stmt = $conn->prepare('SELECT id, student_number, student_name, section, department, password_hash, profile_picture FROM student_numbers WHERE student_number = ? AND department = ? AND deleted_at IS NULL LIMIT 1');
    $stmt->bind_param('ss', $studentNumber, $department);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();

    return $row ?: null;
}

function verifyStudentPassword(mysqli $conn, array $student, string $password): bool
{
    $hash = (string)($student['password_hash'] ?? '');
    if ($hash !== '' && password_verify($password, $hash)) {
        return true;
    }

    if ($hash === '' && hash_equals('123', $password)) {
        $newHash = password_hash($password, PASSWORD_DEFAULT);
        $studentId = (int)$student['id'];
        $stmt = $conn->prepare('UPDATE student_numbers SET password_hash = ? WHERE id = ?');
        $stmt->bind_param('si', $newHash, $studentId);
        $stmt->execute();
        return true;
    }

    return false;
}

function updateStudentProfile(mysqli $conn, int $studentId, array $post, array $files): void
{
    $updates = [];
    $types = '';
    $values = [];

    $newPassword = (string)($post['new_password'] ?? '');
    $confirmPassword = (string)($post['confirm_password'] ?? '');
    if ($newPassword !== '' || $confirmPassword !== '') {
        $currentPassword = (string)($post['current_password'] ?? '');
        if ($currentPassword === '') {
            throw new Exception('Current password is required to change your password.');
        }

        $studentStmt = $conn->prepare('SELECT id, password_hash FROM student_numbers WHERE id = ? LIMIT 1');
        $studentStmt->bind_param('i', $studentId);
        $studentStmt->execute();
        $student = $studentStmt->get_result()->fetch_assoc();
        if (!$student || !verifyStudentPassword($conn, $student, $currentPassword)) {
            throw new Exception('Current password is incorrect.');
        }

        if (strlen($newPassword) < 6) {
            throw new Exception('Password must be at least 6 characters long.');
        }
        if ($newPassword !== $confirmPassword) {
            throw new Exception('New passwords do not match.');
        }

        $updates[] = 'password_hash = ?';
        $types .= 's';
        $values[] = password_hash($newPassword, PASSWORD_DEFAULT);
    }

    if (!empty($files['profile_picture']['name'])) {
        if (($files['profile_picture']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new Exception('Unable to upload profile picture.');
        }

        $allowed = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
        ];
        $mime = mime_content_type($files['profile_picture']['tmp_name']);
        if (!isset($allowed[$mime])) {
            throw new Exception('Profile picture must be JPG, PNG, GIF, or WebP.');
        }

        $uploadDir = __DIR__ . DIRECTORY_SEPARATOR . 'uploads';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0775, true);
        }

        $filename = 'student_' . $studentId . '_' . bin2hex(random_bytes(8)) . '.' . $allowed[$mime];
        $destination = $uploadDir . DIRECTORY_SEPARATOR . $filename;
        if (!move_uploaded_file($files['profile_picture']['tmp_name'], $destination)) {
            throw new Exception('Unable to save profile picture.');
        }

        $updates[] = 'profile_picture = ?';
        $types .= 's';
        $values[] = $filename;
    }

    if (!$updates) {
        throw new Exception('Choose a new password or profile picture to update.');
    }

    $types .= 'i';
    $values[] = $studentId;
    $stmt = $conn->prepare('UPDATE student_numbers SET ' . implode(', ', $updates) . ' WHERE id = ?');
    $stmt->bind_param($types, ...$values);
    $stmt->execute();
}

function ensureStudentTeacherAssignmentsTable(mysqli $conn): void
{
    $conn->query("
        CREATE TABLE IF NOT EXISTS student_teacher_assignments (
            student_number_id INT NOT NULL,
            teacher_id INT NOT NULL,
            assigned_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (student_number_id, teacher_id),
            INDEX idx_teacher_id (teacher_id),
            CONSTRAINT student_teacher_assignments_student_fk FOREIGN KEY (student_number_id) REFERENCES student_numbers(id) ON DELETE CASCADE,
            CONSTRAINT student_teacher_assignments_teacher_fk FOREIGN KEY (teacher_id) REFERENCES teachers(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
    ");
}

function ensureStudentSubjectAssignmentsTable(mysqli $conn): void
{
    $conn->query("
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
    ");
}

function getAssignedTeacherIds(mysqli $conn, int $studentNumberId): array
{
    $assigned = [];
    $result = $conn->query("SELECT teacher_id FROM student_teacher_assignments WHERE student_number_id = {$studentNumberId}");
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $assigned[] = (int)$row['teacher_id'];
        }
    }

    return $assigned;
}

function getAssignedSubjectIds(mysqli $conn, int $studentNumberId): array
{
    $assigned = [];
    $result = $conn->query("SELECT subject_id FROM student_subject_assignments WHERE student_number_id = {$studentNumberId}");
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $assigned[] = (int)$row['subject_id'];
        }
    }

    return $assigned;
}

function filterTeachersForStudentAssignments(mysqli $conn, array &$teachers, array &$teacherSubjects, int $studentNumberId, string $studentNumber, string $schoolYear): void
{
    $assigned = getAssignedTeacherIds($conn, $studentNumberId);
    $assignedSubjects = getAssignedSubjectIds($conn, $studentNumberId);
    if (!$assigned && !$assignedSubjects) {
        $teachers = [];
        $teacherSubjects = [];
        return;
    }

    $allowed = array_flip($assigned);
    $allowedSubjects = array_flip($assignedSubjects);

    foreach ($teacherSubjects as $teacherId => $subjects) {
        if ($assigned && !isset($allowed[(int)$teacherId])) {
            unset($teacherSubjects[$teacherId]);
            continue;
        }

        if ($assignedSubjects) {
            $teacherSubjects[$teacherId] = array_values(array_filter($subjects, fn($subject) => isset($allowedSubjects[(int)$subject['id']])));
            if (!$teacherSubjects[$teacherId]) {
                unset($teacherSubjects[$teacherId]);
            }
        }
    }

    $visibleTeachers = array_flip(array_map('intval', array_keys($teacherSubjects)));
    $teachers = array_values(array_filter($teachers, fn($teacher) => isset($visibleTeachers[(int)$teacher['id']])));

    removeAlreadyEvaluatedTeachers($conn, $teachers, $teacherSubjects, $studentNumber, $schoolYear);
}

function removeAlreadyEvaluatedTeachers(mysqli $conn, array &$teachers, array &$teacherSubjects, string $studentNumber, string $schoolYear): void
{
    $evaluatedSubjectsByTeacher = [];
    $stmt = $conn->prepare('
        SELECT teacher_id, subject_id
        FROM student_evaluation_attempts
        WHERE student_number = ?
          AND academic_year = ?
    ');
    $stmt->bind_param('ss', $studentNumber, $schoolYear);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        if (!empty($row['subject_id'])) {
            $evaluatedSubjectsByTeacher[(int)$row['teacher_id']][(int)$row['subject_id']] = true;
        }
    }

    if (!$evaluatedSubjectsByTeacher) {
        return;
    }

    foreach ($teacherSubjects as $teacherId => &$subjects) {
        foreach ($subjects as &$subject) {
            $subject['evaluated'] = isset($evaluatedSubjectsByTeacher[(int)$teacherId][(int)$subject['id']]);
        }
    }
    unset($subjects, $subject);
}

function ensureStudentCanSubmitSelection(mysqli $conn, int $studentNumberId, int $teacherId, int $subjectId): void
{
    $check = $conn->prepare('
        SELECT
            EXISTS (
                SELECT 1
                FROM student_teacher_assignments
                WHERE student_number_id = ? AND teacher_id = ?
            ) AS teacher_allowed,
            EXISTS (
                SELECT 1
                FROM student_subject_assignments
                WHERE student_number_id = ? AND teacher_id = ? AND subject_id = ?
            ) AS subject_allowed
    ');
    $check->bind_param('iiiii', $studentNumberId, $teacherId, $studentNumberId, $teacherId, $subjectId);
    $check->execute();
    $row = $check->get_result()->fetch_assoc();

    if (empty($row['teacher_allowed'])) {
        throw new Exception('This teacher is not assigned to your student profile.');
    }
    if (empty($row['subject_allowed'])) {
        throw new Exception('This subject is not assigned to your student profile.');
    }
}

function ensureStudentEvaluationAttemptsTable(mysqli $conn): void
{
    $conn->query("
        CREATE TABLE IF NOT EXISTS student_evaluation_attempts (
            id INT AUTO_INCREMENT PRIMARY KEY,
            student_number VARCHAR(50) NOT NULL,
            token_hash CHAR(64) NULL DEFAULT NULL,
            teacher_id INT NOT NULL,
            subject_id INT NULL DEFAULT NULL,
            department VARCHAR(50) NOT NULL DEFAULT 'college',
            evaluation_id INT NULL DEFAULT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            academic_year VARCHAR(20) NULL DEFAULT NULL,
            UNIQUE KEY uniq_year_student_teacher_subject (academic_year, student_number, teacher_id, subject_id),
            INDEX idx_student_number (student_number),
            INDEX idx_token_hash (token_hash),
            INDEX idx_teacher_id (teacher_id),
            INDEX idx_subject_id (subject_id),
            INDEX idx_department (department)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
    ");

    addColumnIfMissing($conn, 'student_evaluation_attempts', 'token_hash', "CHAR(64) NULL DEFAULT NULL AFTER student_number");
    addColumnIfMissing($conn, 'student_evaluation_attempts', 'academic_year', "VARCHAR(20) NULL DEFAULT NULL AFTER token_hash");
    addColumnIfMissing($conn, 'student_evaluation_attempts', 'subject_id', "INT NULL DEFAULT NULL AFTER teacher_id");
    $conn->query("
        UPDATE student_evaluation_attempts sea
        INNER JOIN evaluations e ON e.id = sea.evaluation_id
        SET sea.subject_id = e.subject_id
        WHERE sea.subject_id IS NULL
    ");
    backfillAttemptAcademicYears($conn);
    removeDuplicateSchoolYearAttempts($conn);
    dropIndexIfExists($conn, 'student_evaluation_attempts', 'uniq_student_teacher');
    dropIndexIfExists($conn, 'student_evaluation_attempts', 'uniq_token_student_teacher');
    dropIndexIfExists($conn, 'student_evaluation_attempts', 'uniq_token_student_teacher_subject');
    addUniqueIndexIfMissing($conn, 'student_evaluation_attempts', 'uniq_year_student_teacher_subject', '(academic_year, student_number, teacher_id, subject_id)');
    addIndexIfMissing($conn, 'student_evaluation_attempts', 'idx_token_hash', '(token_hash)');
    addIndexIfMissing($conn, 'student_evaluation_attempts', 'idx_student_year_lookup', '(student_number, academic_year)');
    dropIndexIfExists($conn, 'student_evaluation_attempts', 'idx_eval_attempt_insert');
    addIndexIfMissing($conn, 'student_evaluation_attempts', 'idx_eval_attempt_insert', '(student_number, academic_year, teacher_id, subject_id)');
    addIndexIfMissing($conn, 'student_evaluation_attempts', 'idx_subject_id', '(subject_id)');
}

function removeDuplicateSchoolYearAttempts(mysqli $conn): void
{
    $conn->query("
        DELETE sea
        FROM student_evaluation_attempts sea
        INNER JOIN (
            SELECT
                MIN(id) AS keep_id,
                academic_year,
                student_number,
                teacher_id,
                subject_id
            FROM student_evaluation_attempts
            WHERE academic_year IS NOT NULL
              AND academic_year <> ''
              AND subject_id IS NOT NULL
            GROUP BY academic_year, student_number, teacher_id, subject_id
            HAVING COUNT(*) > 1
        ) duplicates ON duplicates.academic_year = sea.academic_year
            AND duplicates.student_number = sea.student_number
            AND duplicates.teacher_id = sea.teacher_id
            AND duplicates.subject_id = sea.subject_id
            AND sea.id <> duplicates.keep_id
    ");
}

function ensureEvaluationPerformanceIndexes(mysqli $conn): void
{
    addIndexIfMissing($conn, 'questions', 'idx_part_active_order', '(part_id, is_active, question_order)');
    addIndexIfMissing($conn, 'question_parts', 'idx_part_order', '(part_order)');
    addIndexIfMissing($conn, 'subjects', 'idx_active_semester_name', '(is_active, semester_id, subject_name)');
    addIndexIfMissing($conn, 'evaluations', 'idx_eval_student_token_flow', '(student_number, teacher_id, subject_id)');
    addIndexIfMissing($conn, 'evaluations', 'idx_eval_academic_year', '(academic_year)');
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
    return 'Student number must be exactly ' . studentNumberRequiredLength($department) . ' digits.';
}

function dropIndexIfExists(mysqli $conn, string $table, string $index): void
{
    if (indexExists($conn, $table, $index)) {
        $safeTable = $conn->real_escape_string($table);
        $safeIndex = $conn->real_escape_string($index);
        $conn->query("ALTER TABLE `{$safeTable}` DROP INDEX `{$safeIndex}`");
    }
}

function addUniqueIndexIfMissing(mysqli $conn, string $table, string $index, string $columns): void
{
    if (!indexExists($conn, $table, $index)) {
        $safeTable = $conn->real_escape_string($table);
        $safeIndex = $conn->real_escape_string($index);
        $conn->query("ALTER TABLE `{$safeTable}` ADD UNIQUE KEY `{$safeIndex}` {$columns}");
    }
}

function addIndexIfMissing(mysqli $conn, string $table, string $index, string $columns): void
{
    if (!indexExists($conn, $table, $index)) {
        $safeTable = $conn->real_escape_string($table);
        $safeIndex = $conn->real_escape_string($index);
        $conn->query("ALTER TABLE `{$safeTable}` ADD INDEX `{$safeIndex}` {$columns}");
    }
}

function indexExists(mysqli $conn, string $table, string $index): bool
{
    $safeTable = $conn->real_escape_string($table);
    $safeIndex = $conn->real_escape_string($index);
    $result = $conn->query("SHOW INDEX FROM `{$safeTable}` WHERE Key_name = '{$safeIndex}'");
    return $result && $result->num_rows > 0;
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

function renderFastEvaluationSuccess(string $evaluatorName, string $evaluationToken): void
{
    $safeName = trim($evaluatorName) !== '' ? ' ' . htmlspecialchars($evaluatorName, ENT_QUOTES, 'UTF-8') : '';
    $nextUrl = $evaluationToken !== '' ? 'index.php?token=' . urlencode($evaluationToken) : 'index.php';
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Evaluation Submitted</title>
    <style>
        body {
            align-items: center;
            background: #f4f6f8;
            color: #1f2937;
            display: flex;
            font-family: Arial, sans-serif;
            justify-content: center;
            margin: 0;
            min-height: 100vh;
        }
        .card {
            background: #fff;
            border-radius: 8px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.12);
            max-width: 640px;
            padding: 48px;
            text-align: center;
            width: calc(100% - 32px);
        }
        .icon {
            align-items: center;
            background: #198754;
            border-radius: 50%;
            color: #fff;
            display: inline-flex;
            font-size: 24px;
            font-weight: 700;
            height: 72px;
            justify-content: center;
            width: 72px;
        }
        h2 { margin: 18px 0 8px; }
        p { color: #4b5563; font-size: 18px; margin-bottom: 24px; }
        .btn {
            background: #1F24AD;
            border-radius: 6px;
            color: #fff;
            display: inline-block;
            font-weight: 700;
            padding: 12px 20px;
            text-decoration: none;
        }
    </style>
</head>
<body>
    <div class="card">
        <div class="icon">OK</div>
        <h2>Thank You<?= $safeName ?>!</h2>
        <p>Your evaluation has been submitted successfully.</p>
        <?php if ($evaluationToken !== ''): ?>
            <a href="<?= htmlspecialchars($nextUrl, ENT_QUOTES, 'UTF-8') ?>" class="btn">Evaluate Another Teacher</a>
        <?php endif; ?>
    </div>
</body>
</html>
    <?php
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=yes">
    <title>Evaluate Teachers - <?php echo ucfirst($department_filter) ?: 'All'; ?> Department</title>
    <link rel="icon" type="image/x-icon" href="images/logo.png">
    <link rel="icon" type="image/png" sizes="32x32" href="images/logo.png">
    <link rel="icon" type="image/png" sizes="16x16" href="images/logo.png">
    <link rel="apple-touch-icon" href="images/logo.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.8.1/font/bootstrap-icons.css">
    <style>
        :root {
            --bg-color: #ffffff;
            --text-color: #212529;
            --card-bg: #ffffff;
            --card-header-bg: #404040;
            --border-color: #dee2e6;
            --input-bg: #ffffff;
            --input-text: #212529;
            --list-group-bg: #ffffff;
            --list-group-hover: #f8f9fa;
            --progress-bg: #e9ecef;
            --rating-hover: #f8f9fa;
            --shadow-color: rgba(0,0,0,0.1);
        }

        [data-theme="dark"] {
            --bg-color: #1a1a1a;
            --text-color: #f8f9fa;
            --card-bg: #2d2d2d;
            --card-header-bg: #404040;
            --border-color: #404040;
            --input-bg: #404040;
            --input-text: #f8f9fa;
            --list-group-bg: #2d2d2d;
            --list-group-hover: #404040;
            --progress-bg: #404040;
            --rating-hover: #404040;
            --shadow-color: rgba(0,0,0,0.3);
        }

        body {
            background-color: var(--bg-color);
            color: var(--text-color);
            transition: background-color 0.3s ease, color 0.3s ease;
            overflow-x: hidden;
            font-size: 16px;
        }

        /* Department Banner */
        .dept-banner {
            background: linear-gradient(135deg, <?php echo $department_filter == 'college' ? '#1F24AD' : ($department_filter == 'shs' ? '#EC1F27' : '#6c757d'); ?> 0%, <?php echo $department_filter == 'college' ? '#151980' : ($department_filter == 'shs' ? '#a0181e' : '#495057'); ?> 100%);
            color: white;
            padding: 15px 20px;
            border-radius: 10px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .dept-banner h5 {
            margin: 0;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .dept-banner i {
            font-size: 1.5rem;
        }

        .change-dept-btn {
            text-align: center;
            background: rgba(255,255,255,0.2);
            color: white;
            border: 1px solid rgba(255,255,255,0.3);
            padding: 5px 15px;
            border-radius: 20px;
            text-decoration: none;
            font-size: 0.9rem;
            transition: all 0.3s ease;
        }

        .change-dept-btn:hover {
            background: rgba(255,255,255,0.3);
            color: white;
        }

        /* Mobile-first responsive adjustments */
        @media (max-width: 768px) {
            body {
                font-size: 14px;
            }
            
            .container {
                padding-left: 10px;
                padding-right: 10px;
            }
            
            h4 {
                font-size: 1.2rem;
            }
            
            h5 {
                font-size: 1.1rem;
            }
            
            .card-header h5 {
                font-size: 1rem;
            }
            
            .card-header small {
                font-size: 0.8rem;
            }

            .dept-banner {
                padding: 10px 15px;
            }

            .dept-banner h5 {
                font-size: 1rem;
            }

            .change-dept-btn {
                padding: 3px 10px;
                font-size: 0.8rem;
            }
        }

        /* Navigation bar responsive */
        .navbar {
            padding: 8px 16px;
        }
        
        .navbar-brand {
            font-size: 1rem;
        }
        
        .navbar-brand img {
            height: 30px;
        }
        
        @media (min-width: 768px) {
            .navbar-brand {
                font-size: 1.25rem;
            }
            
            .navbar-brand img {
                height: 40px;
            }
        }

        /* Part indicator - sticky on desktop, normal on mobile */
        .part-indicator { 
            position: sticky; 
            top: 20px; 
            z-index: 100; 
        }
        
        @media (max-width: 768px) {
            .part-indicator {
                position: relative;
                top: 0;
                margin-bottom: 20px;
            }
        }

        .part-card { 
            border-left: 4px solid #1F24AD; 
            margin-bottom: 20px;
            background-color: var(--card-bg);
            color: var(--text-color);
            border-color: var(--border-color);
        }

        /* Rating options - Clean circle design */
        .rating-option { 
            text-align: center; 
            padding: 5px; 
            border-radius: 8px; 
            transition: all 0.2s ease;
            cursor: pointer;
        }

        @media (max-width: 480px) {
            .rating-option {
                padding: 3px;
            }
        }

        .rating-option:hover { 
            background-color: var(--rating-hover);
            transform: translateY(-2px);
        }

        .rating-option input { 
            display: none; 
        }

        .rating-option label {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 5px;
            cursor: pointer;
        }

        /* Circle style - blank by default */
        .rating-option .circle {
            width: 45px;
            height: 45px;
            border-radius: 50%;
            background-color: transparent;
            border: 2px solid #6c757d;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.3s ease;
            font-weight: bold;
            font-size: 1.2rem;
            color: #6c757d;
        }

        @media (max-width: 768px) {
            .rating-option .circle {
                width: 35px;
                height: 35px;
                font-size: 1rem;
            }
        }

        @media (max-width: 480px) {
            .rating-option .circle {
                width: 30px;
                height: 30px;
                font-size: 0.9rem;
            }
        }

        /* Hover effect - subtle border glow */
        .rating-option:hover .circle {
            border-color: #1F24AD;
            transform: scale(1.05);
        }

        /* Selected circle - fills with color */
        .rating-option input:checked + label .circle {
            background-color: #1F24AD;
            border-color: #1F24AD;
            color: white;
            transform: scale(1.1);
            transition: all 0.2s cubic-bezier(0.34, 1.2, 0.64, 1);
        }

        /* Different colors for different ratings when selected */
        .rating-option input:checked + label .circle[data-rating="1"] {
            background-color: #dc3545;
            border-color: #dc3545;
        }

        .rating-option input:checked + label .circle[data-rating="2"] {
            background-color: #ffc107;
            border-color: #ffc107;
            color: #212529;
        }

        .rating-option input:checked + label .circle[data-rating="3"] {
            background-color: #17a2b8;
            border-color: #17a2b8;
        }

        .rating-option input:checked + label .circle[data-rating="4"] {
            background-color: #007bff;
            border-color: #007bff;
        }

        .rating-option input:checked + label .circle[data-rating="5"] {
            background-color: #28a745;
            border-color: #28a745;
        }

        /* Rating text */
        .rating-option .rating-text {
            font-size: 0.7rem;
            color: var(--text-color);
            opacity: 0.7;
            transition: opacity 0.2s ease;
        }

        .rating-option input:checked + label .rating-text {
            opacity: 1;
            font-weight: bold;
        }

        .part-progress { height: 5px; }
        
        .part-indicator .card {
            background-color: var(--card-bg);
            border-color: var(--border-color);
        }

        .part-indicator .list-group-item {
            background-color: var(--list-group-bg);
            color: var(--text-color);
            border-color: var(--border-color);
            padding: 8px 12px;
        }
        
        @media (max-width: 768px) {
            .part-indicator .list-group-item {
                padding: 6px 10px;
                font-size: 0.85rem;
            }
        }

        .part-indicator .list-group-item:hover {
            background-color: var(--list-group-hover);
        }

        .comments-section { 
            padding: 20px; 
            border-radius: 10px;
            color: var(--text-color: #212529);
            border: solid 1px var(--border-color);
        }
        
        @media (max-width: 768px) {
            .comments-section { 
                padding: 15px; 
            }
        }

        .comments-section textarea {
            border: none;
            border-radius: 8px;
            color: var(--text-color);
            font-size: 14px;
            border: solid 1px var(--border-color);
        }
        
        @media (max-width: 768px) {
            .comments-section textarea {
                font-size: 13px;
            }
        }

        .comments-section textarea:focus {
            box-shadow: 0 0 0 3px rgba(255,255,255,0.3);
        }
        
        .comment-part-header {
            color: var(--text-color);
        }
        
        @media (max-width: 768px) {
            .comment-part-header h5 {
                font-size: 1rem;
            }
        }

        .required-field::after {
            content: " *";
            color: red;
            font-weight: bold;
        }

        /* Cards */
        .card {
            background-color: var(--card-bg);
            border-color: var(--border-color);
            color: var(--text-color);
        }

        .card-header {
            background-color: var(--card-bg);
            color: var(--text-color);
            border-bottom-color: var(--border-color);
            padding: 12px 16px;
        }
        
        @media (max-width: 768px) {
            .card-header {
                padding: 8px 12px;
            }
        }

        .card-header.bg-secondary {
            background-color: #6c757d !important;
            color: white;
        }

        .card-header.bg-secondary small {
            color: rgba(255,255,255,0.9) !important;
        }

        .card.bg-light {
            background-color: var(--card-bg) !important;
        }

        .card-body {
            padding: 16px;
        }
        
        @media (max-width: 768px) {
            .card-body {
                padding: 12px;
            }
        }

        /* Forms */
        .form-control, .form-select {
            background-color: var(--input-bg);
            color: var(--input-text);
            border-color: var(--border-color);
            font-size: 14px;
            padding: 8px 12px;
        }
        
        @media (max-width: 768px) {
            .form-control, .form-select {
                font-size: 13px;
                padding: 6px 10px;
            }
        }
        .form-select:disabled {
            background-color: var(--input-bg);
        }

        .form-control:focus, .form-select:focus {
            background-color: var(--input-bg);
            color: var(--input-text);
            border-color: #1F24AD;
            box-shadow: 0 0 0 0.25rem rgba(31,36,173,0.25);
        }

        .form-control::placeholder {
            color: #6c757d;
            opacity: 0.7;
        }

        .form-label {
            color: var(--text-color);
            margin-bottom: 4px;
            font-size: 14px;
        }

        #studentProfileModal .modal-content {
            background: var(--card-bg);
            border-color: var(--border-color);
            color: var(--text-color);
        }

        #studentProfileModal .modal-body,
        #studentProfileModal .modal-footer {
            background: var(--card-bg);
            border-color: var(--border-color);
        }

        #studentProfileModal .form-label,
        #studentProfileModal .fw-bold {
            color: var(--text-color);
        }

        #studentProfileModal .text-muted {
            color: var(--text-color) !important;
            opacity: 0.68;
        }

        #studentProfileModal .form-control {
            background-color: var(--input-bg);
            border-color: var(--border-color);
            color: var(--input-text);
        }

        #studentProfileModal .form-control::placeholder {
            color: var(--text-color);
            opacity: 0.45;
        }

        #studentProfileModal input[type="file"].form-control::file-selector-button {
            background: #f8f9fa;
            border: 0;
            border-right: 1px solid var(--border-color);
            color: #212529;
            margin: -8px 12px -8px -12px;
            padding: 8px 12px;
        }

        [data-theme="dark"] #studentProfileModal .modal-content,
        [data-theme="dark"] #studentProfileModal .modal-body,
        [data-theme="dark"] #studentProfileModal .modal-footer {
            background: #2d2d2d;
            color: #f8f9fa;
        }

        [data-theme="dark"] #studentProfileModal input[type="file"].form-control::file-selector-button {
            background: #343a40;
            border-right-color: #555;
            color: #f8f9fa;
        }

        .password-checker {
            font-size: 0.82rem;
            margin-top: -8px;
        }

        .password-checker .check-item {
            align-items: center;
            color: var(--text-color);
            display: flex;
            gap: 6px;
            opacity: 0.7;
        }

        .password-checker .check-item.is-valid {
            color: #198754;
            opacity: 1;
        }

        .password-checker .check-item.is-invalid {
            color: #dc3545;
            opacity: 1;
        }

        [data-theme="dark"] .password-checker .check-item.is-valid {
            color: #75d19a;
        }

        [data-theme="dark"] .password-checker .check-item.is-invalid {
            color: #ff8a98;
        }
        
        @media (max-width: 768px) {
            .form-label {
                font-size: 13px;
            }
        }

        /* Progress */
        .progress {
            background-color: var(--progress-bg);
            height: 8px;
        }
        
        @media (max-width: 768px) {
            .progress {
                height: 6px;
            }
        }

        /* Alerts */
        .alert {
            padding: 12px 16px;
            font-size: 14px;
        }
        
        @media (max-width: 768px) {
            .alert {
                padding: 8px 12px;
                font-size: 13px;
            }
        }

        .alert-danger {
            background-color: #f8d7da;
            color: #721c24;
            border-color: #f5c6cb;
        }

        .alert-success {
            background-color: #d4edda;
            color: #155724;
            border-color: #c3e6cb;
        }

        /* Text colors */
        .text-muted {
            color: var(--text-color) !important;
            opacity: 0.75;
        }

        /* Borders */
        .border-bottom {
            border-bottom-color: var(--border-color) !important;
        }

        /* List group */
        .list-group-item {
            background-color: var(--list-group-bg);
            color: var(--text-color);
            border-color: var(--border-color);
        }

        .list-group-item-action:hover {
            background-color: var(--list-group-hover);
            color: var(--text-color);
        }

        /* Shadow */
        .shadow {
            box-shadow: 0 0.5rem 1rem var(--shadow-color) !important;
        }

        /* Dark mode toggle button - responsive */
        .theme-toggle {
            position: fixed;
            top: 20px;
            right: 15px;
            z-index: 1000;
            width: 45px;
            height: 45px;
            border-radius: 50%;
            background-color: #1F24AD;
            color: white;
            border: none;
            box-shadow: 0 2px 10px rgba(0,0,0,0.3);
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.3s ease;
        }
        
        @media (min-width: 768px) {
            .theme-toggle {
                width: 50px;
                height: 50px;
                bottom: 20px;
                right: 20px;
            }
        }

        .theme-toggle:hover {
            transform: scale(1.1);
            background-color: #EC1F27;
        }

        .theme-toggle i {
            font-size: 1.3rem;
        }
        
        @media (min-width: 768px) {
            .theme-toggle i {
                font-size: 1.5rem;
            }
        }

        /* Navbar stays the same */
        .navbar {
            transition: background-color 0.3s ease;
        }

        /* Rating badges in dark mode */
        [data-theme="dark"] .badge.bg-primary {
            background-color: #4d6ef5 !important;
        }

        [data-theme="dark"] .badge.bg-success {
            background-color: #2e7d32 !important;
        }

        [data-theme="dark"] .badge.bg-info {
            background-color: #1a5f7a !important;
        }

        [data-theme="dark"] .badge.bg-warning {
            background-color: #b76e1c !important;
            color: #fff !important;
        }

        [data-theme="dark"] .badge.bg-danger {
            background-color: #a1302a !important;
        }

        [data-theme="dark"] .badge.bg-secondary {
            background-color: #4a4a4a !important;
        }

        /* Select options in dark mode */
        [data-theme="dark"] select option {
            background-color: #2d2d2d;
            color: #f8f9fa;
        }

        /* Table responsive */
        .table-responsive {
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
        }

        /* Success page responsive */
        .success-icon {
            font-size: 3rem;
        }
        
        @media (min-width: 768px) {
            .success-icon {
                font-size: 5rem;
            }
        }
        
        .success-card {
            padding: 20px !important;
        }
        
        @media (min-width: 768px) {
            .success-card {
                padding: 40px !important;
            }
        }

        /* Question text responsive */
        .fw-bold {
            font-size: 15px;
        }
        
        @media (max-width: 768px) {
            .fw-bold {
                font-size: 14px;
            }
        }
        
        /* Badge adjustments */
        .badge {
            font-size: 0.75rem;
        }
        
        @media (max-width: 768px) {
            .badge {
                font-size: 0.7rem;
            }
        }
        
        /* Row spacing */
        .row {
            margin-left: -8px;
            margin-right: -8px;
        }
        
        .col-md-2, .col-4 {
            padding-left: 8px;
            padding-right: 8px;
        }
        
        @media (max-width: 480px) {
            .col-4 {
                padding-left: 4px;
                padding-right: 4px;
            }
        }
        
        /* Progress part list */
        .part-link .badge {
            font-size: 0.65rem;
        }
        
        .part-link strong {
            font-size: 0.85rem;
        }
        
        @media (max-width: 768px) {
            .part-link strong {
                font-size: 0.8rem;
            }
        }
        
        /* Touch-friendly buttons */
        .btn {
            touch-action: manipulation;
            -webkit-tap-highlight-color: transparent;
        }
        
        /* Improve tap targets on mobile */
        @media (max-width: 768px) {
            .btn-sm {
                padding: 0.4rem 0.6rem;
                font-size: 0.75rem;
            }
            
            .rating-option {
                cursor: pointer;
            }
            
            select, input, button {
                font-size: 16px !important; /* Prevents zoom on iOS */
            }
        }

        /* No teachers message */
        .no-teachers {
            text-align: center;
            padding: 40px;
            color: #999;
            font-style: italic;
        }
        .no-teachers i {
            font-size: 48px;
            color: #ddd;
            margin-bottom: 10px;
        }

        .student-profile-button {
            align-items: center;
            border: 1px solid rgba(255,255,255,0.45);
            border-radius: 50%;
            color: #fff;
            display: inline-flex;
            height: 40px;
            justify-content: center;
            padding: 0;
            text-decoration: none;
            width: 40px;
        }

        .student-profile-button:hover {
            background: rgba(255,255,255,0.12);
            color: #fff;
        }

        .student-avatar {
            border: 2px solid rgba(255,255,255,0.7);
            border-radius: 50%;
            height: 36px;
            object-fit: cover;
            width: 36px;
        }

        .student-profile-name {
            color: #fff;
            font-weight: 600;
            max-width: 220px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .student-profile-menu {
            background: var(--card-bg);
            border: 1px solid var(--border-color);
            border-radius: 8px;
            box-shadow: 0 12px 28px var(--shadow-color);
            min-width: 170px;
            overflow: hidden;
            padding: 6px;
        }

        .student-profile-menu .dropdown-item {
            align-items: center;
            border-radius: 6px;
            color: var(--text-color);
            display: flex;
            gap: 8px;
            padding: 10px 12px;
        }

        .student-profile-menu .dropdown-item:hover,
        .student-profile-menu .dropdown-item:focus {
            background: rgba(31, 36, 173, 0.12);
            color: #1F24AD;
        }

        .student-profile-menu .dropdown-divider {
            border-top-color: var(--border-color);
            margin: 6px 0;
        }

        [data-theme="dark"] .student-profile-menu {
            background: #242424;
            border-color: #4a4a4a;
            box-shadow: 0 14px 30px rgba(0, 0, 0, 0.45);
        }

        [data-theme="dark"] .student-profile-menu .dropdown-item {
            color: #f8f9fa;
        }

        [data-theme="dark"] .student-profile-menu .dropdown-item:hover,
        [data-theme="dark"] .student-profile-menu .dropdown-item:focus {
            background: rgba(255, 255, 255, 0.1);
            color: #ffffff;
        }

        .selection-card {
            background: var(--card-bg);
            border: 1px solid var(--border-color);
            border-radius: 8px;
            color: var(--text-color);
            cursor: pointer;
            min-height: 128px;
            padding: 18px;
            text-align: left;
            transition: border-color 0.2s ease, box-shadow 0.2s ease, transform 0.2s ease;
            width: 100%;
        }

        .selection-card:hover {
            border-color: #1F24AD;
            box-shadow: 0 8px 22px var(--shadow-color);
            transform: translateY(-2px);
        }

        .selection-card.is-selected {
            border-color: #1F24AD;
            box-shadow: 0 0 0 3px rgba(31,36,173,0.16);
        }

        .selection-card.is-evaluated {
            cursor: not-allowed;
            opacity: 0.62;
        }

        .selection-card.is-evaluated:hover {
            border-color: var(--border-color);
            box-shadow: none;
            transform: none;
        }
    </style>
</head>
<body>
    <!-- Dark Mode Toggle Button -->
    <button class="theme-toggle" onclick="toggleDarkMode()" id="themeToggle" aria-label="Toggle dark mode">
        <i class="bi bi-moon-stars"></i>
    </button>

    <nav class="navbar navbar-dark" style="background-color: #1F24AD;">
        <div class="container d-flex align-items-center justify-content-between gap-3">
            <a class="navbar-brand d-flex align-items-center" href="index.php">
                <img src="images/logo.png" alt="ACLC Logo" height="40" class="me-2">
                <span class="fw-bold fs-5" style="font-family: Montserrat, sans-serif;">ACLC Teacher Evaluation</span>
            </a>
            <?php if ($verified_student): ?>
                <?php
                $student_picture = 'images/default.png';
                if (!empty($verified_student['profile_picture']) && file_exists(__DIR__ . '/uploads/' . $verified_student['profile_picture'])) {
                    $student_picture = 'uploads/' . $verified_student['profile_picture'];
                }
                ?>
                <div class="d-flex align-items-center gap-2">
                    <span class="student-profile-name d-none d-sm-inline"><?= htmlspecialchars($verified_student['student_name'] ?: $verified_student['student_number']) ?></span>
                    <div class="dropdown">
                        <button type="button" class="student-profile-button bg-transparent" id="studentProfileDropdown" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Student menu">
                            <img src="<?= htmlspecialchars($student_picture) ?>" alt="Student picture" class="student-avatar">
                        </button>
                    <ul class="dropdown-menu dropdown-menu-end student-profile-menu" aria-labelledby="studentProfileDropdown">
                        <li>
                            <button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#studentProfileModal">
                                <i class="bi bi-gear me-2"></i> Settings
                            </button>
                        </li>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <form method="POST" class="m-0">
                                <input type="hidden" name="action" value="logout_student">
                                <input type="hidden" name="evaluation_token" value="<?= htmlspecialchars($evaluation_token) ?>">
                                <button type="submit" class="dropdown-item">
                                    <i class="bi bi-box-arrow-right me-2"></i> Logout
                                </button>
                            </form>
                        </li>
                    </ul>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </nav>

    <div class="container mt-3 mt-md-4">
        <?php if ($success): ?>
            <div class="row justify-content-center">
                <div class="col-12 col-md-8">
                    <div class="card shadow text-center success-card">
                        <i class="bi bi-check-circle-fill text-success success-icon"></i>
                        <h2 class="mt-3">Thank You<?= trim((string)$evaluator_name) !== '' ? ' ' . htmlspecialchars($evaluator_name) : '' ?>!</h2>
                        <p class="lead">Your evaluation has been submitted successfully.</p>
                        <div class="d-grid gap-2 col-10 col-md-6 mx-auto">
                            <?php if (!empty($evaluation_token)): ?>
                                <a href="index.php?token=<?= urlencode($evaluation_token) ?>" class="btn btn-primary">Evaluate Another Teacher</a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        <?php else: ?>

            <div class="row">
                <?php $show_evaluation_steps = !$needs_student_number_modal && !$error; ?>
                <?php if ($show_evaluation_steps): ?>
                <div class="col-md-3 mb-3 mb-md-0" id="evaluationProgressColumn" style="display:none;">
                    <div class="card part-indicator">
                        <div class="card-header text-white" style="background-color: #1F24AD;">Progress</div>
                        <div class="card-body p-2 p-md-3">
                            <div class="progress mb-3">
                                <div class="progress-bar bg-success part-progress" id="formProgress" style="width:0%"></div>
                            </div>
                            <div class="list-group" id="partList">
                                <?php 
                                $parts->data_seek(0);
                                $pindex = 0;
                                while($part = $parts->fetch_assoc()): $pindex++; ?>
                                <a href="#part-<?= $part['id'] ?>" class="list-group-item list-group-item-action part-link" data-part="<?= $pindex ?>">
                                    <span class="badge me-2" style="background-color: #1F24AD;">Part <?= htmlspecialchars($part['part_number']) ?></span>
                                    <strong><?= htmlspecialchars($part['part_name']) ?></strong>
                                    <small class="text-muted d-block"><?= count($questions_by_part[$part['id']]) ?> questions</small>
                                </a>
                                <?php endwhile; ?>
                                <!-- Comments section in progress -->
                                <a href="#comments-section" class="list-group-item list-group-item-action part-link" data-part="<?= $pindex + 1 ?>">
                                    <span class="badge bg-secondary me-2"><i class="bi bi-chat-dots"></i></span>
                                    <strong>Comments & Suggestions</strong>
                                    <small class="text-muted d-block">Optional feedback</small>
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
                
                <div class="<?= $show_evaluation_steps ? 'col-md-12' : 'col-md-8 mx-auto' ?>" id="evaluationMainColumn">
                    <div class="card shadow">
                        <div class="card-header" style="background-color: #1F24AD; color: white;">
                            <h4 class="mb-0" id="evaluationHeaderTitle">Student Verification</h4>
                        </div>
                        <div class="card-body">
                            
                            <?php if ($needs_student_number_modal): ?>
                                <div class="text-center py-4">
                                    <i class="bi bi-person-badge" style="font-size: 56px; color: #1F24AD;"></i>
                                    <p class="text-muted">Enter your student number and password to continue.</p>
                                    <form method="POST" class="mx-auto text-start" style="max-width: 420px;">
                                        <?php if ($student_number_error): ?>
                                            <div class="alert alert-danger d-flex align-items-center gap-2">
                                                <i class="bi bi-exclamation-triangle-fill"></i>
                                                <span><?= htmlspecialchars($student_number_error) ?></span>
                                            </div>
                                        <?php endif; ?>
                                        <input type="hidden" name="action" value="set_student_number">
                                        <input type="hidden" name="evaluation_token" value="<?= htmlspecialchars($evaluation_token) ?>">
                                        <label class="form-label required-field">Student Number</label>
                                        <?php $student_number_length = studentNumberRequiredLength((string)($evaluation_token_data['department'] ?? $department_filter)); ?>
                                        <input type="text" class="form-control form-control-lg mb-3" name="student_number" placeholder="Enter your student number" required autofocus inputmode="numeric" minlength="<?= $student_number_length ?>" maxlength="<?= $student_number_length ?>" pattern="\d{<?= $student_number_length ?>}">
                                        <label class="form-label required-field">Password</label>
                                        <input type="password" class="form-control form-control-lg" name="student_password" placeholder="Enter your password" required>
                                        <button type="submit" class="btn btn-primary w-100 mt-3" style="background-color: #1F24AD;">Continue</button>
                                    </form>
                                </div>
                            <?php elseif ($error): ?>
                                <div class="no-teachers">
                                    <i class="bi bi-shield-lock"></i>
                                    <h5>Evaluation Link Unavailable</h5>
                                    <p class="text-muted"><?= htmlspecialchars($error) ?></p>
                                </div>
                            <?php elseif (empty($teachers)): ?>
                                <div class="no-teachers">
                                    <i class="bi bi-emoji-frown"></i>
                                    <h5>No assigned teachers found</h5>
                                    <p class="text-muted">No teacher-subject assignments are available for this student in the active semester.</p>
                                </div>
                            <?php else: ?>
                            <?php if ($student_profile_message): ?>
                                <div class="alert alert-success"><?= htmlspecialchars($student_profile_message) ?></div>
                            <?php endif; ?>
                            <?php if ($student_profile_error): ?>
                                <div class="alert alert-danger"><?= htmlspecialchars($student_profile_error) ?></div>
                            <?php endif; ?>
                            <form method="POST" id="evaluationForm">
                                <input type="hidden" name="evaluation_token" value="<?= htmlspecialchars($evaluation_token) ?>">
                                <input type="hidden" name="student_number" value="<?= htmlspecialchars($verified_student_number ?: (string)($_POST['student_number'] ?? '')) ?>">
                                <?php if ($token_locks_selection): ?>
                                    <input type="hidden" name="teacher_id" value="<?= (int)$evaluation_token_data['teacher_id'] ?>">
                                    <input type="hidden" name="subject_id" value="<?= (int)$evaluation_token_data['subject_id'] ?>">
                                <?php else: ?>
                                    <input type="hidden" name="teacher_id" id="lockedTeacherInput">
                                    <input type="hidden" name="subject_id" id="lockedSubjectInput">
                                <?php endif; ?>
                            
                                <div class="card mb-3 mb-md-4 bg-light" id="teacherSubjectPicker">
                                    <div class="card-body">
                                        <div class="d-flex justify-content-between align-items-center gap-3 flex-wrap mb-3">
                                            <h5 class="mb-0">Choose a Subject to Evaluate <span class="text-danger">*</span></h5>
                                            <span class="badge bg-primary fs-6">S.Y. <?= htmlspecialchars($active_school_year) ?></span>
                                        </div>
                                        <div class="row g-3 mb-3">
                                            <?php foreach ($teachers as $teacher): ?>
                                                <?php foreach (($teacher_subjects[(int)$teacher['id']] ?? []) as $subject): ?>
                                                    <?php $is_evaluated = !empty($subject['evaluated']); ?>
                                                    <div class="col-md-6 col-xl-4">
                                                        <button type="button"
                                                                class="selection-card <?= $is_evaluated ? 'is-evaluated' : '' ?>"
                                                                data-teacher-id="<?= (int)$teacher['id'] ?>"
                                                                data-subject-id="<?= (int)$subject['id'] ?>"
                                                                <?= $is_evaluated ? 'disabled aria-disabled="true"' : '' ?>
                                                                onclick="selectEvaluationCard(this)">
                                                            <div class="d-flex justify-content-between gap-2 mb-2">
                                                                <span class="badge bg-primary"><?= htmlspecialchars($subject['subject_code'] ?: 'Subject') ?></span>
                                                                <?php if ($is_evaluated): ?>
                                                                    <span class="badge bg-success"><i class="bi bi-check-circle"></i> Evaluated</span>
                                                                <?php endif; ?>
                                                            </div>
                                                            <h6 class="mb-2"><?= htmlspecialchars($subject['subject_name']) ?></h6>
                                                            <div class="text-muted small"><?= htmlspecialchars($teacher['name']) ?></div>
                                                        </button>
                                                    </div>
                                                <?php endforeach; ?>
                                            <?php endforeach; ?>
                                        </div>
                                        <div class="row d-none">
                                            <div class="col-md-6 mb-3 mb-md-0">
                                                <label class="form-label required-field">Teacher</label>
                                                <select class="form-select" required id="teacherSelect" <?= $token_locks_selection ? 'disabled' : '' ?>>
                                                    <option value="">Choose a teacher...</option>
                                                    <?php 
                                                    foreach($teachers as $t): 
                                                    ?>
                                                    <option value="<?= $t['id'] ?>" data-has-subjects="<?= !empty($teacher_subjects[$t['id']]) ? '1' : '0' ?>" <?= $token_locks_selection ? 'selected' : '' ?>>
                                                        <?= htmlspecialchars($t['name']) ?>
                                                    </option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label required-field">Subject</label>
                                                <select class="form-select" required id="subjectSelect" disabled>
                                                    <option value="">First select a teacher...</option>
                                                </select>
                                                <small class="text-muted" id="noSubjectsMessage" style="display: none;">No subjects available for this teacher</small>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Store subjects data as JavaScript object -->
                                <script>
                                const teacherSubjects = {
                                    <?php 
                                    $first = true;
                                    foreach($teachers as $teacher): 
                                        if(!$first) echo ",";
                                        $first = false;
                                    ?>
                                    <?= $teacher['id'] ?>: <?= json_encode($teacher_subjects[$teacher['id']]) ?>
                                    <?php endforeach; ?>
                                };
                                </script>

                                <div id="partsContainer" style="display:none;">
                                    <div class="d-flex justify-content-between align-items-center gap-3 mb-3 flex-wrap">
                                        <div>
                                            <h5 class="mb-1">Teacher Evaluation Form (S.Y. <?= htmlspecialchars($active_school_year) ?>)</h5>
                                            <div class="text-muted small" id="selectedSubjectSummary"></div>
                                        </div>
                                        <button type="button" class="btn btn-outline-secondary btn-sm" onclick="returnToSubjectPicker()">
                                            <i class="bi bi-arrow-left"></i> Change Subject
                                        </button>
                                    </div>
                                    <?php 
                                    $parts->data_seek(0);
                                    $part_count = 0;
                                    $total_question_parts = $parts->num_rows;
                                    
                                    // Display question parts
                                    while($part = $parts->fetch_assoc()): $part_count++; ?>
                                    <div class="part-section" id="part-<?= $part['id'] ?>" data-part="<?= $part_count ?>" style="display:<?= $part_count==1?'block':'none' ?>;">
                                        <div class="card part-card">
                                            <div class="card-header bg-secondary text-white">
                                                <h5>Part <?= htmlspecialchars($part['part_number']) ?>: <?= htmlspecialchars($part['part_name']) ?></h5>
                                                <small><?= htmlspecialchars($part['part_description']) ?></small>
                                            </div>
                                            <div class="card-body">
                                                <?php if(count($questions_by_part[$part['id']]) > 0): ?>
                                                    <?php foreach($questions_by_part[$part['id']] as $q): ?>
                                                    <div class="mb-3 mb-md-4 p-2 p-md-3 border-bottom">
                                                        <label class="fw-bold"><?= $q['question_order'] ?>. <?= htmlspecialchars($q['question_text']) ?></label>
                                                        <div class="row mt-2 g-1 g-md-2">
                                                            <?php 
                                                            $ratings = [
                                                                1=>['Poor','danger'],
                                                                2=>['Fair','warning'],
                                                                3=>['Good','info'],
                                                                4=>['Very Good','primary'],
                                                                5=>['Excellent','success']
                                                            ];
                                                            foreach($ratings as $val=>$info): ?>
                                                            <div class="col-4 col-md-2">
                                                                <div class="rating-option">
                                                                    <input type="radio" name="rating[<?= $q['id'] ?>]" id="r_<?= $q['id'] ?>_<?= $val ?>" value="<?= $val ?>" required>
                                                                    <label for="r_<?= $q['id'] ?>_<?= $val ?>">
                                                                        <div class="circle" data-rating="<?= $val ?>"><?= $val ?></div>
                                                                        <span class="rating-text"><?= $info[0] ?></span>
                                                                    </label>
                                                                </div>
                                                            </div>
                                                            <?php endforeach; ?>
                                                        </div>
                                                    </div>
                                                    <?php endforeach; ?>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>
                                    <?php endwhile; ?>

                                    <!-- Comments Section - Last Part -->
                                    <div class="part-section" id="comments-section" data-part="<?= $total_parts ?>" style="display:none;">
                                        <div class="card">
                                            <div class="card-header comment-part-header">
                                                <h5 class="mb-0"><i class="bi bi-chat-dots"></i> Comments & Suggestions</h5>
                                                <small>Your feedback is valuable to us</small>
                                            </div>
                                            <div class="card-body">
                                                <div class="comments-section">
                                                    <h6 class="mb-3"><i class="bi bi-pencil-square"></i> Share Your Thoughts</h6>
                                                    <p class="small opacity-75 mb-3">
                                                        Please provide any additional feedback, suggestions, or comments about the teacher's performance. 
                                                        This section is optional but highly appreciated.
                                                    </p>
                                                    <textarea class="form-control" name="comments" rows="6" 
                                                        placeholder="Enter your comments, suggestions, or feedback here..."></textarea>
                                                    <div class="mt-2 text-end">
                                                        <small class="opacity-75"><i class="bi bi-info-circle"></i> You can leave this blank if you have no comments</small>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="justify-content-between align-items-center mt-3 mt-md-4" id="evaluationNavigation" style="display:none;">
                                    <button type="button" class="btn btn-secondary nav-button" id="prevBtn" onclick="navigate(-1)" disabled>
                                        <i class="bi bi-arrow-left"></i> <span class="d-none d-sm-inline">Previous</span>
                                    </button>
                                    <span class="text-muted me-3">Part <span id="currentPart">1</span> of <?= $total_parts ?></span>
                                    <div class="d-flex align-items-center">    
                                        <button type="button" class="btn btn-primary nav-button" style="background-color: #1F24AD;" id="nextBtn" onclick="navigate(1)">
                                            <span class="d-none d-sm-inline">Next</span> <i class="bi bi-arrow-right"></i>
                                        </button>
                                        <button type="submit" class="btn btn-success submit-btn" id="submitBtn" style="display:none;">
                                            <i class="bi bi-check-circle"></i> <span class="d-none d-sm-inline">Submit</span>
                                        </button>
                                    </div>
                                </div>
                            </form>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($verified_student): ?>
    <div class="modal fade" id="studentProfileModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header text-white" style="background-color:#1F24AD;">
                    <h5 class="modal-title"><i class="bi bi-person-circle"></i> Student Profile</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" enctype="multipart/form-data">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="update_student_profile">
                        <input type="hidden" name="evaluation_token" value="<?= htmlspecialchars($evaluation_token) ?>">
                        <input type="hidden" name="student_number" value="<?= htmlspecialchars($verified_student_number) ?>">
                        <div class="d-flex align-items-center gap-3 mb-3">
                            <img src="<?= htmlspecialchars($student_picture ?? 'images/default.png') ?>" alt="Student picture" class="rounded-circle" style="width:64px;height:64px;object-fit:cover;">
                            <div>
                                <div class="fw-bold"><?= htmlspecialchars($verified_student['student_name'] ?: 'Student') ?></div>
                                <div class="text-muted small"><?= htmlspecialchars($verified_student['student_number']) ?></div>
                            </div>
                        </div>
                        <label class="form-label">Profile Picture</label>
                        <input type="file" class="form-control mb-3" name="profile_picture" accept="image/png,image/jpeg,image/gif,image/webp">
                        <label class="form-label">Current Password</label>
                        <input type="password" class="form-control mb-3" name="current_password" placeholder="Required only when changing password">
                        <label class="form-label">New Password</label>
                        <input type="password" class="form-control mb-2" name="new_password" id="studentNewPassword" minlength="6" placeholder="Leave blank to keep current password">
                        <label class="form-label">Confirm New Password</label>
                        <input type="password" class="form-control" name="confirm_password" id="studentConfirmPassword" minlength="6" placeholder="Repeat new password">
                        <div class="password-checker mt-2" id="studentPasswordChecker" style="display:none;">
                            <div class="check-item" id="passwordLengthCheck"><i class="bi bi-circle"></i> At least 6 characters</div>
                            <div class="check-item" id="passwordMatchCheck"><i class="bi bi-circle"></i> Passwords match</div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="submit" class="btn btn-primary" style="background-color:#1F24AD;">Save Profile</button>
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <script>
        let currentPart = 1;
        const needsStudentNumber = <?= json_encode(!$success && !$error && $needs_student_number_modal) ?>;
        const totalParts = <?= $total_parts ?>;
        const prevBtn = document.getElementById('prevBtn');
        const nextBtn = document.getElementById('nextBtn');
        const submitBtn = document.getElementById('submitBtn');
        const currentPartSpan = document.getElementById('currentPart');
        const formProgress = document.getElementById('formProgress');
        const evaluationForm = document.getElementById('evaluationForm');
        const teacherSelect = document.getElementById('teacherSelect');
        const subjectSelect = document.getElementById('subjectSelect');
        const noSubjectsMessage = document.getElementById('noSubjectsMessage');
        const lockedTeacherId = <?= json_encode($token_locks_selection ? (string)$evaluation_token_data['teacher_id'] : '') ?>;
        const lockedSubjectId = <?= json_encode($token_locks_selection ? (string)$evaluation_token_data['subject_id'] : '') ?>;
        const lockedTeacherInput = document.getElementById('lockedTeacherInput');
        const lockedSubjectInput = document.getElementById('lockedSubjectInput');
        const partsContainer = document.getElementById('partsContainer');
        const evaluationNavigation = document.getElementById('evaluationNavigation');
        const teacherSubjectPicker = document.getElementById('teacherSubjectPicker');
        const evaluationProgressColumn = document.getElementById('evaluationProgressColumn');
        const evaluationHeaderTitle = document.getElementById('evaluationHeaderTitle');
        const selectedSubjectSummary = document.getElementById('selectedSubjectSummary');
        const evaluationMainColumn = document.getElementById('evaluationMainColumn');
        let selectionLockedAfterNext = false;
        let isSubmittingEvaluation = false;

        // Check for saved theme preference
        const savedTheme = localStorage.getItem('theme') || 'light';
        document.documentElement.setAttribute('data-theme', savedTheme);
        updateThemeIcon(savedTheme);

        function toggleDarkMode() {
            const currentTheme = document.documentElement.getAttribute('data-theme');
            const newTheme = currentTheme === 'dark' ? 'light' : 'dark';
            
            // Update theme
            document.documentElement.setAttribute('data-theme', newTheme);
            localStorage.setItem('theme', newTheme);
            
            // Update icon
            updateThemeIcon(newTheme);
        }

        function updateThemeIcon(theme) {
            const icon = document.querySelector('#themeToggle i');
            if (theme === 'dark') {
                icon.className = 'bi bi-sun';
            } else {
                icon.className = 'bi bi-moon-stars';
            }
        }

        const studentNewPassword = document.getElementById('studentNewPassword');
        const studentConfirmPassword = document.getElementById('studentConfirmPassword');
        const studentPasswordChecker = document.getElementById('studentPasswordChecker');
        const passwordLengthCheck = document.getElementById('passwordLengthCheck');
        const passwordMatchCheck = document.getElementById('passwordMatchCheck');

        function setPasswordCheckState(item, isValid, isActive) {
            if (!item) return;
            item.classList.toggle('is-valid', isActive && isValid);
            item.classList.toggle('is-invalid', isActive && !isValid);
            const icon = item.querySelector('i');
            if (icon) {
                icon.className = isActive
                    ? (isValid ? 'bi bi-check-circle-fill' : 'bi bi-x-circle-fill')
                    : 'bi bi-circle';
            }
        }

        function updateStudentPasswordChecker() {
            const newValue = studentNewPassword?.value || '';
            const confirmValue = studentConfirmPassword?.value || '';
            const isActive = newValue !== '' || confirmValue !== '';
            if (studentPasswordChecker) studentPasswordChecker.style.display = isActive ? '' : 'none';
            setPasswordCheckState(passwordLengthCheck, newValue.length >= 6, isActive);
            setPasswordCheckState(passwordMatchCheck, newValue !== '' && newValue === confirmValue, isActive);
        }

        studentNewPassword?.addEventListener('input', updateStudentPasswordChecker);
        studentConfirmPassword?.addEventListener('input', updateStudentPasswordChecker);

        function syncLockedSelectionInputs() {
            if (lockedTeacherInput && teacherSelect) lockedTeacherInput.value = teacherSelect.value || '';
            if (lockedSubjectInput && subjectSelect) lockedSubjectInput.value = subjectSelect.value || '';
        }

        function lockTeacherSubjectSelection() {
            if (selectionLockedAfterNext || lockedTeacherId) return;
            selectionLockedAfterNext = true;
            syncLockedSelectionInputs();
            if (teacherSelect) teacherSelect.disabled = true;
            if (subjectSelect) subjectSelect.disabled = true;
        }

        function revealEvaluationForm() {
            if (teacherSubjectPicker) teacherSubjectPicker.style.display = 'none';
            if (evaluationProgressColumn) evaluationProgressColumn.style.display = '';
            if (evaluationMainColumn) {
                evaluationMainColumn.classList.remove('col-md-12');
                evaluationMainColumn.classList.add('col-md-9');
            }
            if (partsContainer) partsContainer.style.display = '';
            if (evaluationNavigation) evaluationNavigation.style.display = 'flex';
            if (evaluationHeaderTitle) evaluationHeaderTitle.textContent = 'Teacher Evaluation Form';
        }

        function returnToSubjectPicker() {
            if (selectionLockedAfterNext) {
                alert('You already started this evaluation. Please finish or reload the page to choose again.');
                return;
            }

            if (teacherSubjectPicker) teacherSubjectPicker.style.display = '';
            if (evaluationProgressColumn) evaluationProgressColumn.style.display = 'none';
            if (evaluationMainColumn) {
                evaluationMainColumn.classList.remove('col-md-9');
                evaluationMainColumn.classList.add('col-md-12');
            }
            if (partsContainer) partsContainer.style.display = 'none';
            if (evaluationNavigation) evaluationNavigation.style.display = 'none';
            if (evaluationHeaderTitle) evaluationHeaderTitle.textContent = 'Choose a Subject';
            document.querySelectorAll('.selection-card').forEach(item => item.classList.remove('is-selected'));
            if (teacherSelect && !lockedTeacherId) teacherSelect.value = '';
            if (subjectSelect && !lockedSubjectId) {
                subjectSelect.value = '';
                subjectSelect.disabled = true;
            }
            syncLockedSelectionInputs();
            teacherSubjectPicker?.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }

        function showSubjectPickerInitial() {
            if (!teacherSubjectPicker || !partsContainer) return;
            teacherSubjectPicker.style.display = '';
            partsContainer.style.display = 'none';
            if (evaluationNavigation) evaluationNavigation.style.display = 'none';
            if (evaluationProgressColumn) evaluationProgressColumn.style.display = 'none';
            if (evaluationMainColumn) {
                evaluationMainColumn.classList.remove('col-md-9');
                evaluationMainColumn.classList.add('col-md-12');
            }
            if (evaluationHeaderTitle) evaluationHeaderTitle.textContent = 'Choose a Subject';
        }

        function selectEvaluationCard(card) {
            if (!card || card.disabled || card.classList.contains('is-evaluated')) return;

            const teacherId = card.getAttribute('data-teacher-id') || '';
            const subjectId = card.getAttribute('data-subject-id') || '';
            if (!teacherId || !subjectId || !teacherSelect || !subjectSelect) return;

            document.querySelectorAll('.selection-card').forEach(item => item.classList.remove('is-selected'));
            card.classList.add('is-selected');

            teacherSelect.value = teacherId;
            teacherSelect.dispatchEvent(new Event('change'));
            subjectSelect.value = subjectId;
            syncLockedSelectionInputs();
            const subjectTitle = card.querySelector('h6')?.textContent?.trim() || 'Selected subject';
            const teacherTitle = card.querySelector('.text-muted.small')?.textContent?.trim() || 'Selected teacher';
            if (selectedSubjectSummary) selectedSubjectSummary.textContent = `${subjectTitle} - ${teacherTitle}`;
            revealEvaluationForm();
            partsContainer?.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }

        function scrollEvaluationToTop() {
            const target = document.querySelector('#evaluationForm')?.closest('.card') || document.querySelector('.container');
            if (target) {
                target.scrollIntoView({ behavior: 'smooth', block: 'start' });
            } else {
                window.scrollTo({ top: 0, behavior: 'smooth' });
            }
        }

        // Teacher selection change handler
        teacherSelect?.addEventListener('change', function() {
            const teacherId = this.value;
            
            // Clear current options
            subjectSelect.innerHTML = '';
            subjectSelect.disabled = true;
            noSubjectsMessage.style.display = 'none';
            
            if (teacherId && teacherSubjects[teacherId]) {
                if (teacherSubjects[teacherId].length > 0) {
                    if (teacherSubjects[teacherId].length > 1) {
                        const defaultOption = document.createElement('option');
                        defaultOption.value = '';
                        defaultOption.textContent = 'Select a subject...';
                        defaultOption.selected = true;
                        subjectSelect.appendChild(defaultOption);
                    }
                    
                    // Add subjects
                    teacherSubjects[teacherId].forEach(subject => {
                        const option = document.createElement('option');
                        option.value = subject.id;
                        option.textContent = `${subject.subject_name} ${subject.subject_code ? '(' + subject.subject_code + ')' : ''}`;
                        subjectSelect.appendChild(option);
                    });
                    
                    subjectSelect.disabled = false;
                    if (teacherSubjects[teacherId].length === 1) {
                        subjectSelect.value = String(teacherSubjects[teacherId][0].id);
                    }
                    if (lockedSubjectId) {
                        subjectSelect.value = lockedSubjectId;
                        subjectSelect.disabled = true;
                    }
                    syncLockedSelectionInputs();
                } else {
                    // No subjects for this teacher
                    const option = document.createElement('option');
                    option.value = '';
                    option.textContent = 'No subjects available';
                    option.selected = true;
                    subjectSelect.appendChild(option);
                    noSubjectsMessage.style.display = 'block';
                }
            } else {
                // No teacher selected
                const option = document.createElement('option');
                option.value = '';
                option.textContent = 'First select a teacher...';
                option.selected = true;
                subjectSelect.appendChild(option);
            }
            syncLockedSelectionInputs();
        });

        subjectSelect?.addEventListener('change', syncLockedSelectionInputs);

        if (lockedTeacherId && teacherSelect) {
            teacherSelect.value = lockedTeacherId;
            teacherSelect.dispatchEvent(new Event('change'));
        }
        showSubjectPickerInitial();

        function autoSelectOnlyAssignedTeacher() {
            if (!teacherSelect || lockedTeacherId || teacherSelect.value) return;
            const availableTeachers = Array.from(teacherSelect.options).filter(option => option.value);
            if (availableTeachers.length === 1) {
                teacherSelect.value = availableTeachers[0].value;
                teacherSelect.dispatchEvent(new Event('change'));
            }
        }

        function navigate(d) {
            let newPart = currentPart + d;
            if (newPart >= 1 && newPart <= totalParts) {
                // Check if teacher and subject are selected when moving forward from first part
                if (d > 0 && currentPart === 1 && newPart > 1) {
                    if (!teacherSelect.value) {
                        alert('Please select a teacher before proceeding.');
                        teacherSelect.focus();
                        return;
                    }
                    if (!subjectSelect.value) {
                        alert('Please select a subject before proceeding.');
                        subjectSelect.focus();
                        return;
                    }
                    lockTeacherSubjectSelection();
                }
                
                // Validate if moving forward and not on comments section
                if (d > 0 && currentPart < totalParts - 1 && !validateCurrentPart()) {
                    alert('Please answer all questions in this part before proceeding.');
                    return;
                }
                
                // Hide current part
                document.querySelector(`.part-section[data-part="${currentPart}"]`).style.display = 'none';
                currentPart = newPart;
                
                // Show new part
                document.querySelector(`.part-section[data-part="${currentPart}"]`).style.display = 'block';
                
                prevBtn.disabled = currentPart === 1;
                
                // Show submit button only on last part (comments section)
                if (currentPart === totalParts) {
                    nextBtn.style.display = 'none';
                    submitBtn.style.display = 'inline-block';
                } else {
                    nextBtn.style.display = 'inline-block';
                    submitBtn.style.display = 'none';
                }
                
                currentPartSpan.textContent = currentPart;
                formProgress.style.width = ((currentPart-1)/(totalParts-1)*100) + '%';
                
                scrollEvaluationToTop();
            }
        }

        function hasQuestionsInCurrentPart() {
            let radios = document.querySelectorAll(`.part-section[data-part="${currentPart}"] input[type="radio"]`);
            return radios.length > 0;
        }

        function validateCurrentPart() {
            let radios = document.querySelectorAll(`.part-section[data-part="${currentPart}"] input[type="radio"]`);
            if (radios.length === 0) return true; // No questions to validate
            
            let questions = new Set();
            radios.forEach(r => questions.add(r.name));
            for(let q of questions) {
                if(!document.querySelector(`.part-section[data-part="${currentPart}"] input[name="${q}"]:checked`)) return false;
            }
            return true;
        }

        function validateForm() {
            if(!teacherSelect.value) { 
                alert('Please select a teacher.'); 
                document.querySelector('[data-part="1"]').style.display = 'block';
                currentPart = 1;
                updateNavigation();
                scrollEvaluationToTop();
                teacherSelect.focus();
                return false; 
            }
            
            if(!subjectSelect.value) {
                alert('Please select a subject.');
                subjectSelect.focus();
                return false;
            }
            
            // Validate all question parts (skip comments section)
            for(let i=1; i<totalParts; i++) {
                let radios = document.querySelectorAll(`.part-section[data-part="${i}"] input[type="radio"]`);
                if (radios.length === 0) continue; // Skip parts with no questions
                
                let questions = new Set();
                radios.forEach(r => questions.add(r.name));
                for(let q of questions) {
                    if(!document.querySelector(`.part-section[data-part="${i}"] input[name="${q}"]:checked`)) {
                        alert(`Please answer all questions in Part ${i} before submitting.`);
                        
                        // Navigate to the part with missing answers
                        document.querySelector(`.part-section[data-part="${currentPart}"]`).style.display = 'none';
                        currentPart = i;
                        document.querySelector(`.part-section[data-part="${currentPart}"]`).style.display = 'block';
                        updateNavigation();
                        scrollEvaluationToTop();
                        return false;
                    }
                }
            }
            
            localStorage.removeItem('evalProgress');
            localStorage.removeItem('currentPart');
            isSubmittingEvaluation = true;
            syncLockedSelectionInputs();
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Submitting...';
            return true;
        }

        evaluationForm?.addEventListener('submit', function(e) {
            if (!validateForm()) {
                e.preventDefault();
            }
        });

        function updateNavigation() {
            prevBtn.disabled = currentPart === 1;
            
            if (currentPart === totalParts) {
                nextBtn.style.display = 'none';
                submitBtn.style.display = 'inline-block';
            } else {
                nextBtn.style.display = 'inline-block';
                submitBtn.style.display = 'none';
            }
            
            currentPartSpan.textContent = currentPart;
            formProgress.style.width = ((currentPart-1)/(totalParts-1)*100) + '%';
        }

        // Save progress
        evaluationForm?.addEventListener('input', function() {
            let data = {};
            new FormData(this).forEach((v,k)=>data[k]=v);
            localStorage.setItem('evalProgress', JSON.stringify(data));
            localStorage.setItem('currentPart', currentPart);
        });

        // Load progress
        window.addEventListener('load', function() {
            if (needsStudentNumber || !evaluationForm) return;
            let saved = localStorage.getItem('evalProgress');
            if(saved && confirm('Continue where you left off?')) {
                let data = JSON.parse(saved);
                Object.keys(data).forEach(k=>{
                    let el = document.querySelector(`[name="${k}"]`);
                    if(el) {
                        if(el.type === 'radio') {
                            let radio = document.querySelector(`[name="${k}"][value="${data[k]}"]`);
                            if(radio) radio.checked = true;
                        } else el.value = data[k];
                    }
                });
                
                // Trigger teacher change to load subjects
                if (data['teacher_id']) {
                    teacherSelect.value = data['teacher_id'];
                    // Trigger change event to load subjects
                    const event = new Event('change');
                    teacherSelect.dispatchEvent(event);
                    
                    // Set subject if saved
                    if (data['subject_id']) {
                        setTimeout(() => {
                            subjectSelect.value = data['subject_id'];
                            const savedCard = document.querySelector(`.selection-card[data-teacher-id="${data['teacher_id']}"][data-subject-id="${data['subject_id']}"]:not(.is-evaluated)`);
                            if (savedCard) {
                                savedCard.classList.add('is-selected');
                                const subjectTitle = savedCard.querySelector('h6')?.textContent?.trim() || 'Selected subject';
                                const teacherTitle = savedCard.querySelector('.text-muted.small')?.textContent?.trim() || 'Selected teacher';
                                if (selectedSubjectSummary) selectedSubjectSummary.textContent = `${subjectTitle} - ${teacherTitle}`;
                                revealEvaluationForm();
                            }
                        }, 100);
                    }
                }
                
                let savedPart = localStorage.getItem('currentPart');
                if(savedPart) {
                    document.querySelector(`.part-section[data-part="${currentPart}"]`).style.display = 'none';
                    currentPart = parseInt(savedPart);
                    document.querySelector(`.part-section[data-part="${currentPart}"]`).style.display = 'block';
                    updateNavigation();
                }
            } else {
                showSubjectPickerInitial();
            }
            autoSelectOnlyAssignedTeacher();
            
            // Clear saved progress after loading
            localStorage.removeItem('evalProgress');
            localStorage.removeItem('currentPart');
        });

        // Add confirmation when trying to leave with unsaved changes
        window.addEventListener('beforeunload', function(e) {
            if (isSubmittingEvaluation) return;
            const form = document.getElementById('evaluationForm');
            if (!form) return;
            const formData = new FormData(form);
            let hasValues = false;
            
            for(let pair of formData.entries()) {
                if(pair[1] && pair[1] !== '') {
                    hasValues = true;
                    break;
                }
            }
            
            if(hasValues) {
                e.preventDefault();
                e.returnValue = 'You have unsaved changes. Are you sure you want to leave?';
            }
        });
    </script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
