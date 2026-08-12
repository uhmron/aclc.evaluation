<?php
// File: C:\xampp\htdocs\webdev\api\simple_test.php

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../config.php';

header("Content-Type: application/json");

$response = [
    'success' => true,
    'message' => 'Simple test working',
    'database' => DB_NAME,
    'php_version' => phpversion()
];

echo json_encode($response, JSON_PRETTY_PRINT);
?>