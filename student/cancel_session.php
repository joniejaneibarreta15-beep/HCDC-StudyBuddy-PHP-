
<?php

require_once "../includes/auth.php";

requireStudent();

require_once "../config/database.php";

// Allow POST requests only
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect("my_sessions.php");
}

// Verify CSRF token
$token = $_POST['csrf_token'] ?? '';

if (!is_string($token) || !verifyCSRFToken($token)) {
    redirect("my_sessions.php?message=error");
}

// Validate session ID
$sessionId = filter_input(
    INPUT_POST,
    'session_id',
    FILTER_VALIDATE_INT
);

if (!$sessionId || $sessionId <= 0) {
    redirect("my_sessions.php?message=invalid");
}

try {

    // Cancel only sessions owned by the logged-in student
    // and only if their status is Pending or Accepted
    $sql = "
        UPDATE sessions
        SET session_status = 'Cancelled'
        WHERE session_id = ?
          AND student_id = ?
          AND session_status IN ('Pending', 'Accepted')
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        $sessionId,
        $_SESSION['user_id']
    ]);

    if ($stmt->rowCount() > 0) {
        redirect("my_sessions.php?message=cancelled");
    }

    // Session does not exist, does not belong to the student,
    // or cannot be cancelled because of its current status.
    redirect("my_sessions.php?message=invalid");

} catch (PDOException $e) {

    error_log("Session cancellation error: " . $e->getMessage());

    redirect("my_sessions.php?message=error");
}
