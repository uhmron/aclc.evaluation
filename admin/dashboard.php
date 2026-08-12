<?php
require_once '../config.php';
require_once __DIR__ . '/admin_ui.php';
requireAdmin();

// Get current admin info
$admin_id = getCurrentAdminId();
$admin_name = getCurrentAdminName();
$admin_email = getCurrentAdminEmail();

// Get admin role from database
$admin_query = $conn->query("SELECT profile_picture, role FROM admin_users WHERE id = $admin_id");
$admin_info = $admin_query->fetch_assoc();

// Set default profile picture
$default_picture = '../images/default.png';
// Check if default picture exists, if not use fallback
if (!file_exists($default_picture)) {
    $default_picture = '../images/default-avatar.png';
}

// Check for custom profile picture
if (!empty($admin_info['profile_picture'])) {
    $profile_pic_path = '../uploads/' . $admin_info['profile_picture'];
    if (file_exists($profile_pic_path)) {
        $profile_pic = $profile_pic_path;
    } else {
        $profile_pic = $default_picture;
    }
} else {
    $profile_pic = $default_picture;
}

$admin_role = $admin_info['role'] ?? 'college_admin';
ensureStudentNumbersTable($conn);
ensureStudentTeacherAssignmentsTable($conn);
ensureStudentSubjectAssignmentsTable($conn);
ensureEvaluationTokensDashboardTable($conn);
ensureSemestersSchoolYear($conn);

function maskStudentNumber(?string $studentNumber): string
{
    $studentNumber = trim((string)$studentNumber);
    if ($studentNumber === '') {
        return 'N/A';
    }

    $visible = substr($studentNumber, 0, 3);
    return $visible . str_repeat('*', max(0, strlen($studentNumber) - 3));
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

function syncStudentAssignments(mysqli $conn, int $studentNumberId, array $subjectIds, string $teacherCondition, string $subjectCondition, array $teacherIds = []): void
{
    $conn->query("DELETE FROM student_teacher_assignments WHERE student_number_id = {$studentNumberId}");
    $conn->query("DELETE FROM student_subject_assignments WHERE student_number_id = {$studentNumberId}");

    $subjectIds = array_values(array_unique(array_filter(array_map('intval', $subjectIds), fn($id) => $id > 0)));
    $teacherIds = array_values(array_unique(array_filter(array_map('intval', $teacherIds), fn($id) => $id > 0)));
    $allowedTeachers = [];

    if ($subjectIds) {
        $idList = implode(',', $subjectIds);
        $allowedSubjects = $conn->query("
            SELECT DISTINCT t.id AS teacher_id, s.id AS subject_id
            FROM teacher_subjects ts
            JOIN teachers t ON t.id = ts.teacher_id
            JOIN subjects s ON s.id = ts.subject_id
            WHERE s.id IN ({$idList})
              AND {$teacherCondition}
              AND {$subjectCondition}
        ");
        if ($allowedSubjects) {
            $insertSubject = $conn->prepare('INSERT IGNORE INTO student_subject_assignments (student_number_id, teacher_id, subject_id) VALUES (?, ?, ?)');
            while ($row = $allowedSubjects->fetch_assoc()) {
                $teacherId = (int)$row['teacher_id'];
                $subjectId = (int)$row['subject_id'];
                $allowedTeachers[$teacherId] = true;
                $insertSubject->bind_param('iii', $studentNumberId, $teacherId, $subjectId);
                $insertSubject->execute();
            }
        }
    }

    if ($teacherIds) {
        $idList = implode(',', $teacherIds);
        $allowedResult = $conn->query("SELECT id FROM teachers t WHERE id IN ({$idList}) AND {$teacherCondition}");
        if ($allowedResult) {
            while ($row = $allowedResult->fetch_assoc()) {
                $allowedTeachers[(int)$row['id']] = true;
            }
        }
    }

    $insert = $conn->prepare('INSERT IGNORE INTO student_teacher_assignments (student_number_id, teacher_id) VALUES (?, ?)');
    foreach (array_keys($allowedTeachers) as $teacherId) {
        $insert->bind_param('ii', $studentNumberId, $teacherId);
        $insert->execute();
    }
}

function ensureEvaluationTokensDashboardTable(mysqli $conn): void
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
            INDEX idx_expires_at (expires_at),
            INDEX idx_used_at (used_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
    ");
    addColumnIfMissing($conn, 'evaluation_tokens', 'token_value', "VARCHAR(128) NULL DEFAULT NULL AFTER token_hash");
    addColumnIfMissing($conn, 'evaluation_tokens', 'academic_year', "VARCHAR(20) NULL DEFAULT NULL AFTER department");
    $defaultYear = $conn->real_escape_string(defaultAcademicYear());
    $conn->query("UPDATE evaluation_tokens SET academic_year = '{$defaultYear}' WHERE academic_year IS NULL OR academic_year = ''");
    backfillMissingTokenValues($conn);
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

function defaultAcademicYear(): string
{
    $year = (int)date('Y');
    $month = (int)date('n');
    $start = $month >= 6 ? $year : $year - 1;
    return $start . '-' . ($start + 1);
}

function schoolYearChoices(): array
{
    $year = (int)date('Y');
    return [
        ($year - 1) . '-' . $year,
        $year . '-' . ($year + 1),
    ];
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

function addColumnIfMissing(mysqli $conn, string $table, string $column, string $definition): void
{
    $safeTable = $conn->real_escape_string($table);
    $safeColumn = $conn->real_escape_string($column);
    $exists = $conn->query("SHOW COLUMNS FROM `{$safeTable}` LIKE '{$safeColumn}'");

    if ($exists && $exists->num_rows === 0) {
        $conn->query("ALTER TABLE `{$safeTable}` ADD COLUMN {$column} {$definition}");
    }
}

function addIndexIfMissing(mysqli $conn, string $table, string $index, string $columns): void
{
    $safeTable = $conn->real_escape_string($table);
    $safeIndex = $conn->real_escape_string($index);
    $exists = $conn->query("SHOW INDEX FROM `{$safeTable}` WHERE Key_name = '{$safeIndex}'");

    if ($exists && $exists->num_rows === 0) {
        $conn->query("ALTER TABLE `{$safeTable}` ADD INDEX `{$safeIndex}` {$columns}");
    }
}

function normalizeImportHeader(string $header): string
{
    $header = strtolower(trim($header));
    return preg_replace('/[^a-z0-9]+/', '_', $header);
}

function normalizeImportValue($value): string
{
    return trim((string)$value);
}

function getImportCell(array $row, array $keys): string
{
    foreach ($keys as $key) {
        if (isset($row[$key]) && normalizeImportValue($row[$key]) !== '') {
            return normalizeImportValue($row[$key]);
        }
    }

    return '';
}

function parseCsvImport(string $path): array
{
    $handle = fopen($path, 'r');
    if (!$handle) {
        throw new RuntimeException('Unable to read uploaded file.');
    }

    $headers = null;
    $rows = [];
    while (($data = fgetcsv($handle)) !== false) {
        if ($headers === null) {
            $headers = array_map('normalizeImportHeader', $data);
            continue;
        }

        if (count(array_filter($data, fn($value) => trim((string)$value) !== '')) === 0) {
            continue;
        }

        $row = [];
        foreach ($headers as $index => $header) {
            if ($header !== '') {
                $row[$header] = $data[$index] ?? '';
            }
        }
        $rows[] = $row;
    }
    fclose($handle);

    return $rows;
}

function xlsxColumnIndex(string $cellRef): int
{
    preg_match('/^[A-Z]+/i', $cellRef, $matches);
    $letters = strtoupper($matches[0] ?? 'A');
    $index = 0;
    for ($i = 0; $i < strlen($letters); $i++) {
        $index = ($index * 26) + (ord($letters[$i]) - 64);
    }

    return $index - 1;
}

function parseXlsxImport(string $path): array
{
    if (!class_exists('ZipArchive')) {
        throw new RuntimeException('XLSX import requires PHP ZipArchive. Save the Excel file as CSV and upload it instead.');
    }

    $zip = new ZipArchive();
    if ($zip->open($path) !== true) {
        throw new RuntimeException('Unable to open Excel file.');
    }

    $sharedStrings = [];
    $sharedXml = $zip->getFromName('xl/sharedStrings.xml');
    if ($sharedXml !== false) {
        $xml = simplexml_load_string($sharedXml);
        if ($xml) {
            foreach ($xml->si as $si) {
                $text = '';
                if (isset($si->t)) {
                    $text = (string)$si->t;
                } elseif (isset($si->r)) {
                    foreach ($si->r as $run) {
                        $text .= (string)$run->t;
                    }
                }
                $sharedStrings[] = $text;
            }
        }
    }

    $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
    $zip->close();
    if ($sheetXml === false) {
        throw new RuntimeException('The first worksheet could not be read.');
    }

    $xml = simplexml_load_string($sheetXml);
    if (!$xml) {
        throw new RuntimeException('The Excel worksheet is invalid.');
    }

    $rawRows = [];
    foreach ($xml->sheetData->row as $rowNode) {
        $row = [];
        foreach ($rowNode->c as $cell) {
            $cellRef = (string)$cell['r'];
            $type = (string)$cell['t'];
            $value = '';

            if ($type === 'inlineStr' && isset($cell->is->t)) {
                $value = (string)$cell->is->t;
            } elseif (isset($cell->v)) {
                $value = (string)$cell->v;
                if ($type === 's') {
                    $value = $sharedStrings[(int)$value] ?? '';
                }
            }

            $row[xlsxColumnIndex($cellRef)] = $value;
        }

        ksort($row);
        if (count(array_filter($row, fn($value) => trim((string)$value) !== '')) > 0) {
            $rawRows[] = $row;
        }
    }

    if (!$rawRows) {
        return [];
    }

    $headers = array_map('normalizeImportHeader', array_values($rawRows[0]));
    $rows = [];
    for ($i = 1; $i < count($rawRows); $i++) {
        $row = [];
        foreach ($headers as $index => $header) {
            if ($header !== '') {
                $row[$header] = $rawRows[$i][$index] ?? '';
            }
        }
        $rows[] = $row;
    }

    return $rows;
}

function parseSpreadsheetImport(array $file): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Please select a valid Excel or CSV file.');
    }

    $extension = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));
    if ($extension === 'csv') {
        return parseCsvImport($file['tmp_name']);
    }
    if ($extension === 'xlsx') {
        return parseXlsxImport($file['tmp_name']);
    }

    throw new RuntimeException('Only .xlsx and .csv files are supported.');
}

function splitImportList(string $value): array
{
    return array_values(array_filter(array_map('trim', preg_split('/[,;|]+/', $value) ?: []), fn($item) => $item !== ''));
}

function teacherDepartmentAllowed(string $department, string $adminRole): bool
{
    if ($adminRole === 'college_admin') {
        return stripos($department, 'college') !== false && stripos($department, 'senior high') === false;
    }
    if ($adminRole === 'shs_admin') {
        return stripos($department, 'senior high') !== false || stripos($department, 'shs') !== false;
    }

    return $department !== '';
}

function subjectImportCondition(string $adminRole): string
{
    if ($adminRole === 'college_admin') {
        return "(department = 'college' OR department IS NULL OR department = '')";
    }
    if ($adminRole === 'shs_admin') {
        return "department = 'shs'";
    }

    return '1=1';
}

function importMessage(string $label, int $created, int $skipped, array $errors): string
{
    $message = "{$label} import finished: {$created} added, {$skipped} skipped.";
    if ($errors) {
        $message .= ' ' . implode(' ', array_slice($errors, 0, 5));
        if (count($errors) > 5) {
            $message .= ' +' . (count($errors) - 5) . ' more issue(s).';
        }
    }

    return $message;
}

// Set role-based colors
if ($admin_role === 'college_admin') {
    $primary_color = '#1F24AD';
    $secondary_color = '#151980';
    $gradient = 'linear-gradient(135deg, #1F24AD 0%, #151980 100%)';
    $role_icon = 'bi-building';
} elseif ($admin_role === 'shs_admin') {
    $primary_color = '#EC1F27';
    $secondary_color = '#a0181e';
    $gradient = 'linear-gradient(135deg, #EC1F27 0%, #a0181e 100%)';
    $role_icon = 'bi-backpack';
} else {
    $primary_color = '#1F24AD';
    $secondary_color = '#151980';
    $gradient = 'linear-gradient(135deg, #1F24AD 0%, #151980 100%)';
    $role_icon = 'bi-people';
}

// ============================================
// ROLE-BASED FILTERING CONDITIONS
// ============================================
if ($admin_role === 'college_admin') {
    $department_filter = "t.department LIKE '%College%'";
    $subject_visibility_filter = "(s.department = 'college' OR s.department IS NULL OR s.department = '')";
    $dept_display_name = "College";
    $dept_icon = "bi-building";
    $auto_department = 'college';
} elseif ($admin_role === 'shs_admin') {
    $department_filter = "(t.department LIKE '%Senior High%' OR t.department = 'Senior High School' OR t.department LIKE '%SHS%')";
    $subject_visibility_filter = "s.department = 'shs'";
    $dept_display_name = "Senior High School";
    $dept_icon = "bi-backpack";
    $auto_department = 'shs';
} else { // super_admin
    $department_filter = "1=1";
    $subject_visibility_filter = "1=1";
    $dept_display_name = "All Departments";
    $dept_icon = "bi-people";
    $auto_department = 'both';
}

// Build SQL conditions based on role
if ($admin_role === 'college_admin') {
    $dept_sql_condition = "t.department LIKE '%College%' AND t.department NOT LIKE '%Senior High%'";
    $subject_visibility = "(s.department = 'college' OR s.department IS NULL OR s.department = '')";
} elseif ($admin_role === 'shs_admin') {
    $dept_sql_condition = "(t.department LIKE '%Senior High%' OR t.department = 'Senior High School' OR t.department LIKE '%SHS%')";
    $subject_visibility = "s.department = 'shs'";
} else {
    $dept_sql_condition = "1=1";
    $subject_visibility = "1=1";
}

// ============================================
// HANDLE ALL POST REQUESTS (CRUD OPERATIONS)
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    // ----- TEACHER MANAGEMENT -----
    if ($action === 'add_teacher') {
        $name = $conn->real_escape_string($_POST['name']);
        $department = $conn->real_escape_string($_POST['department']);
        $email = $conn->real_escape_string($_POST['email']);
        
        // Role-based validation for department
        if ($admin_role === 'college_admin' && stripos($department, 'college') === false) {
            $_SESSION['error'] = 'College admin can only add College teachers.';
            header('Location: dashboard.php');
            exit;
        }
        if ($admin_role === 'shs_admin' && (stripos($department, 'senior high') === false && stripos($department, 'shs') === false)) {
            $_SESSION['error'] = 'SHS admin can only add Senior High School teachers.';
            header('Location: dashboard.php');
            exit;
        }
        
        $conn->begin_transaction();
        try {
            $conn->query("INSERT INTO teachers (name, department, email) VALUES ('$name', '$department', '$email')");
            $teacher_id = $conn->insert_id;
            
            if (isset($_POST['subject_ids']) && is_array($_POST['subject_ids'])) {
                foreach ($_POST['subject_ids'] as $subject_id) {
                    $subject_id = $conn->real_escape_string($subject_id);
                    if ($admin_role === 'college_admin') {
                        $check = $conn->query("SELECT id FROM subjects WHERE id = '$subject_id' AND (department = 'college' OR department IS NULL OR department = '')");
                        if ($check->num_rows > 0) {
                            $conn->query("INSERT INTO teacher_subjects (teacher_id, subject_id) VALUES ('$teacher_id', '$subject_id')");
                        }
                    } elseif ($admin_role === 'shs_admin') {
                        $check = $conn->query("SELECT id FROM subjects WHERE id = '$subject_id' AND department = 'shs'");
                        if ($check->num_rows > 0) {
                            $conn->query("INSERT INTO teacher_subjects (teacher_id, subject_id) VALUES ('$teacher_id', '$subject_id')");
                        }
                    } else {
                        $conn->query("INSERT INTO teacher_subjects (teacher_id, subject_id) VALUES ('$teacher_id', '$subject_id')");
                    }
                }
            }
            
            $conn->commit();
            $_SESSION['message'] = 'Teacher added successfully';
        } catch (Exception $e) {
            $conn->rollback();
            $_SESSION['error'] = 'Error adding teacher: ' . $e->getMessage();
        }
        
    } elseif ($action === 'import_teachers') {
        $created = 0;
        $skipped = 0;
        $errors = [];

        try {
            $rows = parseSpreadsheetImport($_FILES['teacher_file'] ?? []);
            $subjectCondition = subjectImportCondition($admin_role);
            $insertTeacher = $conn->prepare('INSERT INTO teachers (name, department, email) VALUES (?, ?, ?)');
            $insertSubject = $conn->prepare('INSERT IGNORE INTO teacher_subjects (teacher_id, subject_id) VALUES (?, ?)');
            $findByEmail = $conn->prepare('SELECT id FROM teachers WHERE email = ? LIMIT 1');
            $findByNameDept = $conn->prepare('SELECT id FROM teachers WHERE name = ? AND department = ? LIMIT 1');
            $findSubject = $conn->prepare("SELECT id FROM subjects WHERE subject_code = ? AND {$subjectCondition} LIMIT 1");

            foreach ($rows as $index => $row) {
                $rowNumber = $index + 2;
                $name = getImportCell($row, ['name', 'teacher_name', 'full_name']);
                $department = getImportCell($row, ['department', 'dept']);
                $email = getImportCell($row, ['email', 'email_address', 'teacher_email']);
                $subjectCodes = splitImportList(getImportCell($row, ['subject_codes', 'subjects', 'subject_code']));

                if ($department === '') {
                    $department = $admin_role === 'shs_admin' ? 'Senior High School' : 'College';
                }

                if ($name === '' || $email === '') {
                    $skipped++;
                    $errors[] = "Row {$rowNumber}: name and email are required.";
                    continue;
                }
                if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $skipped++;
                    $errors[] = "Row {$rowNumber}: email is invalid.";
                    continue;
                }
                if (!teacherDepartmentAllowed($department, $admin_role)) {
                    $skipped++;
                    $errors[] = "Row {$rowNumber}: department is not allowed for your role.";
                    continue;
                }

                $findByEmail->bind_param('s', $email);
                $findByEmail->execute();
                if ($findByEmail->get_result()->fetch_assoc()) {
                    $skipped++;
                    continue;
                }

                $findByNameDept->bind_param('ss', $name, $department);
                $findByNameDept->execute();
                if ($findByNameDept->get_result()->fetch_assoc()) {
                    $skipped++;
                    continue;
                }

                $conn->begin_transaction();
                try {
                    $insertTeacher->bind_param('sss', $name, $department, $email);
                    $insertTeacher->execute();
                    $teacher_id = (int)$conn->insert_id;

                    foreach ($subjectCodes as $subjectCode) {
                        $findSubject->bind_param('s', $subjectCode);
                        $findSubject->execute();
                        $subject = $findSubject->get_result()->fetch_assoc();
                        if ($subject) {
                            $subjectId = (int)$subject['id'];
                            $insertSubject->bind_param('ii', $teacher_id, $subjectId);
                            $insertSubject->execute();
                        }
                    }

                    $conn->commit();
                    $created++;
                } catch (Exception $e) {
                    $conn->rollback();
                    $skipped++;
                    $errors[] = "Row {$rowNumber}: " . $e->getMessage();
                }
            }

            $_SESSION['message'] = importMessage('Teacher', $created, $skipped, $errors);
        } catch (Exception $e) {
            $_SESSION['error'] = 'Teacher import failed: ' . $e->getMessage();
        }

    } elseif ($action === 'edit_teacher') {
        $id = $conn->real_escape_string($_POST['id']);
        $name = $conn->real_escape_string($_POST['name']);
        $department = $conn->real_escape_string($_POST['department']);
        $email = $conn->real_escape_string($_POST['email']);
        
        if ($admin_role === 'college_admin' && stripos($department, 'college') === false) {
            $_SESSION['error'] = 'College admin can only edit College teachers.';
            header('Location: dashboard.php');
            exit;
        }
        if ($admin_role === 'shs_admin' && (stripos($department, 'senior high') === false && stripos($department, 'shs') === false)) {
            $_SESSION['error'] = 'SHS admin can only edit Senior High School teachers.';
            header('Location: dashboard.php');
            exit;
        }
        
        $conn->begin_transaction();
        try {
            $conn->query("UPDATE teachers SET name='$name', department='$department', email='$email' WHERE id='$id'");
            $conn->query("DELETE FROM teacher_subjects WHERE teacher_id='$id'");
            
            if (isset($_POST['subject_ids']) && is_array($_POST['subject_ids'])) {
                foreach ($_POST['subject_ids'] as $subject_id) {
                    $subject_id = $conn->real_escape_string($subject_id);
                    if ($admin_role === 'college_admin') {
                        $check = $conn->query("SELECT id FROM subjects WHERE id = '$subject_id' AND (department = 'college' OR department IS NULL OR department = '')");
                        if ($check->num_rows > 0) {
                            $conn->query("INSERT INTO teacher_subjects (teacher_id, subject_id) VALUES ('$id', '$subject_id')");
                        }
                    } elseif ($admin_role === 'shs_admin') {
                        $check = $conn->query("SELECT id FROM subjects WHERE id = '$subject_id' AND department = 'shs'");
                        if ($check->num_rows > 0) {
                            $conn->query("INSERT INTO teacher_subjects (teacher_id, subject_id) VALUES ('$id', '$subject_id')");
                        }
                    } else {
                        $conn->query("INSERT INTO teacher_subjects (teacher_id, subject_id) VALUES ('$id', '$subject_id')");
                    }
                }
            }
            
            $conn->commit();
            $_SESSION['message'] = 'Teacher updated successfully';
        } catch (Exception $e) {
            $conn->rollback();
            $_SESSION['error'] = 'Error updating teacher: ' . $e->getMessage();
        }
        
    } elseif ($action === 'delete_teacher') {
        $id = $conn->real_escape_string($_POST['id']);
        
        if ($admin_role !== 'super_admin') {
            $check_dept = $conn->query("SELECT department FROM teachers WHERE id='$id'")->fetch_assoc();
            if ($admin_role === 'college_admin' && stripos($check_dept['department'], 'college') === false) {
                $_SESSION['error'] = 'You do not have permission to delete this teacher.';
                header('Location: dashboard.php');
                exit;
            }
            if ($admin_role === 'shs_admin' && (stripos($check_dept['department'], 'senior high') === false && stripos($check_dept['department'], 'shs') === false)) {
                $_SESSION['error'] = 'You do not have permission to delete this teacher.';
                header('Location: dashboard.php');
                exit;
            }
        }
        
        $conn->begin_transaction();
        try {
            $check = $conn->query("SELECT COUNT(*) as count FROM evaluations WHERE teacher_id='$id'")->fetch_assoc();
            if ($check['count'] > 0) {
                $_SESSION['error'] = 'Cannot delete teacher with existing evaluations';
            } else {
                $conn->query("DELETE FROM teacher_subjects WHERE teacher_id='$id'");
                $conn->query("DELETE FROM teachers WHERE id='$id'");
                $conn->commit();
                $_SESSION['message'] = 'Teacher deleted successfully';
            }
        } catch (Exception $e) {
            $conn->rollback();
            $_SESSION['error'] = 'Error deleting teacher: ' . $e->getMessage();
        }
    }
    
    // ----- SUBJECT MANAGEMENT -----
    elseif ($action === 'add_subject') {
        $subject_name = $conn->real_escape_string($_POST['subject_name']);
        $subject_code = $conn->real_escape_string($_POST['subject_code']);
        $semester_id = $conn->real_escape_string($_POST['semester_id']);
        $department = $auto_department;
        $active_semester_check = $conn->query("SELECT id FROM semesters WHERE is_active = 1 LIMIT 1");
        $active_semester_id = $active_semester_check && $active_semester_check->num_rows ? (int)$active_semester_check->fetch_assoc()['id'] : 1;
        $is_active = ((int)$semester_id === $active_semester_id) ? 1 : 0;
        
        $conn->query("INSERT INTO subjects (subject_name, subject_code, department, semester_id, is_active) 
                     VALUES ('$subject_name', '$subject_code', '$department', '$semester_id', '$is_active')");
        $_SESSION['message'] = 'Subject added successfully';
        
    } elseif ($action === 'edit_subject') {
        $id = $conn->real_escape_string($_POST['id']);
        $subject_name = $conn->real_escape_string($_POST['subject_name']);
        $subject_code = $conn->real_escape_string($_POST['subject_code']);
        $semester_id = $conn->real_escape_string($_POST['semester_id']);
        $is_active = isset($_POST['is_active']) ? 1 : 0;
        $department = $conn->real_escape_string($_POST['department'] ?? $auto_department);
        
        $conn->query("UPDATE subjects SET subject_name='$subject_name', subject_code='$subject_code', 
                    department='$department', semester_id='$semester_id', is_active='$is_active' WHERE id='$id'");
        $_SESSION['message'] = 'Subject updated successfully';
        
    } elseif ($action === 'delete_subject') {
        $id = $conn->real_escape_string($_POST['id']);
        
        $check = $conn->query("SELECT COUNT(*) as count FROM teacher_subjects WHERE subject_id='$id'")->fetch_assoc();
        if ($check['count'] == 0) {
            $conn->query("DELETE FROM subjects WHERE id='$id'");
            $_SESSION['message'] = 'Subject deleted successfully';
        } else {
            $_SESSION['error'] = 'Cannot delete subject that is assigned to teachers';
        }
    }
    
    // ----- QUESTION PARTS MANAGEMENT -----
    elseif ($action === 'add_part') {
        $part_number = $conn->real_escape_string($_POST['part_number']);
        $part_name = $conn->real_escape_string($_POST['part_name']);
        $part_description = $conn->real_escape_string($_POST['part_description']);
        $part_order = $conn->real_escape_string($_POST['part_order']);
        $conn->query("INSERT INTO question_parts (part_number, part_name, part_description, part_order) VALUES ('$part_number', '$part_name', '$part_description', '$part_order')");
        $_SESSION['message'] = 'Part added successfully';
        
    } elseif ($action === 'edit_part') {
        $id = $conn->real_escape_string($_POST['id']);
        $part_number = $conn->real_escape_string($_POST['part_number']);
        $part_name = $conn->real_escape_string($_POST['part_name']);
        $part_description = $conn->real_escape_string($_POST['part_description']);
        $part_order = $conn->real_escape_string($_POST['part_order']);
        $conn->query("UPDATE question_parts SET part_number='$part_number', part_name='$part_name', part_description='$part_description', part_order='$part_order' WHERE id='$id'");
        $_SESSION['message'] = 'Part updated successfully';
        
    } elseif ($action === 'delete_part') {
        $id = $conn->real_escape_string($_POST['id']);
        $check = $conn->query("SELECT COUNT(*) as count FROM questions WHERE part_id='$id'")->fetch_assoc();
        if ($check['count'] == 0) {
            $conn->query("DELETE FROM question_parts WHERE id='$id'");
            $_SESSION['message'] = 'Part deleted successfully';
        } else {
            $_SESSION['error'] = 'Cannot delete part with existing questions';
        }
    }
    
    // ----- QUESTIONS MANAGEMENT -----
    elseif ($action === 'add_question') {
        $part_id = $conn->real_escape_string($_POST['part_id']);
        $question_text = $conn->real_escape_string($_POST['question_text']);
        $question_order = $conn->real_escape_string($_POST['question_order']);
        $is_active = isset($_POST['is_active']) ? 1 : 0;
        $conn->query("INSERT INTO questions (part_id, question_text, question_order, is_active) VALUES ('$part_id', '$question_text', '$question_order', '$is_active')");
        $_SESSION['message'] = 'Question added successfully';
        
    } elseif ($action === 'edit_question') {
        $id = $conn->real_escape_string($_POST['id']);
        $part_id = $conn->real_escape_string($_POST['part_id']);
        $question_text = $conn->real_escape_string($_POST['question_text']);
        $question_order = $conn->real_escape_string($_POST['question_order']);
        $is_active = isset($_POST['is_active']) ? 1 : 0;
        $conn->query("UPDATE questions SET part_id='$part_id', question_text='$question_text', question_order='$question_order', is_active='$is_active' WHERE id='$id'");
        $_SESSION['message'] = 'Question updated successfully';
        
    } elseif ($action === 'delete_question') {
        $id = $conn->real_escape_string($_POST['id']);
        $conn->query("DELETE FROM questions WHERE id='$id'");
        $_SESSION['message'] = 'Question deleted successfully';
    }

    elseif ($action === 'add_student_number') {
        $student_number = trim((string)($_POST['student_number'] ?? ''));
        $student_name = trim((string)($_POST['student_name'] ?? ''));
        $section = trim((string)($_POST['section'] ?? ''));
        $assigned_teacher_ids = $_POST['teacher_ids'] ?? [];
        $assigned_subject_ids = $_POST['subject_ids'] ?? [];
        $department = $admin_role === 'shs_admin' ? 'shs' : 'college';
        $student_number_length = $department === 'shs' ? 12 : 11;

        if ($student_number === '') {
            $_SESSION['error'] = 'Student number is required.';
        } elseif (!preg_match('/^\d{' . $student_number_length . '}$/', $student_number)) {
            $_SESSION['error'] = 'Student number must be exactly ' . $student_number_length . ' digits.';
        } else {
            $check = $conn->prepare('SELECT id FROM student_numbers WHERE student_number = ? LIMIT 1');
            $check->bind_param('s', $student_number);
            $check->execute();

            if ($check->get_result()->fetch_assoc()) {
                $_SESSION['error'] = 'This student number already exists.';
            } else {
                $student_name_value = $student_name !== '' ? $student_name : null;
                $section_value = $section !== '' ? $section : null;
                $password_hash = password_hash('123', PASSWORD_DEFAULT);
                $insert = $conn->prepare('INSERT INTO student_numbers (student_number, student_name, section, department, password_hash, created_by_admin_id) VALUES (?, ?, ?, ?, ?, ?)');
                $insert->bind_param('sssssi', $student_number, $student_name_value, $section_value, $department, $password_hash, $admin_id);
                $insert->execute();
                syncStudentAssignments($conn, (int)$conn->insert_id, is_array($assigned_subject_ids) ? $assigned_subject_ids : [], $dept_sql_condition, $subject_visibility, is_array($assigned_teacher_ids) ? $assigned_teacher_ids : []);
                $_SESSION['message'] = 'Student number added successfully.';
            }
        }
    }

    elseif ($action === 'import_students') {
        $created = 0;
        $skipped = 0;
        $errors = [];

        try {
            $rows = parseSpreadsheetImport($_FILES['student_file'] ?? []);
            $insertStudent = $conn->prepare('INSERT INTO student_numbers (student_number, student_name, section, department, password_hash, created_by_admin_id) VALUES (?, ?, ?, ?, ?, ?)');
            $findStudent = $conn->prepare('SELECT id FROM student_numbers WHERE student_number = ? LIMIT 1');
            $teacherCondition = $dept_sql_condition;
            $subjectCondition = $subject_visibility;

            foreach ($rows as $index => $row) {
                $rowNumber = $index + 2;
                $student_number = getImportCell($row, ['student_number', 'student_no', 'student_id', 'number']);
                $student_name = getImportCell($row, ['student_name', 'name', 'full_name']);
                $section = getImportCell($row, ['section', 'strand_section', 'course_section']);
                $rowDepartment = getImportCell($row, ['department', 'dept']);
                $teacherEmails = splitImportList(getImportCell($row, ['teacher_emails', 'teacher_email', 'teachers']));
                $subjectCodes = splitImportList(getImportCell($row, ['subject_codes', 'subjects', 'subject_code']));
                if ($admin_role === 'shs_admin') {
                    $department = 'shs';
                } elseif ($admin_role === 'college_admin') {
                    $department = 'college';
                } else {
                    $department = (stripos($rowDepartment, 'shs') !== false || stripos($rowDepartment, 'senior high') !== false) ? 'shs' : 'college';
                }
                $student_number_length = $department === 'shs' ? 12 : 11;

                if (!preg_match('/^\d{' . $student_number_length . '}$/', $student_number)) {
                    $skipped++;
                    $errors[] = "Row {$rowNumber}: student number must be {$student_number_length} digits.";
                    continue;
                }

                $findStudent->bind_param('s', $student_number);
                $findStudent->execute();
                if ($findStudent->get_result()->fetch_assoc()) {
                    $skipped++;
                    continue;
                }

                $teacherIds = [];
                if ($teacherEmails) {
                    $escapedEmails = array_map(fn($email) => "'" . $conn->real_escape_string($email) . "'", $teacherEmails);
                    $teacherResult = $conn->query("SELECT id FROM teachers t WHERE email IN (" . implode(',', $escapedEmails) . ") AND {$teacherCondition}");
                    if ($teacherResult) {
                        while ($teacher = $teacherResult->fetch_assoc()) {
                            $teacherIds[] = (int)$teacher['id'];
                        }
                    }
                }

                $subjectIds = [];
                if ($subjectCodes) {
                    $escapedCodes = array_map(fn($code) => "'" . $conn->real_escape_string($code) . "'", $subjectCodes);
                    $subjectResult = $conn->query("SELECT id FROM subjects s WHERE subject_code IN (" . implode(',', $escapedCodes) . ") AND {$subjectCondition}");
                    if ($subjectResult) {
                        while ($subject = $subjectResult->fetch_assoc()) {
                            $subjectIds[] = (int)$subject['id'];
                        }
                    }
                }

                $student_name_value = $student_name !== '' ? $student_name : null;
                $section_value = $section !== '' ? $section : null;

                $conn->begin_transaction();
                try {
                    $password_hash = password_hash('123', PASSWORD_DEFAULT);
                    $insertStudent->bind_param('sssssi', $student_number, $student_name_value, $section_value, $department, $password_hash, $admin_id);
                    $insertStudent->execute();
                    syncStudentAssignments($conn, (int)$conn->insert_id, $subjectIds, $teacherCondition, $subjectCondition, $teacherIds);
                    $conn->commit();
                    $created++;
                } catch (Exception $e) {
                    $conn->rollback();
                    $skipped++;
                    $errors[] = "Row {$rowNumber}: " . $e->getMessage();
                }
            }

            $_SESSION['message'] = importMessage('Student', $created, $skipped, $errors);
        } catch (Exception $e) {
            $_SESSION['error'] = 'Student import failed: ' . $e->getMessage();
        }
    }

    elseif ($action === 'edit_student_number') {
        $id = (int)($_POST['id'] ?? 0);
        $student_number = trim((string)($_POST['student_number'] ?? ''));
        $student_name = trim((string)($_POST['student_name'] ?? ''));
        $section = trim((string)($_POST['section'] ?? ''));
        $assigned_teacher_ids = $_POST['teacher_ids'] ?? [];
        $assigned_subject_ids = $_POST['subject_ids'] ?? [];
        $department = $admin_role === 'shs_admin' ? 'shs' : 'college';
        $student_number_length = $department === 'shs' ? 12 : 11;
        $condition = $admin_role === 'shs_admin' ? "department = 'shs'" : ($admin_role === 'college_admin' ? "department = 'college'" : '1=1');

        if ($id <= 0) {
            $_SESSION['error'] = 'Student number record is invalid.';
        } elseif ($student_number === '') {
            $_SESSION['error'] = 'Student number is required.';
        } elseif (!preg_match('/^\d{' . $student_number_length . '}$/', $student_number)) {
            $_SESSION['error'] = 'Student number must be exactly ' . $student_number_length . ' digits.';
        } else {
            $check = $conn->prepare('SELECT id FROM student_numbers WHERE student_number = ? AND id <> ? LIMIT 1');
            $check->bind_param('si', $student_number, $id);
            $check->execute();

            if ($check->get_result()->fetch_assoc()) {
                $_SESSION['error'] = 'This student number already exists.';
            } else {
                $student_name_value = $student_name !== '' ? $student_name : null;
                $section_value = $section !== '' ? $section : null;
                $update = $conn->prepare("UPDATE student_numbers SET student_number = ?, student_name = ?, section = ?, department = ? WHERE id = ? AND {$condition}");
                $update->bind_param('ssssi', $student_number, $student_name_value, $section_value, $department, $id);
                $update->execute();
                syncStudentAssignments($conn, $id, is_array($assigned_subject_ids) ? $assigned_subject_ids : [], $dept_sql_condition, $subject_visibility, is_array($assigned_teacher_ids) ? $assigned_teacher_ids : []);
                $_SESSION['message'] = $update->affected_rows >= 0 ? 'Student number updated successfully.' : 'Student number was not updated.';
            }
        }
    }

    elseif ($action === 'update_section_assignments') {
        $section = trim((string)($_POST['section'] ?? ''));
        $assigned_subject_ids = $_POST['subject_ids'] ?? [];
        $selected_subject_ids = array_values(array_unique(array_filter(array_map('intval', is_array($assigned_subject_ids) ? $assigned_subject_ids : []), fn($id) => $id > 0)));
        $condition = $admin_role === 'shs_admin' ? "department = 'shs'" : ($admin_role === 'college_admin' ? "department = 'college'" : "department IN ('college', 'shs')");
        $section_condition = $section === 'Unassigned Section'
            ? "({$condition}) AND (section IS NULL OR section = '')"
            : "({$condition}) AND section = '" . $conn->real_escape_string($section) . "'";

        $students_in_section = $conn->query("SELECT id FROM student_numbers WHERE {$section_condition} AND deleted_at IS NULL");
        if ($students_in_section) {
            $updated_student_count = 0;
            while ($student_row = $students_in_section->fetch_assoc()) {
                $updated_student_count++;
                syncStudentAssignments($conn, (int)$student_row['id'], $selected_subject_ids, $dept_sql_condition, $subject_visibility);
            }

            $_SESSION['message'] = 'Section assignments updated successfully.';
        } else {
            $_SESSION['error'] = 'Unable to update section assignments.';
        }
    }

    elseif ($action === 'delete_student_number') {
        $id = (int)($_POST['id'] ?? 0);
        $condition = $admin_role === 'shs_admin' ? "department = 'shs'" : ($admin_role === 'college_admin' ? "department = 'college'" : '1=1');
        $conn->query("UPDATE student_numbers SET deleted_at = NOW(), deleted_by_admin_id = {$admin_id} WHERE id = {$id} AND {$condition} AND deleted_at IS NULL");
        $_SESSION['message'] = 'Student moved to trash.';
    }

    elseif ($action === 'delete_student_section') {
        $section = trim((string)($_POST['section'] ?? ''));
        $condition = $admin_role === 'shs_admin' ? "department = 'shs'" : ($admin_role === 'college_admin' ? "department = 'college'" : "department IN ('college', 'shs')");
        $section_condition = $section === 'Unassigned Section'
            ? "({$condition}) AND (section IS NULL OR section = '')"
            : "({$condition}) AND section = '" . $conn->real_escape_string($section) . "'";

        $conn->query("UPDATE student_numbers SET deleted_at = NOW(), deleted_by_admin_id = {$admin_id} WHERE {$section_condition} AND deleted_at IS NULL");
        $_SESSION['message'] = 'Section moved to trash.';
    }

    elseif ($action === 'restore_student_number') {
        $id = (int)($_POST['id'] ?? 0);
        $condition = $admin_role === 'shs_admin' ? "department = 'shs'" : ($admin_role === 'college_admin' ? "department = 'college'" : '1=1');
        $conn->query("UPDATE student_numbers SET deleted_at = NULL, deleted_by_admin_id = NULL WHERE id = {$id} AND {$condition} AND deleted_at IS NOT NULL");
        $_SESSION['message'] = 'Student restored.';
    }

    elseif ($action === 'permanently_delete_student_number') {
        $id = (int)($_POST['id'] ?? 0);
        $condition = $admin_role === 'shs_admin' ? "department = 'shs'" : ($admin_role === 'college_admin' ? "department = 'college'" : '1=1');
        $conn->query("DELETE FROM student_numbers WHERE id = {$id} AND {$condition} AND deleted_at IS NOT NULL");
        $_SESSION['message'] = 'Student permanently deleted.';
    }

    elseif ($action === 'update_school_year') {
        $school_year = trim((string)($_POST['school_year'] ?? ''));
        if (!in_array($school_year, schoolYearChoices(), true)) {
            $_SESSION['error'] = 'Please choose one of the available school years.';
        } elseif (!preg_match('/^\d{4}-\d{4}$/', $school_year)) {
            $_SESSION['error'] = 'School year must use the format YYYY-YYYY, for example 2025-2026.';
        } else {
            [$start_year, $end_year] = array_map('intval', explode('-', $school_year));
            if ($end_year !== $start_year + 1) {
                $_SESSION['error'] = 'School year must be consecutive, for example 2025-2026.';
            } else {
                $stmt = $conn->prepare('UPDATE semesters SET academic_year = ?');
                $stmt->bind_param('s', $school_year);
                $stmt->execute();
                $_SESSION['message'] = 'School year updated successfully.';
            }
        }
    }
    
    header('Location: dashboard.php');
    exit;
}

// Get admin profile picture from database
$admin_query = $conn->query("SELECT username, email, profile_picture, role FROM admin_users WHERE id = $admin_id");
$admin_info = $admin_query->fetch_assoc();
$admin_name = $admin_info['username'] ?? 'Admin';
$admin_email = $admin_info['email'] ?? 'admin@aclc.edu.ph';

// Set default profile picture
$default_picture = '../images/default.png';
if (!file_exists($default_picture)) {
    $default_picture = '../images/default-avatar.png';
}

if (!empty($admin_info['profile_picture'])) {
    $profile_pic_path = '../uploads/' . $admin_info['profile_picture'];
    if (file_exists($profile_pic_path)) {
        $profile_pic = $profile_pic_path;
    } else {
        $profile_pic = $default_picture;
    }
} else {
    $profile_pic = $default_picture;
}

$admin_role = $admin_info['role'] ?? 'college_admin';

// ============================================
// ENSURE DATABASE HAS REQUIRED DATA
// ============================================
$sem_check = $conn->query("SELECT COUNT(*) as count FROM semesters")->fetch_assoc()['count'];
if ($sem_check == 0) {
    $conn->query("INSERT INTO semesters (semester_number, semester_name, is_active) VALUES 
        (1, '1st Semester', 1),
        (2, '2nd Semester', 0)");
}

$conn->query("UPDATE subjects SET semester_id = 1 WHERE semester_id IS NULL OR semester_id = 0");

// ============================================
// ROLE-BASED FILTERING FOR SUBJECTS IN MODALS
// ============================================

// Subjects for Add Teacher Modal
if ($admin_role === 'college_admin') {
    $all_subjects = $conn->query("
        SELECT s.*, sem.semester_name 
        FROM subjects s 
        LEFT JOIN semesters sem ON s.semester_id = sem.id 
        WHERE (s.department = 'college' OR s.department IS NULL OR s.department = '')
        ORDER BY sem.semester_number, s.subject_name
    ");
} elseif ($admin_role === 'shs_admin') {
    $all_subjects = $conn->query("
        SELECT s.*, sem.semester_name 
        FROM subjects s 
        LEFT JOIN semesters sem ON s.semester_id = sem.id 
        WHERE s.department = 'shs'
        ORDER BY sem.semester_number, s.subject_name
    ");
} else {
    $all_subjects = $conn->query("
        SELECT s.*, sem.semester_name 
        FROM subjects s 
        LEFT JOIN semesters sem ON s.semester_id = sem.id 
        ORDER BY sem.semester_number, s.subject_name
    ");
}

// Subjects master list
if ($admin_role === 'college_admin') {
    $subjects = $conn->query("
        SELECT s.*, sem.semester_name, sem.semester_number,
               (SELECT COUNT(DISTINCT teacher_id) 
                FROM teacher_subjects 
                WHERE subject_id = s.id) as teacher_count
        FROM subjects s
        LEFT JOIN semesters sem ON s.semester_id = sem.id
        WHERE (s.department = 'college' OR s.department IS NULL OR s.department = '')
        ORDER BY sem.semester_number, s.subject_name
    ");
} elseif ($admin_role === 'shs_admin') {
    $subjects = $conn->query("
        SELECT s.*, sem.semester_name, sem.semester_number,
               (SELECT COUNT(DISTINCT teacher_id) 
                FROM teacher_subjects 
                WHERE subject_id = s.id) as teacher_count
        FROM subjects s
        LEFT JOIN semesters sem ON s.semester_id = sem.id
        WHERE s.department = 'shs'
        ORDER BY sem.semester_number, s.subject_name
    ");
} else {
    $subjects = $conn->query("
        SELECT s.*, sem.semester_name, sem.semester_number,
               (SELECT COUNT(DISTINCT teacher_id) 
                FROM teacher_subjects 
                WHERE subject_id = s.id) as teacher_count
        FROM subjects s
        LEFT JOIN semesters sem ON s.semester_id = sem.id
        ORDER BY sem.semester_number, s.subject_name
    ");
}

// Teachers query with role-based filtering
$teachers = $conn->query("
    SELECT t.*, 
           COUNT(DISTINCT s.id) as subject_count,
           GROUP_CONCAT(DISTINCT s.subject_name SEPARATOR '||') as subject_names,
           GROUP_CONCAT(DISTINCT s.subject_code SEPARATOR '||') as subject_codes,
           GROUP_CONCAT(DISTINCT s.id SEPARATOR '||') as subject_ids,
           GROUP_CONCAT(DISTINCT s.is_active SEPARATOR '||') as subject_statuses,
           COUNT(DISTINCT e.id) as evaluation_count
    FROM teachers t
    LEFT JOIN teacher_subjects ts ON t.id = ts.teacher_id
    LEFT JOIN subjects s ON ts.subject_id = s.id AND {$subject_visibility}
    LEFT JOIN evaluations e ON t.id = e.teacher_id
    WHERE $dept_sql_condition
    GROUP BY t.id
    ORDER BY t.id ASC
");

// Total subjects count
if ($admin_role === 'college_admin') {
    $total_subjects_result = $conn->query("SELECT COUNT(*) as count FROM subjects WHERE department = 'college' OR department IS NULL OR department = ''");
} elseif ($admin_role === 'shs_admin') {
    $total_subjects_result = $conn->query("SELECT COUNT(*) as count FROM subjects WHERE department = 'shs'");
} else {
    $total_subjects_result = $conn->query("SELECT COUNT(*) as count FROM subjects");
}
$total_subjects = $total_subjects_result ? $total_subjects_result->fetch_assoc()['count'] : 0;

$student_number_condition = $admin_role === 'shs_admin' ? "department = 'shs'" : ($admin_role === 'college_admin' ? "department = 'college'" : '1=1');
$total_students_result = $conn->query("SELECT COUNT(*) as count FROM student_numbers WHERE {$student_number_condition} AND deleted_at IS NULL");
$total_students = $total_students_result ? (int)$total_students_result->fetch_assoc()['count'] : 0;

$parts = $conn->query("SELECT * FROM question_parts ORDER BY part_order");
$questions = $conn->query("SELECT q.*, p.part_name, p.part_number FROM questions q JOIN question_parts p ON q.part_id = p.id ORDER BY p.part_order, q.question_order");

// ============================================
// STATISTICS WITH ROLE FILTERING
// ============================================
if ($admin_role === 'college_admin') {
    $college_teachers = $teachers->num_rows;
    $shs_teachers = 0;
    $college_evaluations = $conn->query("SELECT COUNT(*) as count FROM evaluations e JOIN teachers t ON e.teacher_id = t.id WHERE t.department LIKE '%College%' AND t.department NOT LIKE '%Senior High%'")->fetch_assoc()['count'];
    $shs_evaluations = 0;
} elseif ($admin_role === 'shs_admin') {
    $college_teachers = 0;
    $shs_teachers = $teachers->num_rows;
    $college_evaluations = 0;
    $shs_evaluations = $conn->query("SELECT COUNT(*) as count FROM evaluations e JOIN teachers t ON e.teacher_id = t.id WHERE (t.department LIKE '%Senior High%' OR t.department = 'Senior High School' OR t.department LIKE '%SHS%')")->fetch_assoc()['count'];
} else {
    $college_teachers = $conn->query("SELECT COUNT(*) as count FROM teachers WHERE department LIKE '%College%' AND department NOT LIKE '%Senior High%'")->fetch_assoc()['count'];
    $shs_teachers = $conn->query("SELECT COUNT(*) as count FROM teachers WHERE department LIKE '%Senior High%' OR department = 'Senior High School' OR department LIKE '%SHS%'")->fetch_assoc()['count'];
    $college_evaluations = $conn->query("SELECT COUNT(*) as count FROM evaluations e JOIN teachers t ON e.teacher_id = t.id WHERE t.department LIKE '%College%' AND t.department NOT LIKE '%Senior High%'")->fetch_assoc()['count'];
    $shs_evaluations = $conn->query("SELECT COUNT(*) as count FROM evaluations e JOIN teachers t ON e.teacher_id = t.id WHERE t.department LIKE '%Senior High%' OR t.department = 'Senior High School' OR t.department LIKE '%SHS%'")->fetch_assoc()['count'];
}

// Get total evaluations for the current admin
if ($admin_role === 'college_admin') {
    $eval_query = mysqli_query($conn, "SELECT * FROM evaluations WHERE department='college'");
} elseif ($admin_role === 'shs_admin') {
    $eval_query = mysqli_query($conn, "SELECT * FROM evaluations WHERE department='shs'");
} else {
    $eval_query = mysqli_query($conn, "SELECT * FROM evaluations");
}
$total_evaluations = mysqli_num_rows($eval_query);

$active_semester_result = $conn->query("SELECT semester_number, academic_year FROM semesters WHERE is_active = 1 LIMIT 1");
$active_semester_row = ($active_semester_result && $active_semester_result->num_rows > 0) ? $active_semester_result->fetch_assoc() : null;
$active_semester = $active_semester_row ? (int)$active_semester_row['semester_number'] : 1;
$active_school_year = trim((string)($active_semester_row['academic_year'] ?? '')) ?: defaultAcademicYear();

$token_department = $admin_role === 'shs_admin' ? 'shs' : 'college';
$active_token_stmt = $conn->prepare("
    SELECT token_value, opens_at, expires_at, academic_year
    FROM evaluation_tokens
    WHERE department = ?
      AND used_at IS NULL
      AND expires_at > NOW()
    ORDER BY created_at DESC
    LIMIT 1
");
$active_token_stmt->bind_param('s', $token_department);
$active_token_stmt->execute();
$active_token_row = $active_token_stmt->get_result()->fetch_assoc();
$active_token_link = '';
if ($active_token_row && !empty($active_token_row['token_value'])) {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $base_path = rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '/webdev/admin/dashboard.php')), '/\\');
    $active_token_link = "{$scheme}://{$host}{$base_path}/index.php?token={$active_token_row['token_value']}";
}

$message = $_SESSION['message'] ?? '';
$error = $_SESSION['error'] ?? '';
unset($_SESSION['message'], $_SESSION['error']);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo ucfirst(str_replace('_', ' ', $admin_role)); ?> Dashboard</title>
    <link rel="icon" type="image/x-icon" href="../images/logo.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.8.1/font/bootstrap-icons.css">
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        .nav-tabs .nav-link { cursor: pointer; }
        .tab-pane { display: none; }
        .tab-pane.show.active { display: block; }
        .admin-main-container {
            padding-left: 284px;
            padding-top: 71px;
        }
        @media (max-width: 991.98px) {
            .admin-main-container {
                padding-left: 12px;
                padding-right: 12px;
                padding-top: 71px;
            }
        }
        body[data-theme="dark"] {
            background: #10131a;
            color: #e5e7eb;
        }
        body[data-theme="dark"] .card,
        body[data-theme="dark"] .modal-content,
        body[data-theme="dark"] .student-folder,
        body[data-theme="dark"] .student-teacher-option {
            background: #171b24;
            border-color: #2b3240;
            color: #e5e7eb;
        }
        body[data-theme="dark"] .text-muted {
            color: #a7b0c0 !important;
        }
        body[data-theme="dark"] .table {
            color: #e5e7eb;
        }
        body[data-theme="dark"] .bg-light,
        body[data-theme="dark"] .list-group-item,
        body[data-theme="dark"] .student-folder-toggle,
        body[data-theme="dark"] .teacher-card .card-header {
            background-color: #1f2430 !important;
            color: #f3f4f6 !important;
        }
        body[data-theme="dark"] .table > :not(caption) > * > * {
            background-color: transparent !important;
            border-color: #3a404b !important;
            color: #f3f4f6 !important;
        }
        body[data-theme="dark"] .table-striped > tbody > tr:nth-of-type(odd) > * {
            background-color: rgba(255,255,255,0.03) !important;
        }
        body[data-theme="dark"] .table-hover tbody tr:hover > * {
            background-color: rgba(255,255,255,0.08) !important;
            color: #fff !important;
        }
        body[data-theme="dark"] .form-control,
        body[data-theme="dark"] .form-select,
        body[data-theme="dark"] .input-group-text {
            background-color: #111827 !important;
            border-color: #374151 !important;
            color: #f3f4f6 !important;
        }
        body[data-theme="dark"] .form-control::placeholder {
            color: #9ca3af !important;
        }
        body[data-theme="dark"] .btn-outline-primary {
            border-color: #5f7cff;
            color: #9db0ff;
        }
        body[data-theme="dark"] .btn-outline-primary:hover {
            background: #5f7cff;
            color: #fff;
        }
        body[data-theme="dark"] .pagination .page-link {
            background: #171b24;
            border-color: #3a404b;
            color: #d7dce5;
        }
        body[data-theme="dark"] .pagination .page-item.active .page-link {
            background: <?php echo $primary_color; ?>;
            border-color: <?php echo $primary_color; ?>;
            color: #fff;
        }
        body[data-theme="dark"] .badge.bg-light,
        body[data-theme="dark"] .text-dark {
            background: #2f3643 !important;
            color: #f3f4f6 !important;
        }
        .stat-card {
            transition: transform 0.2s, box-shadow 0.2s;
            border: none;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            border-radius: 15px;
        }
        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 5px 20px rgba(0,0,0,0.15);
        }
        .role-badge {
            background: <?php echo $primary_color; ?>;
            color: white;
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 12px;
            margin-left: 10px;
        }
        .form-check-input:checked {
            background-color: #EC1F27;
            border-color: #EC1F27;
        }
        .form-check-input:focus {
            border-color: #EC1F27;
            box-shadow: 0 0 0 0.25rem rgba(236, 31, 39, 0.25);
        }
        #activeSemester1Label, #activeSemester2Label {
            transition: color 0.3s ease;
            cursor: pointer;
        }
        #activeSemester1Label i, #activeSemester2Label i {
            margin-right: 3px;
            transition: transform 0.2s ease;
        }
        #activeSemester1Label:hover i, #activeSemester2Label:hover i { transform: scale(1.1); }
        .gradient-role { background: <?php echo $gradient; ?> !important; color: white; }
        .btn-role-primary {
            background-color: <?php echo $primary_color; ?> !important;
            border-color: <?php echo $primary_color; ?> !important;
            color: white !important;
            transition: all 0.2s ease;
        }
        .btn-role-primary:hover {
            background-color: <?php echo $secondary_color; ?> !important;
            border-color: <?php echo $secondary_color; ?> !important;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
        }
        .btn-role-primary:active { transform: translateY(0); }
        .text-role-primary { color: <?php echo $primary_color; ?> !important; }
        .border-role-primary { border-color: <?php echo $primary_color; ?> !important; }
        .modal.fade .modal-dialog {
            transition: transform 0.3s ease-out;
            transform: translateY(-50px);
        }
        .modal.show .modal-dialog { transform: translateY(0); }
        .card { transition: all 0.2s ease; }
        .student-folder {
            border: 1px solid rgba(0,0,0,0.08);
            border-radius: 8px;
            overflow: hidden;
            background: #fff;
        }
        .student-folder-toggle {
            width: 100%;
            border: 0;
            background: #f8f9fa;
            padding: 12px 16px;
            text-align: left;
        }
        .student-folder-toggle:hover {
            background: <?php echo $primary_color; ?>10;
        }
        .student-folder-toggle .bi-chevron-down {
            transition: transform 0.2s ease;
        }
        .student-folder-toggle.collapsed .bi-chevron-down {
            transform: rotate(-90deg);
        }
        .student-folder-body {
            padding: 16px;
            border-top: 1px solid rgba(0,0,0,0.08);
        }
        .student-info-card {
            cursor: pointer;
            transition: transform 0.2s ease, box-shadow 0.2s ease, border-color 0.2s ease;
        }
        .student-info-card:hover {
            transform: translateY(-2px);
            border-color: <?php echo $primary_color; ?> !important;
            box-shadow: 0 6px 16px rgba(0,0,0,0.12);
        }
        .student-info-card .student-card-actions {
            cursor: default;
        }
        body[data-theme="dark"] .section-action-btn.btn-outline-primary {
            background: transparent !important;
            border-color: #7f96ff;
            color: #aebcff;
        }
        body[data-theme="dark"] .section-action-btn.btn-outline-primary:hover {
            background: rgba(127, 150, 255, 0.16) !important;
            color: #dbe4ff;
        }
        body[data-theme="dark"] .section-action-btn.btn-outline-danger {
            background: transparent !important;
            border-color: #fb7185;
            color: #fb7185;
        }
        body[data-theme="dark"] .section-action-btn.btn-outline-danger:hover {
            background: rgba(251, 113, 133, 0.16) !important;
            color: #fecdd3;
        }
        .student-teacher-option {
            border: 1px solid rgba(0,0,0,0.08);
            border-radius: 6px;
            padding: 8px 10px;
            margin-bottom: 8px;
            background: #fff;
        }
        .student-teacher-option:has(input:checked) {
            border-color: <?php echo $primary_color; ?>;
            background: <?php echo $primary_color; ?>08;
        }
        .student-teacher-subjects {
            display: none;
            margin-left: 26px;
            padding-top: 8px;
        }
        .student-teacher-option.is-open .student-teacher-subjects {
            display: block;
        }
        .table-hover tbody tr { transition: background-color 0.2s ease; }
        html { scroll-behavior: smooth; }
        @keyframes spin {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }
        .spinner-border { animation: spin 1s linear infinite; }
        .progress-bar { transition: width 0.6s ease; }
        .alert { animation: fadeInDown 0.3s ease forwards; }
        @keyframes fadeInDown {
            from {
                opacity: 0;
                transform: translateY(-20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        .subject-checkbox-item {
            transition: background-color 0.2s ease;
            padding: 5px;
            border-radius: 8px;
        }
        .subject-checkbox-item:hover { background-color: <?php echo $primary_color; ?>10; }
        .teacher-card { transition: all 0.2s ease; }
        .teacher-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
        }
        .comment-card { transition: all 0.2s ease; }
        .comment-card:hover { box-shadow: 0 2px 8px rgba(0,0,0,0.1); }
        .rating-stars i {
            transition: transform 0.2s ease;
        }
        .rating-stars i:hover { transform: scale(1.2); }
        .btn {
            transition: all 0.2s ease;
        }
        .btn:hover { transform: translateY(-2px); }
        .btn:active { transform: translateY(0); }
        .form-control:focus, .form-select:focus {
            border-color: <?php echo $primary_color; ?>;
            box-shadow: 0 0 0 0.2rem <?php echo $primary_color; ?>25;
        }
        .input-group input:focus { box-shadow: none; }
        .list-group-item { transition: all 0.2s ease; }
        .list-group-item:hover {
            background-color: <?php echo $primary_color; ?>10;
            transform: translateX(2px);
        }
        .card-header.bg-light {
            background-color: #f8f9fa !important;
            border-bottom: 2px solid <?php echo $primary_color; ?>;
        }
        .card-header i { margin-right: 5px; }
        .bi-star-fill { color: #ffc107; }
        .bi-building, .bi-backpack, .bi-people { font-size: 0.8rem; }
        .card.shadow-sm { transition: all 0.3s ease; }
        .card.shadow-sm:hover {
            transform: translateY(-3px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.1) !important;
        }
        .modal-backdrop { z-index: 1040 !important; }
        .modal { z-index: 1050 !important; }
        @media print {
            @page {
                margin: 14mm;
            }
            body.printing-selected-comments,
            body.printing-selected-comments * {
                background: #fff !important;
            }
            body.printing-selected-comments > :not(#selectedCommentsPrintReport) {
                display: none !important;
            }
            body.printing-selected-comments #selectedCommentsPrintReport {
                display: block !important;
                color: #111827 !important;
                font-family: 'Segoe UI', Arial, sans-serif !important;
            }
            body.printing-selected-comments .selected-print-header {
                border-bottom: 2px solid <?php echo $primary_color; ?> !important;
                margin-bottom: 16px !important;
                padding-bottom: 12px !important;
            }
            body.printing-selected-comments .selected-print-brand {
                margin-bottom: 14px !important;
                text-align: center !important;
            }
            body.printing-selected-comments .selected-print-brand img {
                display: block !important;
                height: 80px !important;
                margin: 0 auto 8px !important;
                object-fit: contain !important;
            }
            body.printing-selected-comments .selected-print-brand-title {
                color: #111827 !important;
                font-size: 18px !important;
                font-weight: 700 !important;
            }
            body.printing-selected-comments .selected-print-kicker {
                color: #6b7280 !important;
                font-size: 11px !important;
                font-weight: 700 !important;
                letter-spacing: 0 !important;
                text-transform: uppercase !important;
            }
            body.printing-selected-comments .selected-print-title {
                color: #111827 !important;
                font-size: 22px !important;
                font-weight: 700 !important;
                margin: 2px 0 4px !important;
            }
            body.printing-selected-comments .selected-print-meta {
                color: #4b5563 !important;
                font-size: 12px !important;
            }
            body.printing-selected-comments .selected-print-card {
                border: 1px solid #d7dce5 !important;
                border-radius: 6px !important;
                margin-bottom: 12px !important;
                overflow: hidden !important;
                break-inside: avoid !important;
                page-break-inside: avoid !important;
            }
            body.printing-selected-comments .selected-print-card-header {
                align-items: center !important;
                background: #f7f8fb !important;
                border-bottom: 1px solid #d7dce5 !important;
                display: flex !important;
                justify-content: space-between !important;
                gap: 12px !important;
                padding: 9px 12px !important;
            }
            body.printing-selected-comments .selected-print-student {
                color: #111827 !important;
                font-size: 13px !important;
                font-weight: 700 !important;
            }
            body.printing-selected-comments .selected-print-subject {
                color: #6b7280 !important;
                font-size: 11px !important;
                margin-top: 2px !important;
            }
            body.printing-selected-comments .selected-print-rating {
                border-radius: 999px !important;
                font-size: 12px !important;
                font-weight: 700 !important;
                padding: 4px 10px !important;
                white-space: nowrap !important;
            }
            body.printing-selected-comments .selected-print-rating.rating-success {
                border: 1px solid #198754 !important;
                color: #198754 !important;
            }
            body.printing-selected-comments .selected-print-rating.rating-info {
                border: 1px solid #0dcaf0 !important;
                color: #087990 !important;
            }
            body.printing-selected-comments .selected-print-rating.rating-warning {
                border: 1px solid #ffc107 !important;
                color: #997404 !important;
            }
            body.printing-selected-comments .selected-print-rating.rating-danger {
                border: 1px solid #dc3545 !important;
                color: #dc3545 !important;
            }
            body.printing-selected-comments .selected-print-rating.rating-secondary {
                border: 1px solid #6c757d !important;
                color: #6c757d !important;
            }
            body.printing-selected-comments .selected-print-comment {
                color: #1f2937 !important;
                font-size: 13px !important;
                line-height: 1.55 !important;
                padding: 12px !important;
            }
            body.printing-selected-comments .selected-print-comment-label {
                color: #4b5563 !important;
                display: block !important;
                font-size: 11px !important;
                font-weight: 700 !important;
                margin-bottom: 4px !important;
                text-transform: uppercase !important;
            }
            body.printing-selected-comments .selected-print-empty {
                color: #6b7280 !important;
                font-style: italic !important;
            }
            body.printing-selected-comments #teacherCommentsModal {
                display: none !important;
            }
        }
        @media screen {
            #selectedCommentsPrintReport {
                display: none;
            }
        }
        @media print {
            body.printing-selected-comments #selectedCommentsPrintReport * {
                visibility: visible !important;
                box-shadow: none !important;
                text-shadow: none !important;
                transform: none !important;
            }
        }
        @media print and (max-width: 1px) {
            body.printing-selected-comments #teacherCommentsModal {
                display: block !important;
                position: absolute !important;
                inset: 0 auto auto 0 !important;
                width: 100% !important;
                height: auto !important;
                overflow: visible !important;
                opacity: 1 !important;
                background: #fff !important;
            }
            body.printing-selected-comments .modal-backdrop,
            body.printing-selected-comments #teacherCommentsModal .modal-footer,
            body.printing-selected-comments #teacherCommentsModal .btn-close,
            body.printing-selected-comments #teacherCommentsModal .comment-select,
            body.printing-selected-comments #teacherCommentsContent > .row,
            body.printing-selected-comments .comment-print-item > .card-header,
            body.printing-selected-comments .comment-print-item > .card-body,
            body.printing-selected-comments #teacherCommentsModal .comment-print-item:not(.print-selected) {
                display: none !important;
            }
            body.printing-selected-comments #teacherCommentsModal .modal-dialog {
                max-width: none !important;
                width: 100% !important;
                margin: 0 !important;
                transform: none !important;
            }
            body.printing-selected-comments #teacherCommentsModal .modal-content {
                border: 0 !important;
                border-radius: 0 !important;
            }
            body.printing-selected-comments #teacherCommentsModal .modal-header {
                display: block !important;
                background: #fff !important;
                color: #1f2937 !important;
                border-bottom: 2px solid <?php echo $primary_color; ?> !important;
                padding: 0 0 14px 0 !important;
                margin-bottom: 18px !important;
            }
            body.printing-selected-comments #teacherCommentsModal .modal-title {
                color: #1f2937 !important;
                font-size: 20px !important;
                font-weight: 700 !important;
            }
            body.printing-selected-comments #teacherCommentsModal .modal-body {
                padding: 0 !important;
                overflow: visible !important;
            }
            body.printing-selected-comments .comment-print-item {
                display: block !important;
                break-inside: avoid !important;
                page-break-inside: avoid !important;
                border: 1px solid #d9dee8 !important;
                border-radius: 4px !important;
                margin-bottom: 14px !important;
            }
            body.printing-selected-comments .selected-comment-print-layout {
                display: block !important;
                padding: 12px !important;
                font-size: 12px !important;
                line-height: 1.45 !important;
            }
            body.printing-selected-comments .selected-comment-print-layout .print-field {
                margin-bottom: 8px !important;
            }
            body.printing-selected-comments .selected-comment-print-layout .print-label {
                display: block !important;
                color: #4b5563 !important;
                font-size: 11px !important;
                font-weight: 700 !important;
                text-transform: uppercase !important;
                margin-bottom: 2px !important;
            }
            body.printing-selected-comments .selected-comment-print-layout .print-value {
                color: #111827 !important;
            }
        }
    </style>
    <?php renderAdminUiStyles($primary_color); ?>
</head>
<body>
    <div id="selectedCommentsPrintReport" aria-hidden="true"></div>
    <?php renderAdminTopbar([
        'title' => $dept_display_name . ' Dashboard',
        'profile_pic' => $profile_pic,
        'admin_name' => $admin_name,
        'admin_email' => $admin_email,
        'admin_role' => $admin_role,
        'primary_color' => $primary_color,
        'generate_link' => true,
        'generate_as_modal' => true,
    ]); ?>

    <?php renderAdminSidebar([
        'mode' => 'dashboard',
        'active' => 'dashboard',
        'dashboard_page' => true,
        'profile_pic' => $profile_pic,
        'admin_name' => $admin_name,
        'admin_role' => $admin_role,
    ]); ?>

    <div class="container-fluid mt-4 admin-main-container">
        <?php if ($message): ?>
            <div class="alert alert-success alert-dismissible fade show"><?= $message ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-danger alert-dismissible fade show"><?= $error ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
        <?php endif; ?>
        <!-- Statistics Cards -->
        <div class="row mb-4">
            <?php if ($admin_role === 'college_admin' || $admin_role === 'super_admin'): ?>
            <div class="col-md-3">
                <div class="card stat-card" style="background: <?php echo $gradient; ?>; color: white;">
                    <div class="card-body">
                        <h2><?= $college_teachers ?></h2>
                        <small>College Teachers</small>
                        <i class="bi bi-mortarboard float-end stat-icon"></i>
                    </div>
                </div>
            </div>
            <?php endif; ?>
            
            <?php if ($admin_role === 'shs_admin' || $admin_role === 'super_admin'): ?>
            <div class="col-md-3">
                <div class="card stat-card" style="background: <?php echo $gradient; ?>; color: white;">
                    <div class="card-body">
                        <h2><?= $shs_teachers ?></h2>
                        <small>Senior High Teachers</small>
                        <i class="bi bi-backpack float-end stat-icon"></i>
                    </div>
                </div>
            </div>
            <?php endif; ?>
            
            <div class="col-md-3">
                <div class="card stat-card" style="background: <?php echo $gradient; ?>; color: white;">
                    <div class="card-body">
                        <h2><?= $total_students ?></h2>
                        <small>Total Student</small>
                        <i class="bi bi-person-badge float-end stat-icon"></i>
                    </div>
                </div>
            </div>
            
            <div class="col-md-3">
                <div class="card stat-card" style="background: <?php echo $gradient; ?>; color: white;">
                    <div class="card-body">
                        <h2><?= $total_subjects ?></h2>
                        <small>Total Subjects</small>
                        <i class="bi bi-book float-end stat-icon"></i>
                    </div>
                </div>
            </div>

            <?php if ($admin_role === 'college_admin' || $admin_role === 'super_admin'): ?>
            <div class="col-md-3">
                <div class="card stat-card" style="background: <?php echo $gradient; ?>; color: white;">
                    <div class="card-body">
                        <h2><?= $college_evaluations ?></h2>
                        <small>College Evaluations</small>
                        <i class="bi bi-clipboard-check float-end stat-icon"></i>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <?php if ($admin_role === 'shs_admin' || $admin_role === 'super_admin'): ?>
            <div class="col-md-3">
                <div class="card stat-card" style="background: <?php echo $gradient; ?>; color: white;">
                    <div class="card-body">
                        <h2><?= $shs_evaluations ?></h2>
                        <small>SHS Evaluations</small>
                        <i class="bi bi-journal-check float-end stat-icon"></i>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </div>
        
        <div class="tab-content">
            <!-- DASHBOARD TAB -->
<div class="tab-pane fade show active" id="dashboard">
    <div class="row g-2">
        <div class="col-md-9">
            <div class="card mb-2 h-100">
                <div class="card-header text-white gradient-role py-1 px-3">
                    <i class="bi bi-clock-history"></i> Recent Evaluations
                </div>
                <div class="card-body p-0">
                    <?php
                    if ($admin_role === 'college_admin') {
                        $activity_condition = "t.department LIKE '%College%' AND t.department NOT LIKE '%Senior High%'";
                    } elseif ($admin_role === 'shs_admin') {
                        $activity_condition = "(t.department LIKE '%Senior High%' OR t.department = 'Senior High School' OR t.department LIKE '%SHS%')";
                    } else {
                        $activity_condition = "1=1";
                    }
                    
                    $recent_evals = $conn->query("
                        SELECT 
                            e.id,
                            e.evaluation_date,
                            e.evaluator_name,
                            e.student_number,
                            e.comments,
                            t.name as teacher_name,
                            t.department,
                            s.subject_name,
                            COALESCE(AVG(a.rating), 0) as avg_rating
                        FROM evaluations e
                        JOIN teachers t ON e.teacher_id = t.id
                        LEFT JOIN subjects s ON e.subject_id = s.id
                        LEFT JOIN answers a ON e.id = a.evaluation_id
                        WHERE $activity_condition
                        GROUP BY e.id
                        ORDER BY e.evaluation_date DESC
                        LIMIT 30
                    ");
                    ?>
                    <div>
                        <?php if ($recent_evals && $recent_evals->num_rows > 0): ?>
                            <div class="list-group list-group-flush" id="recentEvaluationsList">
                                <?php while($eval = $recent_evals->fetch_assoc()): 
                                    $recent_eval_payload = [
                                        'id' => (int)$eval['id'],
                                        'teacher_name' => $eval['teacher_name'],
                                        'department' => $eval['department'],
                                        'subject_name' => $eval['subject_name'] ?: 'General Evaluation',
                                        'evaluation_date' => date('F d, Y h:i A', strtotime($eval['evaluation_date'])),
                                        'student_number' => maskStudentNumber($eval['student_number'] ?? ''),
                                        'evaluator_name' => (!empty($eval['evaluator_name']) && strtolower((string)$eval['evaluator_name']) !== 'anonymous') ? $eval['evaluator_name'] : 'Anonymous',
                                        'avg_rating' => number_format((float)$eval['avg_rating'], 2),
                                        'comments' => trim((string)($eval['comments'] ?? '')),
                                    ];
                                ?>
                                    <div class="list-group-item py-1 px-3 recent-evaluation-item" role="button" tabindex="0" data-evaluation='<?= htmlspecialchars(json_encode($recent_eval_payload), ENT_QUOTES) ?>' onclick="openRecentEvaluationModal(this)" onkeydown="if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); openRecentEvaluationModal(this); }">
                                        <div class="d-flex justify-content-between align-items-start">
                                            <div><strong class="small"><?= htmlspecialchars($eval['teacher_name']) ?></strong></div>
                                            <small class="text-muted"><?= date('M d', strtotime($eval['evaluation_date'])) ?></small>
                                        </div>
                                        <div class="d-flex justify-content-between align-items-center mt-1">
                                            <div>
                                                <?php if($eval['subject_name']): ?>
                                                    <span class="badge bg-secondary" style="font-size: 0.65rem;"><?= htmlspecialchars($eval['subject_name']) ?></span>
                                                <?php endif; ?>
                                            </div>
                                            <div class="text-end">
                                                <span class="fw-bold small" style="color: <?php echo $primary_color; ?>;"><?= number_format($eval['avg_rating'], 1) ?></span>
                                                <div class="d-inline-block ms-1">
                                                    <?php 
                                                    $rating = round($eval['avg_rating']);
                                                    for($i = 1; $i <= 5; $i++): 
                                                        if($i <= $rating): ?>
                                                            <i class="bi bi-star-fill text-warning" style="font-size: 0.55rem;"></i>
                                                        <?php else: ?>
                                                            <i class="bi bi-star text-warning" style="font-size: 0.55rem;"></i>
                                                        <?php endif; ?>
                                                    <?php endfor; ?>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="mt-1">
                                            <small class="text-muted" style="font-size: 0.7rem;">
                                                <i class="bi bi-person-badge"></i> <?= htmlspecialchars(maskStudentNumber($eval['student_number'] ?? '')) ?>
                                                <?php if (!empty($eval['evaluator_name']) && strtolower((string)$eval['evaluator_name']) !== 'anonymous'): ?>
                                                    <span class="ms-2"><i class="bi bi-person-circle"></i> <?= htmlspecialchars($eval['evaluator_name']) ?></span>
                                                <?php endif; ?>
                                            </small>
                                        </div>
                                    </div>
                                <?php endwhile; ?>
                            </div>
                            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 px-3 py-2 border-top" id="recentEvaluationsPaginationWrap">
                                <small class="text-muted" id="recentEvaluationsPageInfo"></small>
                                <nav aria-label="Recent evaluations pagination">
                                    <ul class="pagination pagination-sm mb-0" id="recentEvaluationsPagination"></ul>
                                </nav>
                            </div>
                        <?php else: ?>
                            <div class="text-center py-3">
                                <i class="bi bi-inbox text-muted"></i>
                                <p class="text-muted small mb-0">No recent evaluations</p>
                                <small class="text-muted">in <?= $dept_display_name ?> dept</small>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="col-md-3">
            <?php if ($admin_role === 'college_admin' || $admin_role === 'super_admin'): ?>
            <div class="card mb-2">
                <div class="card-header text-white gradient-role py-2">
                    <i class="bi bi-trophy"></i> Top 3 College
                </div>
                <div class="card-body p-2">
                    <?php 
                    $top_college = $conn->query("
                        SELECT t.name, AVG(a.rating) as avg_rating, COUNT(DISTINCT e.id) as eval_count,
                               MAX(e.evaluation_date) as latest_eval
                        FROM teachers t 
                        JOIN evaluations e ON t.id = e.teacher_id 
                        JOIN answers a ON e.id = a.evaluation_id 
                        WHERE t.department LIKE '%College%' AND t.department NOT LIKE '%Senior High%' 
                        GROUP BY t.id 
                        ORDER BY avg_rating DESC 
                        LIMIT 3
                    "); 
                    ?>
                    <?php if ($top_college && $top_college->num_rows > 0): ?>
                        <?php $rank=1; while($row = $top_college->fetch_assoc()): ?>
                            <div class="d-flex justify-content-between align-items-center <?= $rank < 3 ? 'border-bottom pb-2 mb-2' : '' ?>">
                                <div class="d-flex align-items-center">
                                    <div class="me-2 text-center" style="min-width: 28px;">
                                        <?php if($rank == 1): ?>
                                            <i class="bi bi-trophy-fill text-warning"></i>
                                        <?php elseif($rank == 2): ?>
                                            <i class="bi bi-trophy-fill text-secondary"></i>
                                        <?php else: ?>
                                            <i class="bi bi-trophy-fill" style="color: #cd7f32;"></i>
                                        <?php endif; ?>
                                    </div>
                                    <div>
                                        <strong><?= htmlspecialchars($row['name']) ?></strong><br>
                                        <small class="text-muted"><?= date('M d', strtotime($row['latest_eval'])) ?></small>
                                    </div>
                                </div>
                                <div class="text-end">
                                    <span class="fw-bold" style="color: <?php echo $primary_color; ?>;"><?= number_format($row['avg_rating'], 1) ?></span>
                                    <div>
                                        <?php 
                                        $rating = round($row['avg_rating']);
                                        for($i = 1; $i <= 5; $i++): 
                                            if($i <= $rating): ?>
                                                <i class="bi bi-star-fill text-warning" style="font-size: 0.6rem;"></i>
                                            <?php else: ?>
                                                <i class="bi bi-star text-warning" style="font-size: 0.6rem;"></i>
                                            <?php endif; ?>
                                        <?php endfor; ?>
                                    </div>
                                </div>
                            </div>
                        <?php $rank++; endwhile; ?>
                    <?php else: ?>
                        <p class="text-muted text-center py-2 mb-0 small">No evaluations yet</p>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>
            
            <?php if ($admin_role === 'shs_admin' || $admin_role === 'super_admin'): ?>
            <div class="card mb-2">
                <div class="card-header text-white gradient-role py-2">
                    <i class="bi bi-trophy"></i> Top 3 SHS
                </div>
                <div class="card-body p-2">
                    <?php 
                    $top_shs = $conn->query("
                        SELECT t.name, AVG(a.rating) as avg_rating, COUNT(DISTINCT e.id) as eval_count,
                               MAX(e.evaluation_date) as latest_eval
                        FROM teachers t 
                        JOIN evaluations e ON t.id = e.teacher_id 
                        JOIN answers a ON e.id = a.evaluation_id 
                        WHERE (t.department LIKE '%Senior High%' OR t.department = 'Senior High School' OR t.department LIKE '%SHS%') 
                        GROUP BY t.id 
                        ORDER BY avg_rating DESC 
                        LIMIT 3
                    "); 
                    ?>
                    <?php if ($top_shs && $top_shs->num_rows > 0): ?>
                        <?php $rank=1; while($row = $top_shs->fetch_assoc()): ?>
                            <div class="d-flex justify-content-between align-items-center <?= $rank < 3 ? 'border-bottom pb-2 mb-2' : '' ?>">
                                <div class="d-flex align-items-center">
                                    <div class="me-2 text-center" style="min-width: 28px;">
                                        <?php if($rank == 1): ?>
                                            <i class="bi bi-trophy-fill text-warning"></i>
                                        <?php elseif($rank == 2): ?>
                                            <i class="bi bi-trophy-fill text-secondary"></i>
                                        <?php else: ?>
                                            <i class="bi bi-trophy-fill" style="color: #cd7f32;"></i>
                                        <?php endif; ?>
                                    </div>
                                    <div>
                                        <strong><?= htmlspecialchars($row['name']) ?></strong><br>
                                        <small class="text-muted"><?= date('M d', strtotime($row['latest_eval'])) ?></small>
                                    </div>
                                </div>
                                <div class="text-end">
                                    <span class="fw-bold" style="color: <?php echo $primary_color; ?>;"><?= number_format($row['avg_rating'], 1) ?></span>
                                    <div>
                                        <?php 
                                        $rating = round($row['avg_rating']);
                                        for($i = 1; $i <= 5; $i++): 
                                            if($i <= $rating): ?>
                                                <i class="bi bi-star-fill text-warning" style="font-size: 0.6rem;"></i>
                                            <?php else: ?>
                                                <i class="bi bi-star text-warning" style="font-size: 0.6rem;"></i>
                                            <?php endif; ?>
                                        <?php endfor; ?>
                                    </div>
                                </div>
                            </div>
                        <?php $rank++; endwhile; ?>
                    <?php else: ?>
                        <p class="text-muted text-center py-2 mb-0 small">No evaluations yet</p>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- TEACHERS TAB -->
<div class="tab-pane fade" id="teachers">
    <div class="card">
        <div class="card-header text-white gradient-role">
            <h5 class="mb-0"><i class="bi bi-people"></i> Manage Teachers (<?= $dept_display_name ?>)</h5>
        </div>
        <div class="card-body">
            <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-1">
                <div class="input-group" style="width: 500px;">
                    <span class="input-group-text bg-white border-end-0"><i class="bi bi-search text-muted"></i></span>
                    <input type="text" class="form-control border-start-0" id="teacherSearchInput" placeholder="Search teachers..." onkeyup="searchTeachers()">
                    <button class="btn btn-outline-secondary" type="button" onclick="clearTeacherSearch()"><i class="bi bi-x-lg"></i></button>
                </div>
                <div class="text-center flex-grow-1 mx-2">
                    <h5 class="mb-1">
                        <span class="badge" style="color: white; padding: 8px 15px; font-size: 1rem; background: <?php echo $gradient; ?>;">
                            <i class="bi <?php echo $dept_icon; ?>"></i> <?= $dept_display_name ?>
                        </span>
                    </h5>
                    <small class="text-muted" id="teacherCountDisplay"><?= $teachers->num_rows ?> teachers</small>
                </div>
                <div class="d-flex gap-1">
                    <button class="btn btn-outline-success" data-bs-toggle="modal" data-bs-target="#importTeachersModal">
                        <i class="bi bi-file-earmark-spreadsheet"></i> Upload Excel
                    </button>
                    <button class="btn btn-role-primary" data-bs-toggle="modal" data-bs-target="#addTeacherModal">
                        <i class="bi bi-plus-circle"></i> Add Teacher
                    </button>
                </div>
            </div>
            
            <div class="table-responsive">
                <table class="table table-striped table-hover" style="text-align:center;">
                    <thead>
                        <tr><th>Name</th><th>Department</th><th>Email</th><th>Subjects</th><th>Evaluations</th><th>Actions</th></tr>
                    </thead>
                    <tbody id="teachersTableBody">
                        <?php 
                        $teachers->data_seek(0);
                        while($t = $teachers->fetch_assoc()): 
                            $subject_names = $t['subject_names'] ? explode('||', $t['subject_names']) : [];
                            $subject_codes = $t['subject_codes'] ? explode('||', $t['subject_codes']) : [];
                            $subject_ids = $t['subject_ids'] ? explode('||', $t['subject_ids']) : [];
                            $subject_statuses = $t['subject_statuses'] ? explode('||', $t['subject_statuses']) : [];
                            $subject_count = count($subject_names);
                        ?>
                        <tr class="teacher-row" data-id="<?= $t['id'] ?>" data-name="<?= htmlspecialchars(strtolower($t['name'])) ?>" data-department="<?= htmlspecialchars(strtolower($t['department'])) ?>" data-email="<?= htmlspecialchars(strtolower($t['email'])) ?>">
                            <td><strong><?= htmlspecialchars($t['name']) ?></strong></td>
                            <td><?= htmlspecialchars($t['department']) ?></td>
                            <td><?= htmlspecialchars($t['email']) ?></td>
                            <td class="text-center">
                                <?php if ($subject_count > 0): ?>
                                    <span class="badge bg-primary"><?= $subject_count ?> subject<?= $subject_count > 1 ? 's' : '' ?></span>
                                    <button class="btn btn-sm btn-outline-info ms-2" onclick='showTeacherSubjects(<?= $t['id'] ?>, "<?= addslashes($t['name']) ?>", <?= json_encode($subject_names) ?>, <?= json_encode($subject_codes) ?>, <?= json_encode($subject_statuses) ?>)'>
                                        <i class="bi bi-eye"></i>
                                    </button>
                                <?php else: ?>
                                    <span class="badge bg-secondary">0 subjects</span>
                                <?php endif; ?>
                            </td>
                            <td><span class="badge bg-info"><?= $t['evaluation_count'] ?> evaluation<?= $t['evaluation_count'] != 1 ? 's' : '' ?></span></td>
                            <td class="action-btns" style="display: flex; gap: 8px; justify-content: center;">
                                <button class="btn btn-sm btn-outline-primary edit-teacher-btn" 
                                        data-id="<?= $t['id'] ?>"
                                        data-name="<?= htmlspecialchars($t['name']) ?>"
                                        data-department="<?= htmlspecialchars($t['department']) ?>"
                                        data-email="<?= htmlspecialchars($t['email']) ?>"
                                        data-subject-ids='<?= json_encode($subject_ids) ?>'>
                                    <i class="bi bi-pencil-square"></i>
                                </button>
                                <?php if ($t['evaluation_count'] == 0 && ($admin_role === 'super_admin' || ($admin_role === 'college_admin' && stripos($t['department'], 'college') !== false) || ($admin_role === 'shs_admin' && (stripos($t['department'], 'senior high') !== false || stripos($t['department'], 'shs') !== false)))): ?>
                                    <button class="btn btn-sm btn-outline-danger" onclick="deleteTeacher(<?= $t['id'] ?>, '<?= addslashes($t['name']) ?>')">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
            <div id="teachersNoResults" class="alert alert-info text-center" style="display: none;">
                <i class="bi bi-info-circle"></i> No teachers found matching your search.
            </div>
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mt-3" id="teachersPaginationWrap">
                <small class="text-muted" id="teachersPageInfo"></small>
                <nav aria-label="Teachers pagination">
                    <ul class="pagination pagination-sm mb-0" id="teachersPagination"></ul>
                </nav>
            </div>
        </div>
    </div>
</div>

<!-- SUBJECTS TAB -->
<div class="tab-pane fade" id="subjects">
    <div class="card">
        <div class="card-header text-white d-flex justify-content-between align-items-center gradient-role">
            <h5 class="mb-0"><i class="bi bi-book"></i> Subjects Master List</h5>
            <button class="btn btn-light btn-sm" data-bs-toggle="modal" data-bs-target="#addSubjectModal">
                <i class="bi bi-plus-circle"></i> Add New Subject
            </button>
        </div>
        <div class="card-body">
            <!-- Semester navigation -->
            <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-1">
                <div class="input-group" style="width: 500px;">
                    <span class="input-group-text bg-white border-end-0"><i class="bi bi-search text-muted"></i></span>
                    <input type="text" class="form-control border-start-0" id="subjectSearchInput" placeholder="Search subjects by name or code..." onkeyup="searchSubjects()">
                    <button class="btn btn-outline-secondary" type="button" onclick="clearSubjectSearch()"><i class="bi bi-x-lg"></i></button>
                </div>
                <button class="btn btn-outline-primary" onclick="changeSemester('prev')" id="prevSemBtn"><i class="bi bi-arrow-left"></i> <span class="d-none d-sm-inline">Previous</span></button>
                <div class="text-center flex-grow-1 mx-2">
                    <h5 class="mb-1">
                        <span class="badge" id="semesterBadge" style="color: white; padding: 8px 15px; font-size: 1rem; background: <?php echo $gradient; ?>;">
                            <span id="semName">1st Semester</span>
                        </span>
                    </h5>
                    <small class="text-muted" id="subjectCountDisplay"></small>
                </div>
                <button class="btn btn-outline-primary" onclick="changeSemester('next')" id="nextSemBtn"><span class="d-none d-sm-inline">Next</span> <i class="bi bi-arrow-right"></i></button>
                <div class="d-flex align-items-center gap-2">
                    <span class="fw-bold" id="activeSemester1Label" style="color: #1F24AD;"><i class="bi bi-calendar-check-fill"></i> 1st</span>
                    <div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="semesterActiveToggle" style="width: 3rem; height: 1.5rem; cursor: pointer;"><label class="form-check-label" for="semesterActiveToggle"></label></div>
                    <span class="fw-bold" id="activeSemester2Label" style="color: #6c757d;"><i class="bi bi-calendar-check"></i> 2nd</span>
                </div>
            </div>
            <!-- Subjects Table -->
            <div class="table-responsive">
                <table class="table table-striped table-hover" style="text-align:center;">
                    <thead>
                        <tr><th>Subject Name</th><th>Subject Code</th><th>Semester</th><th>Status</th><th>Assigned Teachers</th><th>Actions</th></tr>
                    </thead>
                    <tbody id="subjectsTableBody">
                        <?php 
                        $subjects->data_seek(0);
                        $has_subjects = false;
                        if($subjects && $subjects->num_rows > 0):
                        while($s = $subjects->fetch_assoc()): 
                            $has_subjects = true;
                            $teacher_count = $conn->query("
                                SELECT COUNT(DISTINCT t.id) as count
                                FROM teachers t
                                JOIN teacher_subjects ts ON ts.teacher_id = t.id
                                WHERE ts.subject_id = {$s['id']}
                                  AND {$dept_sql_condition}
                            ")->fetch_assoc()['count'];
                            $semester_number = $s['semester_number'] ?? 1;
                            $semester_name = $s['semester_name'] ?? '1st Semester';
                            $semester_badge_class = $semester_number == 1 ? 'bg-primary' : 'bg-danger';
                        ?>
                        <tr class="subject-row" data-id="<?= (int)$s['id'] ?>" data-name="<?= htmlspecialchars(strtolower($s['subject_name'])) ?>" data-code="<?= htmlspecialchars(strtolower($s['subject_code'])) ?>" data-status="<?= (int)$s['is_active'] ?>" data-semester-id="<?= (int)$s['semester_id'] ?>" data-semester-number="<?= (int)$semester_number ?>">
                            <td><strong><?= htmlspecialchars($s['subject_name']) ?></strong></td>
                            <td><span class="badge bg-secondary"><?= htmlspecialchars($s['subject_code']) ?></span></td>
                            <td><span class="badge <?= $semester_badge_class ?>"><i class="bi <?= $semester_number == 1 ? 'bi-calendar-week' : 'bi-calendar2-week' ?>"></i> <?= $semester_name ?></span></td>
                            <td><span class="badge bg-<?= $s['is_active'] ? 'success' : 'secondary' ?>" id="status-badge-<?= $s['id'] ?>"><?= $s['is_active'] ? 'Active' : 'Inactive' ?></span></td>
                            <td><span class="badge bg-info"><?= $teacher_count ?> teacher<?= $teacher_count != 1 ? 's' : '' ?></span><?php if ($teacher_count > 0): ?><button class="btn btn-sm btn-outline-info ms-1" onclick="viewSubjectTeachers(<?= (int)$s['id'] ?>, '<?= addslashes($s['subject_name']) ?>')"><i class="bi bi-people"></i></button><?php endif; ?></td>
                            <td class="action-btns" style="display: flex; gap: 8px; justify-content: center;">
                                <button class="btn btn-sm btn-outline-primary" onclick='editSubject(<?= json_encode($s) ?>)'><i class="bi bi-pencil-square"></i></button>
                                <?php if ($teacher_count == 0): ?>
                                    <button class="btn btn-sm btn-outline-danger" onclick="deleteSubject(<?= (int)$s['id'] ?>, '<?= addslashes($s['subject_name']) ?>')"><i class="bi bi-trash"></i></button>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endwhile; 
                        endif; 
                        if(!$has_subjects): ?>
                        <tr><td colspan="7" class="text-center py-4"><i class="bi bi-inbox fs-1 text-muted"></i><p class="text-muted mt-2">No subjects found. Click "Add New Subject" to create one.</p></td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <div id="noSubjectResults" class="alert alert-info text-center" style="display: none;"><i class="bi bi-info-circle"></i> No subjects found matching your search.</div>
        </div>
    </div>
</div>

            <!-- PARTS TAB -->
            <div class="tab-pane fade" id="parts">
                <div class="card">
                    <div class="card-header text-white d-flex justify-content-between align-items-center gradient-role">
                        <h5 class="mb-0"><i class="bi bi-layers"></i> Manage Question Parts</h5>
                        <button class="btn btn-light btn-sm" data-bs-toggle="modal" data-bs-target="#addPartModal">
                            <i class="bi bi-plus-circle"></i> Add Part
                        </button>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-striped" style="text-align:center">
                                <thead><tr><th>Part #</th><th>Name</th><th>Description</th><th>Order</th><th>Questions</th><th>Actions</th></tr></thead>
                                <tbody>
                                    <?php 
                                    $parts->data_seek(0); 
                                    while($p = $parts->fetch_assoc()): 
                                        $q_count = $conn->query("SELECT COUNT(*) as count FROM questions WHERE part_id={$p['id']}")->fetch_assoc()['count'];
                                    ?>
                                    <tr>
                                        <td><span class="badge bg-primary">Part <?= $p['part_number'] ?></span></td>
                                        <td><strong><?= htmlspecialchars($p['part_name']) ?></strong></td>
                                        <td><?= htmlspecialchars($p['part_description']) ?></td>
                                        <td><?= $p['part_order'] ?></td>
                                        <td><span class="badge bg-info"><?= $q_count ?> questions</span></td>
                                        <td class="action-btns" style="display: flex; gap: 8px; justify-content: center;">
                                            <button class="btn btn-sm btn-outline-primary" onclick='editPart(<?= json_encode($p) ?>)'><i class="bi bi-pencil-square"></i></button>
                                        </td>
                                    </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <!-- QUESTIONS TAB -->
            <div class="tab-pane fade" id="questions">
                <div class="card">
                    <div class="card-header text-white d-flex justify-content-between align-items-center gradient-role">
                        <h5 class="mb-0"><i class="bi bi-question-circle"></i> Manage Questions</h5>
                        <button class="btn btn-light btn-sm" data-bs-toggle="modal" data-bs-target="#addQuestionModal">
                            <i class="bi bi-plus-circle"></i> Add Question
                        </button>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-striped" style="text-align:center">
                                <thead><tr><th>Part</th><th>Order</th><th>Question</th><th>Status</th><th>Actions</th></tr></thead>
                                <tbody>
                                    <?php 
                                    $questions->data_seek(0); 
                                    while($q = $questions->fetch_assoc()): 
                                    ?>
                                    <tr class="question-row" data-part-id="<?= (int)$q['part_id'] ?>" data-part-label="Part <?= htmlspecialchars($q['part_number']) ?>: <?= htmlspecialchars($q['part_name']) ?>">
                                        <td><span class="badge bg-info">Part <?= $q['part_number'] ?>: <?= htmlspecialchars($q['part_name']) ?></span></td>
                                        <td><?= $q['question_order'] ?></td>
                                        <td><?= htmlspecialchars($q['question_text']) ?></td>
                                        <td><span class="badge bg-<?= $q['is_active'] ? 'success' : 'secondary' ?>"><?= $q['is_active'] ? 'Active' : 'Inactive' ?></span></td>
                                        <td class="action-btns" style="display: flex; gap: 8px; justify-content: center;">
                                            <button class="btn btn-sm btn-outline-primary" onclick='editQuestion(<?= json_encode($q) ?>)'><i class="bi bi-pencil-square"></i></button>
                                        </td>
                                    </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        </div>
                        <div id="questionsNoResults" class="alert alert-info text-center" style="display: none;">
                            <i class="bi bi-info-circle"></i> No questions found.
                        </div>
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mt-3" id="questionsPaginationWrap">
                            <small class="text-muted" id="questionsPageInfo"></small>
                            <nav aria-label="Questions pagination by part">
                                <ul class="pagination pagination-sm mb-0" id="questionsPagination"></ul>
                            </nav>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- STUDENT NUMBERS TAB -->
            <div class="tab-pane fade" id="students">
                <div class="card">
                    <div class="card-header text-white d-flex justify-content-between align-items-center gradient-role">
                        <h5 class="mb-0"><i class="bi bi-person-lines-fill"></i> Manage Students</h5>
                    </div>
                    <div class="card-body">
                        <?php
                        if ($admin_role === 'college_admin') {
                            $student_condition = "e.department = 'college'";
                        } elseif ($admin_role === 'shs_admin') {
                            $student_condition = "e.department = 'shs'";
                        } else {
                            $student_condition = "e.department IN ('college', 'shs')";
                        }

                        if ($admin_role === 'college_admin') {
                            $student_list_condition = "department = 'college'";
                            $student_list_alias_condition = "sn.department = 'college'";
                        } elseif ($admin_role === 'shs_admin') {
                            $student_list_condition = "department = 'shs'";
                            $student_list_alias_condition = "sn.department = 'shs'";
                        } else {
                            $student_list_condition = "department IN ('college', 'shs')";
                            $student_list_alias_condition = "sn.department IN ('college', 'shs')";
                        }

                        $student_numbers = $conn->query("
                            SELECT id, student_number, student_name, section
                            FROM student_numbers
                            WHERE {$student_list_condition}
                              AND deleted_at IS NULL
                            ORDER BY COALESCE(NULLIF(section, ''), 'Unassigned Section'), student_name IS NULL, student_name, student_number
                        ");

                        $trashed_student_numbers = $conn->query("
                            SELECT id, student_number, student_name, section, deleted_at
                            FROM student_numbers
                            WHERE {$student_list_condition}
                              AND deleted_at IS NOT NULL
                              AND deleted_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
                            ORDER BY deleted_at DESC, student_name IS NULL, student_name, student_number
                        ");
                        $trash_count_result = $conn->query("
                            SELECT COUNT(*) AS count
                            FROM student_numbers
                            WHERE {$student_list_condition}
                              AND deleted_at IS NOT NULL
                              AND deleted_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
                        ");
                        $trashed_student_count = $trash_count_result ? (int)$trash_count_result->fetch_assoc()['count'] : 0;

                        $student_teacher_options = $conn->query("
                            SELECT
                                t.id,
                                t.name,
                                t.department,
                                s.id AS subject_id,
                                s.subject_name,
                                s.subject_code
                            FROM teachers t
                            JOIN teacher_subjects ts ON ts.teacher_id = t.id
                            JOIN subjects s ON s.id = ts.subject_id AND {$subject_visibility}
                            WHERE {$dept_sql_condition}
                            ORDER BY t.name, s.subject_name
                        ");
                        $student_teacher_option_rows = [];
                        if ($student_teacher_options) {
                            while ($teacher_option = $student_teacher_options->fetch_assoc()) {
                                $teacherId = (int)$teacher_option['id'];
                                if (!isset($student_teacher_option_rows[$teacherId])) {
                                    $student_teacher_option_rows[$teacherId] = [
                                        'id' => $teacherId,
                                        'name' => $teacher_option['name'],
                                        'department' => $teacher_option['department'],
                                        'subjects' => [],
                                    ];
                                }
                                if (!empty($teacher_option['subject_id'])) {
                                    $student_teacher_option_rows[$teacherId]['subjects'][] = [
                                        'id' => (int)$teacher_option['subject_id'],
                                        'name' => $teacher_option['subject_name'],
                                        'code' => $teacher_option['subject_code'],
                                    ];
                                }
                            }
                        }

                        $student_teacher_assignments = [];
                        $student_subject_assignments = [];
                        $student_teacher_details = [];
                        $assignment_rows = $conn->query("
                            SELECT
                                sta.student_number_id,
                                sta.teacher_id,
                                t.name AS teacher_name,
                                t.department AS teacher_department
                            FROM student_teacher_assignments sta
                            JOIN student_numbers sn ON sn.id = sta.student_number_id
                            JOIN teachers t ON t.id = sta.teacher_id
                            WHERE {$student_list_alias_condition}
                              AND sn.deleted_at IS NULL
                              AND {$dept_sql_condition}
                            ORDER BY t.name
                        ");
                        if ($assignment_rows) {
                            while ($assignment = $assignment_rows->fetch_assoc()) {
                                $studentId = (int)$assignment['student_number_id'];
                                $teacherId = (int)$assignment['teacher_id'];
                                if (!in_array($teacherId, $student_teacher_assignments[$studentId] ?? [], true)) {
                                    $student_teacher_assignments[$studentId][] = $teacherId;
                                }
                                if (!isset($student_teacher_details[$studentId][$teacherId])) {
                                    $student_teacher_details[$studentId][$teacherId] = [
                                        'id' => $teacherId,
                                        'name' => $assignment['teacher_name'],
                                        'department' => $assignment['teacher_department'],
                                        'subjects' => [],
                                    ];
                                }
                            }
                        }

                        $subject_assignment_rows = $conn->query("
                            SELECT
                                ssa.student_number_id,
                                ssa.teacher_id,
                                t.name AS teacher_name,
                                t.department AS teacher_department,
                                ssa.subject_id,
                                s.subject_name,
                                s.subject_code
                            FROM student_subject_assignments ssa
                            JOIN student_numbers sn ON sn.id = ssa.student_number_id
                            JOIN teachers t ON t.id = ssa.teacher_id
                            JOIN subjects s ON s.id = ssa.subject_id
                            WHERE {$student_list_alias_condition}
                              AND sn.deleted_at IS NULL
                              AND {$dept_sql_condition}
                              AND {$subject_visibility}
                        ");
                        if ($subject_assignment_rows) {
                            while ($assignment = $subject_assignment_rows->fetch_assoc()) {
                                $studentId = (int)$assignment['student_number_id'];
                                $teacherId = (int)$assignment['teacher_id'];
                                $student_subject_assignments[$studentId][] = (int)$assignment['subject_id'];
                                if (!isset($student_teacher_details[$studentId][$teacherId])) {
                                    $student_teacher_details[$studentId][$teacherId] = [
                                        'id' => $teacherId,
                                        'name' => $assignment['teacher_name'],
                                        'department' => $assignment['teacher_department'],
                                        'subjects' => [],
                                    ];
                                }
                                $student_teacher_details[$studentId][$teacherId]['subjects'][] = [
                                    'id' => (int)$assignment['subject_id'],
                                    'name' => $assignment['subject_name'],
                                    'code' => $assignment['subject_code'],
                                ];
                            }
                        }

                        $student_groups = [];
                        if ($student_numbers) {
                            while ($student = $student_numbers->fetch_assoc()) {
                                $section_label = trim((string)($student['section'] ?? '')) ?: 'Unassigned Section';
                                $student_groups[$section_label][] = $student;
                            }
                        }
                        ?>
                        <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
                            <div class="input-group" style="max-width: 460px;">
                                <span class="input-group-text bg-white"><i class="bi bi-search text-muted"></i></span>
                                <input type="text" class="form-control" id="studentNumberSearch" placeholder="Search student name or number..." onkeyup="searchStudentNumbers()">
                                <button class="btn btn-outline-primary" type="button" onclick="searchStudentNumbers()">Search</button>
                                <button class="btn btn-outline-secondary" type="button" onclick="clearStudentNumberSearch()"><i class="bi bi-x-lg"></i> Clear</button>
                            </div>
                            <div class="d-flex gap-1">
                                <button class="btn btn-outline-success" data-bs-toggle="modal" data-bs-target="#importStudentsModal">
                                    <i class="bi bi-file-earmark-spreadsheet"></i> Upload Excel
                                </button>
                                <button class="btn btn-role-primary" data-bs-toggle="modal" data-bs-target="#addStudentNumberModal">
                                    <i class="bi bi-plus-circle"></i> Add Student
                                </button>
                                <button class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#studentTrashModal">
                                    <i class="bi bi-trash"></i> Trash
                                    <?php if ($trashed_student_count > 0): ?>
                                        <span class="badge bg-danger ms-1"><?= $trashed_student_count ?></span>
                                    <?php endif; ?>
                                </button>
                            </div>
                        </div>
                        <?php if (!empty($student_groups)): ?>
                            <div id="studentNumberList">
                                <?php foreach($student_groups as $section_label => $section_students): ?>
                                    <?php
                                    $folder_id = 'studentSectionFolder' . md5($section_label);
                                    $student_count = count($section_students);
                                    $section_subject_ids = [];
                                    foreach ($section_students as $section_student) {
                                        foreach (($student_subject_assignments[(int)$section_student['id']] ?? []) as $subject_id) {
                                            $section_subject_ids[$subject_id] = true;
                                        }
                                    }
                                    $section_subject_ids = array_keys($section_subject_ids);
                                    ?>
                                    <div class="student-section-group student-folder mb-3" data-section="<?= htmlspecialchars(strtolower($section_label)) ?>">
                                        <button class="student-folder-toggle d-flex align-items-center justify-content-between gap-3" type="button" data-bs-toggle="collapse" data-bs-target="#<?= $folder_id ?>" aria-expanded="true" aria-controls="<?= $folder_id ?>">
                                            <span class="d-flex align-items-center gap-2">
                                                <i class="bi bi-folder2 text-warning fs-5" aria-hidden="true"></i>
                                                <span class="fw-bold"><?= htmlspecialchars($section_label) ?></span>
                                            </span>
                                            <span class="d-flex align-items-center gap-2">
                                                <span class="badge bg-secondary"><?= $student_count ?> student<?= $student_count === 1 ? '' : 's' ?></span>
                                                <span class="d-flex gap-1" role="group" aria-label="Section actions">
                                                    <span class="btn btn-sm btn-outline-primary section-action-btn"
                                                          role="button"
                                                          title="Edit section assignments"
                                                          onclick="event.stopPropagation(); openEditSectionAssignmentsModal(<?= htmlspecialchars(json_encode($section_label), ENT_QUOTES) ?>, <?= htmlspecialchars(json_encode($section_subject_ids), ENT_QUOTES) ?>, <?= (int)$student_count ?>)">
                                                        <i class="bi bi-pencil-square"></i>
                                                    </span>
                                                    <span class="btn btn-sm btn-outline-danger section-action-btn"
                                                          role="button"
                                                          title="Delete section"
                                                          onclick="event.stopPropagation(); openDeleteSectionModal(<?= htmlspecialchars(json_encode($section_label), ENT_QUOTES) ?>)">
                                                        <i class="bi bi-trash"></i>
                                                    </span>
                                                </span>
                                                <i class="bi bi-chevron-down"></i>
                                            </span>
                                        </button>
                                        <div class="collapse show" id="<?= $folder_id ?>">
                                            <div class="student-folder-body">
                                                <div class="row g-3">
                                <?php foreach($section_students as $student): ?>
                                    <?php
                                    $assigned_ids = $student_teacher_assignments[(int)$student['id']] ?? [];
                                    $assigned_subject_ids = $student_subject_assignments[(int)$student['id']] ?? [];
                                    $assigned_count = count($assigned_ids);
                                    $student_detail_payload = [
                                        'name' => $student['student_name'] ?: 'Unnamed Student',
                                        'student_number' => $student['student_number'],
                                        'section' => $section_label,
                                        'teachers' => array_values($student_teacher_details[(int)$student['id']] ?? []),
                                    ];
                                    ?>
                                    <div class="col-sm-6 col-md-4 col-lg-3 student-number-item" data-student-number="<?= htmlspecialchars(strtolower(($student['student_name'] ?? '') . ' ' . $student['student_number'] . ' ' . $section_label)) ?>">
                                        <div class="student-info-card border rounded p-3 bg-light h-100 d-flex justify-content-between align-items-center"
                                             role="button"
                                             tabindex="0"
                                             onclick='openStudentInfoModal(<?= htmlspecialchars(json_encode($student_detail_payload), ENT_QUOTES) ?>)'
                                             onkeydown='if (event.key === "Enter" || event.key === " ") { event.preventDefault(); openStudentInfoModal(<?= htmlspecialchars(json_encode($student_detail_payload), ENT_QUOTES) ?>); }'>
                                            <div>
                                                <strong><?= htmlspecialchars($student['student_name'] ?: 'Unnamed Student') ?></strong>
                                                <div class="text-muted small"><?= htmlspecialchars($student['student_number']) ?></div>
                                                <div class="small mt-1"><span class="badge bg-secondary"><?= htmlspecialchars($section_label) ?></span></div>
                                                <div class="small text-muted mt-1"><?= $assigned_count ?> assigned teacher<?= $assigned_count === 1 ? '' : 's' ?></div>
                                            </div>
                                            <div class="student-card-actions d-flex gap-2" onclick="event.stopPropagation();">
                                                <button type="button"
                                                        class="btn btn-sm btn-outline-primary"
                                                        title="Edit"
                                                        onclick="openEditStudentNumberModal(<?= (int)$student['id'] ?>, <?= htmlspecialchars(json_encode($student['student_name'] ?? ''), ENT_QUOTES) ?>, <?= htmlspecialchars(json_encode($student['student_number']), ENT_QUOTES) ?>, <?= htmlspecialchars(json_encode($student['section'] ?? ''), ENT_QUOTES) ?>, <?= htmlspecialchars(json_encode($assigned_ids), ENT_QUOTES) ?>, <?= htmlspecialchars(json_encode($assigned_subject_ids), ENT_QUOTES) ?>)">
                                                    <i class="bi bi-pencil-square"></i>
                                                </button>
                                                <form method="POST" class="m-0" onsubmit="return confirm('Delete this student number?');">
                                                    <input type="hidden" name="action" value="delete_student_number">
                                                    <input type="hidden" name="id" value="<?= (int)$student['id'] ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete">
                                                        <i class="bi bi-trash"></i>
                                                    </button>
                                                </form>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <div class="text-center text-muted py-4" id="noStudentNumberResults" style="display:none;">No student numbers found.</div>
                        <?php else: ?>
                            <div class="text-center text-muted py-4">No student numbers found.</div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- EVALUATIONS TAB -->
            <div class="tab-pane fade" id="evaluations">
                <div class="card">
                    <div class="card-header text-white d-flex justify-content-between align-items-center gradient-role">
                        <h5 class="mb-0"><i class="bi bi-chat-dots"></i> Evaluations</h5>
                        <button class="btn btn-light btn-sm" onclick="printAllComments()">
                            <i class="bi bi-printer"></i> Print All Comments
                        </button>
                    </div>
                    <div class="card-body">
                        <div class="row mb-4">
                            <div class="col-md-8">
                                <div class="input-group">
                                    <span class="input-group-text bg-white"><i class="bi bi-search text-muted"></i></span>
                                    <input type="text" class="form-control" id="teacherSearch" placeholder="Search teachers..." onkeyup="searchTeacherCards()">
                                    <button class="btn btn-outline-secondary" onclick="clearSearch()"><i class="bi bi-x-lg"></i> Clear</button>
                                </div>
                            </div>
                        </div>
                        <div class="row" id="teacherCommentsContainer">
                            <?php 
                            if ($admin_role === 'college_admin') {
                                $teacher_comments_condition = "t.department LIKE '%College%' AND t.department NOT LIKE '%Senior High%'";
                            } elseif ($admin_role === 'shs_admin') {
                                $teacher_comments_condition = "(t.department LIKE '%Senior High%' OR t.department = 'Senior High School' OR t.department LIKE '%SHS%')";
                            } else {
                                $teacher_comments_condition = "1=1";
                            }
                            
                            $teacher_comments = $conn->query("
                                SELECT t.id, t.name, t.department, t.email, 
                                       COUNT(DISTINCT e.id) as total_evals, 
                                       COALESCE(AVG(a.rating), 0) as avg_rating, 
                                       COUNT(DISTINCT CASE WHEN e.comments IS NOT NULL AND e.comments != '' THEN e.id END) as comments_count 
                                FROM teachers t 
                                LEFT JOIN evaluations e ON t.id = e.teacher_id 
                                LEFT JOIN answers a ON e.id = a.evaluation_id 
                                WHERE $teacher_comments_condition 
                                GROUP BY t.id 
                                ORDER BY t.name
                            ");
                            
                            if($teacher_comments && $teacher_comments->num_rows > 0):
                            while($tc = $teacher_comments->fetch_assoc()): 
                                $rating_class = $tc['avg_rating'] >= 4.5 ? 'success' : ($tc['avg_rating'] >= 3.5 ? 'info' : ($tc['avg_rating'] >= 2.5 ? 'warning' : 'danger')); 
                            ?>
                            <div class="col-12 teacher-card-item" data-teacher-id="<?= $tc['id'] ?>">
                                <div class="card teacher-card border-<?= $rating_class ?> mb-3">
                                    <div class="card-header bg-light d-flex justify-content-between align-items-center">
                                        <div>
                                            <h5 class="mb-0"><?= htmlspecialchars($tc['name']) ?></h5>
                                            <small class="text-muted"><?= htmlspecialchars($tc['department']) ?> | <?= htmlspecialchars($tc['email']) ?></small>
                                        </div>
                                        <div class="d-flex align-items-center">
                                            <span class="badge bg-<?= $rating_class ?> me-2 p-2"><i class="bi bi-star-fill"></i> <?= number_format($tc['avg_rating'], 2) ?></span>
                                            <span class="badge bg-secondary me-2 p-2"><i class="bi bi-chat"></i> <?= $tc['comments_count'] ?> comments</span>
                                            <span class="badge bg-info me-2 p-2"><i class="bi bi-clipboard-check"></i> <?= $tc['total_evals'] ?> evaluations</span>
                                            <button class="btn btn-sm btn-outline-primary me-2" onclick="viewTeacherComments(<?= $tc['id'] ?>)"><i class="bi bi-eye"></i> View Details</button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <?php 
                            endwhile;
                            else:
                            ?>
                            <div class="col-12">
                                <div class="alert alert-info text-center">
                                    <i class="bi bi-info-circle"></i> No teachers found in <?= $dept_display_name ?> department.
                                </div>
                            </div>
                            <?php endif; ?>
                        </div>
                        <div id="teacherCommentsNoResults" class="alert alert-info text-center" style="display: none;">
                            <i class="bi bi-info-circle"></i> No teachers found matching your search.
                        </div>
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mt-3" id="teacherCommentsPaginationWrap">
                            <small class="text-muted" id="teacherCommentsPageInfo"></small>
                            <nav aria-label="Comments and evaluations pagination">
                                <ul class="pagination pagination-sm mb-0" id="teacherCommentsPagination"></ul>
                            </nav>
                        </div>
                    </div>
                </div>
            </div>

            <!-- MODALS -->

            <!-- Recent Evaluation Detail Modal -->
            <div class="modal fade" id="recentEvaluationModal" tabindex="-1">
                <div class="modal-dialog modal-lg">
                    <div class="modal-content">
                        <div class="modal-header text-white gradient-role">
                            <h5 class="modal-title"><i class="bi bi-clipboard-check"></i> Recent Evaluation Details</h5>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body" id="recentEvaluationModalBody">
                            <div class="text-center py-4 text-muted">Select an evaluation to view details.</div>
                        </div>
                        <div class="modal-footer">
                            <a href="#" class="btn btn-outline-primary" id="recentEvaluationFullViewLink">
                                <i class="bi bi-box-arrow-up-right"></i> Open Full Evaluation
                            </a>
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Student Info Modal -->
            <div class="modal fade" id="studentInfoModal" tabindex="-1">
                <div class="modal-dialog modal-lg">
                    <div class="modal-content">
                        <div class="modal-header text-white gradient-role">
                            <h5 class="modal-title"><i class="bi bi-person-lines-fill"></i> Student Information</h5>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body" id="studentInfoModalBody">
                            <div class="text-center py-4 text-muted">Select a student to view details.</div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Edit Section Assignments Modal -->
            <div class="modal fade" id="editSectionAssignmentsModal" tabindex="-1">
                <div class="modal-dialog modal-lg">
                    <div class="modal-content">
                        <div class="modal-header text-white gradient-role">
                            <h5 class="modal-title"><i class="bi bi-folder2-open"></i> Edit Section Assignments</h5>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                        </div>
                        <form method="POST" id="editSectionAssignmentsForm">
                            <div class="modal-body">
                                <input type="hidden" name="action" value="update_section_assignments">
                                <input type="hidden" name="section" id="editSectionAssignmentsName">
                                <div class="alert alert-info">
                                    Changes made here will be applied to all students in <strong id="editSectionAssignmentsLabel"></strong>, updating their assigned teachers and subjects for evaluation.
                                </div>
                                <div class="d-flex justify-content-between align-items-center gap-3 mb-2 flex-wrap">
                                    <label class="form-label mb-0">Teacher Subjects</label>
                                    <div class="input-group input-group-sm" style="max-width: 320px;">
                                        <span class="input-group-text bg-white"><i class="bi bi-search text-muted"></i></span>
                                        <input type="text" class="form-control" id="sectionSubjectSearch" placeholder="Search teacher or subject..." onkeyup="filterSectionTeacherSubjects()">
                                    </div>
                                </div>
                                <div class="border rounded p-2" style="max-height: 360px; overflow-y: auto;">
                                    <?php if (!empty($student_teacher_option_rows)): ?>
                                        <?php foreach ($student_teacher_option_rows as $teacher_option): ?>
                                            <div class="student-teacher-option section-teacher-option">
                                                <button class="btn btn-link text-decoration-none p-0 text-start w-100 student-teacher-heading" type="button" onclick="toggleTeacherSubjectBlock(this)">
                                                    <i class="bi bi-person-workspace"></i>
                                                    <strong><?= htmlspecialchars($teacher_option['name']) ?></strong>
                                                    <small class="text-muted">(<?= htmlspecialchars($teacher_option['department']) ?>)</small>
                                                </button>
                                                <div class="student-teacher-subjects">
                                                    <?php if (!empty($teacher_option['subjects'])): ?>
                                                        <div class="d-flex flex-column gap-1">
                                                            <?php foreach ($teacher_option['subjects'] as $subject): ?>
                                                                <div class="form-check small">
                                                                    <input class="form-check-input section-subject-checkbox student-subject-checkbox" type="checkbox" name="subject_ids[]" value="<?= (int)$subject['id'] ?>" id="section_subject_<?= (int)$teacher_option['id'] ?>_<?= (int)$subject['id'] ?>" onchange="openSubjectParent(this)">
                                                                    <label class="form-check-label" for="section_subject_<?= (int)$teacher_option['id'] ?>_<?= (int)$subject['id'] ?>">
                                                                        <?= htmlspecialchars(($subject['code'] ? $subject['code'] . ' - ' : '') . $subject['name']) ?>
                                                                    </label>
                                                                </div>
                                                            <?php endforeach; ?>
                                                        </div>
                                                    <?php else: ?>
                                                        <div class="text-muted small">No assigned subjects found.</div>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <div class="text-muted small">No teachers with assigned subjects are available for this department.</div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-role-primary" onclick="showSectionUpdateSummary()">Update Section</button>
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Section Update Summary Modal -->
            <div class="modal fade" id="sectionUpdateSummaryModal" tabindex="-1">
                <div class="modal-dialog modal-lg">
                    <div class="modal-content">
                        <div class="modal-header text-white gradient-role">
                            <h5 class="modal-title"><i class="bi bi-clipboard-check"></i> Section Update Summary</h5>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body" id="sectionUpdateSummaryBody">
                            <div class="text-center py-4 text-muted">No updates selected.</div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-role-primary" onclick="confirmSectionUpdate()">Yes, update it</button>
                            <button type="button" class="btn btn-secondary" onclick="backToSectionAssignments()">No</button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Delete Section Confirmation Modal -->
            <div class="modal fade" id="deleteSectionModal" tabindex="-1">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <div class="modal-header bg-danger text-white">
                            <h5 class="modal-title"><i class="bi bi-trash"></i> Delete Section</h5>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body">
                            <p class="mb-0">Are you sure you want to delete this section? All students in this section will also be deleted.</p>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">No</button>
                            <form method="POST" class="m-0">
                                <input type="hidden" name="action" value="delete_student_section">
                                <input type="hidden" name="section" id="deleteSectionName">
                                <button type="submit" class="btn btn-danger">Yes, delete it</button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Student Trash Modal -->
            <div class="modal fade" id="studentTrashModal" tabindex="-1">
                <div class="modal-dialog modal-lg">
                    <div class="modal-content">
                        <div class="modal-header bg-danger text-white">
                            <h5 class="modal-title"><i class="bi bi-trash"></i> Student Trash</h5>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body">
                            <div class="alert alert-warning">
                                Deleted students stay here for 30 days before they are permanently removed.
                            </div>
                            <?php if ($trashed_student_numbers && $trashed_student_numbers->num_rows > 0): ?>
                                <div class="list-group">
                                    <?php while ($trashed_student = $trashed_student_numbers->fetch_assoc()): ?>
                                        <?php
                                        $deleted_timestamp = strtotime((string)$trashed_student['deleted_at']);
                                        $delete_after_timestamp = $deleted_timestamp ? strtotime('+30 days', $deleted_timestamp) : null;
                                        $days_left = $delete_after_timestamp ? max(0, (int)ceil(($delete_after_timestamp - time()) / 86400)) : 30;
                                        $trash_section = trim((string)($trashed_student['section'] ?? '')) ?: 'Unassigned Section';
                                        ?>
                                        <div class="list-group-item d-flex justify-content-between align-items-center gap-3 flex-wrap">
                                            <div>
                                                <strong><?= htmlspecialchars($trashed_student['student_name'] ?: 'Unnamed Student') ?></strong>
                                                <div class="text-muted small">
                                                    <?= htmlspecialchars($trashed_student['student_number']) ?> | <?= htmlspecialchars($trash_section) ?>
                                                </div>
                                                <div class="small text-muted">
                                                    Deleted <?= htmlspecialchars(date('M d, Y g:i A', $deleted_timestamp ?: time())) ?>.
                                                    Permanently deletes in <?= $days_left ?> day<?= $days_left === 1 ? '' : 's' ?>.
                                                </div>
                                            </div>
                                            <div class="d-flex gap-2">
                                                <form method="POST" class="m-0">
                                                    <input type="hidden" name="action" value="restore_student_number">
                                                    <input type="hidden" name="id" value="<?= (int)$trashed_student['id'] ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-success">
                                                        <i class="bi bi-arrow-counterclockwise"></i> Restore
                                                    </button>
                                                </form>
                                                <form method="POST" class="m-0" onsubmit="return confirm('Permanently delete this student?');">
                                                    <input type="hidden" name="action" value="permanently_delete_student_number">
                                                    <input type="hidden" name="id" value="<?= (int)$trashed_student['id'] ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-danger">
                                                        <i class="bi bi-x-circle"></i> Delete Now
                                                    </button>
                                                </form>
                                            </div>
                                        </div>
                                    <?php endwhile; ?>
                                </div>
                            <?php else: ?>
                                <div class="text-center text-muted py-4">Trash is empty.</div>
                            <?php endif; ?>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Import Students Modal -->
            <div class="modal fade" id="importStudentsModal" tabindex="-1">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <div class="modal-header text-white gradient-role">
                            <h5 class="modal-title"><i class="bi bi-file-earmark-spreadsheet"></i> Upload Students</h5>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                        </div>
                        <form method="POST" enctype="multipart/form-data">
                            <div class="modal-body">
                                <input type="hidden" name="action" value="import_students">
                                <label class="form-label">Excel or CSV File</label>
                                <input type="file" class="form-control" name="student_file" accept=".xlsx,.csv" required>
                                <div class="alert alert-info small mt-3 mb-0">
                                    Note: Upload csv file here.
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="submit" class="btn btn-success"><i class="bi bi-upload"></i> Upload Students</button>
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Add Student Number Modal -->
            <div class="modal fade" id="addStudentNumberModal" tabindex="-1">
                <div class="modal-dialog modal-lg">
                    <div class="modal-content">
                        <div class="modal-header text-white gradient-role">
                            <h5 class="modal-title"><i class="bi bi-person-plus"></i> Add Student</h5>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                        </div>
                        <form method="POST">
                            <div class="modal-body">
                                <input type="hidden" name="action" value="add_student_number">
                                <div class="row g-4">
                                    <div class="col-md-5">
                                        <label class="form-label">Student Name</label>
                                        <input type="text" class="form-control mb-3" name="student_name" placeholder="Enter student name">
                                        <label class="form-label">Section</label>
                                        <input type="text" class="form-control mb-3" name="section" placeholder="Example: BSIT 1A">
                                        <label class="form-label">Student Number</label>
                                        <?php $student_number_input_length = $admin_role === 'shs_admin' ? 12 : 11; ?>
                                        <input type="text" class="form-control" name="student_number" placeholder="Enter <?= $student_number_input_length ?>-digit student number" required inputmode="numeric" minlength="<?= $student_number_input_length ?>" maxlength="<?= $student_number_input_length ?>" pattern="\d{<?= $student_number_input_length ?>}">
                                        <small class="text-muted d-block mt-2">Initial password is 123. Students can change it from the public page.</small>
                                    </div>
                                    <div class="col-md-7">
                                        <div class="d-flex justify-content-between align-items-center gap-3 mb-2 flex-wrap">
                                            <label class="form-label mb-0">Assigned Teachers</label>
                                            <div class="input-group input-group-sm" style="max-width: 280px;">
                                                <span class="input-group-text bg-white"><i class="bi bi-search text-muted"></i></span>
                                                <input type="text" class="form-control" id="addStudentTeacherSearch" placeholder="Search teacher or subject..." onkeyup="filterAddStudentTeachers()">
                                            </div>
                                        </div>
                                        <div class="border rounded p-2" style="max-height: 360px; overflow-y: auto;">
                                            <?php if (!empty($student_teacher_option_rows)): ?>
                                                <?php foreach ($student_teacher_option_rows as $teacher_option): ?>
                                                    <div class="student-teacher-option add-student-teacher-option">
                                                        <div class="form-check">
                                                            <input class="form-check-input add-student-teacher-checkbox student-teacher-checkbox" type="checkbox" name="teacher_ids[]" value="<?= (int)$teacher_option['id'] ?>" id="add_student_teacher_<?= (int)$teacher_option['id'] ?>" onchange="toggleStudentTeacherSubjects(this)">
                                                            <label class="form-check-label" for="add_student_teacher_<?= (int)$teacher_option['id'] ?>">
                                                                <?= htmlspecialchars($teacher_option['name']) ?>
                                                                <small class="text-muted">(<?= htmlspecialchars($teacher_option['department']) ?>)</small>
                                                            </label>
                                                        </div>
                                                        <div class="student-teacher-subjects">
                                                            <?php if (!empty($teacher_option['subjects'])): ?>
                                                                <div class="d-flex flex-column gap-1">
                                                                    <?php foreach ($teacher_option['subjects'] as $subject): ?>
                                                                        <div class="form-check small">
                                                                            <input class="form-check-input add-student-subject-checkbox student-subject-checkbox" type="checkbox" name="subject_ids[]" value="<?= (int)$subject['id'] ?>" id="add_student_subject_<?= (int)$teacher_option['id'] ?>_<?= (int)$subject['id'] ?>" data-teacher-checkbox="add_student_teacher_<?= (int)$teacher_option['id'] ?>" onchange="syncTeacherFromSubject(this)">
                                                                            <label class="form-check-label" for="add_student_subject_<?= (int)$teacher_option['id'] ?>_<?= (int)$subject['id'] ?>">
                                                                                <?= htmlspecialchars(($subject['code'] ? $subject['code'] . ' - ' : '') . $subject['name']) ?>
                                                                            </label>
                                                                        </div>
                                                                    <?php endforeach; ?>
                                                                </div>
                                                            <?php else: ?>
                                                                <div class="text-muted small">No assigned subjects found.</div>
                                                            <?php endif; ?>
                                                        </div>
                                                    </div>
                                                <?php endforeach; ?>
                                            <?php else: ?>
                                                <div class="text-muted small">No teachers available for this department.</div>
                                            <?php endif; ?>
                                        </div>
                                        <small class="text-muted">Only selected teacher-subject pairs will appear in this student's evaluation list.</small>
                                    </div>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="submit" class="btn btn-role-primary">Add Student</button>
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Edit Student Number Modal -->
            <div class="modal fade" id="editStudentNumberModal" tabindex="-1">
                <div class="modal-dialog modal-lg">
                    <div class="modal-content">
                        <div class="modal-header text-white gradient-role">
                            <h5 class="modal-title"><i class="bi bi-pencil-square"></i> Edit Student Number</h5>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                        </div>
                        <form method="POST">
                            <div class="modal-body">
                                <input type="hidden" name="action" value="edit_student_number">
                                <input type="hidden" name="id" id="editStudentNumberId">
                                <div class="row g-4">
                                    <div class="col-md-5">
                                        <label class="form-label">Student Name</label>
                                        <input type="text" class="form-control mb-3" name="student_name" id="editStudentName" placeholder="Enter student name">
                                        <label class="form-label">Section</label>
                                        <input type="text" class="form-control mb-3" name="section" id="editStudentSection" placeholder="Example: BSIT 1A">
                                        <label class="form-label">Student Number</label>
                                        <input type="text" class="form-control" name="student_number" id="editStudentNumber" placeholder="Enter <?= $student_number_input_length ?>-digit student number" required inputmode="numeric" minlength="<?= $student_number_input_length ?>" maxlength="<?= $student_number_input_length ?>" pattern="\d{<?= $student_number_input_length ?>}">
                                    </div>
                                    <div class="col-md-7">
                                        <div class="d-flex justify-content-between align-items-center gap-3 mb-2 flex-wrap">
                                            <label class="form-label mb-0">Assigned Teachers</label>
                                            <div class="input-group input-group-sm" style="max-width: 280px;">
                                                <span class="input-group-text bg-white"><i class="bi bi-search text-muted"></i></span>
                                                <input type="text" class="form-control" id="editStudentTeacherSearch" placeholder="Search teacher or subject..." onkeyup="filterEditStudentTeachers()">
                                            </div>
                                        </div>
                                        <div class="border rounded p-2" style="max-height: 360px; overflow-y: auto;">
                                            <?php if (!empty($student_teacher_option_rows)): ?>
                                                <?php foreach ($student_teacher_option_rows as $teacher_option): ?>
                                                    <div class="student-teacher-option edit-student-teacher-option">
                                                        <div class="form-check">
                                                            <input class="form-check-input edit-student-teacher-checkbox student-teacher-checkbox" type="checkbox" name="teacher_ids[]" value="<?= (int)$teacher_option['id'] ?>" id="edit_student_teacher_<?= (int)$teacher_option['id'] ?>" onchange="toggleStudentTeacherSubjects(this)">
                                                            <label class="form-check-label" for="edit_student_teacher_<?= (int)$teacher_option['id'] ?>">
                                                                <?= htmlspecialchars($teacher_option['name']) ?>
                                                                <small class="text-muted">(<?= htmlspecialchars($teacher_option['department']) ?>)</small>
                                                            </label>
                                                        </div>
                                                        <div class="student-teacher-subjects">
                                                            <?php if (!empty($teacher_option['subjects'])): ?>
                                                                <div class="d-flex flex-column gap-1">
                                                                    <?php foreach ($teacher_option['subjects'] as $subject): ?>
                                                                        <div class="form-check small">
                                                                            <input class="form-check-input edit-student-subject-checkbox student-subject-checkbox" type="checkbox" name="subject_ids[]" value="<?= (int)$subject['id'] ?>" id="edit_student_subject_<?= (int)$teacher_option['id'] ?>_<?= (int)$subject['id'] ?>" data-teacher-checkbox="edit_student_teacher_<?= (int)$teacher_option['id'] ?>" onchange="syncTeacherFromSubject(this)">
                                                                            <label class="form-check-label" for="edit_student_subject_<?= (int)$teacher_option['id'] ?>_<?= (int)$subject['id'] ?>">
                                                                                <?= htmlspecialchars(($subject['code'] ? $subject['code'] . ' - ' : '') . $subject['name']) ?>
                                                                            </label>
                                                                        </div>
                                                                    <?php endforeach; ?>
                                                                </div>
                                                            <?php else: ?>
                                                                <div class="text-muted small">No assigned subjects found.</div>
                                                            <?php endif; ?>
                                                        </div>
                                                    </div>
                                                <?php endforeach; ?>
                                            <?php else: ?>
                                                <div class="text-muted small">No teachers available for this department.</div>
                                            <?php endif; ?>
                                        </div>
                                        <small class="text-muted">Only selected teacher-subject pairs will appear in this student's evaluation list.</small>
                                    </div>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="submit" class="btn btn-role-primary">Save Changes</button>
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
            
            <!-- Import Teachers Modal -->
            <div class="modal fade" id="importTeachersModal" tabindex="-1">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <div class="modal-header text-white gradient-role">
                            <h5 class="modal-title"><i class="bi bi-file-earmark-spreadsheet"></i> Upload Teachers</h5>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                        </div>
                        <form method="POST" enctype="multipart/form-data">
                            <div class="modal-body">
                                <input type="hidden" name="action" value="import_teachers">
                                <label class="form-label">Excel or CSV File</label>
                                <input type="file" class="form-control" name="teacher_file" accept=".xlsx,.csv" required>
                                <div class="alert alert-info small mt-3 mb-0">
                                    Note: Upload csv file here.
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="submit" class="btn btn-success"><i class="bi bi-upload"></i> Upload Teachers</button>
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Add Teacher Modal -->
            <div class="modal fade" id="addTeacherModal" tabindex="-1">
                <div class="modal-dialog modal-lg">
                    <div class="modal-content">
                        <div class="modal-header text-white gradient-role">
                            <h5 class="modal-title"><i class="bi bi-person-plus"></i> Add Teacher</h5>
                            <button type="button" class="btn-close text-light" data-bs-dismiss="modal"></button>
                        </div>
                        <form method="POST">
                            <div class="modal-body">
                                <input type="hidden" name="action" value="add_teacher">
                                <div class="card mb-3">
                                    <div class="card-header text-white gradient-role">
                                        <h6 class="mb-0">Teacher Information</h6>
                                    </div>
                                    <div class="card-body">
                                        <div class="row">
                                            <div class="col-md-6 mb-3">
                                                <label>Name</label>
                                                <input type="text" class="form-control" name="name" required>
                                            </div>
                                            <div class="col-md-6 mb-3">
                                                <label>Department</label>
                                                <select class="form-select" name="department" required>
                                                    <option value="">Select Department...</option>
                                                    <option value="College">College</option>
                                                    <option value="Senior High School">Senior High School</option>
                                                    <option value="College/Senior High School">College/Senior High School</option>
                                                </select>
                                            </div>
                                            <div class="col-md-12 mb-3">
                                                <label>Email</label>
                                                <input type="email" class="form-control" name="email" required>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="card">
                                    <div class="card-header text-white gradient-role">
                                        <h6 class="mb-0">Assign Subjects</h6>
                                    </div>
                                    <div class="card-body">
                                        <div class="input-group mb-3">
                                            <span class="input-group-text bg-white border-end-0">
                                                <i class="bi bi-search text-muted"></i>
                                            </span>
                                            <input type="text" class="form-control border-start-0" id="addSubjectSearch" placeholder="Search subjects..." onkeyup="searchAddSubjects()">
                                            <button class="btn btn-outline-secondary" type="button" onclick="clearAddSubjectSearch()">
                                                <i class="bi bi-x-lg"></i>
                                            </button>
                                        </div>
                                        
                                        <ul class="nav nav-tabs mb-3" id="subjectSemesterTabs" role="tablist">
                                            <li class="nav-item" role="presentation">
                                                <button class="nav-link active" id="sem1-tab" data-bs-toggle="tab" data-bs-target="#sem1" type="button" role="tab" onclick="switchSemester(1)">
                                                    <i class="bi bi-calendar-week"></i> 1st Semester
                                                </button>
                                            </li>
                                            <li class="nav-item" role="presentation">
                                                <button class="nav-link" id="sem2-tab" data-bs-toggle="tab" data-bs-target="#sem2" type="button" role="tab" onclick="switchSemester(2)">
                                                    <i class="bi bi-calendar2-week"></i> 2nd Semester
                                                </button>
                                            </li>
                                        </ul>
                                        
                                        <div class="tab-content">
                                            <div class="tab-pane fade show active" id="sem1" role="tabpanel">
                                                <div class="subject-checkbox-list" id="sem1SubjectsList" style="max-height: 400px; overflow-y: auto;">
                                                    <?php 
                                                    if ($admin_role === 'college_admin') {
                                                        $first_sem_subjects = $conn->query("
                                                            SELECT s.*, sem.semester_name 
                                                            FROM subjects s 
                                                            LEFT JOIN semesters sem ON s.semester_id = sem.id 
                                                            WHERE (s.department = 'college' OR s.department IS NULL OR s.department = '')
                                                            AND sem.semester_number = 1
                                                            ORDER BY s.subject_name
                                                        ");
                                                    } elseif ($admin_role === 'shs_admin') {
                                                        $first_sem_subjects = $conn->query("
                                                            SELECT s.*, sem.semester_name 
                                                            FROM subjects s 
                                                            LEFT JOIN semesters sem ON s.semester_id = sem.id 
                                                            WHERE s.department = 'shs'
                                                            AND sem.semester_number = 1
                                                            ORDER BY s.subject_name
                                                        ");
                                                    } else {
                                                        $first_sem_subjects = $conn->query("
                                                            SELECT s.*, sem.semester_name 
                                                            FROM subjects s 
                                                            LEFT JOIN semesters sem ON s.semester_id = sem.id 
                                                            WHERE sem.semester_number = 1
                                                            ORDER BY s.subject_name
                                                        ");
                                                    }
                                                    
                                                    if($first_sem_subjects && $first_sem_subjects->num_rows > 0):
                                                        while($subject = $first_sem_subjects->fetch_assoc()): 
                                                    ?>
                                                    <div class="subject-checkbox-item" data-subject-name="<?= htmlspecialchars(strtolower($subject['subject_name'])) ?>" data-subject-code="<?= htmlspecialchars(strtolower($subject['subject_code'])) ?>" data-semester="1">
                                                        <div class="form-check">
                                                            <input class="form-check-input" type="checkbox" name="subject_ids[]" value="<?= $subject['id'] ?>" id="add_subject_<?= $subject['id'] ?>">
                                                            <label class="form-check-label" for="add_subject_<?= $subject['id'] ?>">
                                                                <strong><?= htmlspecialchars($subject['subject_name']) ?></strong> 
                                                                <span class="badge bg-secondary"><?= htmlspecialchars($subject['subject_code']) ?></span>
                                                            </label>
                                                        </div>
                                                    </div>
                                                    <?php 
                                                        endwhile;
                                                    else:
                                                    ?>
                                                    <div class="alert alert-info text-center">
                                                        <i class="bi bi-info-circle"></i> No subjects available for 1st Semester.
                                                    </div>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                            
                                            <div class="tab-pane fade" id="sem2" role="tabpanel">
                                                <div class="subject-checkbox-list" id="sem2SubjectsList" style="max-height: 400px; overflow-y: auto;">
                                                    <?php 
                                                    if ($admin_role === 'college_admin') {
                                                        $second_sem_subjects = $conn->query("
                                                            SELECT s.*, sem.semester_name 
                                                            FROM subjects s 
                                                            LEFT JOIN semesters sem ON s.semester_id = sem.id 
                                                            WHERE (s.department = 'college' OR s.department IS NULL OR s.department = '')
                                                            AND sem.semester_number = 2
                                                            ORDER BY s.subject_name
                                                        ");
                                                    } elseif ($admin_role === 'shs_admin') {
                                                        $second_sem_subjects = $conn->query("
                                                            SELECT s.*, sem.semester_name 
                                                            FROM subjects s 
                                                            LEFT JOIN semesters sem ON s.semester_id = sem.id 
                                                            WHERE s.department = 'shs'
                                                            AND sem.semester_number = 2
                                                            ORDER BY s.subject_name
                                                        ");
                                                    } else {
                                                        $second_sem_subjects = $conn->query("
                                                            SELECT s.*, sem.semester_name 
                                                            FROM subjects s 
                                                            LEFT JOIN semesters sem ON s.semester_id = sem.id 
                                                            WHERE sem.semester_number = 2
                                                            ORDER BY s.subject_name
                                                        ");
                                                    }
                                                    
                                                    if($second_sem_subjects && $second_sem_subjects->num_rows > 0):
                                                        while($subject = $second_sem_subjects->fetch_assoc()): 
                                                    ?>
                                                    <div class="subject-checkbox-item" data-subject-name="<?= htmlspecialchars(strtolower($subject['subject_name'])) ?>" data-subject-code="<?= htmlspecialchars(strtolower($subject['subject_code'])) ?>" data-semester="2">
                                                        <div class="form-check">
                                                            <input class="form-check-input" type="checkbox" name="subject_ids[]" value="<?= $subject['id'] ?>" id="add_subject_<?= $subject['id'] ?>">
                                                            <label class="form-check-label" for="add_subject_<?= $subject['id'] ?>">
                                                                <strong><?= htmlspecialchars($subject['subject_name']) ?></strong> 
                                                                <span class="badge bg-secondary"><?= htmlspecialchars($subject['subject_code']) ?></span>
                                                            </label>
                                                        </div>
                                                    </div>
                                                    <?php 
                                                        endwhile;
                                                    else:
                                                    ?>
                                                    <div class="alert alert-info text-center">
                                                        <i class="bi bi-info-circle"></i> No subjects available for 2nd Semester.
                                                    </div>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        </div>
                                        
                                        <div id="addNoSubjectResults" class="alert alert-info text-center mt-3" style="display: none;">
                                            <i class="bi bi-info-circle"></i> No subjects found.
                                        </div>
                                        
                                        <div class="mt-3">
                                            <button type="button" class="btn btn-sm btn-outline-primary" onclick="selectAllSubjects()">Select All</button>
                                            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="deselectAllSubjects()">Deselect All</button>
                                            <span class="float-end text-muted" id="addSubjectCount">
                                                Showing <span id="currentSubjectCount">0</span> subjects
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="submit" class="btn btn-role-primary">Add Teacher</button>
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Edit Teacher Modal -->
            <div class="modal fade" id="editTeacherModal" tabindex="-1">
                <div class="modal-dialog modal-lg">
                    <div class="modal-content">
                        <div class="modal-header text-white gradient-role">
                            <h5 class="modal-title"><i class="bi bi-pencil-square"></i> Edit Teacher</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <form method="POST">
                            <div class="modal-body">
                                <input type="hidden" name="action" value="edit_teacher">
                                <input type="hidden" name="id" id="edit_teacher_id">
                                
                                <div class="card mb-3">
                                    <div class="card-header text-white gradient-role">
                                        <h6 class="mb-0">Teacher Information</h6>
                                    </div>
                                    <div class="card-body">
                                        <div class="row">
                                            <div class="col-md-6 mb-3">
                                                <label>Name</label>
                                                <input type="text" class="form-control" name="name" id="edit_teacher_name" required>
                                            </div>
                                            <div class="col-md-6 mb-3">
                                                <label>Department</label>
                                                <select class="form-select" name="department" id="edit_teacher_department" required>
                                                    <option value="College">College</option>
                                                    <option value="Senior High School">Senior High School</option>
                                                    <option value="College/Senior High School">College/Senior High School</option>
                                                </select>
                                            </div>
                                            <div class="col-md-12 mb-3">
                                                <label>Email</label>
                                                <input type="email" class="form-control" name="email" id="edit_teacher_email" required>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="card">
                                    <div class="card-header text-white gradient-role">
                                        <h6 class="mb-0">Assign Subjects</h6>
                                    </div>
                                    <div class="card-body">
                                        <div class="input-group mb-3">
                                            <span class="input-group-text bg-white border-end-0">
                                                <i class="bi bi-search text-muted"></i>
                                            </span>
                                            <input type="text" class="form-control border-start-0" id="editSubjectSearch" placeholder="Search subjects..." onkeyup="searchEditSubjects()">
                                            <button class="btn btn-outline-secondary" type="button" onclick="clearEditSubjectSearch()">
                                                <i class="bi bi-x-lg"></i>
                                            </button>
                                        </div>
                                        
                                        <ul class="nav nav-tabs mb-3" id="editSubjectSemesterTabs" role="tablist">
                                            <li class="nav-item" role="presentation">
                                                <button class="nav-link active" id="editSem1-tab" data-bs-toggle="tab" data-bs-target="#editSem1" type="button" role="tab" onclick="switchEditSemester(1)">
                                                    <i class="bi bi-calendar-week"></i> 1st Semester
                                                </button>
                                            </li>
                                            <li class="nav-item" role="presentation">
                                                <button class="nav-link" id="editSem2-tab" data-bs-toggle="tab" data-bs-target="#editSem2" type="button" role="tab" onclick="switchEditSemester(2)">
                                                    <i class="bi bi-calendar2-week"></i> 2nd Semester
                                                </button>
                                            </li>
                                        </ul>
                                        
                                        <div class="tab-content">
                                            <!-- 1st Semester Subjects -->
                                            <div class="tab-pane fade show active" id="editSem1" role="tabpanel">
                                                <div class="subject-checkbox-list" id="editSem1SubjectsList" style="max-height: 400px; overflow-y: auto;">
                                                    <?php 
                                                    if ($admin_role === 'college_admin') {
                                                        $first_sem_edit = $conn->query("
                                                            SELECT s.*, sem.semester_name 
                                                            FROM subjects s 
                                                            LEFT JOIN semesters sem ON s.semester_id = sem.id 
                                                            WHERE (s.department = 'college' OR s.department IS NULL OR s.department = '')
                                                            AND sem.semester_number = 1
                                                            ORDER BY s.subject_name
                                                        ");
                                                    } elseif ($admin_role === 'shs_admin') {
                                                        $first_sem_edit = $conn->query("
                                                            SELECT s.*, sem.semester_name 
                                                            FROM subjects s 
                                                            LEFT JOIN semesters sem ON s.semester_id = sem.id 
                                                            WHERE s.department = 'shs'
                                                            AND sem.semester_number = 1
                                                            ORDER BY s.subject_name
                                                        ");
                                                    } else {
                                                        $first_sem_edit = $conn->query("
                                                            SELECT s.*, sem.semester_name 
                                                            FROM subjects s 
                                                            LEFT JOIN semesters sem ON s.semester_id = sem.id 
                                                            WHERE sem.semester_number = 1
                                                            ORDER BY s.subject_name
                                                        ");
                                                    }
                                                    
                                                    if($first_sem_edit && $first_sem_edit->num_rows > 0):
                                                        while($subject = $first_sem_edit->fetch_assoc()): 
                                                    ?>
                                                    <div class="subject-checkbox-item" data-subject-name="<?= htmlspecialchars(strtolower($subject['subject_name'])) ?>" data-subject-code="<?= htmlspecialchars(strtolower($subject['subject_code'])) ?>" data-semester="1">
                                                        <div class="form-check">
                                                            <input class="form-check-input edit-subject-checkbox" type="checkbox" name="subject_ids[]" value="<?= $subject['id'] ?>" id="edit_subject_<?= $subject['id'] ?>">
                                                            <label class="form-check-label" for="edit_subject_<?= $subject['id'] ?>">
                                                                <strong><?= htmlspecialchars($subject['subject_name']) ?></strong> 
                                                                <span class="badge bg-secondary"><?= htmlspecialchars($subject['subject_code']) ?></span>
                                                            </label>
                                                        </div>
                                                    </div>
                                                    <?php 
                                                        endwhile;
                                                    else:
                                                    ?>
                                                    <div class="alert alert-info text-center">
                                                        <i class="bi bi-info-circle"></i> No subjects available for 1st Semester.
                                                    </div>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                            
                                            <!-- 2nd Semester Subjects -->
                                            <div class="tab-pane fade" id="editSem2" role="tabpanel">
                                                <div class="subject-checkbox-list" id="editSem2SubjectsList" style="max-height: 400px; overflow-y: auto;">
                                                    <?php 
                                                    if ($admin_role === 'college_admin') {
                                                        $second_sem_edit = $conn->query("
                                                            SELECT s.*, sem.semester_name 
                                                            FROM subjects s 
                                                            LEFT JOIN semesters sem ON s.semester_id = sem.id 
                                                            WHERE (s.department = 'college' OR s.department IS NULL OR s.department = '')
                                                            AND sem.semester_number = 2
                                                            ORDER BY s.subject_name
                                                        ");
                                                    } elseif ($admin_role === 'shs_admin') {
                                                        $second_sem_edit = $conn->query("
                                                            SELECT s.*, sem.semester_name 
                                                            FROM subjects s 
                                                            LEFT JOIN semesters sem ON s.semester_id = sem.id 
                                                            WHERE s.department = 'shs'
                                                            AND sem.semester_number = 2
                                                            ORDER BY s.subject_name
                                                        ");
                                                    } else {
                                                        $second_sem_edit = $conn->query("
                                                            SELECT s.*, sem.semester_name 
                                                            FROM subjects s 
                                                            LEFT JOIN semesters sem ON s.semester_id = sem.id 
                                                            WHERE sem.semester_number = 2
                                                            ORDER BY s.subject_name
                                                        ");
                                                    }
                                                    
                                                    if($second_sem_edit && $second_sem_edit->num_rows > 0):
                                                        while($subject = $second_sem_edit->fetch_assoc()): 
                                                    ?>
                                                    <div class="subject-checkbox-item" data-subject-name="<?= htmlspecialchars(strtolower($subject['subject_name'])) ?>" data-subject-code="<?= htmlspecialchars(strtolower($subject['subject_code'])) ?>" data-semester="2">
                                                        <div class="form-check">
                                                            <input class="form-check-input edit-subject-checkbox" type="checkbox" name="subject_ids[]" value="<?= $subject['id'] ?>" id="edit_subject_<?= $subject['id'] ?>">
                                                            <label class="form-check-label" for="edit_subject_<?= $subject['id'] ?>">
                                                                <strong><?= htmlspecialchars($subject['subject_name']) ?></strong> 
                                                                <span class="badge bg-secondary"><?= htmlspecialchars($subject['subject_code']) ?></span>
                                                            </label>
                                                        </div>
                                                    </div>
                                                    <?php 
                                                        endwhile;
                                                    else:
                                                    ?>
                                                    <div class="alert alert-info text-center">
                                                        <i class="bi bi-info-circle"></i> No subjects available for 2nd Semester.
                                                    </div>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        </div>
                                        
                                        <div id="editNoSubjectResults" class="alert alert-info text-center mt-3" style="display: none;">
                                            <i class="bi bi-info-circle"></i> No subjects found.
                                        </div>
                                        
                                        <div class="mt-3">
                                            <button type="button" class="btn btn-sm btn-outline-primary" onclick="selectAllEditSubjects()">Select All</button>
                                            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="deselectAllEditSubjects()">Deselect All</button>
                                            <span class="float-end text-muted" id="editSubjectCount">
                                                Showing <span id="editCurrentSubjectCount">0</span> subjects
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="submit" class="btn btn-role-primary">Update Teacher</button>
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Add Subject Modal -->
            <div class="modal fade" id="addSubjectModal" tabindex="-1">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <div class="modal-header text-white gradient-role">
                            <h5 class="modal-title"><i class="bi bi-book"></i> Add New Subject</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <form method="POST">
                            <div class="modal-body">
                                <input type="hidden" name="action" value="add_subject">
                                <div class="mb-3">
                                    <label>Subject Name</label>
                                    <input type="text" class="form-control" name="subject_name" required>
                                </div>
                                <div class="mb-3">
                                    <label>Subject Code</label>
                                    <input type="text" class="form-control" name="subject_code" required>
                                </div>
                                <div class="mb-3">
                                    <label>Semester</label>
                                    <select class="form-select" name="semester_id" required>
                                        <?php $semesters = $conn->query("SELECT * FROM semesters ORDER BY semester_number"); while($sem = $semesters->fetch_assoc()): ?>
                                        <option value="<?= $sem['id'] ?>"><?= $sem['semester_name'] ?></option>
                                        <?php endwhile; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="submit" class="btn btn-role-primary">Add Subject</button>
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Edit Subject Modal -->
            <div class="modal fade" id="editSubjectModal" tabindex="-1">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <div class="modal-header text-white gradient-role">
                            <h5 class="modal-title"><i class="bi bi-pencil-square"></i> Edit Subject</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <form method="POST">
                            <div class="modal-body">
                                <input type="hidden" name="action" value="edit_subject">
                                <input type="hidden" name="id" id="edit_subject_id">
                                <div class="mb-3">
                                    <label>Subject Name</label>
                                    <input type="text" class="form-control" name="subject_name" id="edit_subject_name" required>
                                </div>
                                <div class="mb-3">
                                    <label>Subject Code</label>
                                    <input type="text" class="form-control" name="subject_code" id="edit_subject_code" required>
                                </div>
                                <div class="mb-3">
                                    <label>Semester</label>
                                    <select class="form-select" name="semester_id" id="edit_subject_semester_id" required>
                                        <?php $semesters = $conn->query("SELECT * FROM semesters ORDER BY semester_number"); while($sem = $semesters->fetch_assoc()): ?>
                                        <option value="<?= $sem['id'] ?>"><?= $sem['semester_name'] ?></option>
                                        <?php endwhile; ?>
                                    </select>
                                </div>
                                <div class="mb-3">
                                    <input type="checkbox" name="is_active" id="edit_subject_active"> 
                                    <label>Active</label>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="submit" class="btn btn-role-primary">Update Subject</button>
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Add Part Modal -->
            <div class="modal fade" id="addPartModal" tabindex="-1">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <div class="modal-header text-white gradient-role">
                            <h5 class="modal-title"><i class="bi bi-layers"></i> Add Part</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <form method="POST">
                            <div class="modal-body">
                                <input type="hidden" name="action" value="add_part">
                                <div class="mb-3">
                                    <label>Part Number</label>
                                    <input type="number" class="form-control" name="part_number" required>
                                </div>
                                <div class="mb-3">
                                    <label>Part Name</label>
                                    <input type="text" class="form-control" name="part_name" required>
                                </div>
                                <div class="mb-3">
                                    <label>Description</label>
                                    <textarea class="form-control" name="part_description" rows="3" required></textarea>
                                </div>
                                <div class="mb-3">
                                    <label>Display Order</label>
                                    <input type="number" class="form-control" name="part_order" required>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="submit" class="btn btn-role-primary">Add Part</button>
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Edit Part Modal -->
            <div class="modal fade" id="editPartModal" tabindex="-1">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <div class="modal-header text-white gradient-role">
                            <h5 class="modal-title">Edit Part</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <form method="POST">
                            <div class="modal-body">
                                <input type="hidden" name="action" value="edit_part">
                                <input type="hidden" name="id" id="edit_part_id">
                                <div class="mb-3">
                                    <label>Part Number</label>
                                    <input type="number" class="form-control" name="part_number" id="edit_part_number" required>
                                </div>
                                <div class="mb-3">
                                    <label>Part Name</label>
                                    <input type="text" class="form-control" name="part_name" id="edit_part_name" required>
                                </div>
                                <div class="mb-3">
                                    <label>Description</label>
                                    <textarea class="form-control" name="part_description" id="edit_part_description" rows="3" required></textarea>
                                </div>
                                <div class="mb-3">
                                    <label>Order</label>
                                    <input type="number" class="form-control" name="part_order" id="edit_part_order" required>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="submit" class="btn btn-role-primary">Update</button>
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Add Question Modal -->
            <div class="modal fade" id="addQuestionModal" tabindex="-1">
                <div class="modal-dialog modal-lg">
                    <div class="modal-content">
                        <div class="modal-header text-white gradient-role">
                            <h5 class="modal-title"><i class="bi bi-question-circle"></i> Add Question</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <form method="POST">
                            <div class="modal-body">
                                <input type="hidden" name="action" value="add_question">
                                <div class="mb-3">
                                    <label>Part</label>
                                    <select class="form-control" name="part_id" required>
                                        <option value="">Select Part</option>
                                        <?php $parts_list = $conn->query("SELECT * FROM question_parts ORDER BY part_order"); while($p = $parts_list->fetch_assoc()): ?>
                                        <option value="<?= $p['id'] ?>">Part <?= $p['part_number'] ?>: <?= htmlspecialchars($p['part_name']) ?></option>
                                        <?php endwhile; ?>
                                    </select>
                                </div>
                                <div class="mb-3">
                                    <label>Order</label>
                                    <input type="number" class="form-control" name="question_order" required>
                                </div>
                                <div class="mb-3">
                                    <label>Question</label>
                                    <textarea class="form-control" name="question_text" rows="4" required></textarea>
                                </div>
                                <div class="mb-3">
                                    <input type="checkbox" name="is_active" checked> <label>Active</label>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="submit" class="btn btn-role-primary">Add Question</button>
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Edit Question Modal -->
            <div class="modal fade" id="editQuestionModal" tabindex="-1">
                <div class="modal-dialog modal-lg">
                    <div class="modal-content">
                        <div class="modal-header text-white gradient-role">
                            <h5 class="modal-title">Edit Question</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <form method="POST">
                            <div class="modal-body">
                                <input type="hidden" name="action" value="edit_question">
                                <input type="hidden" name="id" id="edit_question_id">
                                <div class="mb-3">
                                    <label>Part</label>
                                    <select class="form-control" name="part_id" id="edit_question_part_id" required>
                                        <?php $parts_list = $conn->query("SELECT * FROM question_parts ORDER BY part_order"); while($p = $parts_list->fetch_assoc()): ?>
                                        <option value="<?= $p['id'] ?>">Part <?= $p['part_number'] ?>: <?= htmlspecialchars($p['part_name']) ?></option>
                                        <?php endwhile; ?>
                                    </select>
                                </div>
                                <div class="mb-3">
                                    <label>Order</label>
                                    <input type="number" class="form-control" name="question_order" id="edit_question_order" required>
                                </div>
                                <div class="mb-3">
                                    <label>Question</label>
                                    <textarea class="form-control" name="question_text" id="edit_question_text" rows="4" required></textarea>
                                </div>
                                <div class="mb-3">
                                    <input type="checkbox" name="is_active" id="edit_question_active"> <label>Active</label>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="submit" class="btn btn-role-primary">Update</button>
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                <button type="button" class="btn btn-outline-danger" onclick="if(confirm('Delete this question?')) { document.getElementById('delete_question_form').submit(); }">
                                    <i class="bi bi-trash"></i> Delete
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Delete Question Form -->
            <form id="delete_question_form" method="POST" action="dashboard.php" style="display: none;">
                <input type="hidden" name="action" value="delete_question">
                <input type="hidden" name="id" id="delete_question_id">
            </form>

            <!-- Teacher Subjects Modal -->
            <div class="modal fade" id="teacherSubjectsModal" tabindex="-1">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <div class="modal-header text-white gradient-role">
                            <h5 class="modal-title"><i class="bi bi-book"></i> Teacher's Subjects</h5>
                            <button type="button" class="btn-close text-white" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body">
                            <h6 id="modalTeacherName" class="mb-3"></h6>
                            <div id="modalSubjectsList" class="list-group"></div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Teacher Comments Modal -->
            <div class="modal fade" id="teacherCommentsModal" tabindex="-1">
                <div class="modal-dialog modal-xl">
                    <div class="modal-content">
                        <div class="modal-header text-white gradient-role">
                            <h5 class="modal-title"><i class="bi bi-chat-dots"></i> Teacher Comments & Feedback <span id="commentModalTeacherName" class="ms-2 fs-6"></span></h5>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body" id="teacherCommentsContent">
                            <div class="text-center py-5">
                                <div class="spinner-border text-primary"></div>
                                <p class="mt-3 text-muted">Loading comments...</p>
                            </div>
                        </div>
                        <div class="modal-footer bg-light">
                            <div class="row w-100">
                                <div class="col-md-12 mb-3">
                                    <div class="card">
                                        <div class="card-body py-2">
                                            <div class="row align-items-end">
                                                <div class="col-md-3">
                                                    <label class="form-label small fw-bold mb-1"><i class="bi bi-calendar-range"></i> Date From</label>
                                                    <input type="date" class="form-control form-control-sm" id="commentDateFrom">
                                                </div>
                                                <div class="col-md-3">
                                                    <label class="form-label small fw-bold mb-1"><i class="bi bi-calendar-range"></i> Date To</label>
                                                    <input type="date" class="form-control form-control-sm" id="commentDateTo">
                                                </div>
                                                <div class="col-md-3">
                                                    <div class="btn-group w-100">
                                                        <button class="btn btn-primary btn-sm" id="applyCommentFilterBtn"><i class="bi bi-funnel"></i> Apply Filter</button>
                                                        <button class="btn btn-secondary btn-sm" id="resetCommentFilterBtn"><i class="bi bi-arrow-counterclockwise"></i> Reset</button>
                                                    </div>
                                                </div>
                                                <div class="col-md-3">
                                                    <div class="btn-group w-100">
                                                        <button class="btn btn-success btn-sm" id="selectAllCommentsBtn"><i class="bi bi-check-all"></i> Select All</button>
                                                        <button class="btn btn-outline-danger btn-sm" id="deselectAllCommentsBtn"><i class="bi bi-x-circle"></i> Deselect</button>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-12">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <div>
                                            <span class="badge bg-info" id="commentCount">0 comments</span>
                                            <span class="badge bg-success ms-2" id="selectedCount">0 selected</span>
                                            <span class="badge bg-secondary ms-2" id="filterInfo"></span>
                                        </div>
                                        <div class="d-flex gap-2 flex-wrap justify-content-end">
                                            <button type="button" class="btn btn-outline-primary btn-sm" id="printSelectedCommentsBtn" disabled><i class="bi bi-printer"></i> Print Selected</button>
                                            <button type="button" class="btn btn-primary btn-sm" id="printCommentsBtn"><i class="bi bi-printer-fill"></i> Print All</button>
                                            <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal"><i class="bi bi-x-circle"></i> Close</button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- View Subject Teachers Modal -->
            <div class="modal fade" id="viewSubjectTeachersModal" tabindex="-1">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <div class="modal-header text-white gradient-role">
                            <h5 class="modal-title"><i class="bi bi-people"></i> Teachers Assigned to <span id="subjectNameDisplay"></span></h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body" id="subjectTeachersList">
                            <div class="text-center py-3">
                                <div class="spinner-border text-primary"></div>
                                <p class="mt-2">Loading teachers...</p>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Generate Evaluation Token Modal -->
            <div class="modal fade" id="generateTokenModal" tabindex="-1">
                <div class="modal-dialog modal-lg">
                    <div class="modal-content">
                        <div class="modal-header text-white gradient-role">
                            <h5 class="modal-title"><i class="bi bi-link-45deg"></i> Generate One-Time Evaluation Link</h5>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body">
                            <div class="border rounded p-3 mb-3 bg-light">
                                <label class="form-label mb-2">School Year</label>
                                <div class="btn-group w-100" role="group" aria-label="School year">
                                    <?php foreach (schoolYearChoices() as $index => $school_year_choice): ?>
                                        <?php $school_year_id = 'schoolYearChoice' . $index; ?>
                                        <input type="radio"
                                               class="btn-check"
                                               name="school_year_toggle"
                                               id="<?= $school_year_id ?>"
                                               value="<?= htmlspecialchars($school_year_choice) ?>"
                                               autocomplete="off"
                                               onchange="saveSchoolYear(this.value)"
                                               <?= $active_school_year === $school_year_choice ? 'checked' : '' ?>>
                                        <label class="btn btn-outline-primary" for="<?= $school_year_id ?>">
                                            S.Y. <?= htmlspecialchars($school_year_choice) ?>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                                <small class="text-muted d-block mt-2">Shown on the student evaluation form. Changes save automatically.</small>
                                <div class="small mt-2" id="schoolYearSaveStatus"></div>
                            </div>
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label">Open Time</label>
                                    <input type="datetime-local" class="form-control" id="tokenOpensAt">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Close Time</label>
                                    <input type="datetime-local" class="form-control" id="tokenExpiresAt">
                                </div>
                            </div>
                            <div id="generatedTokenResult" class="mt-3">
                                <?php if ($active_token_row): ?>
                                    <div class="alert alert-warning">
                                        <strong>Current link is still active.</strong><br>
                                        Open <?= htmlspecialchars(date('M d, Y g:i A', strtotime($active_token_row['opens_at']))) ?> until <?= htmlspecialchars(date('M d, Y g:i A', strtotime($active_token_row['expires_at']))) ?>.
                                    </div>
                                    <?php if ($active_token_link): ?>
                                    <div class="input-group mb-2">
                                        <input class="form-control" value="<?= htmlspecialchars($active_token_link) ?>" readonly>
                                        <button class="btn btn-outline-primary" type="button" onclick="navigator.clipboard?.writeText('<?= htmlspecialchars($active_token_link, ENT_QUOTES) ?>')">Copy</button>
                                    </div>
                                    <?php else: ?>
                                    <div class="alert alert-info">
                                        Preparing the persistent token link. Close and reopen this modal if it does not appear in a moment.
                                    </div>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-role-primary" id="generateTokenBtn" onclick="generateDashboardEvaluationLink()" <?= $active_token_row ? 'disabled' : '' ?>>
                                <i class="bi bi-link-45deg"></i> Generate Link
                            </button>
                            <button type="button" class="btn btn-outline-danger" id="stopTokenBtn" onclick="finishCurrentToken()" <?= $active_token_row ? '' : 'style="display:none;"' ?>>
                                <i class="bi bi-stop-circle"></i> Stop
                            </button>
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Delete Confirmation Modal -->
            <div class="modal fade" id="deleteModal" tabindex="-1">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <div class="modal-header bg-danger text-white">
                            <h5 class="modal-title">Confirm Delete</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body">
                            <p>Delete <strong id="deleteItemName"></strong>? This cannot be undone.</p>
                        </div>
                        <div class="modal-footer">
                            <form method="POST" id="deleteForm" class="d-flex gap-2">
                                <input type="hidden" name="action" id="deleteAction">
                                <input type="hidden" name="id" id="deleteId">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                <button type="submit" class="btn btn-outline-danger"><i class="bi bi-trash"></i> Delete</button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <?php renderAdminUiScript(); ?>
    <script>
// ============================================
// SEMESTER SUBJECT FUNCTIONS (FOR ADD TEACHER MODAL)
// ============================================

let currentSemester = 1;

function switchSemester(semester) {
    currentSemester = semester;
    document.getElementById('addSubjectSearch').value = '';
    const noResultsDiv = document.getElementById('addNoSubjectResults');
    if (noResultsDiv) noResultsDiv.style.display = 'none';
    updateSubjectCount();
}

function updateSubjectCount() {
    const activeContainer = currentSemester === 1 ? '#sem1SubjectsList .subject-checkbox-item' : '#sem2SubjectsList .subject-checkbox-item';
    const items = document.querySelectorAll(activeContainer);
    const countSpan = document.getElementById('currentSubjectCount');
    if (countSpan) countSpan.textContent = items.length;
}

function searchAddSubjects() {
    const searchTerm = document.getElementById('addSubjectSearch').value.toLowerCase().trim();
    const activeContainer = currentSemester === 1 ? '#sem1SubjectsList .subject-checkbox-item' : '#sem2SubjectsList .subject-checkbox-item';
    const items = document.querySelectorAll(activeContainer);
    let visibleCount = 0;
    const noResultsDiv = document.getElementById('addNoSubjectResults');
    
    items.forEach(item => {
        const subjectName = item.getAttribute('data-subject-name') || '';
        const subjectCode = item.getAttribute('data-subject-code') || '';
        if (searchTerm === '' || subjectName.includes(searchTerm) || subjectCode.includes(searchTerm)) {
            item.style.display = '';
            visibleCount++;
        } else {
            item.style.display = 'none';
        }
    });
    
    const totalItems = items.length;
    const countSpan = document.getElementById('currentSubjectCount');
    if (countSpan) {
        if (searchTerm === '') {
            countSpan.textContent = totalItems;
        } else {
            document.getElementById('addSubjectCount').innerHTML = `Showing ${visibleCount} of ${totalItems} subjects`;
            return;
        }
    }
    document.getElementById('addSubjectCount').innerHTML = `Showing <span id="currentSubjectCount">${totalItems}</span> subjects`;
    
    if (noResultsDiv) {
        if (searchTerm !== '' && visibleCount === 0) {
            noResultsDiv.style.display = 'block';
            noResultsDiv.innerHTML = `<i class="bi bi-info-circle"></i> No subjects found matching "${searchTerm}" in ${currentSemester === 1 ? '1st' : '2nd'} Semester.`;
        } else {
            noResultsDiv.style.display = 'none';
        }
    }
}

function selectAllSubjects() {
    const activeContainer = currentSemester === 1 ? '#sem1SubjectsList .subject-checkbox-item' : '#sem2SubjectsList .subject-checkbox-item';
    document.querySelectorAll(activeContainer).forEach(item => {
        if (item.style.display !== 'none') {
            const checkbox = item.querySelector('input[type="checkbox"]');
            if (checkbox) checkbox.checked = true;
        }
    });
}

function deselectAllSubjects() {
    const activeContainer = currentSemester === 1 ? '#sem1SubjectsList .subject-checkbox-item' : '#sem2SubjectsList .subject-checkbox-item';
    document.querySelectorAll(activeContainer).forEach(item => {
        if (item.style.display !== 'none') {
            const checkbox = item.querySelector('input[type="checkbox"]');
            if (checkbox) checkbox.checked = false;
        }
    });
}

function clearAddSubjectSearch() {
    document.getElementById('addSubjectSearch').value = '';
    const activeContainer = currentSemester === 1 ? '#sem1SubjectsList .subject-checkbox-item' : '#sem2SubjectsList .subject-checkbox-item';
    const items = document.querySelectorAll(activeContainer);
    items.forEach(item => item.style.display = '');
    const noResultsDiv = document.getElementById('addNoSubjectResults');
    if (noResultsDiv) noResultsDiv.style.display = 'none';
    const countSpan = document.getElementById('currentSubjectCount');
    if (countSpan) {
        countSpan.textContent = items.length;
        document.getElementById('addSubjectCount').innerHTML = `Showing ${items.length} subjects`;
    }
}

// ============================================
// EDIT TEACHER MODAL SEMESTER FUNCTIONS
// ============================================

let currentEditSemester = 1;

function switchEditSemester(semester) {
    currentEditSemester = semester;
    document.getElementById('editSubjectSearch').value = '';
    const noResultsDiv = document.getElementById('editNoSubjectResults');
    if (noResultsDiv) noResultsDiv.style.display = 'none';
    updateEditSubjectCount();
}

function updateEditSubjectCount() {
    const activeContainer = currentEditSemester === 1 ? '#editSem1SubjectsList .subject-checkbox-item' : '#editSem2SubjectsList .subject-checkbox-item';
    const items = document.querySelectorAll(activeContainer);
    const countSpan = document.getElementById('editCurrentSubjectCount');
    if (countSpan) countSpan.textContent = items.length;
}

function searchEditSubjects() {
    const searchTerm = document.getElementById('editSubjectSearch').value.toLowerCase().trim();
    const activeContainer = currentEditSemester === 1 ? '#editSem1SubjectsList .subject-checkbox-item' : '#editSem2SubjectsList .subject-checkbox-item';
    const items = document.querySelectorAll(activeContainer);
    let visibleCount = 0;
    const noResultsDiv = document.getElementById('editNoSubjectResults');
    
    items.forEach(item => {
        const subjectName = item.getAttribute('data-subject-name') || '';
        const subjectCode = item.getAttribute('data-subject-code') || '';
        if (searchTerm === '' || subjectName.includes(searchTerm) || subjectCode.includes(searchTerm)) {
            item.style.display = '';
            visibleCount++;
        } else {
            item.style.display = 'none';
        }
    });
    
    const totalItems = items.length;
    const countSpan = document.getElementById('editCurrentSubjectCount');
    if (countSpan) {
        if (searchTerm === '') {
            countSpan.textContent = totalItems;
        } else {
            document.getElementById('editSubjectCount').innerHTML = `Showing ${visibleCount} of ${totalItems} subjects`;
            return;
        }
    }
    document.getElementById('editSubjectCount').innerHTML = `Showing <span id="editCurrentSubjectCount">${totalItems}</span> subjects`;
    
    if (noResultsDiv) {
        if (searchTerm !== '' && visibleCount === 0) {
            noResultsDiv.style.display = 'block';
            noResultsDiv.innerHTML = `<i class="bi bi-info-circle"></i> No subjects found matching "${searchTerm}" in ${currentEditSemester === 1 ? '1st' : '2nd'} Semester.`;
        } else {
            noResultsDiv.style.display = 'none';
        }
    }
}

function selectAllEditSubjects() {
    const activeContainer = currentEditSemester === 1 ? '#editSem1SubjectsList .subject-checkbox-item' : '#editSem2SubjectsList .subject-checkbox-item';
    const items = document.querySelectorAll(activeContainer);
    items.forEach(item => {
        if (item.style.display !== 'none') {
            const checkbox = item.querySelector('input[type="checkbox"]');
            if (checkbox) checkbox.checked = true;
        }
    });
}

function deselectAllEditSubjects() {
    const activeContainer = currentEditSemester === 1 ? '#editSem1SubjectsList .subject-checkbox-item' : '#editSem2SubjectsList .subject-checkbox-item';
    const items = document.querySelectorAll(activeContainer);
    items.forEach(item => {
        if (item.style.display !== 'none') {
            const checkbox = item.querySelector('input[type="checkbox"]');
            if (checkbox) checkbox.checked = false;
        }
    });
}

function clearEditSubjectSearch() {
    document.getElementById('editSubjectSearch').value = '';
    const activeContainer = currentEditSemester === 1 ? '#editSem1SubjectsList .subject-checkbox-item' : '#editSem2SubjectsList .subject-checkbox-item';
    const items = document.querySelectorAll(activeContainer);
    items.forEach(item => item.style.display = '');
    const noResultsDiv = document.getElementById('editNoSubjectResults');
    if (noResultsDiv) noResultsDiv.style.display = 'none';
    const countSpan = document.getElementById('editCurrentSubjectCount');
    if (countSpan) {
        countSpan.textContent = items.length;
        document.getElementById('editSubjectCount').innerHTML = `Showing ${items.length} subjects`;
    }
}

// ============================================
// EDIT TEACHER BUTTON HANDLER
// ============================================

function editTeacher(teacherId, teacherName, teacherDepartment, teacherEmail, subjectIds) {
    console.log('Opening edit teacher modal for:', teacherName);
    const modal = document.getElementById('editTeacherModal');
    if (!modal) {
        console.error('Edit Teacher Modal not found!');
        return;
    }
    document.getElementById('edit_teacher_id').value = teacherId;
    document.getElementById('edit_teacher_name').value = teacherName;
    document.getElementById('edit_teacher_department').value = teacherDepartment;
    document.getElementById('edit_teacher_email').value = teacherEmail;
    
    document.querySelectorAll('#editTeacherModal .edit-subject-checkbox').forEach(cb => cb.checked = false);
    if (subjectIds && subjectIds.length) {
        subjectIds.forEach(id => {
            if (id) {
                const cb = document.getElementById(`edit_subject_${id}`);
                if (cb) cb.checked = true;
            }
        });
    }
    if (window.editTeacherModalInstance) window.editTeacherModalInstance.dispose();
    window.editTeacherModalInstance = new bootstrap.Modal(modal);
    window.editTeacherModalInstance.show();
}

function handleEditTeacher(e) {
    const btn = e.currentTarget;
    const teacherId = btn.getAttribute('data-id');
    const teacherName = btn.getAttribute('data-name');
    const teacherDepartment = btn.getAttribute('data-department');
    const teacherEmail = btn.getAttribute('data-email');
    let subjectIds = btn.getAttribute('data-subject-ids');
    try { subjectIds = subjectIds ? JSON.parse(subjectIds) : []; } catch(e) { subjectIds = []; }
    editTeacher(teacherId, teacherName, teacherDepartment, teacherEmail, subjectIds);
}

// ============================================
// OTHER CRUD FUNCTIONS
// ============================================

function showTeacherSubjects(id, name, subjects, codes, statuses) {
    document.getElementById('modalTeacherName').innerHTML = `<strong>Teacher:</strong> ${escapeHtml(name)}`;
    const list = document.getElementById('modalSubjectsList');
    list.innerHTML = '';
    if (subjects && subjects.length) {
        subjects.forEach((s, i) => {
            const code = codes && codes[i] ? codes[i] : '';
            const active = statuses && statuses[i] == '1';
            list.innerHTML += `<div class="list-group-item d-flex justify-content-between align-items-center"><div><i class="bi bi-book-fill me-2" style="color:#1F24AD;"></i><strong>${escapeHtml(s)}</strong><span class="badge ${active ? 'bg-success' : 'bg-secondary'} ms-2">${active ? 'Active' : 'Inactive'}</span></div>${code ? `<span class="badge bg-primary">${escapeHtml(code)}</span>` : ''}</div>`;
        });
    } else {
        list.innerHTML = '<div class="list-group-item text-muted">No subjects assigned.</div>';
    }
    new bootstrap.Modal(document.getElementById('teacherSubjectsModal')).show();
}

function editSubject(subject) {
    const modal = document.getElementById('editSubjectModal');
    if (!modal) { alert('Edit Subject Modal not found'); return; }
    document.getElementById('edit_subject_id').value = subject.id;
    document.getElementById('edit_subject_name').value = subject.subject_name;
    document.getElementById('edit_subject_code').value = subject.subject_code;
    document.getElementById('edit_subject_active').checked = subject.is_active == 1;
    if (subject.semester_id) document.getElementById('edit_subject_semester_id').value = subject.semester_id;
    new bootstrap.Modal(modal).show();
}

function editPart(part) {
    const modal = document.getElementById('editPartModal');
    if (!modal) { alert('Edit Part Modal not found'); return; }
    document.getElementById('edit_part_id').value = part.id;
    document.getElementById('edit_part_number').value = part.part_number;
    document.getElementById('edit_part_name').value = part.part_name;
    document.getElementById('edit_part_description').value = part.part_description;
    document.getElementById('edit_part_order').value = part.part_order;
    new bootstrap.Modal(modal).show();
}

function editQuestion(question) {
    const modal = document.getElementById('editQuestionModal');
    if (!modal) { alert('Edit Question Modal not found'); return; }
    document.getElementById('edit_question_id').value = question.id;
    document.getElementById('edit_question_part_id').value = question.part_id;
    document.getElementById('edit_question_order').value = question.question_order;
    document.getElementById('edit_question_text').value = question.question_text;
    document.getElementById('edit_question_active').checked = question.is_active == 1;
    document.getElementById('delete_question_id').value = question.id;
    new bootstrap.Modal(modal).show();
}

function deleteTeacher(id, name) { deleteItem(id, name, 'delete_teacher'); }
function deleteSubject(id, name) { deleteItem(id, name, 'delete_subject'); }
function deletePart(id, name) { deleteItem(id, name, 'delete_part'); }
function deleteQuestion(id, text) { deleteItem(id, text.substring(0,30)+'...', 'delete_question'); }
function deleteItem(id, name, action) {
    document.getElementById('deleteItemName').textContent = name;
    document.getElementById('deleteAction').value = action;
    document.getElementById('deleteId').value = id;
    new bootstrap.Modal(document.getElementById('deleteModal')).show();
}

function viewSubjectTeachers(subjectId, subjectName) {
    document.getElementById('subjectNameDisplay').textContent = subjectName;
    const modal = new bootstrap.Modal(document.getElementById('viewSubjectTeachersModal'));
    const cont = document.getElementById('subjectTeachersList');
    cont.innerHTML = '<div class="text-center"><div class="spinner-border text-primary"></div><p>Loading...</p></div>';
    modal.show();
    fetch(`get_subject_teachers.php?subject_id=${subjectId}`).then(r=>r.json()).then(d=>{
        if (d.success && d.teachers && d.teachers.length) {
            let html = '<div class="list-group">';
            d.teachers.forEach(t => {
                html += `<div class="list-group-item">
                    <div><strong>${escapeHtml(t.name)}</strong><br><small class="text-muted">${escapeHtml(t.department || 'N/A')} | ${escapeHtml(t.email || 'No email')}</small></div>
                </div>`;
            });
            html += '</div>';
            cont.innerHTML = html;
        } else {
            cont.innerHTML = '<p class="text-muted text-center">No teachers assigned.</p>';
        }
    }).catch(() => {
        cont.innerHTML = '<div class="alert alert-danger">Error loading teachers.</div>';
    });
}

const tokenAssignments = [
<?php
$token_assignments = $conn->query("
    SELECT t.id AS teacher_id, t.name AS teacher_name, s.id AS subject_id, s.subject_name, s.subject_code
    FROM teacher_subjects ts
    JOIN teachers t ON t.id = ts.teacher_id
    JOIN subjects s ON s.id = ts.subject_id
    WHERE {$dept_sql_condition}
      AND {$subject_visibility}
    ORDER BY t.name, s.subject_name
");
$token_assignment_rows = [];
if ($token_assignments) {
    while ($row = $token_assignments->fetch_assoc()) {
        $token_assignment_rows[] = [
            'teacher_id' => (int)$row['teacher_id'],
            'teacher_name' => $row['teacher_name'],
            'subject_id' => (int)$row['subject_id'],
            'subject_name' => $row['subject_name'],
            'subject_code' => $row['subject_code'],
        ];
    }
}
echo implode(",\n", array_map(fn($row) => json_encode($row), $token_assignment_rows));
?>
];
const activeToken = <?= json_encode($active_token_row ? [
    'link' => $active_token_link,
    'opens_at' => $active_token_row['opens_at'],
    'expires_at' => $active_token_row['expires_at'],
] : null) ?>;

function setupTokenGeneratorModal() {
    const modal = document.getElementById('generateTokenModal');
    modal?.addEventListener('show.bs.modal', setDefaultTokenSchedule);
    modal?.addEventListener('show.bs.modal', () => {
        loadActiveToken();
    });
    setDefaultTokenSchedule();
    if (activeToken) renderActiveToken(activeToken);
}

function loadActiveToken() {
    fetch('get_active_evaluation_token.php')
        .then(r => r.json())
        .then(data => {
            if (data.success && data.token) {
                renderActiveToken(data.token);
            }
        })
        .catch(() => {});
}

function renderActiveToken(data) {
    const result = document.getElementById('generatedTokenResult');
    const button = document.getElementById('generateTokenBtn');
    const stopButton = document.getElementById('stopTokenBtn');
    if (button) button.disabled = true;
    if (stopButton) stopButton.style.display = '';
    if (!result) return;

    result.innerHTML = `
        <div class="alert alert-warning">
            <strong>Current link is still active.</strong><br>
            Open ${formatSchedule(data.opens_at)} until ${formatSchedule(data.expires_at)}.
        </div>
        ${data.link ? `
            <div class="input-group mb-2">
                <input class="form-control" value="${escapeHtml(data.link)}" readonly>
                <button class="btn btn-outline-primary" type="button" onclick="navigator.clipboard?.writeText('${escapeHtml(data.link)}')">Copy</button>
            </div>
        ` : '<div class="alert alert-info">Preparing the persistent token link. Close and reopen this modal if it does not appear in a moment.</div>'}
    `;
}

function generateDashboardEvaluationLink() {
    const opensAt = document.getElementById('tokenOpensAt').value;
    const expiresAt = document.getElementById('tokenExpiresAt').value;
    const result = document.getElementById('generatedTokenResult');
    const button = document.getElementById('generateTokenBtn');

    if (!opensAt || !expiresAt) {
        result.innerHTML = '<div class="alert alert-warning">Open time and close time are required.</div>';
        return;
    }
    if (new Date(expiresAt) <= new Date(opensAt)) {
        result.innerHTML = '<div class="alert alert-warning">Close time must be later than open time.</div>';
        return;
    }

    const original = button.innerHTML;
    let keepDisabled = false;
    button.disabled = true;
    button.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Generating...';
    result.innerHTML = '';

    fetch('generate_evaluation_token.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({ opens_at: opensAt, expires_at: expiresAt })
    })
    .then(r => r.json())
    .then(data => {
        if (!data.success) {
            result.innerHTML = `
                <div class="alert alert-danger">${escapeHtml(data.message || 'Unable to generate link.')}</div>
                ${data.link ? `
                    <div class="input-group mb-2">
                        <input class="form-control" value="${escapeHtml(data.link)}" readonly>
                        <button class="btn btn-outline-primary" type="button" onclick="navigator.clipboard?.writeText('${escapeHtml(data.link)}')">Copy</button>
                    </div>
                ` : ''}
            `;
            return;
        }

        navigator.clipboard?.writeText(data.link);
        keepDisabled = true;
        renderActiveToken(data);
    })
    .catch(() => {
        result.innerHTML = '<div class="alert alert-danger">Error generating evaluation link.</div>';
    })
    .finally(() => {
        button.disabled = keepDisabled;
        button.innerHTML = original;
    });
}

function saveSchoolYear(schoolYear) {
    const status = document.getElementById('schoolYearSaveStatus');
    if (status) {
        status.className = 'small mt-2 text-muted';
        status.innerHTML = '<i class="bi bi-hourglass-split"></i> Saving...';
    }

    fetch('update_school_year.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({ school_year: schoolYear })
    })
    .then(r => r.json())
    .then(data => {
        if (!data.success) {
            throw new Error(data.message || 'Unable to save school year.');
        }
        if (status) {
            status.className = 'small mt-2 text-success';
            status.innerHTML = '<i class="bi bi-check-circle"></i> Saved automatically.';
        }
    })
    .catch(error => {
        if (status) {
            status.className = 'small mt-2 text-danger';
            status.innerHTML = `<i class="bi bi-exclamation-triangle"></i> ${escapeHtml(error.message || 'Unable to save school year.')}`;
        }
    });
}

function finishCurrentToken() {
    if (!confirm('Finish the current token now? This will close the link and allow a new token to be generated.')) {
        return;
    }

    fetch('finish_evaluation_token.php', { method: 'POST' })
        .then(async r => {
            const text = await r.text();
            try {
                return JSON.parse(text);
            } catch (error) {
                throw new Error(text || 'Invalid response from server.');
            }
        })
        .then(data => {
            if (!data.success) {
                alert(data.message || 'Unable to finish token.');
                return;
            }
            window.location.reload();
        })
        .catch(() => alert('Error finishing token.'));
}

function setDefaultTokenSchedule() {
    const opensAt = document.getElementById('tokenOpensAt');
    const expiresAt = document.getElementById('tokenExpiresAt');
    if (opensAt && !opensAt.value) {
        opensAt.value = localDateTimeValue(new Date());
    }
    if (expiresAt && !expiresAt.value) {
        expiresAt.value = localDateTimeValue(addDays(new Date(), 7));
    }
}

function addDays(date, days) {
    const copy = new Date(date.getTime());
    copy.setDate(copy.getDate() + days);
    return copy;
}

function localDateTimeValue(date) {
    const pad = value => String(value).padStart(2, '0');
    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
}

function formatSchedule(value) {
    if (!value) return 'now';
    const date = new Date(String(value).replace(' ', 'T'));
    if (Number.isNaN(date.getTime())) return escapeHtml(value);
    return date.toLocaleString([], { year: 'numeric', month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' });
}

// ============================================
// HELPER FUNCTIONS
// ============================================

function escapeHtml(text) {
    if (!text) return '';
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

function formatDate(d) {
    return d ? new Date(d).toLocaleDateString('en-US', { year: 'numeric', month: 'short', day: 'numeric' }) : '';
}

function formatDateForPrint(d) {
    return d ? new Date(d).toLocaleDateString('en-US', { year: 'numeric', month: 'long', day: 'numeric' }) : '';
}

// ============================================
// RECENT EVALUATIONS PAGINATION
// ============================================

const recentEvaluationsPerPage = 3;
let recentEvaluationsCurrentPage = 1;

function renderRecentEvaluationsPagination() {
    const items = Array.from(document.querySelectorAll('.recent-evaluation-item'));
    const totalPages = Math.max(1, Math.ceil(items.length / recentEvaluationsPerPage));
    recentEvaluationsCurrentPage = Math.min(Math.max(recentEvaluationsCurrentPage, 1), totalPages);

    const start = (recentEvaluationsCurrentPage - 1) * recentEvaluationsPerPage;
    const end = start + recentEvaluationsPerPage;
    items.forEach((item, index) => {
        item.style.display = index >= start && index < end ? '' : 'none';
    });

    const pageInfo = document.getElementById('recentEvaluationsPageInfo');
    if (pageInfo) {
        const shownStart = items.length === 0 ? 0 : start + 1;
        const shownEnd = Math.min(end, items.length);
        pageInfo.textContent = `Showing ${shownStart}-${shownEnd} of ${items.length} evaluations`;
    }

    const pagination = document.getElementById('recentEvaluationsPagination');
    if (!pagination) return;

    const pageButton = (page, label, disabled = false, active = false) => `
        <li class="page-item ${disabled ? 'disabled' : ''} ${active ? 'active' : ''}">
            <button class="page-link" type="button" ${disabled ? 'tabindex="-1" aria-disabled="true"' : ''} onclick="goToRecentEvaluationsPage(${page})">${label}</button>
        </li>
    `;

    let html = pageButton(recentEvaluationsCurrentPage - 1, '&laquo;', recentEvaluationsCurrentPage === 1);
    for (let page = 1; page <= totalPages; page++) {
        html += pageButton(page, String(page), false, page === recentEvaluationsCurrentPage);
    }
    html += pageButton(recentEvaluationsCurrentPage + 1, '&raquo;', recentEvaluationsCurrentPage === totalPages);
    pagination.innerHTML = totalPages > 1 ? html : '';
}

function goToRecentEvaluationsPage(page) {
    recentEvaluationsCurrentPage = page;
    renderRecentEvaluationsPagination();
}

function openRecentEvaluationModal(element) {
    let evaluation = {};
    try {
        evaluation = JSON.parse(element.getAttribute('data-evaluation') || '{}');
    } catch (error) {
        evaluation = {};
    }

    const body = document.getElementById('recentEvaluationModalBody');
    const link = document.getElementById('recentEvaluationFullViewLink');
    if (link) link.href = `view_evaluation.php?id=${encodeURIComponent(evaluation.id || '')}`;

    if (body) {
        body.innerHTML = `
            <div class="row g-3 mb-3">
                <div class="col-md-6">
                    <div class="border rounded p-3 h-100 bg-light">
                        <div class="text-muted small">Teacher</div>
                        <div class="fw-bold">${escapeHtml(evaluation.teacher_name || 'N/A')}</div>
                        <div class="text-muted small">${escapeHtml(evaluation.department || '')}</div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="border rounded p-3 h-100 bg-light">
                        <div class="text-muted small">Subject</div>
                        <div class="fw-bold">${escapeHtml(evaluation.subject_name || 'General Evaluation')}</div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="border rounded p-3 h-100">
                        <div class="text-muted small">Date</div>
                        <div class="fw-bold">${escapeHtml(evaluation.evaluation_date || 'N/A')}</div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="border rounded p-3 h-100">
                        <div class="text-muted small">Student Number</div>
                        <div class="fw-bold">${escapeHtml(evaluation.student_number || 'N/A')}</div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="border rounded p-3 h-100">
                        <div class="text-muted small">Average Rating</div>
                        <div class="fw-bold text-role-primary">${escapeHtml(evaluation.avg_rating || '0.00')} / 5.00</div>
                    </div>
                </div>
            </div>
            <div class="mb-2 text-muted small">Evaluator</div>
            <div class="mb-3">${escapeHtml(evaluation.evaluator_name || 'Anonymous')}</div>
            <div class="mb-2 text-muted small">Comment</div>
            <div class="border rounded p-3 ${evaluation.comments ? '' : 'text-muted fst-italic'}">
                ${evaluation.comments ? escapeHtml(evaluation.comments).replace(/\n/g, '<br>') : 'No comment provided.'}
            </div>
        `;
    }

    bootstrap.Modal.getOrCreateInstance(document.getElementById('recentEvaluationModal')).show();
}

// ============================================
// SEARCH FUNCTIONS
// ============================================

const teachersPerPage = 5;
let teachersCurrentPage = 1;

function teacherMatchesDepartment(row) {
    const dept = row.getAttribute('data-department') || '';
    const isCollege = dept.includes('college') && !dept.includes('senior high');
    const isSHS = dept.includes('senior high') || dept.includes('shs') || dept === 'senior high school';
    return (currentDepartment === 'college' && isCollege)
        || (currentDepartment === 'shs' && isSHS)
        || (currentDepartment === 'both' && (isCollege || isSHS));
}

function teacherMatchesSearch(row) {
    const term = (document.getElementById('teacherSearchInput')?.value || '').toLowerCase().trim();
    const name = row.getAttribute('data-name') || '';
    const dept = row.getAttribute('data-department') || '';
    const email = row.getAttribute('data-email') || '';
    return term === '' || name.includes(term) || dept.includes(term) || email.includes(term);
}

function getFilteredTeacherRows() {
    return Array.from(document.querySelectorAll('.teacher-row')).filter(row => teacherMatchesDepartment(row) && teacherMatchesSearch(row));
}

function renderTeachersPagination() {
    const allRows = Array.from(document.querySelectorAll('.teacher-row'));
    const filteredRows = getFilteredTeacherRows();
    const totalPages = Math.max(1, Math.ceil(filteredRows.length / teachersPerPage));
    teachersCurrentPage = Math.min(Math.max(teachersCurrentPage, 1), totalPages);

    const start = (teachersCurrentPage - 1) * teachersPerPage;
    const end = start + teachersPerPage;
    const visibleRows = new Set(filteredRows.slice(start, end));

    allRows.forEach(row => {
        row.style.display = visibleRows.has(row) ? '' : 'none';
    });

    const count = document.getElementById('teacherCountDisplay');
    if (count) count.textContent = `${filteredRows.length} teacher${filteredRows.length === 1 ? '' : 's'}`;

    const noResults = document.getElementById('teachersNoResults');
    const paginationWrap = document.getElementById('teachersPaginationWrap');
    const pageInfo = document.getElementById('teachersPageInfo');
    const pagination = document.getElementById('teachersPagination');

    if (noResults) noResults.style.display = filteredRows.length === 0 ? 'block' : 'none';
    if (paginationWrap) paginationWrap.style.display = filteredRows.length > 0 ? '' : 'none';

    if (pageInfo) {
        const shownStart = filteredRows.length === 0 ? 0 : start + 1;
        const shownEnd = Math.min(end, filteredRows.length);
        pageInfo.textContent = `Showing ${shownStart}-${shownEnd} of ${filteredRows.length} teachers`;
    }

    if (!pagination) return;

    const pageButton = (page, label, disabled = false, active = false) => `
        <li class="page-item ${disabled ? 'disabled' : ''} ${active ? 'active' : ''}">
            <button class="page-link" type="button" ${disabled ? 'tabindex="-1" aria-disabled="true"' : ''} onclick="goToTeachersPage(${page})">${label}</button>
        </li>
    `;

    let html = pageButton(teachersCurrentPage - 1, '&laquo;', teachersCurrentPage === 1);
    for (let page = 1; page <= totalPages; page++) {
        html += pageButton(page, String(page), false, page === teachersCurrentPage);
    }
    html += pageButton(teachersCurrentPage + 1, '&raquo;', teachersCurrentPage === totalPages);
    pagination.innerHTML = totalPages > 1 ? html : '';
}

function goToTeachersPage(page) {
    teachersCurrentPage = page;
    renderTeachersPagination();
}

function searchTeachers() {
    teachersCurrentPage = 1;
    renderTeachersPagination();
}

function clearTeacherSearch() {
    document.getElementById('teacherSearchInput').value = '';
    teachersCurrentPage = 1;
    renderTeachersPagination();
}

let questionsCurrentPartIndex = 0;

function getQuestionParts() {
    const parts = [];
    const seen = new Set();
    document.querySelectorAll('.question-row').forEach(row => {
        const id = row.getAttribute('data-part-id') || '';
        if (!id || seen.has(id)) return;
        seen.add(id);
        parts.push({
            id,
            label: row.getAttribute('data-part-label') || `Part ${parts.length + 1}`
        });
    });
    return parts;
}

function renderQuestionsPagination() {
    const rows = Array.from(document.querySelectorAll('.question-row'));
    const parts = getQuestionParts();
    const tbody = document.querySelector('#questions tbody');
    const noResults = document.getElementById('questionsNoResults');
    const paginationWrap = document.getElementById('questionsPaginationWrap');
    const pageInfo = document.getElementById('questionsPageInfo');
    const pagination = document.getElementById('questionsPagination');

    document.querySelectorAll('.question-placeholder-row').forEach(row => row.remove());

    if (!parts.length) {
        rows.forEach(row => row.style.display = 'none');
        if (noResults) noResults.style.display = 'block';
        if (paginationWrap) paginationWrap.style.display = 'none';
        return;
    }

    questionsCurrentPartIndex = Math.min(Math.max(questionsCurrentPartIndex, 0), parts.length - 1);
    const activePart = parts[questionsCurrentPartIndex];
    const visibleRows = rows.filter(row => row.getAttribute('data-part-id') === activePart.id);

    rows.forEach(row => {
        row.style.display = row.getAttribute('data-part-id') === activePart.id ? '' : 'none';
    });

    if (tbody) {
        const maxRows = Math.max(...parts.map(part => rows.filter(row => row.getAttribute('data-part-id') === part.id).length));
        const placeholdersNeeded = Math.max(0, maxRows - visibleRows.length);
        const sampleHeight = visibleRows[0]?.getBoundingClientRect().height || rows[0]?.getBoundingClientRect().height || 49;

        for (let i = 0; i < placeholdersNeeded; i++) {
            const placeholder = document.createElement('tr');
            placeholder.className = 'question-placeholder-row';
            placeholder.setAttribute('aria-hidden', 'true');
            placeholder.innerHTML = `<td colspan="5" style="height:${sampleHeight}px; border-color: transparent;">&nbsp;</td>`;
            tbody.appendChild(placeholder);
        }
    }

    if (noResults) noResults.style.display = visibleRows.length ? 'none' : 'block';
    if (paginationWrap) paginationWrap.style.display = '';
    if (pageInfo) {
        pageInfo.textContent = `${activePart.label} - ${visibleRows.length} question${visibleRows.length === 1 ? '' : 's'} (${questionsCurrentPartIndex + 1} of ${parts.length})`;
    }

    if (!pagination) return;

    const pageButton = (index, label, disabled = false, active = false) => `
        <li class="page-item ${disabled ? 'disabled' : ''} ${active ? 'active' : ''}">
            <button class="page-link" type="button" ${disabled ? 'tabindex="-1" aria-disabled="true"' : ''} onclick="goToQuestionPart(${index})">${label}</button>
        </li>
    `;

    let html = pageButton(questionsCurrentPartIndex - 1, '&laquo;', questionsCurrentPartIndex === 0);
    parts.forEach((part, index) => {
        const shortLabel = part.label.split(':')[0] || String(index + 1);
        html += pageButton(index, escapeHtml(shortLabel), false, index === questionsCurrentPartIndex);
    });
    html += pageButton(questionsCurrentPartIndex + 1, '&raquo;', questionsCurrentPartIndex === parts.length - 1);
    pagination.innerHTML = parts.length > 1 ? html : '';
}

function goToQuestionPart(index) {
    questionsCurrentPartIndex = index;
    renderQuestionsPagination();
}

function searchStudentNumbers() {
    const term = (document.getElementById('studentNumberSearch')?.value || '').toLowerCase().trim();
    let visible = 0;
    document.querySelectorAll('.student-number-item').forEach(item => {
        const value = item.getAttribute('data-student-number') || '';
        const matches = term === '' || value.includes(term);
        item.style.display = matches ? '' : 'none';
        if (matches) visible++;
    });

    document.querySelectorAll('.student-section-group').forEach(group => {
        const hasVisibleStudent = Array.from(group.querySelectorAll('.student-number-item')).some(item => item.style.display !== 'none');
        group.style.display = hasVisibleStudent ? '' : 'none';
        if (term && hasVisibleStudent) {
            group.querySelector('.collapse')?.classList.add('show');
            group.querySelector('.student-folder-toggle')?.classList.remove('collapsed');
        }
    });

    const noResults = document.getElementById('noStudentNumberResults');
    if (noResults) noResults.style.display = visible === 0 ? 'block' : 'none';
}

function clearStudentNumberSearch() {
    const input = document.getElementById('studentNumberSearch');
    if (input) input.value = '';
    searchStudentNumbers();
}

function toggleStudentTeacherSubjects(checkbox) {
    const option = checkbox.closest('.student-teacher-option');
    if (option) option.classList.toggle('is-open', checkbox.checked);
}

function toggleTeacherSubjectBlock(button) {
    const option = button.closest('.student-teacher-option');
    if (option) option.classList.toggle('is-open');
}

function openSubjectParent(subjectCheckbox) {
    if (subjectCheckbox.checked) {
        subjectCheckbox.closest('.student-teacher-option')?.classList.add('is-open');
    }
}

function filterSectionTeacherSubjects() {
    const term = (document.getElementById('sectionSubjectSearch')?.value || '').toLowerCase().trim();
    document.querySelectorAll('#editSectionAssignmentsModal .section-teacher-option').forEach(option => {
        const text = option.textContent.toLowerCase();
        const matches = term === '' || text.includes(term);
        option.style.display = matches ? '' : 'none';
        if (term && matches) option.classList.add('is-open');
    });
}

function filterAddStudentTeachers() {
    const term = (document.getElementById('addStudentTeacherSearch')?.value || '').toLowerCase().trim();
    document.querySelectorAll('#addStudentNumberModal .add-student-teacher-option').forEach(option => {
        const text = option.textContent.toLowerCase();
        const matches = term === '' || text.includes(term);
        option.style.display = matches ? '' : 'none';
        if (term && matches) option.classList.add('is-open');
    });
}

function filterEditStudentTeachers() {
    const term = (document.getElementById('editStudentTeacherSearch')?.value || '').toLowerCase().trim();
    document.querySelectorAll('#editStudentNumberModal .edit-student-teacher-option').forEach(option => {
        const text = option.textContent.toLowerCase();
        const matches = term === '' || text.includes(term);
        option.style.display = matches ? '' : 'none';
        if (term && matches) option.classList.add('is-open');
    });
}

function syncTeacherFromSubject(subjectCheckbox) {
    const teacherCheckbox = document.getElementById(subjectCheckbox.dataset.teacherCheckbox || '');
    if (!teacherCheckbox) return;

    const option = subjectCheckbox.closest('.student-teacher-option');
    const hasSelectedSubject = option && Array.from(option.querySelectorAll('.student-subject-checkbox')).some(cb => cb.checked);
    teacherCheckbox.checked = Boolean(hasSelectedSubject);
    toggleStudentTeacherSubjects(teacherCheckbox);
}

function refreshStudentTeacherSubjectLists(scope = document) {
    scope.querySelectorAll('.student-teacher-checkbox').forEach(checkbox => {
        toggleStudentTeacherSubjects(checkbox);
    });
}

function openStudentInfoModal(student) {
    const body = document.getElementById('studentInfoModalBody');
    if (!body) return;

    const teachers = Array.isArray(student.teachers) ? student.teachers : [];
    const teacherHtml = teachers.length ? teachers.map(teacher => {
        const subjects = Array.isArray(teacher.subjects) ? teacher.subjects : [];
        const subjectHtml = subjects.length ? `
            <div class="d-flex flex-wrap gap-2 mt-2">
                ${subjects.map(subject => `
                    <span class="badge bg-light text-dark border">
                        ${escapeHtml(subject.code || '')}${subject.code ? ' - ' : ''}${escapeHtml(subject.name || 'Unnamed Subject')}
                    </span>
                `).join('')}
            </div>
        ` : '<div class="text-muted small mt-2">No assigned subjects found for this teacher.</div>';

        return `
            <div class="list-group-item">
                <div class="d-flex justify-content-between gap-3 flex-wrap">
                    <div>
                        <strong>${escapeHtml(teacher.name || 'Unnamed Teacher')}</strong>
                        <div class="text-muted small">${escapeHtml(teacher.department || '')}</div>
                    </div>
                    <span class="badge bg-primary align-self-start">${subjects.length} subject${subjects.length === 1 ? '' : 's'}</span>
                </div>
                ${subjectHtml}
            </div>
        `;
    }).join('') : `
        <div class="alert alert-info mb-0">
            <i class="bi bi-info-circle"></i>
            No specific teachers assigned. This student can see all available teachers for the department.
        </div>
    `;

    body.innerHTML = `
        <div class="row g-3 mb-3">
            <div class="col-md-4">
                <div class="border rounded p-3 h-100 bg-light">
                    <div class="text-muted small">Student Name</div>
                    <div class="fw-bold">${escapeHtml(student.name || 'Unnamed Student')}</div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="border rounded p-3 h-100 bg-light">
                    <div class="text-muted small">Student Number</div>
                    <div class="fw-bold">${escapeHtml(student.student_number || 'N/A')}</div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="border rounded p-3 h-100 bg-light">
                    <div class="text-muted small">Section</div>
                    <div class="fw-bold">${escapeHtml(student.section || 'Unassigned Section')}</div>
                </div>
            </div>
        </div>
        <h6 class="mb-2"><i class="bi bi-person-workspace"></i> Teachers and Subjects</h6>
        <div class="list-group">${teacherHtml}</div>
    `;

    new bootstrap.Modal(document.getElementById('studentInfoModal')).show();
}

function openEditStudentNumberModal(id, studentName, studentNumber, section, teacherIds, subjectIds) {
    document.getElementById('editStudentNumberId').value = id;
    document.getElementById('editStudentName').value = studentName || '';
    document.getElementById('editStudentNumber').value = studentNumber || '';
    document.getElementById('editStudentSection').value = section || '';
    const search = document.getElementById('editStudentTeacherSearch');
    if (search) search.value = '';
    const assigned = new Set((teacherIds || []).map(String));
    const assignedSubjects = new Set((subjectIds || []).map(String));
    document.querySelectorAll('.edit-student-subject-checkbox').forEach(checkbox => {
        checkbox.checked = assignedSubjects.has(String(checkbox.value));
    });
    document.querySelectorAll('.edit-student-teacher-checkbox').forEach(checkbox => {
        const option = checkbox.closest('.student-teacher-option');
        const hasSelectedSubject = option && Array.from(option.querySelectorAll('.edit-student-subject-checkbox')).some(cb => cb.checked);
        checkbox.checked = hasSelectedSubject || assigned.has(String(checkbox.value));
        toggleStudentTeacherSubjects(checkbox);
    });
    filterEditStudentTeachers();
    const modal = new bootstrap.Modal(document.getElementById('editStudentNumberModal'));
    modal.show();
}

function openDeleteSectionModal(section) {
    document.getElementById('deleteSectionName').value = section || '';
    new bootstrap.Modal(document.getElementById('deleteSectionModal')).show();
}

document.getElementById('addStudentNumberModal')?.addEventListener('show.bs.modal', () => {
    const search = document.getElementById('addStudentTeacherSearch');
    if (search) search.value = '';
    document.querySelectorAll('#addStudentNumberModal .student-teacher-option').forEach(option => {
        option.style.display = '';
        option.classList.remove('is-open');
    });
});

let currentSectionAssignmentStudentCount = 0;

function openEditSectionAssignmentsModal(section, subjectIds, studentCount = 0) {
    currentSectionAssignmentStudentCount = Number(studentCount) || 0;
    document.getElementById('editSectionAssignmentsName').value = section || '';
    document.getElementById('editSectionAssignmentsLabel').textContent = section || 'Unassigned Section';
    const search = document.getElementById('sectionSubjectSearch');
    if (search) search.value = '';
    const assignedSubjects = new Set((subjectIds || []).map(String));
    document.querySelectorAll('.section-subject-checkbox').forEach(checkbox => {
        checkbox.checked = assignedSubjects.has(String(checkbox.value));
        checkbox.closest('.student-teacher-option')?.classList.toggle('is-open', checkbox.checked);
    });
    document.querySelectorAll('#editSectionAssignmentsModal .student-teacher-option').forEach(option => {
        const hasSelected = Array.from(option.querySelectorAll('.section-subject-checkbox')).some(cb => cb.checked);
        option.classList.toggle('is-open', hasSelected);
    });
    filterSectionTeacherSubjects();
    new bootstrap.Modal(document.getElementById('editSectionAssignmentsModal')).show();
}

function selectedSectionSubjectSummary() {
    const summary = [];
    document.querySelectorAll('#editSectionAssignmentsModal .student-teacher-option').forEach(option => {
        const selected = Array.from(option.querySelectorAll('.section-subject-checkbox:checked'));
        if (!selected.length) return;

        const teacher = option.querySelector('.student-teacher-heading strong')?.textContent?.trim() || 'Unnamed Teacher';
        const subjects = selected.map(checkbox => {
            const label = checkbox.labels && checkbox.labels.length ? checkbox.labels[0] : null;
            return label ? label.textContent.trim() : checkbox.value;
        });
        summary.push({ teacher, subjects });
    });
    return summary;
}

function showSectionUpdateSummary() {
    const section = document.getElementById('editSectionAssignmentsName')?.value || 'Unassigned Section';
    const summary = selectedSectionSubjectSummary();
    const body = document.getElementById('sectionUpdateSummaryBody');

    const subjectHtml = summary.length ? `
        <div class="list-group">
            ${summary.map(item => `
                <div class="list-group-item">
                    <div class="fw-bold mb-2"><i class="bi bi-person-workspace"></i> ${escapeHtml(item.teacher)}</div>
                    <div class="d-flex flex-wrap gap-2">
                        ${item.subjects.map(subject => `<span class="badge bg-light text-dark border">${escapeHtml(subject)}</span>`).join('')}
                    </div>
                </div>
            `).join('')}
        </div>
    ` : `
        <div class="alert alert-warning mb-0">
            <i class="bi bi-exclamation-triangle"></i>
            No subjects selected. Confirming will remove section assignments from every student in this section.
        </div>
    `;

    body.innerHTML = `
        <div class="alert alert-info mb-3">
            Here are the new subjects for <strong>${escapeHtml(section)}</strong>. Are you sure you want to update?
        </div>
        ${subjectHtml}
    `;

    bootstrap.Modal.getOrCreateInstance(document.getElementById('editSectionAssignmentsModal')).hide();
    bootstrap.Modal.getOrCreateInstance(document.getElementById('sectionUpdateSummaryModal')).show();
}

function backToSectionAssignments() {
    bootstrap.Modal.getOrCreateInstance(document.getElementById('sectionUpdateSummaryModal')).hide();
    bootstrap.Modal.getOrCreateInstance(document.getElementById('editSectionAssignmentsModal')).show();
}

function confirmSectionUpdate() {
    document.getElementById('editSectionAssignmentsForm')?.submit();
}

function searchSubjects() {
    const term = document.getElementById('subjectSearchInput').value.toLowerCase().trim();
    const rows = document.querySelectorAll('.subject-row');
    const noDiv = document.getElementById('noSubjectResults');
    let match = 0, visible = 0;
    rows.forEach(row => {
        const semId = Number(row.getAttribute('data-semester-id'));
        const name = row.getAttribute('data-name') || '';
        const code = row.getAttribute('data-code') || '';
        if (semId === currentSemesterId) {
            visible++;
            if (term === '' || name.includes(term) || code.includes(term)) {
                row.style.display = '';
                match++;
            } else row.style.display = 'none';
        } else row.style.display = 'none';
    });
    if (noDiv) {
        if (term && !match && visible) noDiv.style.display = 'block';
        else if (!visible) noDiv.style.display = 'block';
        else noDiv.style.display = 'none';
    }
}

function clearSubjectSearch() {
    document.getElementById('subjectSearchInput').value = '';
    filterSubjectsBySemester();
}

const teacherCommentsPerPage = 5;
let teacherCommentsCurrentPage = 1;

function getFilteredTeacherCommentCards() {
    const term = (document.getElementById('teacherSearch')?.value || '').toLowerCase().trim();
    return Array.from(document.querySelectorAll('.teacher-card-item')).filter(card => {
        const name = card.querySelector('h5')?.textContent.toLowerCase() || '';
        const info = card.querySelector('small')?.textContent.toLowerCase() || '';
        return term === '' || `${name} ${info}`.includes(term);
    });
}

function renderTeacherCommentsPagination() {
    const allCards = Array.from(document.querySelectorAll('.teacher-card-item'));
    const filteredCards = getFilteredTeacherCommentCards();
    const totalPages = Math.max(1, Math.ceil(filteredCards.length / teacherCommentsPerPage));
    teacherCommentsCurrentPage = Math.min(Math.max(teacherCommentsCurrentPage, 1), totalPages);

    const start = (teacherCommentsCurrentPage - 1) * teacherCommentsPerPage;
    const end = start + teacherCommentsPerPage;
    const visibleCards = new Set(filteredCards.slice(start, end));

    allCards.forEach(card => {
        card.style.display = visibleCards.has(card) ? '' : 'none';
    });

    const noResults = document.getElementById('teacherCommentsNoResults');
    const paginationWrap = document.getElementById('teacherCommentsPaginationWrap');
    const pageInfo = document.getElementById('teacherCommentsPageInfo');
    const pagination = document.getElementById('teacherCommentsPagination');

    if (noResults) noResults.style.display = filteredCards.length === 0 ? 'block' : 'none';
    if (paginationWrap) paginationWrap.style.display = filteredCards.length > 0 ? '' : 'none';

    if (pageInfo) {
        const shownStart = filteredCards.length === 0 ? 0 : start + 1;
        const shownEnd = Math.min(end, filteredCards.length);
        pageInfo.textContent = `Showing ${shownStart}-${shownEnd} of ${filteredCards.length} teachers`;
    }

    if (!pagination) return;

    const pageButton = (page, label, disabled = false, active = false) => `
        <li class="page-item ${disabled ? 'disabled' : ''} ${active ? 'active' : ''}">
            <button class="page-link" type="button" ${disabled ? 'tabindex="-1" aria-disabled="true"' : ''} onclick="goToTeacherCommentsPage(${page})">${label}</button>
        </li>
    `;

    let html = pageButton(teacherCommentsCurrentPage - 1, '&laquo;', teacherCommentsCurrentPage === 1);
    for (let page = 1; page <= totalPages; page++) {
        html += pageButton(page, String(page), false, page === teacherCommentsCurrentPage);
    }
    html += pageButton(teacherCommentsCurrentPage + 1, '&raquo;', teacherCommentsCurrentPage === totalPages);
    pagination.innerHTML = totalPages > 1 ? html : '';
}

function goToTeacherCommentsPage(page) {
    teacherCommentsCurrentPage = page;
    renderTeacherCommentsPagination();
}

function searchTeacherCards() {
    clearTimeout(searchTimeout);
    searchTimeout = setTimeout(() => {
        teacherCommentsCurrentPage = 1;
        renderTeacherCommentsPagination();
    }, 300);
}

function clearSearch() {
    document.getElementById('teacherSearch').value = '';
    teacherCommentsCurrentPage = 1;
    renderTeacherCommentsPagination();
}

function printAllComments() {
    window.open('print_all_comments.php', '_blank');
}

// ============================================
// TEACHER COMMENTS & EVALUATIONS DETAILS
// ============================================

let currentCommentsTeacherId = null;
let currentTeacherComments = [];

function viewTeacherComments(teacherId) {
    currentCommentsTeacherId = teacherId;
    const modalEl = document.getElementById('teacherCommentsModal');
    const content = document.getElementById('teacherCommentsContent');
    const dateFrom = document.getElementById('commentDateFrom')?.value || '';
    const dateTo = document.getElementById('commentDateTo')?.value || '';

    if (!modalEl || !content) {
        alert('Comments modal is missing from the page.');
        return;
    }

    content.innerHTML = `
        <div class="text-center py-5">
            <div class="spinner-border text-primary"></div>
            <p class="mt-3 text-muted">Loading comments...</p>
        </div>
    `;

    new bootstrap.Modal(modalEl).show();

    const params = new URLSearchParams({ teacher_id: teacherId });
    if (dateFrom) params.append('date_from', dateFrom);
    if (dateTo) params.append('date_to', dateTo);

    fetch(`get_teacher_comments.php?${params.toString()}`)
        .then(response => response.json())
        .then(data => {
            if (!data.success) {
                content.innerHTML = `<div class="alert alert-danger">${escapeHtml(data.message || 'Unable to load teacher details.')}</div>`;
                return;
            }
            renderTeacherComments(data);
        })
        .catch(error => {
            content.innerHTML = `<div class="alert alert-danger">Error loading teacher details: ${escapeHtml(error.message)}</div>`;
        });
}

function renderTeacherComments(data) {
    const content = document.getElementById('teacherCommentsContent');
    const title = document.getElementById('commentModalTeacherName');
    const count = document.getElementById('commentCount');
    const selected = document.getElementById('selectedCount');
    const filterInfo = document.getElementById('filterInfo');

    currentTeacherComments = data.comments || [];

    if (title) title.textContent = `- ${data.name}`;
    const totalEvaluations = Number(data.total_evaluations ?? data.total_comments ?? 0);
    if (count) count.textContent = `${totalEvaluations} evaluation${totalEvaluations === 1 ? '' : 's'}`;
    if (selected) selected.textContent = '0 selected';
    if (filterInfo) {
        const hasFilter = data.date_from || data.date_to;
        filterInfo.textContent = hasFilter ? `Filtered: ${data.date_from || 'start'} to ${data.date_to || 'today'}` : '';
    }

    const summary = `
        <div class="row g-3 mb-3">
            <div class="col-md-4">
                <div class="card border-${escapeHtml(data.rating_class || 'secondary')} h-100">
                    <div class="card-body">
                        <h6 class="text-muted mb-1">Teacher</h6>
                        <h5 class="mb-1">${escapeHtml(data.name || '')}</h5>
                        <small>${escapeHtml(data.department || '')} | ${escapeHtml(data.email || '')}</small>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card h-100">
                    <div class="card-body">
                        <h6 class="text-muted mb-1">Average Rating</h6>
                        <h3 class="mb-0 text-${escapeHtml(data.rating_class || 'secondary')}">${escapeHtml(data.avg_rating || '0.00')}</h3>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card h-100">
                    <div class="card-body">
                        <h6 class="text-muted mb-1">Visible Scope</h6>
                        <h5 class="mb-0">${escapeHtml(data.department_filtered || 'All')}</h5>
                    </div>
                </div>
            </div>
        </div>
    `;

    if (!currentTeacherComments.length) {
        content.innerHTML = summary + '<div class="alert alert-info text-center"><i class="bi bi-info-circle"></i> No evaluations found for this teacher.</div>';
        return;
    }

    const commentsHtml = currentTeacherComments.map((comment, index) => {
        const answers = comment.answers || [];
        const answersHtml = answers.length ? `
            <div class="mt-3">
                <button class="btn btn-sm btn-outline-secondary" type="button" data-bs-toggle="collapse" data-bs-target="#commentAnswers${index}">
                    View ratings (${answers.length})
                </button>
                <div class="collapse mt-2" id="commentAnswers${index}">
                    <div class="list-group">
                        ${answers.map(answer => `
                            <div class="list-group-item">
                                <div class="d-flex justify-content-between gap-3">
                                    <span>${escapeHtml(answer.question_text || 'Question')}</span>
                                    <span class="badge bg-warning text-dark">${escapeHtml(answer.rating || '')}/5</span>
                                </div>
                            </div>
                        `).join('')}
                    </div>
                </div>
            </div>
        ` : '';

        const commentText = (comment.comment_text || '').trim();

        return `
            <div class="card mb-3 comment-print-item">
                <div class="selected-comment-print-layout d-none">
                    <div class="print-field">
                        <span class="print-label">Student Number</span>
                        <span class="print-value">${escapeHtml(comment.student_number || 'N/A')}</span>
                    </div>
                    <div class="print-field">
                        <span class="print-label">Comment</span>
                        <span class="print-value">${commentText ? escapeHtml(commentText).replace(/\n/g, '<br>') : 'No comment provided.'}</span>
                    </div>
                    <div class="print-field">
                        <span class="print-label">Total Rating</span>
                        <span class="print-value">${escapeHtml(comment.rating || 'N/A')}</span>
                    </div>
                </div>
                <div class="card-header bg-light d-flex justify-content-between align-items-center">
                    <div class="form-check">
                        <input class="form-check-input comment-select" type="checkbox" value="${escapeHtml(comment.evaluation_id)}" onchange="updateSelectedCommentCount()">
                        <label class="form-check-label fw-bold">${escapeHtml(comment.subject_name || 'General Evaluation')}</label>
                        ${comment.subject_code ? `<span class="badge bg-secondary ms-2">${escapeHtml(comment.subject_code)}</span>` : ''}
                    </div>
                    <div>
                        ${comment.rating ? `<span class="badge bg-success me-2">${escapeHtml(comment.rating)}/5</span>` : ''}
                        <small class="text-muted">${formatDate(comment.evaluation_date)}</small>
                    </div>
                </div>
                <div class="card-body">
                    <blockquote class="blockquote mb-2 ${commentText ? '' : 'text-muted fst-italic'}">
                        <p class="mb-0">${commentText ? escapeHtml(commentText).replace(/\n/g, '<br>') : 'No comment provided.'}</p>
                    </blockquote>
                    ${comment.evaluator_name ? `<small class="text-muted">Evaluator: ${escapeHtml(comment.evaluator_name)}</small>` : ''}
                    <small class="text-muted ${comment.evaluator_name ? 'ms-3' : ''}">Student No: ${escapeHtml(comment.student_number || 'N/A')}</small>
                    ${answersHtml}
                </div>
            </div>
        `;
    }).join('');

    content.innerHTML = summary + commentsHtml;
    updateSelectedCommentCount();
}

function updateSelectedCommentCount() {
    const selected = document.querySelectorAll('.comment-select:checked').length;
    const badge = document.getElementById('selectedCount');
    const printSelected = document.getElementById('printSelectedCommentsBtn');
    if (badge) badge.textContent = `${selected} selected`;
    if (printSelected) printSelected.disabled = selected === 0;
}

function prepareCommentsForPrint(comments, label) {
    const teacherName = (document.getElementById('commentModalTeacherName')?.textContent || '').replace(/^\s*-\s*/, '').trim();
    const report = document.getElementById('selectedCommentsPrintReport');

    if (report) {
        const cards = comments.map(comment => `
            <article class="selected-print-card">
                <div class="selected-print-card-header">
                    <div>
                        <div class="selected-print-student">${escapeHtml(comment.student_number || 'N/A')}</div>
                        <div class="selected-print-subject">${escapeHtml(comment.subject_name || 'General Evaluation')}${comment.subject_code ? ` (${escapeHtml(comment.subject_code)})` : ''}</div>
                    </div>
                    <div class="selected-print-rating ${ratingColorClass(comment.rating)}">Total Rating: ${escapeHtml(comment.rating || 'N/A')}</div>
                </div>
                <div class="selected-print-comment ${comment.comment_text ? '' : 'selected-print-empty'}">
                    <span class="selected-print-comment-label">Comment:</span>
                    ${comment.comment_text ? escapeHtml(comment.comment_text).replace(/\n/g, '<br>') : 'No comment provided.'}
                </div>
            </article>
        `).join('');

        report.innerHTML = `
            <section class="selected-print-header">
                <div class="selected-print-brand">
                    <img src="../images/aclc.jpg" alt="ACLC Logo">
                    <div class="selected-print-brand-title">ACLC Manila Teacher Evaluation</div>
                </div>
                <h1 class="selected-print-title">${escapeHtml(teacherName || 'Teacher Comments')}</h1>
                <div class="selected-print-meta">${comments.length} ${escapeHtml(label)} comment${comments.length === 1 ? '' : 's'}</div>
            </section>
            ${cards}
        `;
    }

    document.body.classList.add('printing-selected-comments');
}

function prepareSelectedCommentsForPrint() {
    const selectedIds = new Set(Array.from(document.querySelectorAll('.comment-select:checked')).map(cb => String(cb.value)));
    const selectedComments = currentTeacherComments.filter(comment => selectedIds.has(String(comment.evaluation_id)));
    prepareCommentsForPrint(selectedComments, 'selected');
}

function prepareAllCommentsForPrint() {
    prepareCommentsForPrint(currentTeacherComments, 'visible');
}

function cleanupSelectedCommentsPrint() {
    document.body.classList.remove('printing-selected-comments');
    const report = document.getElementById('selectedCommentsPrintReport');
    if (report) report.innerHTML = '';
}

function ratingColorClass(rating) {
    const value = Number(rating);
    if (!Number.isFinite(value)) return 'rating-secondary';
    if (value >= 4.5) return 'rating-success';
    if (value >= 3.5) return 'rating-info';
    if (value >= 2.5) return 'rating-warning';
    return 'rating-danger';
}

function setupTeacherCommentActions() {
    document.getElementById('applyCommentFilterBtn')?.addEventListener('click', () => {
        if (currentCommentsTeacherId) viewTeacherComments(currentCommentsTeacherId);
    });
    document.getElementById('resetCommentFilterBtn')?.addEventListener('click', () => {
        const from = document.getElementById('commentDateFrom');
        const to = document.getElementById('commentDateTo');
        if (from) from.value = '';
        if (to) to.value = '';
        if (currentCommentsTeacherId) viewTeacherComments(currentCommentsTeacherId);
    });
    document.getElementById('selectAllCommentsBtn')?.addEventListener('click', () => {
        document.querySelectorAll('.comment-select').forEach(cb => cb.checked = true);
        updateSelectedCommentCount();
    });
    document.getElementById('deselectAllCommentsBtn')?.addEventListener('click', () => {
        document.querySelectorAll('.comment-select').forEach(cb => cb.checked = false);
        updateSelectedCommentCount();
    });
    document.getElementById('printCommentsBtn')?.addEventListener('click', () => {
        if (currentTeacherComments.length > 0) {
            prepareAllCommentsForPrint();
            setTimeout(() => window.print(), 50);
        }
    });
    document.getElementById('printSelectedCommentsBtn')?.addEventListener('click', () => {
        if (document.querySelectorAll('.comment-select:checked').length > 0) {
            prepareSelectedCommentsForPrint();
            setTimeout(() => window.print(), 50);
        }
    });
}

window.addEventListener('afterprint', cleanupSelectedCommentsPrint);

// ============================================
// SEMESTER FUNCTIONS (for Subjects Master List)
// ============================================

let searchTimeout, semestersData = [], currentSemesterId = 1, activeSemesterNumber = 1;

function loadSemesters() {
    fetch('get_semesters.php').then(r => r.json()).then(d => {
        if (d.success && d.semesters && d.semesters.length) semestersData = d.semesters;
        else semestersData = [{ id: 1, semester_number: 1, semester_name: '1st Semester', is_active: 1 }, { id: 2, semester_number: 2, semester_name: '2nd Semester', is_active: 0 }];
        const active = semestersData.find(s => s.is_active == 1);
        activeSemesterNumber = active ? active.semester_number : 1;
        currentSemesterId = active ? active.id : 1;
        updateSemesterDisplay();
        filterSubjectsBySemester();
        updateActiveToggleUI();
    }).catch(() => {
        semestersData = [{ id: 1, semester_number: 1, semester_name: '1st Semester', is_active: 1 }, { id: 2, semester_number: 2, semester_name: '2nd Semester', is_active: 0 }];
        activeSemesterNumber = 1;
        currentSemesterId = 1;
        updateSemesterDisplay();
        filterSubjectsBySemester();
        updateActiveToggleUI();
    });
}

function updateSemesterDisplay() {
    const sem = semestersData.find(s => s.id === currentSemesterId);
    if (!sem) return;
    const badge = document.getElementById('semesterBadge');
    if (badge) badge.style.background = sem.semester_number == 1 ? '<?php echo $gradient; ?>' : 'linear-gradient(135deg, #EC1F27 0%, #a0181e 100%)';
    const nameSpan = document.getElementById('semName');
    if (nameSpan) nameSpan.textContent = sem.semester_name;
}

function filterSubjectsBySemester() {
    const target = Number(currentSemesterId);
    let visible = 0;
    document.querySelectorAll('.subject-row').forEach(row => {
        const semId = Number(row.getAttribute('data-semester-id'));
        if (semId === target) { row.style.display = ''; visible++; }
        else row.style.display = 'none';
    });
    const cd = document.getElementById('subjectCountDisplay');
    if (cd) {
        const sem = semestersData.find(s => s.id === target);
        cd.textContent = `${visible} subjects in ${sem ? sem.semester_name : (target == 1 ? '1st Semester' : '2nd Semester')}`;
    }
    const nd = document.getElementById('noSubjectResults');
    if (nd) {
        if (!visible) {
            nd.style.display = 'block';
            const sem = semestersData.find(s => s.id === target);
            nd.innerHTML = `<i class="bi bi-info-circle"></i> No subjects found for ${sem ? sem.semester_name : (target == 1 ? '1st Semester' : '2nd Semester')}.`;
        } else nd.style.display = 'none';
    }
}

function changeSemester(dir) {
    if (!semestersData.length) return;
    let idx = semestersData.findIndex(s => s.id === currentSemesterId);
    if (idx === -1) idx = 0;
    if (dir === 'next') idx = (idx + 1) % semestersData.length;
    else if (dir === 'prev') idx = (idx - 1 + semestersData.length) % semestersData.length;
    currentSemesterId = semestersData[idx].id;
    updateSemesterDisplay();
    filterSubjectsBySemester();
}

function updateActiveToggleUI() {
    const toggle = document.getElementById('semesterActiveToggle');
    const l1 = document.getElementById('activeSemester1Label'), l2 = document.getElementById('activeSemester2Label');
    if (!toggle) return;
    if (activeSemesterNumber === 1) {
        toggle.checked = false;
        if (l1) { l1.style.color = '#1F24AD'; l1.innerHTML = '<i class="bi bi-calendar-check-fill"></i> 1st'; }
        if (l2) { l2.style.color = '#6c757d'; l2.innerHTML = '<i class="bi bi-calendar-check"></i> 2nd'; }
    } else {
        toggle.checked = true;
        if (l1) { l1.style.color = '#6c757d'; l1.innerHTML = '<i class="bi bi-calendar-check"></i> 1st'; }
        if (l2) { l2.style.color = '#EC1F27'; l2.innerHTML = '<i class="bi bi-calendar-check-fill"></i> 2nd'; }
    }
}

function setupActiveSemesterToggle() {
    const toggle = document.getElementById('semesterActiveToggle');
    if (!toggle) return;
    updateActiveToggleUI();
    const newToggle = toggle.cloneNode(true);
    toggle.parentNode.replaceChild(newToggle, toggle);
    newToggle.addEventListener('change', function(e) {
        e.preventDefault();
        const newSem = this.checked ? 2 : 1;
        const name = newSem === 1 ? '1st Semester' : '2nd Semester';
        if (confirm(`Activate ${name}? Subjects in ${name} will become ACTIVE, the other INACTIVE.`)) {
            this.disabled = true;
            fetch('toggle_active_semester.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: `semester_to_activate=${newSem}`
            }).then(r => r.json()).then(d => {
                if (d.success) location.reload();
                else alert('Error: ' + d.message);
                this.disabled = false;
                this.checked = !this.checked;
                updateActiveToggleUI();
            }).catch(() => {
                alert('Error updating semester');
                this.disabled = false;
                this.checked = !this.checked;
                updateActiveToggleUI();
            });
        } else this.checked = !this.checked;
    });
}

// ============================================
// DEPARTMENT FUNCTIONS
// ============================================

let currentDepartment = '<?php echo $admin_role === 'college_admin' ? 'college' : ($admin_role === 'shs_admin' ? 'shs' : 'college'); ?>';
<?php if ($admin_role === 'college_admin'): ?>
const departments = [{ id: 'college', name: 'College', icon: 'bi-building', color: '#1F24AD' }];
<?php elseif ($admin_role === 'shs_admin'): ?>
const departments = [{ id: 'shs', name: 'Senior High School', icon: 'bi-backpack', color: '#EC1F27' }];
<?php else: ?>
const departments = [{ id: 'college', name: 'College', icon: 'bi-building', color: '#1F24AD' }, { id: 'shs', name: 'Senior High School', icon: 'bi-backpack', color: '#EC1F27' }];
<?php endif; ?>

function updateDepartmentDisplay() {
    const dept = departments.find(d => d.id === currentDepartment);
    if (!dept) return;
    const badge = document.getElementById('departmentBadge');
    if (badge) badge.style.background = `linear-gradient(135deg, ${dept.color} 0%, ${dept.color}cc 100%)`;
    const icon = document.getElementById('deptIcon');
    if (icon) icon.className = `bi ${dept.icon}`;
    const name = document.getElementById('deptName');
    if (name) name.textContent = dept.name;
    filterTeachersByDepartment();
}

function filterTeachersByDepartment() {
    teachersCurrentPage = 1;
    renderTeachersPagination();
}

function changeDepartment(dir) {
    <?php if ($admin_role !== 'super_admin'): ?> return false; <?php else: ?>
    let idx = departments.findIndex(d => d.id === currentDepartment);
    if (dir === 'next') idx = (idx + 1) % departments.length;
    else if (dir === 'prev') idx = (idx - 1 + departments.length) % departments.length;
    currentDepartment = departments[idx].id;
    updateDepartmentDisplay();
    filterTeachersByDepartment();
    <?php endif; ?>
}

// ============================================
// INITIALIZATION
// ============================================

document.addEventListener('DOMContentLoaded', function() {
    const hashTab = window.location.hash ? `#${window.location.hash.replace('#', '')}` : '';
    const savedDashboardTab = hashTab || sessionStorage.getItem('dashboardActiveTab');
    if (savedDashboardTab) {
        const savedTabButton = document.querySelector(`#adminTabs [data-bs-target="${savedDashboardTab}"]`);
        if (savedTabButton) {
            bootstrap.Tab.getOrCreateInstance(savedTabButton).show();
        }
    }

    document.querySelectorAll('#adminTabs [data-bs-toggle="tab"]').forEach(tab => {
        tab.addEventListener('shown.bs.tab', event => {
            sessionStorage.setItem('dashboardActiveTab', event.target.getAttribute('data-bs-target'));
        });
    });

    document.querySelectorAll('form[method="POST"], form[method="post"]').forEach(form => {
        form.addEventListener('submit', () => {
            const activeTab = document.querySelector('#adminTabs .nav-link.active');
            if (activeTab) {
                sessionStorage.setItem('dashboardActiveTab', activeTab.getAttribute('data-bs-target'));
            }
        });
    });

    // Initialize dropdowns
    document.querySelectorAll('.dropdown-toggle').forEach(el => new bootstrap.Dropdown(el));
    
    // Initialize edit teacher buttons
    document.querySelectorAll('.edit-teacher-btn').forEach(btn => {
        btn.removeEventListener('click', handleEditTeacher);
        btn.addEventListener('click', handleEditTeacher);
    });
    
    // Add Teacher Modal tab listeners
    document.querySelectorAll('#subjectSemesterTabs button').forEach(tab => {
        tab.addEventListener('shown.bs.tab', function(e) {
            currentSemester = e.target.getAttribute('data-bs-target') === '#sem1' ? 1 : 2;
            document.getElementById('addSubjectSearch').value = '';
            const nd = document.getElementById('addNoSubjectResults');
            if (nd) nd.style.display = 'none';
            updateSubjectCount();
        });
    });
    
    // Edit Teacher Modal tab listeners
    document.querySelectorAll('#editSubjectSemesterTabs button').forEach(tab => {
        tab.addEventListener('shown.bs.tab', function(event) {
            const targetId = event.target.getAttribute('data-bs-target');
            currentEditSemester = targetId === '#editSem1' ? 1 : 2;
            document.getElementById('editSubjectSearch').value = '';
            const noResultsDiv = document.getElementById('editNoSubjectResults');
            if (noResultsDiv) noResultsDiv.style.display = 'none';
            updateEditSubjectCount();
        });
    });
    
    // Modal shown events
    $('#addTeacherModal').on('shown.bs.modal', function() {
        const activeContainer = currentSemester === 1 ? '#sem1SubjectsList .subject-checkbox-item' : '#sem2SubjectsList .subject-checkbox-item';
        const items = document.querySelectorAll(activeContainer);
        const cs = document.getElementById('addSubjectCount');
        if (cs && items.length) {
            cs.textContent = `Showing ${items.length} subjects`;
            const countSpan = document.getElementById('currentSubjectCount');
            if (countSpan) countSpan.textContent = items.length;
        }
    });
    
    $('#editTeacherModal').on('shown.bs.modal', function() {
        const activeContainer = currentEditSemester === 1 ? '#editSem1SubjectsList .subject-checkbox-item' : '#editSem2SubjectsList .subject-checkbox-item';
        const items = document.querySelectorAll(activeContainer);
        const cs = document.getElementById('editSubjectCount');
        if (cs && items.length) {
            cs.textContent = `Showing ${items.length} subjects`;
            const countSpan = document.getElementById('editCurrentSubjectCount');
            if (countSpan) countSpan.textContent = items.length;
        }
    });
    
    // Initialize counts
    updateSubjectCount();
    updateEditSubjectCount();
    updateDepartmentDisplay();
    filterTeachersByDepartment();
    loadSemesters();
    setupActiveSemesterToggle();
    setupTeacherCommentActions();
    setupTokenGeneratorModal();
    renderRecentEvaluationsPagination();
    renderTeacherCommentsPagination();
    renderQuestionsPagination();
    
    // Search inputs
    const tSearch = document.getElementById('teacherSearchInput');
    if (tSearch) tSearch.addEventListener('keyup', () => {
        clearTimeout(window.teacherSearchTimeout);
        window.teacherSearchTimeout = setTimeout(() => searchTeachers(), 300);
    });
    
    const sSearch = document.getElementById('subjectSearchInput');
    if (sSearch) sSearch.addEventListener('keyup', () => {
        clearTimeout(window.subjectSearchTimeout);
        window.subjectSearchTimeout = setTimeout(() => searchSubjects(), 300);
    });
    
    const tcSearch = document.getElementById('teacherSearch');
    if (tcSearch) tcSearch.addEventListener('keyup', searchTeacherCards);
    
    <?php if ($admin_role === 'super_admin'): ?>
    document.addEventListener('keydown', function(e) {
        if (e.altKey && e.key === 'ArrowLeft') { e.preventDefault(); changeDepartment('prev'); }
        if (e.altKey && e.key === 'ArrowRight') { e.preventDefault(); changeDepartment('next'); }
    });
    <?php endif; ?>
});
</script>
</body>
</html>
