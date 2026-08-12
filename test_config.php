<?php
// File: C:\xampp\htdocs\webdev\test_config.php

ini_set('display_errors', 1);
error_reporting(E_ALL);

echo "<h2>Testing config.php</h2>";

// Check if config.php exists
if (file_exists('config.php')) {
    echo "✓ config.php found<br>";
    require_once 'config.php';
    
    // Check if $conn exists
    if (isset($conn)) {
        echo "✓ Database connection variable exists<br>";
        
        // Test connection
        if ($conn->connect_error) {
            echo "✗ Connection failed: " . $conn->connect_error . "<br>";
        } else {
            echo "✓ Database connected successfully<br>";
            
            // Test query
            $result = $conn->query("SELECT 1 as test");
            if ($result) {
                echo "✓ Can execute queries<br>";
            } else {
                echo "✗ Query failed: " . $conn->error . "<br>";
            }
        }
    } else {
        echo "✗ \$conn variable not set in config.php<br>";
    }
} else {
    echo "✗ config.php not found in " . __DIR__ . "<br>";
}

// Show PHP info
phpinfo();