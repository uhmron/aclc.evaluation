<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

echo "<h2>Testing RESTful URL Detection</h2>";

$request_uri = $_SERVER['REQUEST_URI'];
echo "REQUEST_URI: " . $request_uri . "<br>";

$path = parse_url($request_uri, PHP_URL_PATH);
echo "Path: " . $path . "<br>";

// Test pattern matching
if (preg_match('/\/server\.php\/([^\/?]+)/', $path, $matches)) {
    echo "✅ RESTful URL detected!<br>";
    echo "Resource: " . $matches[1] . "<br>";
    
    if (preg_match('/\/server\.php\/' . $matches[1] . '\/(\d+)/', $path, $id_matches)) {
        echo "ID: " . $id_matches[1] . "<br>";
    }
} else {
    echo "❌ Not a RESTful URL<br>";
}

echo "<br>Try visiting: <br>";
echo "1. <a href='server.php?action=teachers'>server.php?action=teachers</a> (Query param)<br>";
echo "2. <a href='server.php/teachers'>server.php/teachers</a> (RESTful)<br>";
?>