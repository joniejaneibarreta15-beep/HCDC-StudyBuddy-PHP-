
<?php

// Load authentication, session, and helper functions
require_once "../includes/auth.php";

// Only students can access this page
requireStudent();

// Load database connection
require_once "../config/database.php";

$studentId = $_SESSION['user_id'];

$sessions = [];

try {

    // Get all session requests made by this student
    $sql = "
        SELECT
            se.session_id,
            se.session_date,
            se.start_time,
            se.end_time,
            se.request_message,
            se.session_status,
            se.created_at,
            s.title,
            ta.category,
            u.full_name AS tutor_name
        FROM sessions se
        INNER JOIN skills s
            ON se.skill_id = s.skill_id
        INNER JOIN tutor_applications ta
            ON s.application_id = ta.application_id
        INNER JOIN users u
            ON ta.user_id = u.user_id
        WHERE se.student_id = ?
        ORDER BY se.created_at DESC
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([$studentId]);

    $sessions = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    error_log("My sessions error: " . $e->getMessage());

    $databaseError = true;
}


// Display messages
$messages = [
    'submitted' => 'Your tutoring session request was submitted.',
    'cancelled' => 'Your session request was cancelled.',
    'invalid' => 'Invalid request.',
    'error' => 'Something went wrong. Please try again.'
];

$messageKey = $_GET['message'] ?? '';

if (!is_string($messageKey)) {
    $messageKey = '';
}

$message = $messages[$messageKey] ?? '';

if (!empty($databaseError)) {
    $message = $messages['error'];
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>My Tutoring Sessions | HCDC StudyBuddy</title>

    <link rel="stylesheet" href="../assets/style.css">

</head>

<body>

<div class="container">

    <h1>My Tutoring Sessions</h1>

    <p>View and manage your tutoring session requests.</p>

    <a href="dashboard.php">Back to Dashboard</a>

    <?php if ($message !== ''): ?>

        <div class="message">
            <?= escapeOutput($message); ?>
        </div>

    <?php endif; ?>


    <?php if (count($sessions) > 0): ?>

        <?php foreach ($sessions as $session): ?>

            <div class="session-card">

                <h3>
                    <?= escapeOutput($session['title']); ?>
                </h3>

                <p>
                    <strong>Subject:</strong>
                    <?= escapeOutput($session['category']); ?>
                </p>

                <p>
                    <strong>Tutor:</strong>
                    <?= escapeOutput($session['tutor_name']); ?>
                </p>

                <p>
                    <strong>Date:</strong>
                    <?= escapeOutput($session['session_date']); ?>
                </p>

                <p>
                    <strong>Time:</strong>
                    <?= escapeOutput($session['start_time']); ?>
                    -
                    <?= escapeOutput($session['end_time']); ?>
                </p>

                <p>
                    <strong>Topic:</strong>
                    <?= nl2br(escapeOutput($session['request_message'])); ?>
                </p>

                <p>
                    <strong>Status:</strong>
                    <?= escapeOutput($session['session_status']); ?>
                </p>

                <p>
                    <small>
                        Requested:
                        <?= escapeOutput($session['created_at']); ?>
                    </small>
                </p>


                <?php if (
                    in_array(
                        $session['session_status'],
                        ['Pending', 'Accepted'],
                        true
                    )
                ): ?>

                    <form
                        method="POST"
                        action="cancel_session.php"
                        onsubmit="return confirm('Are you sure you want to cancel this session?');"
                    >

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= escapeOutput(generateCSRFToken()); ?>"
                        >

                        <input
                            type="hidden"
                            name="session_id"
                            value="<?= escapeOutput($session['session_id']); ?>"
                        >

                        <button type="submit">
                            Cancel Request
                        </button>

                    </form>

                <?php endif; ?>

            </div>

        <?php endforeach; ?>

    <?php else: ?>

        <?php if (empty($databaseError)): ?>

            <p>You have not requested any tutoring sessions yet.</p>

            <a href="browse_skills.php">Find a Tutor</a>

        <?php endif; ?>

    <?php endif; ?>

</div>

</body>
</html>
