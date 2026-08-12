<?php
// Database configuration
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'tevaldb');

// Keep scheduled evaluation links aligned with local campus time.
date_default_timezone_set('Asia/Manila');

// OPTIMIZATION: Set session settings BEFORE starting session
ini_set('session.cookie_httponly', 1);
ini_set('session.use_only_cookies', 1);
ini_set('session.cookie_secure', 0); // Set to 1 if using HTTPS

// Start session
session_start();

// Create connection
$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Set charset
$conn->set_charset("utf8mb4");

// API Response function
function sendResponse($status, $message, $data = null) {
    header('Content-Type: application/json');
    echo json_encode([
        'status' => $status,
        'message' => $message,
        'data' => $data
    ]);
    exit;
}

// Check if admin is logged in
function isAdminLoggedIn() {
    // Check both possible session variables for compatibility
    return isset($_SESSION['admin_id']) || isset($_SESSION['user_id']);
}

// Get current admin ID
function getCurrentAdminId() {
    if (isset($_SESSION['user_id'])) {
        return $_SESSION['user_id'];
    }
    return $_SESSION['admin_id'] ?? 0;
}

// Get current admin name
function getCurrentAdminName() {
    if (isset($_SESSION['admin_name'])) {
        return $_SESSION['admin_name'];
    }
    if (isset($_SESSION['admin_username'])) {
        return $_SESSION['admin_username'];
    }
    if (isset($_SESSION['username'])) {
        return $_SESSION['username'];
    }
    return 'Admin';
}

// Get current admin email
function getCurrentAdminEmail() {
    return $_SESSION['admin_email'] ?? $_SESSION['email'] ?? 'admin@aclc.edu.ph';
}

// Get current admin role
function getCurrentAdminRole() {
    return $_SESSION['admin_role'] ?? $_SESSION['role'] ?? 'college_admin';
}

// Check if admin has access to a specific department
function hasDepartmentAccess($department) {
    $role = getCurrentAdminRole();
    
    if ($role === 'super_admin') {
        return true;
    }
    
    if ($role === 'college_admin') {
        return (stripos($department, 'college') !== false && stripos($department, 'senior high') === false);
    }
    
    if ($role === 'shs_admin') {
        return (stripos($department, 'senior high') !== false || stripos($department, 'shs') !== false || $department === 'Senior High School');
    }
    
    return false;
}

// Get department filter SQL condition based on admin role
function getDepartmentFilter() {
    $role = getCurrentAdminRole();
    
    if ($role === 'college_admin') {
        return "t.department LIKE '%College%' AND t.department NOT LIKE '%Senior High%'";
    } elseif ($role === 'shs_admin') {
        return "(t.department LIKE '%Senior High%' OR t.department = 'Senior High School' OR t.department LIKE '%SHS%')";
    } else {
        return "1=1";
    }
}

// Get department display name
function getDepartmentDisplayName() {
    $role = getCurrentAdminRole();
    
    if ($role === 'college_admin') {
        return "College";
    } elseif ($role === 'shs_admin') {
        return "Senior High School";
    } else {
        return "All Departments";
    }
}

// Redirect if not admin
function requireAdmin() {
    if (!isAdminLoggedIn()) {
        header('Location: index.php');
        exit;
    }
}

// Redirect if role doesn't have permission
function requireRole($allowed_roles) {
    if (!isAdminLoggedIn()) {
        header('Location: index.php');
        exit;
    }
    
    $current_role = getCurrentAdminRole();
    if (!in_array($current_role, (array)$allowed_roles)) {
        // Redirect to dashboard with error
        $_SESSION['error'] = 'You do not have permission to access this page.';
        header('Location: dashboard.php');
        exit;
    }
}
?>
