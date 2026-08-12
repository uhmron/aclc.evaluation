<?php
require_once '../config.php';
requireAdmin();

echo "<h2>Semester Status Test</h2>";

// Display current semesters
$result = $conn->query("SELECT * FROM semesters ORDER BY semester_number");
echo "<h3>Current Semesters:</h3>";
echo "<table border='1' cellpadding='5'>";
echo "<tr><th>ID</th><th>Semester Number</th><th>Semester Name</th><th>Is Active</th></tr>";
while($row = $result->fetch_assoc()) {
    echo "<tr>";
    echo "<td>{$row['id']}</td>";
    echo "<td>{$row['semester_number']}</td>";
    echo "<td>{$row['semester_name']}</td>";
    echo "<td style='background: " . ($row['is_active'] ? '#90EE90' : '#FFB6C1') . "'>" . ($row['is_active'] ? 'ACTIVE' : 'INACTIVE') . "</td>";
    echo "</tr>";
}
echo "</table>";

// Test update
echo "<h3>Test Update:</h3>";
echo "<form method='POST' action='toggle_active_semester.php'>";
echo "<input type='hidden' name='semester_to_activate' value='2'>";
echo "<button type='submit'>Activate 2nd Semester</button>";
echo "</form>";
echo "<br>";
echo "<form method='POST' action='toggle_active_semester.php'>";
echo "<input type='hidden' name='semester_to_activate' value='1'>";
echo "<button type='submit'>Activate 1st Semester</button>";
echo "</form>";

// Check if POST was made to this test file
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $sem = intval($_POST['semester_to_activate']);
    $conn->query("UPDATE semesters SET is_active = 0");
    $conn->query("UPDATE semesters SET is_active = 1 WHERE semester_number = $sem");
    echo "<p style='color:green'>Updated! Refresh to see changes.</p>";
    header('Refresh: 2');
}

$conn->close();
?>