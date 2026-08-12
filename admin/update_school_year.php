<?php
require_once '../config.php';
requireAdmin();

header('Content-Type: application/json');

$school_year = trim((string)($_POST['school_year'] ?? ''));

if (!in_array($school_year, schoolYearChoices(), true)) {
    echo json_encode(['success' => false, 'message' => 'Please choose one of the available school years.']);
    exit;
}

ensureSemestersSchoolYear($conn);

$stmt = $conn->prepare('UPDATE semesters SET academic_year = ?');
$stmt->bind_param('s', $school_year);
$stmt->execute();

echo json_encode(['success' => true, 'school_year' => $school_year]);

function schoolYearChoices(): array
{
    $year = (int)date('Y');
    return [
        ($year - 1) . '-' . $year,
        $year . '-' . ($year + 1),
    ];
}

function defaultAcademicYear(): string
{
    $year = (int)date('Y');
    $month = (int)date('n');
    $start = $month >= 6 ? $year : $year - 1;
    return $start . '-' . ($start + 1);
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
?>
