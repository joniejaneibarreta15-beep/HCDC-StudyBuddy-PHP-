
<?php

require_once "../includes/auth.php";

requireStudent();

require_once "../config/database.php";

$studentId = $_SESSION['user_id'];

// get and validate skill_id from GET or POST
$skillId = filter_input(
    INPUT_GET,
    'skill_id',
    FILTER_VALIDATE_INT
);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $skillId = filter_input(
        INPUT_POST,
        'skill_id',
        FILTER_VALIDATE_INT
    );
}

if (!$skillId || $skillId <= 0) {
    redirect("browse_skills.php?message=invalid");
}

// get skill and tutor information
try {

    $skillSql = "
        SELECT
            s.skill_id,
            s.title,
            s.description,
            s.availability_schedule,
            ta.category,
            ta.user_id AS tutor_id,
            u.full_name AS tutor_name

        FROM skills s

        INNER JOIN tutor_applications ta
            ON s.application_id = ta.application_id

        INNER JOIN users u
            ON ta.user_id = u.user_id

        WHERE s.skill_id = ?
          AND ta.application_status = 'Approved'
    ";

    $skillStmt = $pdo->prepare($skillSql);

    $skillStmt->execute([
        $skillId
    ]);

    $skill = $skillStmt->fetch(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    error_log(
        "Request session loading error: " . $e->getMessage()
    );

    exit("Unable to load the tutoring service. Please try again.");
}

if (!$skill) {
    redirect("browse_skills.php?message=unavailable");
}

// prevent students from requesting sessions with themselves
if ((int) $skill['tutor_id'] === (int) $studentId) {
    redirect("browse_skills.php?message=self_request");
}

// process session request form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Verify CSRF token
    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !verifyCSRFToken($token)
    ) {
        redirect(
            "request_session.php?skill_id=" .
            $skillId . "&message=csrf"
        );
    }

    // Get submitted values safely
    $sessionDateInput = $_POST['session_date'] ?? '';
    $startTimeInput = $_POST['start_time'] ?? '';
    $endTimeInput = $_POST['end_time'] ?? '';
    $requestMessageInput = $_POST['request_message'] ?? '';

    if (
        !is_string($sessionDateInput) ||
        !is_string($startTimeInput) ||
        !is_string($endTimeInput) ||
        !is_string($requestMessageInput)
    ) {
        redirect(
            "request_session.php?skill_id=" .
            $skillId . "&message=invalid"
        );
    }

    $sessionDate = trim($sessionDateInput);
    $startTime = trim($startTimeInput);
    $endTime = trim($endTimeInput);
    $requestMessage = trim($requestMessageInput);

    // check for required fields
    if (
        $sessionDate === '' ||
        $startTime === '' ||
        $endTime === '' ||
        $requestMessage === ''
    ) {
        redirect(
            "request_session.php?skill_id=" .
            $skillId . "&message=required"
        );
    }

    // validate date
    $dateObject = DateTime::createFromFormat(
        '!Y-m-d',
        $sessionDate
    );

    if (
        !$dateObject ||
        $dateObject->format('Y-m-d') !== $sessionDate ||
        $sessionDate < date('Y-m-d')
    ) {
        redirect(
            "request_session.php?skill_id=" .
            $skillId . "&message=invalid_date"
        );
    }

    // validate time range
    $startObject = DateTime::createFromFormat(
        '!H:i',
        $startTime
    );

    $endObject = DateTime::createFromFormat(
        '!H:i',
        $endTime
    );

    if (
        !$startObject ||
        !$endObject ||
        $startObject->format('H:i') !== $startTime ||
        $endObject->format('H:i') !== $endTime ||
        $endTime <= $startTime
    ) {
        redirect(
            "request_session.php?skill_id=" .
            $skillId . "&message=invalid_time"
        );
    }

    // validate request message length
    $messageLength = function_exists('mb_strlen')
        ? mb_strlen($requestMessage, 'UTF-8')
        : strlen($requestMessage);

    if ($messageLength > 2000) {
        redirect(
            "request_session.php?skill_id=" .
            $skillId . "&message=too_long"
        );
    }

    try {

        // check for duplicate session requests
        $duplicateSql = "
            SELECT session_id

            FROM sessions

            WHERE skill_id = ?
              AND student_id = ?
              AND session_date = ?
              AND start_time = ?
              AND end_time = ?
              AND session_status IN ('Pending', 'Accepted')

            LIMIT 1
        ";

        $duplicateStmt = $pdo->prepare($duplicateSql);

        $duplicateStmt->execute([
            $skillId,
            $studentId,
            $sessionDate,
            $startTime,
            $endTime
        ]);

        if ($duplicateStmt->fetch(PDO::FETCH_ASSOC)) {

            redirect(
                "request_session.php?skill_id=" .
                $skillId . "&message=duplicate"
            );
        }

        // insert requested session into database

        // Recheck tutor approval during insertion.
        // This prevents requests to tutors whose
        // approval has already been revoked.

        $insertSql = "
            INSERT INTO sessions (
                skill_id,
                student_id,
                session_date,
                start_time,
                end_time,
                request_message,
                session_status
            )

            SELECT
                s.skill_id,
                ?,
                ?,
                ?,
                ?,
                ?,
                'Pending'

            FROM skills s

            INNER JOIN tutor_applications ta
                ON s.application_id = ta.application_id

            WHERE s.skill_id = ?
              AND ta.application_status = 'Approved'
              AND ta.user_id <> ?
        ";

        $insertStmt = $pdo->prepare($insertSql);

        $insertStmt->execute([
            $studentId,
            $sessionDate,
            $startTime,
            $endTime,
            $requestMessage,
            $skillId,
            $studentId
        ]);

        if ($insertStmt->rowCount() !== 1) {

            redirect(
                "request_session.php?skill_id=" .
                $skillId . "&message=unavailable"
            );
        }

        // success
        redirect("my_sessions.php?message=submitted");

    } catch (PDOException $e) {

        error_log(
            "Session request error: " . $e->getMessage()
        );

        redirect(
            "request_session.php?skill_id=" .
            $skillId . "&message=error"
        );
    }
}

// display messages based on GET parameter
$messages = [
    'csrf' => 'Invalid security token. Please try again.',
    'required' => 'Please complete all required fields.',
    'invalid' => 'Invalid request.',
    'invalid_date' => 'Please select a valid date that is not in the past.',
    'invalid_time' => 'Please provide a valid time range.',
    'too_long' => 'Your request message must not exceed 2,000 characters.',
    'duplicate' => 'You already have an active request for this skill at the same time.',
    'unavailable' => 'This tutoring service is no longer available.',
    'error' => 'Something went wrong. Please try again.'
];

$messageKey = $_GET['message'] ?? '';

if (!is_string($messageKey)) {
    $messageKey = '';
}

$message = $messages[$messageKey] ?? '';

// Generate CSRF token
$csrf_token = generateCSRFToken();

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Request Tutoring Session</title>

    <link rel="stylesheet" href="../assets/style.css">

</head>

<body>

<div class="container">

    <h1>Request a Tutoring Session</h1>

    <a href="browse_skills.php">Back to Browse Skills</a>

    <?php if ($message !== ''): ?>

        <div class="message">
            <?= escapeOutput($message) ?>
        </div>

    <?php endif; ?>

    <div class="session-card">

        <h2><?= escapeOutput($skill['title']) ?></h2>

        <p>
            <strong>Tutor:</strong>
            <?= escapeOutput($skill['tutor_name']) ?>
        </p>

        <p>
            <strong>Subject:</strong>
            <?= escapeOutput($skill['category']) ?>
        </p>

        <p>
            <strong>Description:</strong>
            <?= nl2br(escapeOutput($skill['description'])) ?>
        </p>

        <p>
            <strong>Tutor Availability:</strong>
            <?= escapeOutput($skill['availability_schedule']) ?>
        </p>

    </div>

    <div class="session-form">

        <h2>Session Details</h2>

        <form method="POST" action="request_session.php">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= escapeOutput($csrf_token) ?>"
            >

            <input
                type="hidden"
                name="skill_id"
                value="<?= escapeOutput($skill['skill_id']) ?>"
            >

            <label for="session_date">Preferred Date</label>

            <input
                type="date"
                name="session_date"
                id="session_date"
                min="<?= date('Y-m-d') ?>"
                required
            >

            <label for="start_time">Start Time</label>

            <input
                type="time"
                name="start_time"
                id="start_time"
                required
            >

            <label for="end_time">End Time</label>

            <input
                type="time"
                name="end_time"
                id="end_time"
                required
            >

            <label for="request_message">
                What would you like help with?
            </label>

            <textarea
                name="request_message"
                id="request_message"
                rows="5"
                maxlength="2000"
                placeholder="Describe the topic or lesson you want to study..."
                required
            ></textarea>

            <button type="submit">
                Submit Session Request
            </button>

        </form>

    </div>

</div>

</body>
</html>
