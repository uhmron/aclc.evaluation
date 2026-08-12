<?php
require_once '../config.php';
require_once __DIR__ . '/admin_ui.php';
requireAdmin();

$success = '';
$error = '';

function adminPasswordMatches(string $plain_password, string $stored_password): bool {
    if ($stored_password === '') {
        return false;
    }

    if (password_verify($plain_password, $stored_password)) {
        return true;
    }

    $legacy_md5 = md5($plain_password);
    if (hash_equals($stored_password, $legacy_md5)) {
        return true;
    }

    return password_verify($legacy_md5, $stored_password);
}

// Get admin ID. Prefer the admin-specific session key on admin pages.
$admin_id = $_SESSION['admin_id'] ?? getCurrentAdminId();

if ($admin_id == 0) {
    header('Location: index.php');
    exit;
}

// Fetch admin role and data
$admin_query = $conn->query("SELECT username, email, profile_picture, role FROM admin_users WHERE id = $admin_id");

if (!$admin_query || $admin_query->num_rows == 0) {
    session_destroy();
    header('Location: index.php');
    exit;
}

$admin_info = $admin_query->fetch_assoc();
$current_username = $admin_info['username'] ?? '';
$current_email = $admin_info['email'] ?? '';
$admin_role = $admin_info['role'] ?? 'college_admin';

// Set role-based colors
if ($admin_role === 'college_admin') {
    $primary_color = '#1F24AD';
    $secondary_color = '#151980';
    $gradient = 'linear-gradient(135deg, #1F24AD 0%, #151980 100%)';
    $role_icon = 'bi-building';
    $role_name = 'College Administrator';
} elseif ($admin_role === 'shs_admin') {
    $primary_color = '#EC1F27';
    $secondary_color = '#a0181e';
    $gradient = 'linear-gradient(135deg, #EC1F27 0%, #a0181e 100%)';
    $role_icon = 'bi-backpack';
    $role_name = 'SHS Administrator';
} else {
    $primary_color = '#1F24AD';
    $secondary_color = '#151980';
    $gradient = 'linear-gradient(135deg, #1F24AD 0%, #151980 100%)';
    $role_icon = 'bi-people';
    $role_name = 'Super Administrator';
}

// Set default profile picture path
$default_picture = '../images/default.png';
$current_picture = $default_picture;
$has_profile_pic = false;

// Check if default picture exists, if not, use fallback
if (!file_exists($default_picture)) {
    $default_picture = '../images/default-avatar.png';
    $current_picture = $default_picture;
}

// Check for custom profile picture
if (!empty($admin_info['profile_picture'])) {
    $profile_pic_path = '../uploads/' . $admin_info['profile_picture'];
    if (file_exists($profile_pic_path)) {
        $current_picture = $profile_pic_path;
        $has_profile_pic = true;
    }
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'check_current_password') {
        header('Content-Type: application/json');

        $current_password = $_POST['current_password'] ?? '';
        $pass_stmt = $conn->prepare("SELECT password FROM admin_users WHERE id = ?");
        $pass_stmt->bind_param("i", $admin_id);
        $pass_stmt->execute();
        $user = $pass_stmt->get_result()->fetch_assoc();
        $is_valid = $user && adminPasswordMatches($current_password, $user['password'] ?? '');

        echo json_encode([
            'valid' => $is_valid,
            'message' => $is_valid ? 'Current password is correct.' : 'Current password is incorrect.'
        ]);
        exit;
    }

    // Update Profile
    if ($action === 'update_profile') {
        $new_username = trim($conn->real_escape_string($_POST['username'] ?? ''));
        $new_email = trim($conn->real_escape_string($_POST['email'] ?? ''));
        
        if (empty($new_username) || empty($new_email)) {
            $error = 'Username and email are required!';
        } else {
            $check = $conn->query("SELECT id FROM admin_users WHERE email = '$new_email' AND id != $admin_id");
            if ($check && $check->num_rows > 0) {
                $error = 'Email already exists!';
            } else {
                $conn->query("UPDATE admin_users SET username = '$new_username', email = '$new_email' WHERE id = $admin_id");
                $_SESSION['admin_name'] = $new_username;
                $_SESSION['admin_email'] = $new_email;
                $_SESSION['username'] = $new_username;
                $_SESSION['email'] = $new_email;
                $success = 'Profile updated successfully!';
                $current_username = $new_username;
                $current_email = $new_email;
            }
        }
    }
    
    // Update Password
    elseif ($action === 'update_password') {
        $current_password = $_POST['current_password'] ?? '';
        $new_password = $_POST['new_password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';
        
        $pass_stmt = $conn->prepare("SELECT password FROM admin_users WHERE id = ?");
        $pass_stmt->bind_param("i", $admin_id);
        $pass_stmt->execute();
        $user = $pass_stmt->get_result()->fetch_assoc();
        $current_password_valid = $user && adminPasswordMatches($current_password, $user['password'] ?? '');
        
        if (!$user) {
            $error = 'User not found!';
        } elseif (!$current_password_valid) {
            $error = 'Current password is incorrect!';
        } elseif (strlen($new_password) < 6) {
            $error = 'New password must be at least 6 characters!';
        } elseif ($new_password !== $confirm_password) {
            $error = 'New passwords do not match!';
        } else {
            $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
            $update_stmt = $conn->prepare("UPDATE admin_users SET password = ? WHERE id = ?");
            $update_stmt->bind_param("si", $hashed_password, $admin_id);
            if ($update_stmt->execute()) {
                $success = 'Password updated successfully!';
            } else {
                $error = 'Failed to update password. Please try again.';
            }
        }
    }
    
    // Upload Profile Picture
    elseif ($action === 'upload_picture') {
        if (isset($_FILES['profile_picture']) && $_FILES['profile_picture']['error'] == 0) {
            $allowed_types = ['image/jpeg', 'image/png', 'image/jpg', 'image/gif', 'image/webp'];
            $file_type = $_FILES['profile_picture']['type'];
            $file_size = $_FILES['profile_picture']['size'];
            $max_size = 5 * 1024 * 1024;
            
            if (!in_array($file_type, $allowed_types)) {
                $error = 'Only JPG, PNG, GIF, and WEBP files are allowed!';
            } elseif ($file_size > $max_size) {
                $error = 'File size must be less than 5MB!';
            } else {
                $upload_dir = '../uploads/';
                if (!file_exists($upload_dir)) {
                    mkdir($upload_dir, 0777, true);
                }
                
                $file_extension = pathinfo($_FILES['profile_picture']['name'], PATHINFO_EXTENSION);
                $filename = 'admin_' . $admin_id . '_' . time() . '.' . $file_extension;
                $upload_path = $upload_dir . $filename;
                
                if (move_uploaded_file($_FILES['profile_picture']['tmp_name'], $upload_path)) {
                    // Delete old picture if exists
                    if (!empty($admin_info['profile_picture'])) {
                        $old_path = $upload_dir . $admin_info['profile_picture'];
                        if (file_exists($old_path)) {
                            unlink($old_path);
                        }
                    }
                    
                    $conn->query("UPDATE admin_users SET profile_picture = '$filename' WHERE id = $admin_id");
                    $success = 'Profile picture updated successfully!';
                    $current_picture = '../uploads/' . $filename;
                    $admin_info['profile_picture'] = $filename;
                    $has_profile_pic = true;
                } else {
                    $error = 'Failed to upload image. Please try again.';
                }
            }
        } else {
            $error = 'Please select an image to upload.';
        }
    }
    
    // Remove Profile Picture (revert to default)
    elseif ($action === 'remove_picture') {
        if (!empty($admin_info['profile_picture'])) {
            $upload_dir = '../uploads/';
            $old_path = $upload_dir . $admin_info['profile_picture'];
            if (file_exists($old_path)) {
                unlink($old_path);
            }
            $conn->query("UPDATE admin_users SET profile_picture = NULL WHERE id = $admin_id");
            $success = 'Profile picture removed. Default picture set.';
            $current_picture = $default_picture;
            $admin_info['profile_picture'] = null;
            $has_profile_pic = false;
        } else {
            $error = 'No custom profile picture to remove.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Settings - Admin Dashboard</title>
    <link rel="icon" type="image/x-icon" href="../images/logo.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.8.1/font/bootstrap-icons.css">
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-color: <?php echo $primary_color; ?>;
            --secondary-color: <?php echo $secondary_color; ?>;
            --gradient: <?php echo $gradient; ?>;
        }
        
        body {
            font-family: 'Montserrat', sans-serif;
            background-color: #f8f9fa;
        }
        body[data-theme="dark"] {
            background: #10131a;
            color: #e5e7eb;
        }
        body[data-theme="dark"] .main-card {
            background: #171b24;
            border-color: #2b3240;
            color: #e5e7eb;
        }
        body[data-theme="dark"] .text-muted { color: #a7b0c0 !important; }
        body[data-theme="dark"] .form-control {
            background: #111827;
            border-color: #374151;
            color: #e5e7eb;
        }
        
        /* Single Container */
        .settings-container {
            max-width: 800px;
            margin: 30px auto;
            padding: 0 20px;
            padding-top: 65px;
        }
        @media (min-width: 992px) {
            .settings-container {
                margin-left: 284px;
                margin-right: auto;
            }
        }
        
        /* Main Card */
        .main-card {
            background: white;
            border-radius: 20px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.08);
            overflow: hidden;
        }
        
        /* Header with Role-Based Gradient */
        .settings-header {
            background: var(--gradient);
            color: white;
            padding: 25px 30px;
            text-align: center;
            position: relative;
        }
        
        .settings-header h2 {
            margin: 0;
            font-size: 1.5rem;
            font-weight: 600;
        }
        
        .settings-header p {
            margin: 8px 0 0;
            opacity: 0.9;
            font-size: 0.85rem;
        }
        
        .role-badge-header {
            display: inline-block;
            background: rgba(255,255,255,0.2);
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.7rem;
            margin-top: 10px;
        }
        
        /* Back Button */
        .back-button {
            position: fixed;
            top: 20px;
            left: 20px;
            z-index: 1000;
            background-color: var(--primary-color);
            color: white;
            padding: 8px 16px;
            border-radius: 25px;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-size: 0.85rem;
            font-weight: 500;
            transition: all 0.2s;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }
        
        .back-button:hover {
            background-color: var(--secondary-color);
            color: white;
            transform: translateX(-3px);
        }
        
        /* Body */
        .settings-body {
            padding: 25px 30px;
        }
        
        /* Section Styling */
        .section {
            margin-bottom: 30px;
            padding-bottom: 25px;
            border-bottom: 1px solid #e9ecef;
        }
        
        .section:last-child {
            border-bottom: none;
            margin-bottom: 0;
            padding-bottom: 0;
        }
        
        .section-title {
            font-size: 1.1rem;
            font-weight: 600;
            color: #333;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .section-title i {
            color: var(--primary-color);
            font-size: 1.2rem;
        }
        
        /* Profile Picture */
        .profile-picture {
            text-align: center;
            margin-bottom: 15px;
        }
        
        .profile-picture img {
            width: 100px;
            height: 100px;
            border-radius: 50%;
            object-fit: cover;
            border: 3px solid var(--primary-color);
            box-shadow: 0 3px 10px rgba(0,0,0,0.1);
            transition: transform 0.2s;
            background: #f8f9fa;
        }
        
        .profile-picture img:hover {
            transform: scale(1.05);
        }
        
        /* Form Elements */
        .form-group {
            margin-bottom: 15px;
        }
        
        .form-label {
            font-weight: 500;
            font-size: 0.85rem;
            margin-bottom: 5px;
            color: #555;
            display: block;
        }
        
        .input-group {
            display: flex;
            align-items: stretch;
        }

        .password-input-group {
            position: relative;
        }
        
        .input-group-text {
            background-color: #f8f9fa;
            border: 1px solid #dee2e6;
            color: var(--primary-color);
            padding: 0 12px;
            font-size: 0.9rem;
        }
        
        .form-control {
            border: 1px solid #dee2e6;
            padding: 8px 12px;
            font-size: 0.9rem;
            border-radius: 8px;
            width: 100%;
            transition: all 0.2s;
        }
        
        .form-control:focus {
            border-color: var(--primary-color);
            outline: none;
            box-shadow: 0 0 0 2px rgba(<?php echo hexdec(substr($primary_color, 1, 2)); ?>, <?php echo hexdec(substr($primary_color, 3, 2)); ?>, <?php echo hexdec(substr($primary_color, 5, 2)); ?>, 0.1);
        }

        .password-input-group .form-control {
            padding-right: 48px;
        }

        .toggle-password {
            position: absolute;
            top: 50%;
            right: 10px;
            transform: translateY(-50%);
            z-index: 5;
            width: 32px;
            height: 32px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border: 0;
            background: transparent;
            color: #6c757d;
            border-radius: 50%;
            transition: all 0.2s ease;
        }

        .toggle-password:hover,
        .toggle-password:focus {
            color: var(--primary-color);
            background: rgba(0, 0, 0, 0.05);
            outline: none;
        }

        .password-status {
            display: flex;
            align-items: center;
            gap: 6px;
            min-height: 18px;
            margin-top: 5px;
            font-size: 0.72rem;
            font-weight: 500;
        }

        .password-status.valid {
            color: #198754;
        }

        .password-status.invalid {
            color: #dc3545;
        }

        .password-status.neutral {
            color: #6c757d;
        }
        
        .form-text {
            font-size: 0.7rem;
            color: #6c757d;
            margin-top: 4px;
        }
        
        /* Buttons */
        .btn {
            padding: 8px 20px;
            border-radius: 25px;
            font-size: 0.85rem;
            font-weight: 500;
            border: none;
            transition: all 0.2s;
            cursor: pointer;
        }
        
        .btn-upload {
            background: var(--primary-color);
            color: white;
        }
        
        .btn-upload:hover {
            background: var(--secondary-color);
            transform: translateY(-2px);
            box-shadow: 0 3px 8px rgba(0,0,0,0.1);
        }
        
        .btn-remove {
            background: #dc3545;
            color: white;
        }
        
        .btn-remove:hover {
            background: #c82333;
            transform: translateY(-2px);
        }
        
        .btn-save {
            background: var(--gradient);
            color: white;
        }
        
        .btn-save:hover {
            transform: translateY(-2px);
            box-shadow: 0 3px 10px rgba(0,0,0,0.2);
        }
        
        /* Alerts */
        .alert {
            border-radius: 12px;
            padding: 12px 15px;
            margin-bottom: 20px;
            font-size: 0.85rem;
            animation: slideIn 0.3s ease;
        }
        
        @keyframes slideIn {
            from {
                opacity: 0;
                transform: translateY(-10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        .alert-success {
            background: #d4edda;
            color: #155724;
            border-left: 3px solid #28a745;
        }
        
        .alert-danger {
            background: #f8d7da;
            color: #721c24;
            border-left: 3px solid #dc3545;
        }
        
        /* Button Group */
        .button-group {
            display: flex;
            gap: 10px;
            justify-content: flex-end;
            margin-top: 15px;
        }
        
        hr {
            margin: 15px 0;
            border: none;
            border-top: 1px solid #e9ecef;
        }
        
        @media (max-width: 768px) {
            .settings-container {
                margin: 15px auto;
                padding: 0 15px;
            }
            
            .settings-header {
                padding: 20px;
            }
            
            .settings-header h2 {
                font-size: 1.2rem;
            }
            
            .settings-body {
                padding: 20px;
            }
            
            .profile-picture img {
                width: 80px;
                height: 80px;
            }
            
            .section-title {
                font-size: 1rem;
            }
            
            .btn {
                padding: 6px 15px;
                font-size: 0.8rem;
            }
            
            .button-group {
                flex-direction: column;
            }
            
            .button-group .btn {
                width: 100%;
            }
            
            .back-button {
                top: 10px;
                left: 10px;
                padding: 6px 12px;
                font-size: 0.75rem;
            }
        }
        
        /* Animation for form fields */
        .form-control, .btn {
            transition: all 0.2s ease;
        }
        
        /* Hover effect for sections */
        .section {
            transition: all 0.2s ease;
        }
        
        /* Role badge styling */
        .role-badge {
            background: var(--primary-color);
            color: white;
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 12px;
            margin-left: 10px;
        }
        
        /* Input group focus effect */
        .input-group:focus-within .input-group-text {
            border-color: var(--primary-color);
            color: var(--primary-color);
        }
        
        /* Profile picture badge */
        .profile-badge {
            position: relative;
            display: inline-block;
        }
        
        .profile-badge .badge-icon {
            position: absolute;
            bottom: 5px;
            right: 5px;
            background: var(--primary-color);
            border-radius: 50%;
            padding: 4px;
            font-size: 10px;
            border: 2px solid white;
        }
    </style>
    <?php renderAdminUiStyles($primary_color); ?>
</head>
<body>
    <?php renderAdminTopbar([
        'title' => 'Account Settings',
        'profile_pic' => $current_picture,
        'admin_name' => $current_username,
        'admin_email' => $current_email,
        'admin_role' => $admin_role,
        'primary_color' => $primary_color,
        'generate_link' => false,
    ]); ?>

    <?php renderAdminSidebar([
        'mode' => 'settings',
        'active' => 'settings',
        'profile_pic' => $current_picture,
        'admin_name' => $current_username,
        'admin_role' => $admin_role,
    ]); ?>
    
    <div class="settings-container">
        <!-- Main Card -->
        <div class="main-card">
            <!-- Header with Role-Based Gradient -->
            <div class="settings-header">
                <i class="bi bi-gear-fill" style="font-size: 2rem; margin-bottom: 10px;"></i>
                <h2><i class="bi bi-person-circle"></i> Account Settings</h2>
                <p>Manage your profile information and security</p>
                <div class="role-badge-header">
                    <i class="bi <?php echo $role_icon; ?>"></i> <?php echo $role_name; ?>
                </div>
            </div>
            
            <!-- Body -->
            <div class="settings-body">
                <!-- Success/Error Messages -->
                <?php if ($success): ?>
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        <i class="bi bi-check-circle-fill me-2"></i> <?= htmlspecialchars($success) ?>
                        <button type="button" class="btn-close float-end" data-bs-dismiss="alert" style="font-size: 0.7rem;"></button>
                    </div>
                <?php endif; ?>
                
                <?php if ($error): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <i class="bi bi-exclamation-triangle-fill me-2"></i> <?= htmlspecialchars($error) ?>
                        <button type="button" class="btn-close float-end" data-bs-dismiss="alert" style="font-size: 0.7rem;"></button>
                    </div>
                <?php endif; ?>
                
                <!-- Profile Picture Section -->
                <div class="section">
                    <div class="section-title">
                        <i class="bi bi-image"></i>
                        <span>Profile Picture</span>
                    </div>
                    <div class="profile-picture">
                        <div class="profile-badge">
                            <img src="<?= htmlspecialchars($current_picture) ?>" alt="Profile Picture" id="profilePreview">
                        </div>
                    </div>
                    <div class="text-center">
                        <form method="POST" enctype="multipart/form-data" style="display: inline-block;">
                            <input type="hidden" name="action" value="upload_picture">
                            <label class="btn btn-upload">
                                <i class="bi bi-cloud-upload"></i> Upload Photo
                                <input type="file" name="profile_picture" accept="image/*" style="display: none;" onchange="this.form.submit()">
                            </label>
                        </form>
                        <?php if ($has_profile_pic): ?>
                            <form method="POST" style="display: inline-block; margin-left: 8px;">
                                <input type="hidden" name="action" value="remove_picture">
                                <button type="submit" class="btn btn-remove" onclick="return confirm('Remove custom profile picture? This will revert to default avatar.')">
                                    <i class="bi bi-arrow-counterclockwise"></i> Reset to Default
                                </button>
                            </form>
                        <?php endif; ?>
                        <p class="form-text mt-2">
                            <?php if ($has_profile_pic): ?>
                                <i class="bi bi-check-circle text-success"></i> Using custom photo
                            <?php else: ?>
                                <i class="bi bi-person-circle"></i> Using default avatar
                            <?php endif; ?>
                            | JPG, PNG, GIF, WEBP (Max 5MB)
                        </p>
                    </div>
                </div>
                
                <!-- Profile Information Section -->
                <div class="section">
                    <div class="section-title">
                        <i class="bi bi-person"></i>
                        <span>Profile Information</span>
                    </div>
                    <form method="POST">
                        <input type="hidden" name="action" value="update_profile">
                        <div class="form-group">
                            <label class="form-label">Username</label>
                            <div class="input-group">
                                <span class="input-group-text"><i class="bi bi-person"></i></span>
                                <input type="text" class="form-control" name="username" value="<?= htmlspecialchars($current_username) ?>" required>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Email Address</label>
                            <div class="input-group">
                                <span class="input-group-text"><i class="bi bi-envelope"></i></span>
                                <input type="email" class="form-control" name="email" value="<?= htmlspecialchars($current_email) ?>" required>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Role</label>
                            <div class="input-group">
                                <span class="input-group-text"><i class="bi <?php echo $role_icon; ?>"></i></span>
                                <input type="text" class="form-control" value="<?php echo $role_name; ?>" disabled>
                            </div>
                            <div class="form-text">Role cannot be changed</div>
                        </div>
                        <div class="button-group">
                            <button type="submit" class="btn btn-save">
                                <i class="bi bi-save"></i> Save Changes
                            </button>
                        </div>
                    </form>
                </div>
                
                <!-- Change Password Section -->
                <div class="section">
                    <div class="section-title">
                        <i class="bi bi-key"></i>
                        <span>Change Password</span>
                    </div>
                    <form method="POST">
                        <input type="hidden" name="action" value="update_password">
                        <div class="form-group">
                            <label class="form-label">Current Password</label>
                            <div class="input-group password-input-group">
                                <span class="input-group-text"><i class="bi bi-lock"></i></span>
                                <input type="password" class="form-control" id="current_password" name="current_password" required>
                                <button class="toggle-password" type="button"
                                        data-target="current_password" aria-label="Show current password">
                                    <i class="bi bi-eye"></i>
                                </button>
                            </div>
                            <div class="password-status neutral" id="current_password_status">
                                <i class="bi bi-info-circle"></i>
                                <span>Enter your current password.</span>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="form-label">New Password</label>
                            <div class="input-group password-input-group">
                                <span class="input-group-text"><i class="bi bi-key"></i></span>
                                <input type="password" class="form-control" id="new_password" name="new_password" required>
                                <button class="toggle-password" type="button"
                                        data-target="new_password" aria-label="Show new password">
                                    <i class="bi bi-eye"></i>
                                </button>
                            </div>
                            <div class="password-status neutral" id="new_password_status">
                                <i class="bi bi-info-circle"></i>
                                <span>Password must be at least 6 characters long.</span>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Confirm New Password</label>
                            <div class="input-group password-input-group">
                                <span class="input-group-text"><i class="bi bi-check-circle"></i></span>
                                <input type="password" class="form-control" id="confirm_password" name="confirm_password" required>
                                <button class="toggle-password" type="button"
                                        data-target="confirm_password" aria-label="Show confirm password">
                                    <i class="bi bi-eye"></i>
                                </button>
                            </div>
                            <div class="password-status neutral" id="confirm_password_status">
                                <i class="bi bi-info-circle"></i>
                                <span>Re-enter your new password.</span>
                            </div>
                        </div>
                        <div class="button-group">
                            <button type="submit" class="btn btn-save">
                                <i class="bi bi-shield-lock"></i> Update Password
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <?php renderAdminUiScript(); ?>
    <script>
        // Preview image before upload
        const fileInput = document.querySelector('input[name="profile_picture"]');
        if (fileInput) {
            fileInput.addEventListener('change', function(e) {
                const file = e.target.files[0];
                if (file) {
                    const reader = new FileReader();
                    reader.onload = function(e) {
                        const preview = document.getElementById('profilePreview');
                        if (preview) {
                            preview.src = e.target.result;
                        }
                    }
                    reader.readAsDataURL(file);
                }
            });
        }
        
        // Confirm password match
        const passwordForm = document.querySelector('form input[name="action"][value="update_password"]')?.closest('form');
        if (passwordForm) {
            const currentPassword = document.getElementById('current_password');
            const newPassword = document.getElementById('new_password');
            const confirmPassword = document.getElementById('confirm_password');
            const currentStatus = document.getElementById('current_password_status');
            const newStatus = document.getElementById('new_password_status');
            const confirmStatus = document.getElementById('confirm_password_status');
            let currentPasswordTimer = null;
            let currentPasswordValid = false;
            let currentPasswordCheckedValue = '';
            let currentPasswordRequestId = 0;

            function setPasswordStatus(element, state, icon, message) {
                element.className = 'password-status ' + state;
                element.innerHTML = '<i class="bi ' + icon + '"></i><span>' + message + '</span>';
            }

            function checkCurrentPassword() {
                const value = currentPassword.value;
                const requestId = ++currentPasswordRequestId;
                currentPasswordValid = false;
                currentPasswordCheckedValue = '';

                if (!value) {
                    setPasswordStatus(currentStatus, 'neutral', 'bi-info-circle', 'Enter your current password.');
                    return Promise.resolve(false);
                }

                setPasswordStatus(currentStatus, 'neutral', 'bi-hourglass-split', 'Checking current password...');

                const body = new URLSearchParams();
                body.set('action', 'check_current_password');
                body.set('current_password', value);

                return fetch('settings.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded'
                    },
                    credentials: 'same-origin',
                    body: body.toString()
                })
                    .then(function(response) {
                        if (!response.ok) {
                            throw new Error('Password check failed.');
                        }

                        return response.json();
                    })
                    .then(function(data) {
                        if (requestId !== currentPasswordRequestId || currentPassword.value !== value) {
                            return false;
                        }

                        currentPasswordValid = Boolean(data.valid);
                        currentPasswordCheckedValue = value;
                        setPasswordStatus(
                            currentStatus,
                            currentPasswordValid ? 'valid' : 'invalid',
                            currentPasswordValid ? 'bi-check-circle-fill' : 'bi-x-circle-fill',
                            data.message || (currentPasswordValid ? 'Current password is correct.' : 'Current password is incorrect.')
                        );

                        return currentPasswordValid;
                    })
                    .catch(function() {
                        if (requestId !== currentPasswordRequestId) {
                            return false;
                        }

                        currentPasswordValid = false;
                        currentPasswordCheckedValue = '';
                        setPasswordStatus(currentStatus, 'invalid', 'bi-x-circle-fill', 'Unable to check password right now.');
                        return false;
                    });
            }

            function validateNewPassword() {
                const isValid = newPassword.value.length >= 6;
                setPasswordStatus(
                    newStatus,
                    newPassword.value ? (isValid ? 'valid' : 'invalid') : 'neutral',
                    newPassword.value ? (isValid ? 'bi-check-circle-fill' : 'bi-x-circle-fill') : 'bi-info-circle',
                    newPassword.value ? (isValid ? 'Password length is valid.' : 'Password must be at least 6 characters long.') : 'Password must be at least 6 characters long.'
                );
                validateConfirmPassword();
                return isValid;
            }

            function validateConfirmPassword() {
                const hasValue = confirmPassword.value.length > 0;
                const isMatch = newPassword.value === confirmPassword.value;
                setPasswordStatus(
                    confirmStatus,
                    hasValue ? (isMatch ? 'valid' : 'invalid') : 'neutral',
                    hasValue ? (isMatch ? 'bi-check-circle-fill' : 'bi-x-circle-fill') : 'bi-info-circle',
                    hasValue ? (isMatch ? 'Passwords match.' : 'New passwords do not match.') : 'Re-enter your new password.'
                );
                return hasValue && isMatch;
            }

            currentPassword.addEventListener('input', function() {
                clearTimeout(currentPasswordTimer);
                currentPasswordTimer = setTimeout(checkCurrentPassword, 450);
            });
            newPassword.addEventListener('input', validateNewPassword);
            confirmPassword.addEventListener('input', validateConfirmPassword);

            passwordForm.addEventListener('submit', function(e) {
                const newPassValid = validateNewPassword();
                const confirmPassValid = validateConfirmPassword();

                if (!currentPassword.value) {
                    e.preventDefault();
                    alert('Current password is required!');
                } else if (!newPassValid) {
                    e.preventDefault();
                    alert('Password must be at least 6 characters long!');
                } else if (!confirmPassValid) {
                    e.preventDefault();
                    alert('New passwords do not match!');
                } else if (!(currentPasswordValid && currentPasswordCheckedValue === currentPassword.value)) {
                    clearTimeout(currentPasswordTimer);
                    checkCurrentPassword();
                }
            });
        }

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
        
        // Auto-dismiss alerts after 3 seconds
        setTimeout(function() {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(function(alert) {
                const closeButton = alert.querySelector('.btn-close');
                if (closeButton) {
                    closeButton.click();
                }
            });
        }, 3000);
    </script>
</body>
</html>
