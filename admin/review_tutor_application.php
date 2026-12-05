
<?php

require_once "../includes/auth.php";

requireAdmin();

require_once "../config/database.php";

//allow only POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect("tutor_applications.php");
}

//verify CSRF token
$token = $_POST['csrf_token'] ?? '';

if (
    !is_string($token) ||
    !verifyCSRFToken($token)
) {
    redirect("tutor_applications.php?message=csrf");
}

//get and validate application ID and action
$applicationId = filter_input(
    INPUT_POST,
    'application_id',
    FILTER_VALIDATE_INT
);

$actionInput = $_POST['action'] ?? '';

$action = is_string($actionInput)
    ? $actionInput
    : '';

// Validate application ID and action
if (
    !$applicationId ||
    $applicationId <= 0 ||
    !in_array($action, ['approve', 'reject'], true)
) {
    redirect("tutor_applications.php?message=invalid");
}

// Convert action into application status
$newStatus = ($action === 'approve')
    ? 'Approved'
    : 'Rejected';

try {

    //start transaction
    $pdo->beginTransaction();

    // Lock application and check qualifying test result
    $sql = "
        SELECT
            ta.application_status,
            qt.result

        FROM tutor_applications ta

        LEFT JOIN qualifying_tests qt
            ON ta.application_id = qt.application_id

        WHERE ta.application_id = ?

        FOR UPDATE
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        $applicationId
    ]);

    $application = $stmt->fetch(PDO::FETCH_ASSOC);

    //check if application exists
    if (!$application) {

        $pdo->rollBack();

        redirect("tutor_applications.php?message=invalid");
    }

    //check if application is still awaiting review
    if (
        $application['application_status'] !== 'Awaiting Review'
    ) {

        $pdo->rollBack();

        redirect("tutor_applications.php?message=not_pending");
    }

    //check if qualifying test result is 'Passed'
    if ($application['result'] !== 'Passed') {

        $pdo->rollBack();

        redirect("tutor_applications.php?message=invalid_test");
    }

    //update application status
    $updateSql = "
        UPDATE tutor_applications

        SET
            application_status = ?,
            reviewed_at = NOW(),
            reviewed_by = ?

        WHERE application_id = ?
          AND application_status = 'Awaiting Review'
    ";

    $updateStmt = $pdo->prepare($updateSql);

    $updateStmt->execute([
        $newStatus,
        $_SESSION['user_id'],
        $applicationId
    ]);

    // Confirm that the application was updated
    if ($updateStmt->rowCount() !== 1) {

        throw new Exception(
            "Application review update failed."
        );
    }

    //commit transac
    $pdo->commit();

    // redirect with appropriate message based on action
    if ($action === 'approve') {

        redirect("tutor_applications.php?message=approved");

    } else {

        redirect("tutor_applications.php?message=rejected");

    }

} catch (Throwable $e) {

    // Roll back if an error occurs
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log(
        "Tutor application review error: " . $e->getMessage()
    );

    redirect("tutor_applications.php?message=error");
}
