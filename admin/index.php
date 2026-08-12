<?php
require_once '../config.php';

// Redirect if already logged in
if (isAdminLoggedIn()) {
    header('Location: dashboard.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = $conn->real_escape_string($_POST['username']);
    $password = $_POST['password'];
    
    // Get user from database (include role column)
    $sql = "SELECT id, username, email, password, role, profile_picture FROM admin_users WHERE username = '$username'";
    $result = $conn->query($sql);
    
    if ($result && $result->num_rows > 0) {
        $admin = $result->fetch_assoc();
        
        // Check password (supports both md5 and password_hash for compatibility)
        $password_valid = false;
        
        // Check if using password_hash (starts with $2y$)
        if (strpos($admin['password'], '$2y$') === 0) {
            $password_valid = password_verify($password, $admin['password']);
        } else {
            // Legacy md5 check
            $password_valid = ($admin['password'] === md5($password));
        }
        
        if ($password_valid) {
            // Get role (default to 'college_admin' if not set)
            $role = $admin['role'] ?? 'college_admin';
            
            // Set all session variables for compatibility
            $_SESSION['admin_id'] = $admin['id'];
            $_SESSION['user_id'] = $admin['id']; // For compatibility
            $_SESSION['admin_username'] = $admin['username'];
            $_SESSION['username'] = $admin['username']; // For compatibility
            $_SESSION['admin_email'] = $admin['email'];
            $_SESSION['email'] = $admin['email']; // For compatibility
            $_SESSION['admin_role'] = $role;
            $_SESSION['role'] = $role; // For compatibility
            $_SESSION['admin_name'] = $admin['username'];
            $_SESSION['profile_picture'] = $admin['profile_picture'] ?? '';
            
            // Log the login attempt
            error_log("Admin login: {$admin['username']} (Role: {$role}) at " . date('Y-m-d H:i:s'));
            
            header('Location: dashboard.php');
            exit;
        } else {
            $error = 'Invalid username or password';
            error_log("Failed login attempt for username: {$username}");
        }
    } else {
        $error = 'Invalid username or password';
        error_log("Failed login attempt - user not found: {$username}");
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Login - Teacher Evaluation System</title>
    <link rel="icon" type="image/x-icon" href="../images/logo.png">
    <link rel="icon" type="image/png" sizes="32x32" href="../images/logo.png">
    <link rel="icon" type="image/png" sizes="16x16" href="../images/logo.png">
    <link rel="apple-touch-icon" href="../images/logo.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            background: linear-gradient(135deg, #1F24AD 0%, #EC1F27 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: 'Montserrat', sans-serif;
            padding: 20px;
        }
        
        .login-card {
            background: rgba(255, 255, 255, 0.1);
            backdrop-filter: blur(12px);
            border-radius: 10px;
            padding: 40px;
            width: 100%;
            max-width: 450px;
            box-shadow: 0 25px 45px rgba(0, 0, 0, 0.2);
            border: 1px solid rgba(255, 255, 255, 0.2);
            transition: transform 0.3s ease;
        }
        
        .login-card:hover {
            transform: translateY(-5px);
        }
        
        .login-header {
            text-align: center;
            margin-bottom: 30px;
        }
        
        .login-header img {
            margin-bottom: 15px;
        }
        
        .login-header h2 {
            color: white;
            font-weight: 700;
            margin-bottom: 8px;
            font-size: 28px;
        }
        
        .login-header p {
            color: rgba(255, 255, 255, 0.8);
            font-size: 14px;
        }
        
        .form-label {
            color: white;
            font-weight: 500;
            margin-bottom: 8px;
        }
        
        .form-control {
            background: rgba(255, 255, 255, 0.15);
            border: 1px solid rgba(255, 255, 255, 0.3);
            color: white;
            border-radius: 12px;
            padding: 12px 16px;
            transition: all 0.3s ease;
        }
        
        .form-control:focus {
            background: rgba(255, 255, 255, 0.25);
            border-color: rgba(255, 255, 255, 0.8);
            box-shadow: 0 0 0 3px rgba(255, 255, 255, 0.1);
            color: white;
        }
        
        .form-control::placeholder {
            color: rgba(255, 255, 255, 0.6);
        }

        .password-field {
            position: relative;
        }

        .password-field .form-control {
            padding-right: 48px;
        }

        .toggle-password {
            position: absolute;
            top: 50%;
            right: 12px;
            transform: translateY(-50%);
            z-index: 2;
            width: 32px;
            height: 32px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border: 0;
            background: transparent;
            color: rgba(255, 255, 255, 0.75);
            border-radius: 50%;
            transition: all 0.2s ease;
        }

        .toggle-password:hover,
        .toggle-password:focus {
            color: white;
            background: rgba(255, 255, 255, 0.12);
            outline: none;
        }
        
        .btn-login {
            background: linear-gradient(135deg, #1F24AD 0%, #151980 100%);
            color: white;
            border: none;
            padding: 12px;
            border-radius: 12px;
            font-weight: 600;
            font-size: 16px;
            transition: all 0.3s;
            width: 100%;
        }
        
        .btn-login:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(31, 36, 173, 0.4);
            background: linear-gradient(135deg, #2a30c4 0%, #1a1f99 100%);
        }
        
        .btn-back {
            background: rgba(108, 117, 125, 0.8);
            color: white;
            border: none;
            padding: 12px;
            border-radius: 12px;
            font-weight: 500;
            transition: all 0.3s;
            width: 100%;
            text-decoration: none;
            text-align: center;
            display: inline-block;
        }
        
        .btn-back:hover {
            background: #5a6268;
            color: white;
        }
        
        .alert {
            border-radius: 12px;
            border: none;
            margin-bottom: 20px;
        }
        
        .info-text {
            text-align: center;
            margin-top: 20px;
            color: rgba(255, 255, 255, 0.7);
            font-size: 12px;
        }
        
        @media (max-width: 480px) {
            .login-card {
                padding: 30px 20px;
            }
            
            .login-header h2 {
                font-size: 24px;
            }
        }
    </style>
</head>
<body>
    <div class="login-card">
        <div class="login-header">
            <img src="../images/logo.png" alt="ACLC Logo" height="55">
            <h2>Admin Login</h2>
            <p>Teacher Evaluation System - ACLC College of Manila</p>
        </div>
        
        <?php if ($error): ?>
            <div class="alert alert-danger">
                <i class="bi bi-exclamation-triangle-fill"></i> 
                <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>
        
        <form method="POST" action="">
            <div class="mb-3">
                <label for="username" class="form-label">
                    <i class="bi bi-person"></i> Username
                </label>
                <input type="text" class="form-control" id="username" name="username" 
                       placeholder="Enter your username" required autofocus>
            </div>
            <div class="mb-4">
                <label for="password" class="form-label">
                    <i class="bi bi-lock"></i> Password
                </label>
                <div class="password-field">
                    <input type="password" class="form-control" id="password" name="password"
                           placeholder="Enter your password" required>
                    <button class="toggle-password" type="button"
                            data-target="password" aria-label="Show password">
                        <i class="bi bi-eye"></i>
                    </button>
                </div>
            </div>
            <div class="d-flex gap-3">
                <a href="../index.php" class="btn-back">
                    <i class="bi bi-arrow-left"></i> Back
                </a>
                <button type="submit" class="btn-login">
                    <i class="bi bi-box-arrow-in-right"></i> Login
                </button>
            </div>
        </form>
        
        <div class="info-text">
            <i class="bi bi-info-circle"></i> 
            Authorized personnel only
        </div>
    </div>
    
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.8.1/font/bootstrap-icons.css">
    <script>
        document.querySelectorAll('.toggle-password').forEach(function(button) {
            button.addEventListener('click', function() {
                const input = document.getElementById(this.dataset.target);
                const icon = this.querySelector('i');
                const isHidden = input.type === 'password';

                input.type = isHidden ? 'text' : 'password';
                icon.className = isHidden ? 'bi bi-eye-slash' : 'bi bi-eye';
                this.setAttribute('aria-label', isHidden ? 'Hide password' : 'Show password');
            });
        });
    </script>
</body>
</html>
