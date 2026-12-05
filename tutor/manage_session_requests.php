
<?php

require_once "../includes/auth.php";

requireStudent();

require_once "../config/database.php";

$tutorId = $_SESSION['user_id'];


// Handle Accept or Reject
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (!is_string($token) || !verifyCSRFToken($token)) {
        redirect("manage_session_requests.php?message=csrf");
    }

    $sessionId = filter_input(
        INPUT_POST,
        'session_id',
        FILTER_VALIDATE_INT
    );

    $action = isset($_POST['action']) && is_string($_POST['action'])
    ? $_POST['action']
    : '';

    if (
        !$sessionId ||
        !in_array($action, ['accept', 'reject'], true)
    ) {
        redirect("manage_session_requests.php?message=invalid");
    }

    $newStatus = ($action === 'accept')
        ? 'Accepted'
        : 'Rejected';

    try {

        $pdo->beginTransaction();

        // Lock tutor's user record so simultaneous acceptances
        // by this tutor are checked one at a time.
        $lockSql = "
            SELECT user_id
            FROM users
            WHERE user_id = ?
            FOR UPDATE
        ";

        $lockStmt = $pdo->prepare($lockSql);
        $lockStmt->execute([$tutorId]);

        // Retrieve the request and verify ownership
        $requestSql = "
            SELECT
                se.session_id,
                se.session_date,
                se.start_time,
                se.end_time,
                se.session_status
            FROM sessions se
            INNER JOIN skills s
                ON se.skill_id = s.skill_id
            INNER JOIN tutor_applications ta
                ON s.application_id = ta.application_id
            WHERE se.session_id = ?
              AND ta.user_id = ?
              AND ta.application_status = 'Approved'
            FOR UPDATE
        ";

        $requestStmt = $pdo->prepare($requestSql);

        $requestStmt->execute([
            $sessionId,
            $tutorId
        ]);

        $request = $requestStmt->fetch(PDO::FETCH_ASSOC);

        if (!$request) {

            $pdo->rollBack();

            redirect("manage_session_requests.php?message=unauthorized");
        }

        if ($request['session_status'] !== 'Pending') {

            $pdo->rollBack();

            redirect("manage_session_requests.php?message=not_pending");
        }


        // Check schedule conflicts before accepting
        if ($action === 'accept') {

            $conflictSql = "
                SELECT se.session_id
                FROM sessions se
                INNER JOIN skills s
                    ON se.skill_id = s.skill_id
                INNER JOIN tutor_applications ta
                    ON s.application_id = ta.application_id
                WHERE ta.user_id = ?
                  AND ta.application_status = 'Approved'
                  AND se.session_status = 'Accepted'
                  AND se.session_date = ?
                  AND se.start_time < ?
                  AND se.end_time > ?
                LIMIT 1
            ";

            $conflictStmt = $pdo->prepare($conflictSql);

            $conflictStmt->execute([
                $tutorId,
                $request['session_date'],
                $request['end_time'],
                $request['start_time']
            ]);

            if ($conflictStmt->fetch()) {

                $pdo->rollBack();

                redirect("manage_session_requests.php?message=conflict");
            }
        }


        // Update the request status
        // Update the request status while verifying tutor ownership
        $updateSql = "
            UPDATE sessions se
            INNER JOIN skills s
                ON se.skill_id = s.skill_id
            INNER JOIN tutor_applications ta
                ON s.application_id = ta.application_id
            SET se.session_status = ?
            WHERE se.session_id = ?
            AND ta.user_id = ?
            AND ta.application_status = 'Approved'
            AND se.session_status = 'Pending'
        ";

        $updateStmt = $pdo->prepare($updateSql);

        $updateStmt->execute([
            $newStatus,
            $sessionId,
            $tutorId
        ]);

        if ($updateStmt->rowCount() !== 1) {

            $pdo->rollBack();

            redirect("manage_session_requests.php?message=not_pending");
        }

        $updateStmt = $pdo->prepare($updateSql);

        $updateStmt->execute([
            $newStatus,
            $sessionId
        ]);

        $pdo->commit();

        redirect(
            "manage_session_requests.php?message=" .
            ($action === 'accept' ? 'accepted' : 'rejected')
        );

    } catch (PDOException $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        error_log("Session review error: " . $e->getMessage());

        redirect("manage_session_requests.php?message=error");
    }
}


// Get requests for this tutor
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
        u.full_name AS student_name,
        u.student_id
    FROM sessions se
    INNER JOIN skills s
        ON se.skill_id = s.skill_id
    INNER JOIN tutor_applications ta
        ON s.application_id = ta.application_id
    INNER JOIN users u
        ON se.student_id = u.user_id
    WHERE ta.user_id = ?
      AND ta.application_status = 'Approved'
    ORDER BY
        CASE
            WHEN se.session_status = 'Pending' THEN 0
            ELSE 1
        END,
        se.session_date ASC,
        se.start_time ASC
";

$stmt = $pdo->prepare($sql);
$stmt->execute([$tutorId]);

$requests = $stmt->fetchAll(PDO::FETCH_ASSOC);


// Messages
$messages = [
    'accepted' => 'Session request successfully accepted.',
    'rejected' => 'Session request rejected.',
    'csrf' => 'Invalid security token.',
    'invalid' => 'Invalid request.',
    'unauthorized' => 'You are not authorized to manage this request.',
    'not_pending' => 'This request has already been processed.',
    'conflict' => 'You already have an accepted session during this time.',
    'error' => 'Something went wrong. Please try again.'
];

$messageKey = isset($_GET['message']) && is_string($_GET['message'])
    ? $_GET['message']
    : '';

$message = $messages[$messageKey] ?? '';

$csrfToken = generateCSRFToken();

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Manage Session Requests</title>

    <link rel="stylesheet" href="../assets/style.css">
</head>

<body>

<div class="container">

    <h1>Manage Session Requests</h1>

    <p>Review tutoring requests from other students.</p>

    <?php if ($message !== ''): ?>

        <div class="message">
            <?= escapeOutput($message); ?>
        </div>

    <?php endif; ?>


    <?php if (count($requests) > 0): ?>

        <?php foreach ($requests as $request): ?>

            <div class="session-card">

                <h3><?= escapeOutput($request['title']); ?></h3>

                <p>
                    <strong>Subject:</strong>
                    <?= escapeOutput($request['category']); ?>
                </p>

                <p>
                    <strong>Student:</strong>
                    <?= escapeOutput($request['student_name']); ?>
                </p>

                <p>
                    <strong>Student ID:</strong>
                    <?= escapeOutput($request['student_id']); ?>
                </p>

                <p>
                    <strong>Date:</strong>
                    <?= escapeOutput($request['session_date']); ?>
                </p>

                <p>
                    <strong>Time:</strong>
                    <?= escapeOutput($request['start_time']); ?>
                    -
                    <?= escapeOutput($request['end_time']); ?>
                </p>

                <p>
                    <strong>Topic:</strong>
                    <?= nl2br(escapeOutput($request['request_message'])); ?>
                </p>

                <p>
                    <strong>Status:</strong>
                    <?= escapeOutput($request['session_status']); ?>
                </p>


                <?php if ($request['session_status'] === 'Pending'): ?>

                    <form
                        method="POST"
                        action="manage_session_requests.php"
                    >

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= escapeOutput($csrfToken); ?>"
                        >

                        <input
                            type="hidden"
                            name="session_id"
                            value="<?= escapeOutput($request['session_id']); ?>"
                        >

                        <button
                            type="submit"
                            name="action"
                            value="accept"
                        >
                            Accept Request
                        </button>

                        <button
                            type="submit"
                            name="action"
                            value="reject"
                        >
                            Reject Request
                        </button>

                    </form>

                <?php endif; ?>

            </div>

        <?php endforeach; ?>

    <?php else: ?>

        <p>You do not have any tutoring session requests yet.</p>

    <?php endif; ?>

</div>

</body>
</html>
