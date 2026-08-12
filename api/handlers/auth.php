<?php

declare(strict_types=1);

function handleAuth(PDO $pdo, string $method, ?string $action, array $body): void
{
    switch ($action) {
        case 'login':
            if ($method !== 'POST') respond(405, null, "Method not allowed");
            handleLogin($pdo, $body);
            break;
            
        case 'logout':
            if ($method !== 'POST') respond(405, null, "Method not allowed");
            handleLogout();
            break;
            
        case 'me':
            if ($method !== 'GET') respond(405, null, "Method not allowed");
            handleMe($pdo);
            break;
            
        default:
            respond(404, null, "Auth endpoint not found");
    }
}

function handleLogin(PDO $pdo, array $body): void
{
    $username = $body['username'] ?? '';
    $password = $body['password'] ?? '';
    
    if (empty($username) || empty($password)) {
        respondBadRequest("Username and password required");
    }
    
    $user = login($pdo, $username, $password);
    
    if ($user) {
        // Generate token (simple for demo)
        $token = $user['role'] === 'shs_admin' ? 'shs-token-2024' : 'admin-token-2024';
        
        respondOk([
            'token' => $token,
            'user' => $user
        ], "Login successful");
    } else {
        respondUnauthorized("Invalid credentials");
    }
}

function handleLogout(): void
{
    logout();
    respondOk(null, "Logged out successfully");
}

function handleMe(PDO $pdo): void
{
    if (!isset($_SESSION['admin_id'])) {
        respondUnauthorized("Not authenticated");
    }
    
    $stmt = $pdo->prepare("SELECT id, username, email, role FROM admin_users WHERE id = ?");
    $stmt->execute([$_SESSION['admin_id']]);
    $user = $stmt->fetch();
    
    if (!$user) {
        respondUnauthorized("User not found");
    }
    
    respondOk($user);
}