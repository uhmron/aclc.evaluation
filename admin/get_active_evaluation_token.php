<?php
require_once '../config.php';
requireAdmin();

header('Content-Type: application/json');

$admin_role = getCurrentAdminRole();
$department = $admin_role === 'shs_admin' ? 'shs' : 'college';

$missing = $conn->prepare("
    SELECT id
    FROM evaluation_tokens
    WHERE department = ?
      AND (token_value IS NULL OR token_value = '')
      AND used_at IS NULL
      AND expires_at > NOW()
");
$missing->bind_param('s', $department);
$missing->execute();
$missing_result = $missing->get_result();
$backfill = $conn->prepare('UPDATE evaluation_tokens SET token_value = ?, token_hash = ? WHERE id = ?');
while ($row = $missing_result->fetch_assoc()) {
    $raw_token = bin2hex(random_bytes(32));
    $token_hash = hash('sha256', $raw_token);
    $id = (int)$row['id'];
    $backfill->bind_param('ssi', $raw_token, $token_hash, $id);
    $backfill->execute();
}

$stmt = $conn->prepare("
    SELECT token_value, opens_at, expires_at
    FROM evaluation_tokens
    WHERE department = ?
      AND used_at IS NULL
      AND expires_at > NOW()
    ORDER BY created_at DESC
    LIMIT 1
");
$stmt->bind_param('s', $department);
$stmt->execute();
$token = $stmt->get_result()->fetch_assoc();

if (!$token) {
    echo json_encode(['success' => true, 'token' => null]);
    exit;
}

$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$base_path = rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '/webdev/admin/get_active_evaluation_token.php')), '/\\');
$link = !empty($token['token_value']) ? "{$scheme}://{$host}{$base_path}/index.php?token={$token['token_value']}" : '';

echo json_encode([
    'success' => true,
    'token' => [
        'link' => $link,
        'opens_at' => $token['opens_at'],
        'expires_at' => $token['expires_at'],
    ],
]);
