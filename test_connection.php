<?php
require_once 'config/database.php';

echo "<h1>HCDC StudyBuddy</h1>";
echo "<p>Connected to MySQL successfully!</p>";

$result = $conn->query("SHOW TABLES");

echo "<h3>Database Tables:</h3>";

while ($row = $result->fetch_array()) {
    echo $row[0] . "<br>";
}
?>