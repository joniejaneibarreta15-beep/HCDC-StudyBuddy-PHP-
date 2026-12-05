
<?php

$host = "localhost";
$dbname = "hcdc_studybuddy";
$username = "root";
$password = "";

try {

    // Create PDO database connection
    $pdo = new PDO(
        "mysql:host=$host;dbname=$dbname;charset=utf8mb4",
        $username,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false
        ]
    );

} catch (PDOException $e) {

    // Log the actual database error
    error_log($e->getMessage());

    // Display a friendly error message
    exit("Unable to connect to the database. Please try again later.");

}
