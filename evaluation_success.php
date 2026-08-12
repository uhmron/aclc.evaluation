<?php
require_once 'config.php';

$evaluation_token = trim((string)($_GET['token'] ?? ''));
$success = isset($_SESSION['evaluation_success']);
$evaluator_name = $_SESSION['evaluator_name'] ?? '';
unset($_SESSION['evaluation_success'], $_SESSION['evaluator_name']);

if (!$success) {
    header('Location: index.php' . ($evaluation_token !== '' ? '?token=' . urlencode($evaluation_token) : ''));
    exit;
}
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
            font-size: 36px;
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
        <h2>Thank You<?= trim((string)$evaluator_name) !== '' ? ' ' . htmlspecialchars($evaluator_name) : '' ?>!</h2>
        <p>Your evaluation has been submitted successfully.</p>
        <?php if ($evaluation_token !== ''): ?>
            <a href="index.php?token=<?= urlencode($evaluation_token) ?>" class="btn">Evaluate Another Teacher</a>
        <?php endif; ?>
    </div>
</body>
</html>
