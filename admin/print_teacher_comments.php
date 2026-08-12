<?php
require_once '../config.php';
requireAdmin();

$id = $conn->real_escape_string($_GET['id']);

$teacher = $conn->query("SELECT * FROM teachers WHERE id='$id'")->fetch_assoc();
$comments = $conn->query("
    SELECT e.*, (SELECT AVG(rating) FROM answers WHERE evaluation_id=e.id) as avg_rating
    FROM evaluations e
    WHERE e.teacher_id='$id'
    ORDER BY e.evaluation_date DESC
");
?>
<!DOCTYPE html>
<html>
<head>
    <title>Comments - <?= htmlspecialchars($teacher['name']) ?></title>
    <link rel="icon" type="image/x-icon" href="../images/logo.png">
    <link rel="icon" type="image/png" sizes="32x32" href="../images/logo.png">
    <link rel="icon" type="image/png" sizes="16x16" href="../images/logo.png">
    <link rel="apple-touch-icon" href="../images/logo.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.8.1/font/bootstrap-icons.css">
    <style>
        body { 
            padding: 30px; 
            font-family: 'Segoe UI', Arial, sans-serif;
            background: #fff;
        }
        .report-header {
            text-align: center;
            margin-bottom: 40px;
            border-bottom: 3px solid #003366;
            padding-bottom: 20px;
        }
        .report-header h1 {
            color: #003366;
            font-weight: 700;
            margin-bottom: 5px;
        }
        .report-header h2 {
            color: #666;
            font-size: 20px;
            font-weight: 400;
        }
        .report-header .date {
            color: #888;
            font-size: 14px;
            margin-top: 10px;
        }
        .teacher-header {
            background: linear-gradient(135deg, #1F24AD 0%, #EC1F27 100%);
            color: white;
            padding: 20px;
            border-radius: 10px 10px 0 0;
        }
        .teacher-header h3 {
            margin: 0;
            font-size: 24px;
            font-weight: 600;
        }
        .teacher-header .department {
            margin: 5px 0 0 0;
            opacity: 0.9;
            font-size: 16px;
        }
        .teacher-header .email {
            margin: 5px 0 0 0;
            opacity: 0.8;
            font-size: 14px;
        }
        .comments-container {
            padding: 20px;
            border: 1px solid #e0e0e0;
            border-top: none;
            border-radius: 0 0 10px 10px;
        }
        .comment-box { 
            border-left: 4px solid #003366; 
            background: #f8f9fa;
            padding: 15px; 
            margin-bottom: 15px;
            border-radius: 0 8px 8px 0;
            page-break-inside: avoid;
        }
        .comment-meta {
            color: #666;
            font-size: 13px;
            margin-bottom: 8px;
            border-bottom: 1px dashed #ddd;
            padding-bottom: 5px;
        }
        .comment-meta i {
            color: #003366;
            margin-right: 5px;
        }
        .comment-content {
            font-size: 15px;
            line-height: 1.6;
            margin: 0;
            color: #333;
        }
        .rating-badge {
            background: #003366;
            color: white;
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            display: inline-block;
        }
        .rating-badge i {
            margin-right: 5px;
            color: #ffc107;
        }
        .no-comments {
            text-align: center;
            padding: 40px;
            color: #999;
            font-style: italic;
        }
        .no-comments i {
            font-size: 48px;
            color: #ddd;
            margin-bottom: 10px;
        }
        .footer-note {
            text-align: center;
            margin-top: 30px;
            padding-top: 20px;
            border-top: 1px solid #ddd;
            color: #888;
            font-size: 12px;
        }
        @media print { 
            .no-print { display: none; } 
            body { padding: 0; }
            .comment-box { break-inside: avoid; }
            .report-header .date { display: none; }
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- Report Header -->
        <div class="report-header">
            <img src="../images/aclc.jpg" alt="ACLC Logo" height="100" class="me-2">
            <h2>Teacher Report</h2>
            <div class="date">
                <i class="bi bi-calendar"></i> Generated: <?= date('F j, Y') ?> | 
            </div>
        </div>

        <!-- Teacher Header -->
        <div class="teacher-header">
            <h3><?= htmlspecialchars($teacher['name']) ?></h3>
            <div class="department"><i class="bi bi-building"></i> <?= htmlspecialchars($teacher['department']) ?></div>
            <div class="email"><i class="bi bi-envelope"></i> <?= htmlspecialchars($teacher['email']) ?></div>
        </div>

        <!-- Comments Container -->
        <div class="comments-container">
            <?php if($comments->num_rows == 0): ?>
                <div class="no-comments">
                    <i class="bi bi-chat-dots"></i>
                    <p>No comments available for this teacher.</p>
                </div>
            <?php else: 
                $has_comments = false;
                while($c = $comments->fetch_assoc()): 
                    if($c['comments'] && trim($c['comments']) != ''):
                        $has_comments = true;
            ?>
            <div class="comment-box">
                <div class="comment-meta">
                    <i class="bi bi-calendar3"></i> <?= date('F d, Y', strtotime($c['evaluation_date'])) ?>
                    <span style="margin-left: 15px;">
                        <i class="bi bi-person"></i> <?= htmlspecialchars($c['evaluator_name'] ?: 'Anonymous') ?>
                    </span>
                    <span style="float: right;">
                        <span class="rating-badge">
                            <i class="bi bi-star-fill"></i> <?= number_format($c['avg_rating'], 2) ?>
                        </span>
                    </span>
                </div>
                <p class="comment-content"><?= nl2br(htmlspecialchars($c['comments'])) ?></p>
            </div>
            <?php 
                    endif;
                endwhile; 
                
                if(!$has_comments):
            ?>
            <div class="no-comments">
                <i class="bi bi-chat"></i>
                <p>No comments provided in the evaluations.</p>
            </div>
            <?php 
                endif;
            endif; 
            ?>
        </div>

        <!-- Footer Note -->
        <div class="footer-note no-print">
            <p>ACLC Manila - Teacher Evaluation System</p>
        </div>

        <!-- Action Buttons -->
        <div class="text-center mt-4 no-print">
            <button onclick="window.print()" class="btn" style="background-color: #1F24AD; color:white;">
                <i class="bi bi-printer"></i> Print Report
            </button>
            <button onclick="window.close()" class="btn btn-secondary">
                <i class="bi bi-x-circle"></i> Close
            </button>
        </div>
    </div>
</body>
</html>