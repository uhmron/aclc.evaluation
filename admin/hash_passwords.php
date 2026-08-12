<?php
require_once '../config.php';
requireAdmin();

$result = $conn->query("SELECT id, password FROM admin_users");
$updated = 0;

while ($row = $result->fetch_assoc()) {
    // Check if password is not already hashed (doesn't start with $2y$)
    if (strpos($row['password'], '$2y$') !== 0) {
        $hashed = password_hash($row['password'], PASSWORD_DEFAULT);
        $stmt = $conn->prepare("UPDATE admin_users SET password = ? WHERE id = ?");
        $stmt->bind_param("si", $hashed, $row['id']);
        $stmt->execute();
        $updated++;
    }
}

echo "Updated $updated passwords to bcrypt hashing.<br>";
echo "<a href='index.php'>Go to Login</a>";
?>