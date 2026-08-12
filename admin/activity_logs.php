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

addActivityColumnIfMissing($conn, 'evaluations', 'academic_year', "VARCHAR(20) NULL DEFAULT NULL AFTER department");
addActivityColumnIfMissing($conn, 'evaluation_tokens', 'academic_year', "VARCHAR(20) NULL DEFAULT NULL AFTER department");

if ($admin_role === 'shs_admin') {
    $primary_color = '#EC1F27';
    $secondary_color = '#a0181e';
    $dept_display_name = 'Senior High School';
} else {
    $primary_color = '#1F24AD';
    $secondary_color = '#151980';
    $dept_display_name = $admin_role === 'super_admin' ? 'All Departments' : 'College';
}

$teacher_condition = '1=1';
if ($admin_role === 'college_admin') {
    $teacher_condition = "t.department LIKE '%College%' AND t.department NOT LIKE '%Senior High%' AND t.department NOT LIKE '%SHS%'";
} elseif ($admin_role === 'shs_admin') {
    $teacher_condition = "(t.department LIKE '%Senior High%' OR t.department LIKE '%SHS%' OR t.department = 'Senior High School')";
}

$evaluation_logs = $conn->query("
    SELECT
        e.id,
        e.evaluation_date,
        e.academic_year,
        e.student_number,
        t.name AS teacher_name,
        t.department,
        s.subject_name,
        COALESCE(AVG(a.rating), 0) AS avg_rating,
        COUNT(a.id) AS answer_count
    FROM evaluations e
    JOIN teachers t ON t.id = e.teacher_id
    LEFT JOIN subjects s ON s.id = e.subject_id
    LEFT JOIN answers a ON a.evaluation_id = e.id
    WHERE {$teacher_condition}
    GROUP BY e.id
    ORDER BY e.evaluation_date DESC
    LIMIT 150
");

$token_condition = $admin_role === 'shs_admin' ? "department = 'shs'" : ($admin_role === 'college_admin' ? "department = 'college'" : '1=1');
$token_logs = $conn->query("
    SELECT token_value, department, academic_year, opens_at, expires_at, used_at, created_at
    FROM evaluation_tokens
    WHERE {$token_condition}
    ORDER BY created_at DESC
    LIMIT 50
");

function maskActivityStudentNumber(?string $studentNumber): string
{
    $studentNumber = trim((string)$studentNumber);
    if ($studentNumber === '') {
        return 'N/A';
    }
    return substr($studentNumber, 0, 3) . str_repeat('*', max(0, strlen($studentNumber) - 3));
}

function addActivityColumnIfMissing(mysqli $conn, string $table, string $column, string $definition): void
{
    $safeTable = $conn->real_escape_string($table);
    $tableExists = $conn->query("SHOW TABLES LIKE '{$safeTable}'");
    if (!$tableExists || $tableExists->num_rows === 0) {
        return;
    }

    $safeColumn = $conn->real_escape_string($column);
    $exists = $conn->query("SHOW COLUMNS FROM `{$safeTable}` LIKE '{$safeColumn}'");
    if ($exists && $exists->num_rows === 0) {
        $conn->query("ALTER TABLE `{$safeTable}` ADD COLUMN {$column} {$definition}");
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Activity Logs - Teacher Evaluation System</title>
    <link rel="icon" type="image/x-icon" href="../images/logo.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.8.1/font/bootstrap-icons.css">
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root { --primary-color: <?= $primary_color ?>; --secondary-color: <?= $secondary_color ?>; }
        body { background: #f4f6fb; color: #1f2937; font-family: 'Montserrat', sans-serif; }
        body[data-theme="dark"] { background: #10131a; color: #e5e7eb; }
        body[data-theme="dark"] .panel,
        body[data-theme="dark"] .list-group-item { background: #171b24; border-color: #2b3240; color: #e5e7eb; }
        body[data-theme="dark"] .text-muted { color: #a7b0c0 !important; }
        body[data-theme="dark"] h2,
        body[data-theme="dark"] h5,
        body[data-theme="dark"] .table { color: #f3f4f6; }
        .activity-main { padding-left: 284px; padding-top: 95px; }
        .panel { background: #fff; border: 1px solid #e5e7eb; border-radius: 8px; box-shadow: 0 8px 24px rgba(15,23,42,0.06); }
        .table th { background: var(--primary-color); color: #fff; font-size: 0.85rem; }
        .table td { vertical-align: middle; }
        @media (max-width: 991.98px) {
            .activity-main { padding: 16px 12px; }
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
    'mode' => 'settings',
    'active' => 'activity_logs',
    'profile_pic' => $profile_pic,
    'admin_name' => $admin_name,
    'admin_role' => $admin_role,
]); ?>

<main class="container-fluid activity-main">
    <div class="mb-4">
        <h2 class="fw-bold mb-1" style="color: var(--primary-color);"><i class="bi bi-clock-history me-2"></i> Activity Logs</h2>
        <p class="text-muted mb-0">Recent evaluation submissions and generated evaluation links.</p>
    </div>

    <div class="panel p-3 mb-4">
        <h5 class="fw-bold mb-3"><i class="bi bi-clipboard-check"></i> Recent Evaluation Submissions</h5>
        <div class="table-responsive">
            <table class="table table-hover table-bordered align-middle">
                <thead><tr><th>Date</th><th>Student</th><th>Teacher</th><th>Subject</th><th>School Year</th><th>Average</th><th>Action</th></tr></thead>
                <tbody>
                <?php if ($evaluation_logs && $evaluation_logs->num_rows > 0): ?>
                    <?php while ($log = $evaluation_logs->fetch_assoc()): ?>
                        <tr>
                            <td><?= htmlspecialchars(date('M d, Y g:i A', strtotime((string)$log['evaluation_date']))) ?></td>
                            <td><?= htmlspecialchars(maskActivityStudentNumber($log['student_number'] ?? '')) ?></td>
                            <td><?= htmlspecialchars($log['teacher_name'] ?? 'N/A') ?><br><small class="text-muted"><?= htmlspecialchars($log['department'] ?? '') ?></small></td>
                            <td><?= htmlspecialchars($log['subject_name'] ?? 'N/A') ?></td>
                            <td><?= htmlspecialchars($log['academic_year'] ?: 'N/A') ?></td>
                            <td><?= (int)$log['answer_count'] > 0 ? number_format((float)$log['avg_rating'], 2) : 'No data' ?></td>
                            <td><a class="btn btn-sm btn-outline-primary" href="view_evaluation.php?id=<?= (int)$log['id'] ?>"><i class="bi bi-eye"></i> View</a></td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr><td colspan="7" class="text-center text-muted py-4">No evaluation activity yet.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="panel p-3">
        <h5 class="fw-bold mb-3"><i class="bi bi-link-45deg"></i> Evaluation Link Activity</h5>
        <div class="table-responsive">
            <table class="table table-hover table-bordered align-middle">
                <thead><tr><th>Created</th><th>Department</th><th>School Year</th><th>Opened</th><th>Expires</th><th>Status</th></tr></thead>
                <tbody>
                <?php if ($token_logs && $token_logs->num_rows > 0): ?>
                    <?php while ($token = $token_logs->fetch_assoc()): ?>
                        <?php
                        $isClosed = !empty($token['used_at']) || strtotime((string)$token['expires_at']) < time();
                        $statusClass = $isClosed ? 'secondary' : 'success';
                        $statusText = $isClosed ? 'Closed' : 'Open';
                        ?>
                        <tr>
                            <td><?= htmlspecialchars(date('M d, Y g:i A', strtotime((string)$token['created_at']))) ?></td>
                            <td><?= htmlspecialchars(strtoupper((string)$token['department'])) ?></td>
                            <td><?= htmlspecialchars($token['academic_year'] ?: 'N/A') ?></td>
                            <td><?= htmlspecialchars(date('M d, Y g:i A', strtotime((string)$token['opens_at']))) ?></td>
                            <td><?= htmlspecialchars(date('M d, Y g:i A', strtotime((string)$token['expires_at']))) ?></td>
                            <td><span class="badge bg-<?= $statusClass ?>"><?= $statusText ?></span></td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr><td colspan="6" class="text-center text-muted py-4">No evaluation link activity yet.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
<?php renderAdminUiScript(); ?>
</body>
</html>
