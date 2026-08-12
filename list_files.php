<?php
echo "<h2>Files in " . __DIR__ . "</h2>";
$files = scandir(__DIR__);
echo "<ul>";
foreach($files as $file) {
    if($file != "." && $file != "..") {
        echo "<li>$file</li>";
    }
}
echo "</ul>";
?>