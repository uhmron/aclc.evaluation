<?php

declare(strict_types=1);

session_start();

function authenticate(PDO $pdo): array
{
    // Check for session first
    if (isset($_SESSION['admin_id']) && isset($_SESSION['authenticated']) && $_SESSION['authenticated'] === true) {
        $stmt = $pdo->prepare("SELECT id, username, email, role FROM admin_users WHERE id = ?");
        $stmt->execute([$_SESSION['admin_id']]);
        $user = $stmt->fetch();
        if ($user) {
            return $user;
        }
    }
    
    // Check for Bearer token
    $headers = getallheaders();
    $authHeader = $headers['Authorization'] ?? $headers['authorization'] ?? '';
    
    if (preg_match('/Bearer\s(\S+)/', $authHeader, $matches)) {
        $token = $matches[1];
        
        // Simple token validation (in production, use JWT)
        $stmt = $pdo->prepare("
            SELECT a.* FROM admin_users a 
            WHERE a.id = ? AND a.username = ?
        ");
        
        // For demo, accept specific tokens
        if ($token === 'admin-token-2024') {
            $stmt->execute([1, 'admin']);
            $user = $stmt->fetch();
            if ($user) {
                $_SESSION['admin_id'] = $user['id'];
                $_SESSION['username'] = $user['username'];
                $_SESSION['role'] = $user['role'];
                $_SESSION['authenticated'] = true;
                return $user;
            }
        } elseif ($token === 'shs-token-2024') {
            $stmt->execute([2, 'shs_admin']);
            $user = $stmt->fetch();
            if ($user) {
                $_SESSION['admin_id'] = $user['id'];
                $_SESSION['username'] = $user['username'];
                $_SESSION['role'] = $user['role'];
                $_SESSION['authenticated'] = true;
                return $user;
            }
        }
    }
    
    respondUnauthorized('Authentication required');
}

function requireRole(string $role, array $user): void
{
    if ($user['role'] !== $role && $user['role'] !== 'super_admin') {
        respondForbidden("Access denied. {$role} role required.");
    }
}

function login(PDO $pdo, string $username, string $password): ?array
{
    $stmt = $pdo->prepare("SELECT * FROM admin_users WHERE username = ?");
    $stmt->execute([$username]);
    $user = $stmt->fetch();
    
    if ($user && md5($password) === $user['password']) {
        $_SESSION['admin_id'] = $user['id'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['role'] = $user['role'];
        $_SESSION['authenticated'] = true;
        
        return [
            'id' => $user['id'],
            'username' => $user['username'],
            'email' => $user['email'],
            'role' => $user['role']
        ];
    }
    
    return null;
}

function logout(): void
{
    $_SESSION = [];
    session_destroy();
}