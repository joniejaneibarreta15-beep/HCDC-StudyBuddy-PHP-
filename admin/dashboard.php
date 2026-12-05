<?php

// Load authentication and session protection
require_once "../includes/auth.php";

// Make sure the logged-in user is an administrator
requireAdmin();

// Generate CSRF token for logout
$csrfToken = generateCSRFToken();

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Admin Dashboard | HCDC StudyBuddy</title>

    <link rel="stylesheet" href="../assets/style.css">

</head>

<body>

<div class="container">

    <h1>
        Welcome, Admin
        <?= escapeOutput($_SESSION['full_name'] ?? 'Administrator') ?>!
    </h1>

    <p>You are logged in as an administrator.</p>

    <h2>Admin Dashboard</h2>

    <div class="dashboard-links">

        <a href="tutor_applications.php">
            Manage Tutor Applications
        </a>

        <a href="session_monitoring.php">
            Monitor Tutoring Sessions
        </a>

    </div>

    <form action="../auth/logout.php" method="POST">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= escapeOutput($csrfToken) ?>"
        >

        <button type="submit">
            Logout
        </button>

    </form>

</div>

</body>
</html>