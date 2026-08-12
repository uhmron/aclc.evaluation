<?php
require_once '../config.php';
requireAdmin();

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
    exit;
}

$admin_role = getCurrentAdminRole();
$department = $admin_role === 'shs_admin' ? 'shs' : ($admin_role === 'college_admin' ? 'college' : '');

if ($department !== '') {
    $select = $conn->prepare("
        SELECT id
        FROM evaluation_tokens
        WHERE used_at IS NULL
          AND expires_at > NOW()
          AND department = ?
        ORDER BY created_at DESC
        LIMIT 1
    ");
    $select->bind_param('s', $department);
} else {
    $select = $conn->prepare("
        SELECT id
        FROM evaluation_tokens
        WHERE used_at IS NULL
          AND expires_at > NOW()
        ORDER BY created_at DESC
        LIMIT 1
    ");
}
$select->execute();
$token = $select->get_result()->fetch_assoc();

if (!$token) {
    echo json_encode(['success' => false, 'message' => 'No open or scheduled token found for this department.']);
    exit;
}

$stmt = $conn->prepare("
    UPDATE evaluation_tokens
    SET used_at = NOW(), used_ip = ?, used_user_agent = ?
    WHERE id = ?
      AND used_at IS NULL
");
$used_ip = $_SERVER['REMOTE_ADDR'] ?? '';
$used_user_agent = substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
$token_id = (int)$token['id'];
$stmt->bind_param('ssi', $used_ip, $used_user_agent, $token_id);
$stmt->execute();

if ($stmt->affected_rows < 1) {
    echo json_encode(['success' => false, 'message' => 'This token was already finished.']);
    exit;
}

echo json_encode(['success' => true, 'message' => 'Token finished. You can now generate a new token.']);
