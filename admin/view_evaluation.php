<?php
require_once '../config.php';
require_once __DIR__ . '/admin_ui.php';
requireAdmin();

$admin_id = getCurrentAdminId();
$admin_name = getCurrentAdminName();
$admin_email = getCurrentAdminEmail();
$admin_query = $conn->query("SELECT profile_picture, role FROM admin_users WHERE id = $admin_id");
$admin_info = $admin_query ? $admin_query->fetch_assoc() : [];
$admin_role = $admin_info['role'] ?? 'college_admin';

$default_picture = '../images/default.png';
if (!file_exists($default_picture)) {
    $default_picture = '../images/default-avatar.png';
}

if (!empty($admin_info['profile_picture'])) {
    $profile_pic_path = '../uploads/' . $admin_info['profile_picture'];
    $profile_pic = file_exists($profile_pic_path) ? $profile_pic_path : $default_picture;
} else {
    $profile_pic = $default_picture;
}

if ($admin_role === 'college_admin') {
    $primary_color = '#1F24AD';
    $dept_display_name = 'College';
} elseif ($admin_role === 'shs_admin') {
    $primary_color = '#EC1F27';
    $dept_display_name = 'Senior High School';
} else {
    $primary_color = '#1F24AD';
    $dept_display_name = 'All Departments';
}

function maskStudentNumber(?string $studentNumber): string
{
    $studentNumber = trim((string)$studentNumber);
    if ($studentNumber === '') {
        return 'N/A';
    }

    return substr($studentNumber, 0, 3) . str_repeat('*', max(0, strlen($studentNumber) - 3));
}

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;

$evaluation = $conn->query("
    SELECT e.*, t.name as teacher_name, t.department
    FROM evaluations e
    JOIN teachers t ON e.teacher_id = t.id
    WHERE e.id = $id
")->fetch_assoc();

if (!$evaluation) {
    header('Location: dashboard.php');
    exit;
}

// Fixed query - removed category column
$answers = $conn->query("
    SELECT a.*, q.question_text, p.part_name, p.part_number
    FROM answers a
    JOIN questions q ON a.question_id = q.id
    JOIN question_parts p ON q.part_id = p.id
    WHERE a.evaluation_id = $id
    ORDER BY p.part_order, q.question_order
");

// Calculate average rating
$avg_rating = $conn->query("
    SELECT AVG(rating) as average 
    FROM answers 
    WHERE evaluation_id = $id
")->fetch_assoc()['average'];

// Get comments if any
$comments = $evaluation['comments'] ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>View Evaluation</title>
    <link rel="icon" type="image/x-icon" href="../images/logo.png">
    <link rel="icon" type="image/png" sizes="32x32" href="../images/logo.png">
    <link rel="icon" type="image/png" sizes="16x16" href="../images/logo.png">
    <link rel="apple-touch-icon" href="../images/logo.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.8.1/font/bootstrap-icons.css">
    <style>
        .role-badge {
            background: <?= $primary_color ?>;
            border-radius: 20px;
            color: #fff;
            display: inline-block;
            font-size: 12px;
            padding: 5px 12px;
        }
        body[data-theme="dark"] {
            background: #10131a;
            color: #e5e7eb;
        }
        body[data-theme="dark"] .card {
            background: #171b24;
            border-color: #2b3240;
            color: #e5e7eb;
        }
        body[data-theme="dark"] .table {
            color: #e5e7eb;
        }
        body[data-theme="dark"] .text-muted {
            color: #a7b0c0 !important;
        }
        .gradient-role {
            background: <?= $primary_color ?> !important;
            color: #fff !important;
        }
        .evaluation-main {
            padding-left: 284px;
            padding-top: 71px;
        }
        @media (max-width: 991.98px) {
            .evaluation-main {
                padding-left: 12px;
                padding-right: 12px;
                padding-top: 0;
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
        'generate_link' => false,
    ]); ?>

    <?php renderAdminSidebar([
        'mode' => 'dashboard',
        'active' => 'evaluations',
        'dashboard_page' => false,
        'profile_pic' => $profile_pic,
        'admin_name' => $admin_name,
        'admin_role' => $admin_role,
    ]); ?>

    <div class="container mt-4 evaluation-main">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2>Evaluation Details</h2>
            <a href="dashboard.php#evaluations" class="btn btn-secondary">
                <i class="bi bi-arrow-left"></i> Back to Dashboard
            </a>
        </div>
        
        <div class="row">
            <div class="col-md-6">
                <div class="card mb-4">
                    <div class="card-header gradient-role">
                        <h5 class="mb-0"><i class="bi bi-info-circle"></i> Evaluation Information</h5>
                    </div>
                    <div class="card-body">
                        <table class="table table-borderless">
                            <?php if (!empty($evaluation['evaluator_name']) && strtolower((string)$evaluation['evaluator_name']) !== 'anonymous'): ?>
                            <tr>
                                <th width="150">Evaluator:</th>
                                <td><?= htmlspecialchars($evaluation['evaluator_name']) ?></td>
                            </tr>
                            <?php endif; ?>
                            <tr>
                                <th>Student No:</th>
                                <td><?= htmlspecialchars(maskStudentNumber($evaluation['student_number'] ?? '')) ?></td>
                            </tr>
                            <tr>
                                <th>Teacher:</th>
                                <td><strong><?= htmlspecialchars($evaluation['teacher_name']) ?></strong> (<?= htmlspecialchars($evaluation['department']) ?>)</td>
                            </tr>
                            <tr>
                                <th>Date:</th>
                                <td><?= date('F d, Y H:i:s', strtotime($evaluation['evaluation_date'])) ?></td>
                            </tr>
                            <tr>
                                <th>Average Rating:</th>
                                <td>
                                    <span class="badge bg-success fs-6">
                                        <?= number_format($avg_rating, 2) ?> / 5.00
                                    </span>
                                </td>
                            </tr>
                        </table>
                    </div>
                </div>
            </div>
            
            <div class="col-md-6">
                <div class="card mb-4">
                    <div class="card-header gradient-role">
                        <h5 class="mb-0"><i class="bi bi-bar-chart"></i> Rating Distribution</h5>
                    </div>
                    <div class="card-body">
                        <?php
                        $ratings_dist = $conn->query("
                            SELECT rating, COUNT(*) as count 
                            FROM answers 
                            WHERE evaluation_id = $id 
                            GROUP BY rating 
                            ORDER BY rating
                        ");
                        $total = $answers->num_rows;
                        ?>
                        <table class="table table-sm">
                            <thead>
                                <tr>
                                    <th>Rating</th>
                                    <th>Count</th>
                                    <th>Percentage</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while($dist = $ratings_dist->fetch_assoc()): 
                                    $percentage = ($dist['count'] / $total) * 100;
                                    $color = $dist['rating'] >= 4 ? 'success' : ($dist['rating'] >= 3 ? 'info' : ($dist['rating'] >= 2 ? 'warning' : 'danger'));
                                ?>
                                <tr>
                                    <td><span class="badge bg-<?= $color ?>"><?= $dist['rating'] ?> stars</span></td>
                                    <td><?= $dist['count'] ?></td>
                                    <td>
                                        <div class="progress">
                                            <div class="progress-bar bg-<?= $color ?>" style="width: <?= $percentage ?>%">
                                                <?= number_format($percentage, 1) ?>%
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Comments Section -->
        <?php if (!empty($comments)): ?>
        <div class="card mb-4">
            <div class="card-header gradient-role">
                <h5 class="mb-0"><i class="bi bi-chat-dots"></i> Comments & Suggestions</h5>
            </div>
            <div class="card-body">
                <p class="lead"><?= nl2br(htmlspecialchars($comments)) ?></p>
            </div>
        </div>
        <?php endif; ?>
        
        <div class="card">
            <div class="card-header gradient-role">
                <h5 class="mb-0"><i class="bi bi-question-circle"></i> Detailed Answers by Part</h5>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-striped">
                        <thead>
                            <tr>
                                <th>Part</th>
                                <th>Question</th>
                                <th>Rating</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $current_part = '';
                            $answers->data_seek(0);
                            while($answer = $answers->fetch_assoc()): 
                                $part_display = "Part {$answer['part_number']}: {$answer['part_name']}";
                                if ($current_part != $part_display):
                                    $current_part = $part_display;
                            ?>
                            <tr class="table-secondary">
                                <td colspan="3"><strong><?= $part_display ?></strong></td>
                            </tr>
                            <?php endif; ?>
                            <tr>
                                <td></td>
                                <td><?= htmlspecialchars($answer['question_text']) ?></td>
                                <td>
                                    <span class="badge bg-<?= 
                                        $answer['rating'] >= 4 ? 'success' : 
                                        ($answer['rating'] >= 3 ? 'info' : 
                                        ($answer['rating'] >= 2 ? 'warning' : 'danger')) 
                                    ?> p-2">
                                        <?= $answer['rating'] ?> / 5
                                    </span>
                                </td>
                            </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <?php renderAdminUiScript(); ?>
</body>
</html>
