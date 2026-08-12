<?php
require_once '../config.php';
requireAdmin();

$admin_id = getCurrentAdminId();
$admin_info = $conn->query("SELECT role FROM admin_users WHERE id = {$admin_id}")->fetch_assoc();
$admin_role = $admin_info['role'] ?? 'college_admin';

function maskStudentNumberForPrint(?string $studentNumber): string
{
    $studentNumber = trim((string)$studentNumber);
    if ($studentNumber === '') {
        return 'N/A';
    }

    return substr($studentNumber, 0, 3) . str_repeat('*', max(0, strlen($studentNumber) - 3));
}

function ratingClassForPrint($rating): string
{
    if ($rating === null || $rating === '') {
        return 'rating-secondary';
    }

    $value = (float)$rating;
    if ($value >= 4.5) {
        return 'rating-success';
    }
    if ($value >= 3.5) {
        return 'rating-info';
    }
    if ($value >= 2.5) {
        return 'rating-warning';
    }
    return 'rating-danger';
}

$teacherCondition = match ($admin_role) {
    'college_admin' => "t.department LIKE '%College%' AND t.department NOT LIKE '%Senior High%'",
    'shs_admin' => "(t.department LIKE '%Senior High%' OR t.department = 'Senior High School' OR t.department LIKE '%SHS%')",
    default => '1=1',
};

$teachers = $conn->query("
    SELECT DISTINCT t.id, t.name, t.department, t.email
    FROM teachers t
    JOIN evaluations e ON e.teacher_id = t.id
    WHERE {$teacherCondition}
    ORDER BY t.name
");

function renderAllCommentsReport(mysqli $conn, mysqli_result|false $teachers): void
{
    if (!$teachers || $teachers->num_rows === 0): ?>
        <div class="no-data">No evaluated teachers found.</div>
    <?php else: ?>
        <?php while ($teacher = $teachers->fetch_assoc()): ?>
            <?php
            $teacherId = (int)$teacher['id'];
            $comments = $conn->query("
                SELECT
                    e.id,
                    e.student_number,
                    e.comments,
                    e.evaluation_date,
                    s.subject_name,
                    s.subject_code,
                    ROUND(AVG(a.rating), 2) AS total_rating
                FROM evaluations e
                LEFT JOIN subjects s ON s.id = e.subject_id
                LEFT JOIN answers a ON a.evaluation_id = e.id
                WHERE e.teacher_id = {$teacherId}
                GROUP BY e.id, e.student_number, e.comments, e.evaluation_date, s.subject_name, s.subject_code
                ORDER BY e.evaluation_date DESC, e.id DESC
            ");
            ?>
            <section class="teacher-section">
                <div class="report-brand">
                    <img src="../images/aclc.jpg" alt="ACLC Logo">
                    <div class="report-brand-title">ACLC Manila Teacher Evaluation</div>
                </div>
                <header class="teacher-header">
                    <h1 class="teacher-name"><?= htmlspecialchars($teacher['name']) ?></h1>
                    <div class="teacher-meta">
                        <?= htmlspecialchars($teacher['department']) ?><?= !empty($teacher['email']) ? ' | ' . htmlspecialchars($teacher['email']) : '' ?>
                    </div>
                </header>

                <?php while ($comment = $comments->fetch_assoc()): ?>
                    <?php
                    $rating = $comment['total_rating'] !== null ? number_format((float)$comment['total_rating'], 2) : 'N/A';
                    $subject = trim((string)($comment['subject_name'] ?? '')) ?: 'General Evaluation';
                    if (!empty($comment['subject_code'])) {
                        $subject .= ' (' . $comment['subject_code'] . ')';
                    }
                    $commentText = trim((string)($comment['comments'] ?? ''));
                    ?>
                    <article class="comment-card">
                        <div class="comment-card-header">
                            <div>
                                <div class="student-number"><?= htmlspecialchars(maskStudentNumberForPrint($comment['student_number'] ?? '')) ?></div>
                                <div class="subject-name"><?= htmlspecialchars($subject) ?></div>
                            </div>
                            <div class="rating <?= ratingClassForPrint($comment['total_rating']) ?>">Total Rating: <?= htmlspecialchars($rating) ?></div>
                        </div>
                        <div class="comment-body <?= $commentText === '' ? 'comment-empty' : '' ?>">
                            <span class="comment-label">Comment:</span>
                            <?= $commentText !== '' ? nl2br(htmlspecialchars($commentText)) : 'No comment provided.' ?>
                        </div>
                    </article>
                <?php endwhile; ?>
            </section>
        <?php endwhile; ?>
    <?php endif;
}

if (isset($_GET['fragment'])) {
    renderAllCommentsReport($conn, $teachers);
    exit;
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>ACLC - Teacher Evaluation Comments</title>
    <link rel="icon" type="image/x-icon" href="../images/logo.png">
    <link rel="icon" type="image/png" sizes="32x32" href="../images/logo.png">
    <link rel="icon" type="image/png" sizes="16x16" href="../images/logo.png">
    <link rel="apple-touch-icon" href="../images/logo.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.8.1/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        * { box-sizing: border-box; }
        body {
            background: #fff;
            color: #111827;
            font-family: "Segoe UI", Arial, sans-serif;
            margin: 0;
            padding: 24px;
        }
        .teacher-section {
            break-after: page;
            page-break-after: always;
        }
        .teacher-section:last-of-type {
            break-after: auto;
            page-break-after: auto;
        }
        .teacher-header {
            border-bottom: 2px solid #1F24AD;
            margin-bottom: 16px;
            padding-bottom: 12px;
        }
        .report-brand {
            text-align: center;
            margin-bottom: 18px;
        }
        .report-brand img {
            display: block;
            height: 80px;
            margin: 0 auto 8px;
            object-fit: contain;
        }
        .report-brand-title {
            color: #111827;
            font-size: 18px;
            font-weight: 700;
        }
        .report-kicker {
            color: #6b7280;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
        }
        .teacher-name {
            color: #111827;
            font-size: 22px;
            font-weight: 700;
            margin: 2px 0 4px;
        }
        .teacher-meta {
            color: #4b5563;
            font-size: 12px;
        }
        .comment-card {
            border: 1px solid #d7dce5;
            border-radius: 6px;
            margin-bottom: 12px;
            overflow: hidden;
            break-inside: avoid;
            page-break-inside: avoid;
        }
        .comment-card-header {
            align-items: center;
            background: #f7f8fb;
            border-bottom: 1px solid #d7dce5;
            display: flex;
            gap: 12px;
            justify-content: space-between;
            padding: 9px 12px;
        }
        .student-number {
            color: #111827;
            font-size: 13px;
            font-weight: 700;
        }
        .subject-name {
            color: #6b7280;
            font-size: 11px;
            margin-top: 2px;
        }
        .rating {
            border-radius: 999px;
            font-size: 12px;
            font-weight: 700;
            padding: 4px 10px;
            white-space: nowrap;
        }
        .rating-success { border: 1px solid #198754; color: #198754; }
        .rating-info { border: 1px solid #0dcaf0; color: #087990; }
        .rating-warning { border: 1px solid #ffc107; color: #997404; }
        .rating-danger { border: 1px solid #dc3545; color: #dc3545; }
        .rating-secondary { border: 1px solid #6c757d; color: #6c757d; }
        .comment-body {
            color: #1f2937;
            font-size: 13px;
            line-height: 1.55;
            padding: 12px;
        }
        .comment-label {
            color: #4b5563;
            display: block;
            font-size: 11px;
            font-weight: 700;
            margin-bottom: 4px;
            text-transform: uppercase;
        }
        .comment-empty {
            color: #6b7280;
            font-style: italic;
        }
        .no-data {
            border: 1px solid #d7dce5;
            border-radius: 6px;
            color: #6b7280;
            padding: 24px;
            text-align: center;
        }
        .actions {
            margin-top: 24px;
            text-align: center;
        }
        .btn {
            border: 1px solid #1F24AD;
            border-radius: 4px;
            color: #1F24AD;
            cursor: pointer;
            display: inline-block;
            font: inherit;
            margin: 0 4px;
            padding: 7px 12px;
            text-decoration: none;
        }
        .btn-primary {
            background: #1F24AD;
            color: #fff;
        }
        .btn-secondary {
            border-color: #6c757d;
            color: #6c757d;
        }
        @media print {
            @page { margin: 14mm; }
            body { padding: 0; }
            .actions { display: none; }
        }
    </style>
</head>
<body>
    <?php renderAllCommentsReport($conn, $teachers); ?>

    <div class="actions">
        <button onclick="window.print()" class="btn btn-primary"><i class="bi bi-printer"></i> Print</button>
        <button onclick="window.close()" class="btn btn-secondary"><i class="bi bi-x-circle"></i> Close</button>
    </div>

    <script>
        const originalTitle = document.title;
        window.addEventListener('load', () => {
            document.title = ' ';
            setTimeout(() => window.print(), 250);
        });
        window.addEventListener('afterprint', () => {
            document.title = originalTitle;
        });
    </script>
</body>
</html>
