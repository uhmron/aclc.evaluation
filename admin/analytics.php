<?php
require_once '../config.php';
require_once __DIR__ . '/admin_ui.php';
requireAdmin();

$admin_id = getCurrentAdminId();
$admin_name = getCurrentAdminName();
$admin_email = getCurrentAdminEmail();
$admin_role = getCurrentAdminRole();

$admin_query = $conn->query("SELECT profile_picture, role FROM admin_users WHERE id = " . (int)$admin_id);
$admin_info = $admin_query ? $admin_query->fetch_assoc() : [];
$admin_role = $admin_info['role'] ?? $admin_role;

$default_picture = '../images/default.png';
if (!file_exists($default_picture)) {
    $default_picture = '../images/default-avatar.png';
}
$profile_pic = $default_picture;
if (!empty($admin_info['profile_picture']) && file_exists('../uploads/' . $admin_info['profile_picture'])) {
    $profile_pic = '../uploads/' . $admin_info['profile_picture'];
}

if ($admin_role === 'shs_admin') {
    $primary_color = '#EC1F27';
    $secondary_color = '#a0181e';
    $gradient = 'linear-gradient(135deg, #EC1F27 0%, #a0181e 100%)';
    $role_icon = 'bi-backpack';
    $dept_display_name = 'Senior High School';
} else {
    $primary_color = '#1F24AD';
    $secondary_color = '#151980';
    $gradient = 'linear-gradient(135deg, #1F24AD 0%, #151980 100%)';
    $role_icon = $admin_role === 'super_admin' ? 'bi-people' : 'bi-building';
    $dept_display_name = $admin_role === 'super_admin' ? 'All Departments' : 'College';
}

$department_filter = trim((string)($_GET['department'] ?? ''));
$allowed_department_condition = departmentCondition($admin_role, 't');
if ($department_filter !== '') {
    $safe_department = $conn->real_escape_string($department_filter);
    $allowed_department_condition .= " AND t.department = '{$safe_department}'";
}

$departments = $conn->query("
    SELECT DISTINCT t.department
    FROM teachers t
    WHERE t.department IS NOT NULL
      AND t.department <> ''
      AND " . departmentCondition($admin_role, 't') . "
    ORDER BY t.department
");

ensureAnalyticsAcademicYears($conn);
$school_year_options = availableSchoolYears($conn);
$latest_school_year = latestSchoolYear($conn);
$selected_school_year = trim((string)($_GET['school_year'] ?? ''));
if (!preg_match('/^\d{4}-\d{4}$/', $selected_school_year)) {
    $selected_school_year = $latest_school_year;
}
if (!in_array($selected_school_year, $school_year_options, true)) {
    $school_year_options[] = $selected_school_year;
    rsort($school_year_options);
}
$current_label = 'S.Y. ' . $selected_school_year;
[$current_start, $current_end] = schoolYearDateRange($selected_school_year);

$current_stats = periodStats($conn, $allowed_department_condition, $selected_school_year, $current_start, $current_end);
$completion_stats = evaluationCompletionStats($conn, $allowed_department_condition, $selected_school_year);

$teacher_rows = teacherRankingRows($conn, $allowed_department_condition, $selected_school_year, $current_start, $current_end);
foreach ($teacher_rows as &$teacher) {
    $teacher['status'] = teacherStatus($teacher);
    $teacher['suggestion'] = teacherSuggestion($conn, (int)$teacher['id'], $allowed_department_condition, $selected_school_year, $current_start, $current_end, $teacher);
}
unset($teacher);
usort($teacher_rows, function ($a, $b) {
    $aHasCurrent = (int)$a['current_evaluations'] > 0 ? 1 : 0;
    $bHasCurrent = (int)$b['current_evaluations'] > 0 ? 1 : 0;
    if ($aHasCurrent !== $bHasCurrent) {
        return $bHasCurrent <=> $aHasCurrent;
    }
    return (float)$b['current_avg'] <=> (float)$a['current_avg'];
});

$part_rows = partRows($conn, $allowed_department_condition, $selected_school_year, $current_start, $current_end);
$rating_distribution = ratingDistributionRows($conn, $allowed_department_condition, $selected_school_year, $current_start, $current_end);
$chart_teacher_rows = array_slice(array_values(array_filter($teacher_rows, fn($row) => (int)$row['current_evaluations'] > 0)), 0, 10);
$chart_teacher_labels = array_map(fn($row) => $row['name'], $chart_teacher_rows);
$chart_teacher_averages = array_map(fn($row) => round((float)$row['current_avg'], 2), $chart_teacher_rows);
$chart_part_labels = array_map(fn($row) => $row['part_name'], $part_rows);
$chart_part_averages = array_map(fn($row) => round((float)$row['current_avg'], 2), $part_rows);
$chart_rating_labels = array_map(fn($row) => (string)$row['rating'], $rating_distribution);
$chart_rating_counts = array_map(fn($row) => (int)$row['count'], $rating_distribution);

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="teacher_analytics_' . date('Y-m-d') . '.csv"');
    $output = fopen('php://output', 'w');
    fputcsv($output, ['Teacher', 'Department', 'Rank', $current_label . ' Evaluations', $current_label . ' Average', 'Status', 'Need Improvement']);
    $rank = 1;
    foreach ($teacher_rows as $row) {
        fputcsv($output, [
            $row['name'],
            $row['department'],
            $rank++,
            $row['current_evaluations'],
            avgText($row['current_avg']),
            $row['status'],
            $row['suggestion'],
        ]);
    }
    fclose($output);
    exit;
}

function ensureAnalyticsAcademicYears(mysqli $conn): void
{
    addColumnIfMissing($conn, 'semesters', 'academic_year', "VARCHAR(20) NULL DEFAULT NULL AFTER semester_name");
    addColumnIfMissing($conn, 'evaluation_tokens', 'academic_year', "VARCHAR(20) NULL DEFAULT NULL AFTER department");
    addColumnIfMissing($conn, 'evaluations', 'academic_year', "VARCHAR(20) NULL DEFAULT NULL AFTER department");
    addColumnIfMissing($conn, 'student_evaluation_attempts', 'academic_year', "VARCHAR(20) NULL DEFAULT NULL AFTER token_hash");
    backfillAnalyticsAcademicYears($conn);
}

function addColumnIfMissing(mysqli $conn, string $table, string $column, string $definition): void
{
    if (!tableExists($conn, $table)) {
        return;
    }

    $safeTable = $conn->real_escape_string($table);
    $safeColumn = $conn->real_escape_string($column);
    $exists = $conn->query("SHOW COLUMNS FROM `{$safeTable}` LIKE '{$safeColumn}'");
    if ($exists && $exists->num_rows === 0) {
        $conn->query("ALTER TABLE `{$safeTable}` ADD COLUMN {$column} {$definition}");
    }
}

function tableExists(mysqli $conn, string $table): bool
{
    $safeTable = $conn->real_escape_string($table);
    $result = $conn->query("SHOW TABLES LIKE '{$safeTable}'");
    return $result && $result->num_rows > 0;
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

function backfillAnalyticsAcademicYears(mysqli $conn): void
{
    if (tableExists($conn, 'evaluation_tokens')) {
        $conn->query("
            UPDATE evaluation_tokens
            SET academic_year = CASE
                WHEN MONTH(created_at) >= 6 THEN CONCAT(YEAR(created_at), '-', YEAR(created_at) + 1)
                ELSE CONCAT(YEAR(created_at) - 1, '-', YEAR(created_at))
            END
            WHERE academic_year IS NULL OR academic_year = ''
        ");
    }
    if (tableExists($conn, 'evaluations')) {
        $conn->query("
            UPDATE evaluations
            SET academic_year = CASE
                WHEN MONTH(evaluation_date) >= 6 THEN CONCAT(YEAR(evaluation_date), '-', YEAR(evaluation_date) + 1)
                ELSE CONCAT(YEAR(evaluation_date) - 1, '-', YEAR(evaluation_date))
            END
            WHERE academic_year IS NULL OR academic_year = ''
        ");
    }
    if (tableExists($conn, 'student_evaluation_attempts') && tableExists($conn, 'evaluations')) {
        $conn->query("
            UPDATE student_evaluation_attempts sea
            LEFT JOIN evaluations e ON e.id = sea.evaluation_id
            SET sea.academic_year = CASE
                WHEN e.academic_year IS NOT NULL AND e.academic_year <> '' THEN e.academic_year
                WHEN MONTH(COALESCE(e.evaluation_date, sea.created_at)) >= 6 THEN CONCAT(YEAR(COALESCE(e.evaluation_date, sea.created_at)), '-', YEAR(COALESCE(e.evaluation_date, sea.created_at)) + 1)
                ELSE CONCAT(YEAR(COALESCE(e.evaluation_date, sea.created_at)) - 1, '-', YEAR(COALESCE(e.evaluation_date, sea.created_at)))
            END
            WHERE sea.academic_year IS NULL OR sea.academic_year = ''
        ");
    }
}

function departmentCondition(string $role, string $alias): string
{
    if ($role === 'college_admin') {
        return "({$alias}.department LIKE '%College%' AND {$alias}.department NOT LIKE '%Senior High%' AND {$alias}.department NOT LIKE '%SHS%')";
    }
    if ($role === 'shs_admin') {
        return "({$alias}.department LIKE '%Senior High%' OR {$alias}.department LIKE '%SHS%' OR {$alias}.department = 'Senior High School')";
    }
    return '1=1';
}

function latestSchoolYear(mysqli $conn): string
{
    $column = $conn->query("SHOW COLUMNS FROM semesters LIKE 'academic_year'");
    if ($column && $column->num_rows === 0) {
        $conn->query("ALTER TABLE semesters ADD COLUMN academic_year VARCHAR(20) NULL DEFAULT NULL AFTER semester_name");
    }

    $result = $conn->query("SELECT academic_year FROM semesters WHERE academic_year IS NOT NULL AND academic_year <> '' ORDER BY academic_year DESC LIMIT 1");
    $row = $result ? $result->fetch_assoc() : null;
    if (!empty($row['academic_year']) && preg_match('/^\d{4}-\d{4}$/', $row['academic_year'])) {
        return $row['academic_year'];
    }

    $year = (int)date('Y');
    $month = (int)date('n');
    $start = $month >= 6 ? $year : $year - 1;
    return $start . '-' . ($start + 1);
}

function availableSchoolYears(mysqli $conn): array
{
    $years = [];
    $queries = [
        'semesters' => "SELECT DISTINCT academic_year FROM semesters WHERE academic_year IS NOT NULL AND academic_year <> ''",
        'evaluation_tokens' => "SELECT DISTINCT academic_year FROM evaluation_tokens WHERE academic_year IS NOT NULL AND academic_year <> ''",
        'evaluations' => "SELECT DISTINCT academic_year FROM evaluations WHERE academic_year IS NOT NULL AND academic_year <> ''",
        'student_evaluation_attempts' => "SELECT DISTINCT academic_year FROM student_evaluation_attempts WHERE academic_year IS NOT NULL AND academic_year <> ''",
    ];

    foreach ($queries as $table => $query) {
        if (!tableExists($conn, $table)) {
            continue;
        }
        $result = $conn->query($query);
        if (!$result) {
            continue;
        }
        while ($row = $result->fetch_assoc()) {
            $year = trim((string)($row['academic_year'] ?? ''));
            if (preg_match('/^\d{4}-\d{4}$/', $year)) {
                $years[$year] = true;
            }
        }
    }

    $years[latestSchoolYear($conn)] = true;
    $years[defaultAcademicYear()] = true;

    $starts = [];
    foreach (array_keys($years) as $year) {
        $starts[] = (int)substr($year, 0, 4);
    }
    if ($starts) {
        $minStart = min($starts);
        $maxStart = max($starts);
        for ($start = $minStart; $start <= $maxStart; $start++) {
            $years[$start . '-' . ($start + 1)] = true;
        }
    }

    $list = array_keys($years);
    rsort($list);
    return $list;
}

function schoolYearDateRange(string $schoolYear): array
{
    [$start, $end] = array_map('intval', explode('-', $schoolYear));
    return [
        "{$start}-06-01 00:00:00",
        "{$end}-05-31 23:59:59",
    ];
}

function schoolYearEvaluationCondition(mysqli $conn, string $alias, string $schoolYear, string $start, string $end): string
{
    $schoolYear = $conn->real_escape_string($schoolYear);
    return "{$alias}.academic_year = '{$schoolYear}'";
}

function periodStats(mysqli $conn, string $departmentCondition, string $schoolYear, string $start, string $end): array
{
    $schoolYearCondition = schoolYearEvaluationCondition($conn, 'e', $schoolYear, $start, $end);
    $result = $conn->query("
        SELECT
            COUNT(DISTINCT e.id) AS total_evaluations,
            COUNT(DISTINCT e.teacher_id) AS teachers_evaluated,
            COALESCE(AVG(a.rating), 0) AS avg_rating
        FROM evaluations e
        JOIN teachers t ON t.id = e.teacher_id
        JOIN answers a ON a.evaluation_id = e.id
        WHERE {$departmentCondition}
          AND {$schoolYearCondition}
    ");
    return $result ? $result->fetch_assoc() : ['total_evaluations' => 0, 'teachers_evaluated' => 0, 'avg_rating' => 0];
}

function evaluationCompletionStats(mysqli $conn, string $departmentCondition, string $schoolYear): array
{
    if (!tableExists($conn, 'student_subject_assignments') || !tableExists($conn, 'student_evaluation_attempts') || !tableExists($conn, 'student_numbers')) {
        return ['completed' => 0, 'total_assigned' => 0, 'percent' => 0];
    }

    $schoolYear = $conn->real_escape_string($schoolYear);
    $assignedResult = $conn->query("
        SELECT COUNT(*) AS total_assigned
        FROM student_subject_assignments ssa
        JOIN student_numbers sn ON sn.id = ssa.student_number_id
        JOIN teachers t ON t.id = ssa.teacher_id
        WHERE sn.deleted_at IS NULL
          AND {$departmentCondition}
    ");
    $assignedRow = $assignedResult ? $assignedResult->fetch_assoc() : null;
    $totalAssigned = (int)($assignedRow['total_assigned'] ?? 0);

    $completedResult = $conn->query("
        SELECT COUNT(DISTINCT CONCAT(sea.student_number, ':', sea.teacher_id, ':', sea.subject_id)) AS completed
        FROM student_evaluation_attempts sea
        JOIN teachers t ON t.id = sea.teacher_id
        JOIN student_numbers sn ON sn.student_number = sea.student_number
            AND sn.deleted_at IS NULL
        WHERE sea.academic_year = '{$schoolYear}'
          AND sea.subject_id IS NOT NULL
          AND {$departmentCondition}
    ");
    $completedRow = $completedResult ? $completedResult->fetch_assoc() : null;
    $completed = (int)($completedRow['completed'] ?? 0);
    if ($totalAssigned > 0) {
        $completed = min($completed, $totalAssigned);
    }

    return [
        'completed' => $completed,
        'total_assigned' => $totalAssigned,
        'percent' => $totalAssigned > 0 ? ($completed / $totalAssigned) * 100 : 0,
    ];
}

function teacherRankingRows(mysqli $conn, string $departmentCondition, string $schoolYear, string $start, string $end): array
{
    $schoolYearCondition = schoolYearEvaluationCondition($conn, 'e', $schoolYear, $start, $end);
    $result = $conn->query("
        SELECT
            t.id,
            t.name,
            t.department,
            COUNT(DISTINCT e.id) AS current_evaluations,
            COALESCE(AVG(a.rating), 0) AS current_avg
        FROM teachers t
        LEFT JOIN evaluations e ON e.teacher_id = t.id
            AND {$schoolYearCondition}
        LEFT JOIN answers a ON a.evaluation_id = e.id
        WHERE {$departmentCondition}
        GROUP BY t.id
        HAVING current_evaluations > 0
    ");
    $rows = [];
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $rows[] = $row;
        }
    }
    return $rows;
}

function partRows(mysqli $conn, string $departmentCondition, string $schoolYear, string $start, string $end): array
{
    $schoolYearCondition = schoolYearEvaluationCondition($conn, 'e', $schoolYear, $start, $end);
    $result = $conn->query("
        SELECT
            p.part_name,
            COALESCE(AVG(a.rating), 0) AS current_avg,
            COUNT(DISTINCT e.id) AS current_evaluations
        FROM question_parts p
        LEFT JOIN questions q ON q.part_id = p.id
        LEFT JOIN answers a ON a.question_id = q.id
        LEFT JOIN evaluations e ON e.id = a.evaluation_id
            AND {$schoolYearCondition}
        LEFT JOIN teachers t ON t.id = e.teacher_id
        WHERE e.id IS NULL OR {$departmentCondition}
        GROUP BY p.id
        ORDER BY p.part_order
    ");
    $rows = [];
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $rows[] = $row;
        }
    }
    return $rows;
}

function ratingDistributionRows(mysqli $conn, string $departmentCondition, string $schoolYear, string $start, string $end): array
{
    $schoolYearCondition = schoolYearEvaluationCondition($conn, 'e', $schoolYear, $start, $end);
    $result = $conn->query("
        SELECT a.rating, COUNT(*) AS count
        FROM answers a
        JOIN evaluations e ON e.id = a.evaluation_id
        JOIN teachers t ON t.id = e.teacher_id
        WHERE {$departmentCondition}
          AND {$schoolYearCondition}
        GROUP BY a.rating
        ORDER BY a.rating
    ");
    $rows = [];
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $rows[] = $row;
        }
    }
    return $rows;
}

function hasAvg(array $stats): bool
{
    return (int)($stats['total_evaluations'] ?? 0) > 0;
}

function avgText($value): string
{
    return (float)$value > 0 ? number_format((float)$value, 2) : 'No data';
}

function teacherStatus(array $teacher): string
{
    if ((int)$teacher['current_evaluations'] === 0) {
        return 'No current data';
    }
    if ((float)$teacher['current_avg'] < 3.5) {
        return 'Needs improvement';
    }
    if ((float)$teacher['current_avg'] >= 4.5) {
        return 'Excellent';
    }
    return 'Stable';
}

function statusBadge(string $status): string
{
    if ($status === 'Excellent') {
        return 'success';
    }
    if ($status === 'Needs improvement') {
        return 'danger';
    }
    if ($status === 'Stable') {
        return 'primary';
    }
    return 'secondary';
}

function teacherSuggestion(mysqli $conn, int $teacherId, string $departmentCondition, string $schoolYear, string $start, string $end, array $teacher): string
{
    if ((int)$teacher['current_evaluations'] === 0) {
        return 'Collect new evaluations this school year.';
    }

    $teacherId = (int)$teacherId;
    $schoolYearCondition = schoolYearEvaluationCondition($conn, 'e', $schoolYear, $start, $end);
    $result = $conn->query("
        SELECT p.part_name, COALESCE(AVG(a.rating), 0) AS avg_rating
        FROM question_parts p
        JOIN questions q ON q.part_id = p.id
        JOIN answers a ON a.question_id = q.id
        JOIN evaluations e ON e.id = a.evaluation_id
        JOIN teachers t ON t.id = e.teacher_id
        WHERE {$departmentCondition}
          AND e.teacher_id = {$teacherId}
          AND {$schoolYearCondition}
        GROUP BY p.id
        ORDER BY avg_rating ASC, p.part_order ASC
        LIMIT 1
    ");
    $lowest = $result ? $result->fetch_assoc() : null;
    if ($lowest && (float)$lowest['avg_rating'] > 0) {
        return 'Focus on ' . $lowest['part_name'] . ' (' . number_format((float)$lowest['avg_rating'], 2) . ').';
    }
    if ((float)$teacher['current_avg'] < 3.5) {
        return 'Review student feedback and prepare an improvement plan.';
    }
    if ((float)$teacher['current_avg'] >= 4.5) {
        return 'Keep the current approach and share good practices.';
    }
    return 'Maintain performance and continue monitoring.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Analytics - Teacher Evaluation System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.8.1/font/bootstrap-icons.css">
    <link rel="icon" type="image/png" sizes="32x32" href="../images/logo.png">
    <link rel="icon" type="image/png" sizes="16x16" href="../images/logo.png">
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        :root {
            --primary-color: <?= $primary_color ?>;
            --secondary-color: <?= $secondary_color ?>;
            --gradient: <?= $gradient ?>;
        }
        body {
            background: #f4f6fb;
            font-family: 'Montserrat', sans-serif;
            color: #1f2937;
        }
        body[data-theme="dark"] {
            background: #10131a;
            color: #e5e7eb;
        }
        .page-shell {
            max-width: 1400px;
        }
        .analytics-main {
            padding-left: 284px;
            padding-top: 95px !important;
        }
        .panel {
            background: #fff;
            border: 1px solid #e5e7eb;
            border-radius: 8px;
            box-shadow: 0 8px 24px rgba(15, 23, 42, 0.06);
        }
        body[data-theme="dark"] .panel,
        body[data-theme="dark"] .modal-content,
        body[data-theme="dark"] .list-group-item {
            background: #171b24;
            border-color: #2b3240;
            color: #e5e7eb;
        }
        body[data-theme="dark"] .text-muted {
            color: #a7b0c0 !important;
        }
        body[data-theme="dark"] h2,
        body[data-theme="dark"] h5,
        body[data-theme="dark"] .table td {
            color: #f3f4f6;
        }
        body[data-theme="dark"] .table {
            color: #e5e7eb;
        }
        body[data-theme="dark"] .form-select,
        body[data-theme="dark"] .form-control {
            background: #111827;
            border-color: #374151;
            color: #e5e7eb;
        }
        body[data-theme="dark"] .table > :not(caption) > * > * {
            background-color: transparent !important;
            border-color: #3a404b !important;
            color: #f3f4f6 !important;
        }
        body[data-theme="dark"] .table-hover tbody tr:hover > * {
            background-color: rgba(255,255,255,0.08) !important;
            color: #fff !important;
        }
        body[data-theme="dark"] .metric .label {
            color: #a7b0c0;
        }
        body[data-theme="dark"] .metric .value {
            color: #9db0ff;
        }
        body[data-theme="dark"] .btn-outline-secondary,
        body[data-theme="dark"] .btn-outline-primary {
            border-color: #5f6b80;
            color: #d7dce5;
        }
        body[data-theme="dark"] .btn-outline-secondary:hover,
        body[data-theme="dark"] .btn-outline-primary:hover {
            background: #343942;
            color: #fff;
        }
        .metric {
            min-height: 132px;
            padding: 22px;
        }
        .metric .label {
            color: #6b7280;
            font-size: 0.85rem;
            font-weight: 700;
            text-transform: uppercase;
        }
        .metric .value {
            color: var(--primary-color);
            font-size: 2rem;
            font-weight: 800;
        }
        .simple-list {
            max-height: 360px;
            overflow: auto;
        }
        .table th {
            background: var(--primary-color);
            color: white;
            font-size: 0.85rem;
        }
        .table td {
            vertical-align: middle;
        }
        .btn-primary {
            background: var(--primary-color);
            border-color: var(--primary-color);
        }
        .btn-primary:hover {
            background: var(--secondary-color);
            border-color: var(--secondary-color);
        }
        .export-buttons {
            bottom: 20px;
            position: fixed;
            right: 20px;
            z-index: 1000;
        }
        .export-btn {
            align-items: center;
            border-radius: 50%;
            box-shadow: 0 4px 10px rgba(0,0,0,0.2);
            display: flex;
            height: 50px;
            justify-content: center;
            margin-bottom: 10px;
            width: 50px;
        }
        @media print {
            .no-print, .navbar, .export-buttons, .admin-sidebar {
                display: none !important;
            }
            body {
                background: white;
            }
            .panel {
                box-shadow: none;
            }
        }
        .chart-box {
            height: 320px;
            position: relative;
        }
        @media (max-width: 991.98px) {
            .analytics-main {
                padding-left: 12px;
                padding-right: 12px;
                padding-top: 16px !important;
            }
        }
    </style>
    <?php renderAdminUiStyles($primary_color); ?>
</head>
<body>
<?php renderAdminTopbar([
    'title' => $dept_display_name . ' Dashboard',
    'profile_pic' => $profile_pic,
    'admin_name' => $admin_name,
    'admin_email' => $admin_email,
    'admin_role' => $admin_role,
    'primary_color' => $primary_color,
    'generate_link' => true,
    'generate_as_modal' => false,
]); ?>

<?php renderAdminSidebar([
    'mode' => 'dashboard',
    'active' => 'analytics',
    'dashboard_page' => false,
    'profile_pic' => $profile_pic,
    'admin_name' => $admin_name,
    'admin_role' => $admin_role,
]); ?>

<div class="export-buttons no-print">
    <a href="?<?= htmlspecialchars(http_build_query(array_merge($_GET, ['export' => 'csv']))) ?>" class="btn btn-success export-btn" title="Export CSV">
        <i class="bi bi-file-earmark-spreadsheet fs-5"></i>
    </a>
    <button class="btn btn-primary export-btn" onclick="window.print()" title="Print">
        <i class="bi bi-printer fs-5"></i>
    </button>
</div>

<main class="container-fluid page-shell py-4 analytics-main">
    <div class="d-flex align-items-start justify-content-between gap-3 flex-wrap mb-3">
        <div>
            <h2 class="fw-bold mb-1" style="color: var(--primary-color);">
                <i class="bi bi-graph-up-arrow me-2"></i> Evaluation Analytics
            </h2>
            <p class="text-muted mb-0">School year overview with charts and teacher ranking.</p>
        </div>
        <div class="d-flex gap-2 flex-wrap justify-content-end">
            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#schoolYearModal">
                <i class="bi bi-calendar3"></i> <?= htmlspecialchars($current_label) ?>
            </button>
        </div>
    </div>



    <div class="modal fade no-print" id="schoolYearModal" tabindex="-1" aria-labelledby="schoolYearModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="GET" class="modal-content">
                <?php if ($department_filter !== ''): ?>
                    <input type="hidden" name="department" value="<?= htmlspecialchars($department_filter) ?>">
                <?php endif; ?>
                <div class="modal-header">
                    <h5 class="modal-title" id="schoolYearModalLabel"><i class="bi bi-calendar3"></i> Select School Year</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="list-group">
                        <?php foreach ($school_year_options as $year): ?>
                            <label class="list-group-item d-flex align-items-center justify-content-between">
                                <span class="fw-semibold">S.Y. <?= htmlspecialchars($year) ?></span>
                                <input class="form-check-input ms-3" type="radio" name="school_year" value="<?= htmlspecialchars($year) ?>" <?= $selected_school_year === $year ? 'checked' : '' ?>>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="submit" class="btn btn-primary"><i class="bi bi-check2-circle"></i> Apply</button>
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </form>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-md-4">
            <div class="panel metric">
                <div class="label">Evaluation completion</div>
                <div class="value"><?= number_format((float)$completion_stats['percent'], 0) ?>%</div>
                <div class="text-muted">
                    <?= (int)$completion_stats['completed'] ?> of <?= (int)$completion_stats['total_assigned'] ?> assigned subjects evaluated
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="panel metric">
                <div class="label">Teachers evaluated</div>
                <div class="value"><?= (int)$current_stats['teachers_evaluated'] ?></div>
                <div class="text-muted">With evaluations this school year</div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="panel metric">
                <div class="label">Total evaluations</div>
                <div class="value"><?= (int)$current_stats['total_evaluations'] ?></div>
                <div class="text-muted">Submitted this school year</div>
            </div>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-lg-6">
            <div class="panel p-3">
                <h5 class="fw-bold mb-3"><i class="bi bi-bar-chart"></i> Top Teacher Ratings</h5>
                <div class="chart-box">
                    <canvas id="teacherChart"></canvas>
                </div>
            </div>
        </div>
        <div class="col-lg-3">
            <div class="panel p-3">
                <h5 class="fw-bold mb-3"><i class="bi bi-list-check"></i> Category Averages</h5>
                <div class="chart-box">
                    <canvas id="categoryChart"></canvas>
                </div>
            </div>
        </div>
        <div class="col-lg-3">
            <div class="panel p-3">
                <h5 class="fw-bold mb-3"><i class="bi bi-star"></i> Rating Distribution</h5>
                <div class="chart-box">
                    <canvas id="ratingChart"></canvas>
                </div>
            </div>
        </div>
    </div>

    <div class="panel p-3">
        <h5 class="fw-bold mb-3"><i class="bi bi-table"></i> Teacher Ranking</h5>
        <div class="table-responsive">
            <table class="table table-hover table-bordered align-middle">
                <thead>
                    <tr>
                        <th>Rank</th>
                        <th>Teacher</th>
                        <th>Average</th>
                        <th>Status</th>
                        <th>Need Improvement</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($teacher_rows): ?>
                        <?php $rank = 1; foreach ($teacher_rows as $teacher): ?>
                            <tr>
                                <td class="fw-bold"><?= $rank++ ?></td>
                                <td class="fw-bold"><?= htmlspecialchars($teacher['name']) ?></td>
                                <td><?= avgText($teacher['current_avg']) ?></td>
                                <td><span class="badge bg-<?= statusBadge($teacher['status']) ?>"><?= htmlspecialchars($teacher['status']) ?></span></td>
                                <td><?= htmlspecialchars($teacher['suggestion']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="7" class="text-center text-muted py-4">No evaluations found for this school year.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
<?php renderAdminUiScript(); ?>
<script>
const chartColor = <?= json_encode($primary_color) ?>;
const softChartColor = 'rgba(31, 36, 173, 0.18)';
const chartTextColor = document.body.getAttribute('data-theme') === 'dark' ? '#d7dce5' : '#374151';
const chartGridColor = document.body.getAttribute('data-theme') === 'dark' ? 'rgba(215, 220, 229, 0.16)' : 'rgba(0, 0, 0, 0.1)';
Chart.defaults.color = chartTextColor;
Chart.defaults.borderColor = chartGridColor;
const teacherLabels = <?= json_encode($chart_teacher_labels) ?>;
const teacherAverages = <?= json_encode($chart_teacher_averages) ?>;
const categoryLabels = <?= json_encode($chart_part_labels) ?>;
const categoryAverages = <?= json_encode($chart_part_averages) ?>;
const ratingLabels = <?= json_encode($chart_rating_labels) ?>;
const ratingCounts = <?= json_encode($chart_rating_counts) ?>;

function createEmptyNotice(canvasId, message) {
    const canvas = document.getElementById(canvasId);
    if (!canvas) return;
    const parent = canvas.parentElement;
    parent.innerHTML = `<div class="d-flex align-items-center justify-content-center h-100 text-muted text-center">${message}</div>`;
}

if (teacherLabels.length) {
    new Chart(document.getElementById('teacherChart'), {
        type: 'bar',
        data: {
            labels: teacherLabels,
            datasets: [{
                label: <?= json_encode($current_label . ' average') ?>,
                data: teacherAverages,
                backgroundColor: chartColor
            }]
        },
        options: {
            indexAxis: 'y',
            responsive: true,
            maintainAspectRatio: false,
            scales: {
                x: { min: 0, max: 5, grid: { color: chartGridColor }, ticks: { color: chartTextColor } },
                y: { grid: { color: chartGridColor }, ticks: { color: chartTextColor } }
            },
            plugins: { legend: { display: false } }
        }
    });
} else {
    createEmptyNotice('teacherChart', 'No teacher ratings for this school year.');
}

if (categoryLabels.length) {
    new Chart(document.getElementById('categoryChart'), {
        type: 'radar',
        data: {
            labels: categoryLabels,
            datasets: [{
                label: <?= json_encode($current_label) ?>,
                data: categoryAverages,
                borderColor: chartColor,
                backgroundColor: softChartColor,
                pointBackgroundColor: chartColor
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: {
                r: {
                    min: 0,
                    max: 5,
                    grid: { color: chartGridColor },
                    angleLines: { color: chartGridColor },
                    pointLabels: { color: chartTextColor },
                    ticks: { stepSize: 1, color: chartTextColor, backdropColor: 'transparent' }
                }
            },
            plugins: { legend: { labels: { color: chartTextColor } } }
        }
    });
} else {
    createEmptyNotice('categoryChart', 'No category ratings yet.');
}

if (ratingLabels.length) {
    new Chart(document.getElementById('ratingChart'), {
        type: 'doughnut',
        data: {
            labels: ratingLabels.map(label => `${label} star`),
            datasets: [{
                data: ratingCounts,
                backgroundColor: ['#dc3545', '#ffc107', '#17a2b8', chartColor, '#198754']
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false
        }
    });
} else {
    createEmptyNotice('ratingChart', 'No ratings yet.');
}
</script>
</body>
</html>
