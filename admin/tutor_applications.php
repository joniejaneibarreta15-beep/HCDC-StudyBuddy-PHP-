
<?php

require_once "../includes/auth.php";

requireAdmin();

require_once "../config/database.php";

// get all tutor applications with user and qualifying test info
$applications = [];
$databaseError = false;

try {

    $sql = "
        SELECT
            ta.application_id,
            ta.user_id,
            ta.category,
            ta.application_status,
            ta.applied_at,
            ta.reviewed_at,

            u.full_name,
            u.student_id,
            u.email,
            u.year_level,

            qt.score,
            qt.passing_score,
            qt.result,
            qt.date_taken

        FROM tutor_applications ta

        INNER JOIN users u
            ON ta.user_id = u.user_id

        LEFT JOIN qualifying_tests qt
            ON ta.application_id = qt.application_id

        ORDER BY
            CASE
                WHEN ta.application_status = 'Awaiting Review'
                THEN 0
                ELSE 1
            END,
            ta.applied_at DESC
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute();

    $applications = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    error_log(
        "Tutor applications loading error: " . $e->getMessage()
    );

    $databaseError = true;
}

// success and error messages
$messages = [
    'approved' => 'Application successfully approved.',
    'rejected' => 'Application successfully rejected.',
    'invalid' => 'Invalid application or review request.',
    'not_pending' => 'This application is no longer awaiting review.',
    'invalid_test' => 'Only applicants who passed the qualifying test can be reviewed.',
    'csrf' => 'Invalid security token. Please try again.',
    'error' => 'Something went wrong. Please try again.'
];

$messageKey = $_GET['message'] ?? '';

if (!is_string($messageKey)) {
    $messageKey = '';
}

$message = $messages[$messageKey] ?? '';

// csrf token for form submission
$csrf_token = generateCSRFToken();

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Tutor Applications | Admin</title>

    <link rel="stylesheet" href="../assets/style.css">

</head>

<body>

<div class="container">

    <h1>Tutor Applications</h1>

    <p>
        Review and manage student tutor applications.
    </p>

    <p>
        <a href="dashboard.php">Back to Dashboard</a>
    </p>

    <!-- Display success or error message -->

    <?php if ($message !== ''): ?>

        <div class="message">
            <?= escapeOutput($message) ?>
        </div>

    <?php endif; ?>

    <!-- Database error message -->

    <?php if ($databaseError): ?>

        <div class="error">

            <p>
                Unable to load tutor applications.
                Please try again later.
            </p>

        </div>

    <?php elseif (empty($applications)): ?>

        <p>No tutor applications found.</p>

    <?php else: ?>

        <!-- Display each application -->

        <?php foreach ($applications as $application): ?>

            <div class="application-card">

                <h3>
                    <?= escapeOutput($application['full_name']) ?>
                </h3>

                <p>
                    <strong>Student ID:</strong>
                    <?= escapeOutput($application['student_id']) ?>
                </p>

                <p>
                    <strong>Email:</strong>
                    <?= escapeOutput($application['email']) ?>
                </p>

                <p>
                    <strong>Year Level:</strong>
                    <?= escapeOutput($application['year_level']) ?>
                </p>

                <p>
                    <strong>Applied Subject:</strong>
                    <?= escapeOutput($application['category']) ?>
                </p>

                <p>
                    <strong>Application Date:</strong>
                    <?= escapeOutput($application['applied_at']) ?>
                </p>

                <hr>

                <h4>Qualifying Test Results</h4>

                <?php if ($application['result'] !== null): ?>

                    <p>
                        <strong>Score:</strong>

                        <?= escapeOutput($application['score']) ?>

                        /

                        <?= escapeOutput($application['passing_score']) ?>
                    </p>

                    <p>
                        <strong>Result:</strong>

                        <?= escapeOutput($application['result']) ?>
                    </p>

                    <?php if ($application['date_taken'] !== null): ?>

                        <p>
                            <strong>Date Taken:</strong>

                            <?= escapeOutput($application['date_taken']) ?>
                        </p>

                    <?php endif; ?>

                <?php else: ?>

                    <p>No qualifying test record found.</p>

                <?php endif; ?>

                <hr>

                <h4>Application Status</h4>

                <p>
                    <strong>
                        <?= escapeOutput($application['application_status']) ?>
                    </strong>
                </p>

                <!-- Display review form if application is awaiting review and test passed -->

                <?php if (
                    $application['application_status'] === 'Awaiting Review'
                    && $application['result'] === 'Passed'
                ): ?>

                    <form
                        action="review_tutor_application.php"
                        method="POST"
                    >

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= escapeOutput($csrf_token) ?>"
                        >

                        <input
                            type="hidden"
                            name="application_id"
                            value="<?= escapeOutput($application['application_id']) ?>"
                        >

                        <button
                            type="submit"
                            name="action"
                            value="approve"
                            onclick="return confirm('Are you sure you want to approve this applicant?');"
                        >
                            Approve
                        </button>

                        <button
                            type="submit"
                            name="action"
                            value="reject"
                            onclick="return confirm('Are you sure you want to reject this applicant?');"
                        >
                            Reject
                        </button>

                    </form>

                <?php elseif (
                    $application['application_status'] === 'Approved'
                ): ?>

                    <p class="success-text">
                        This applicant has been approved.
                    </p>

                <?php elseif (
                    $application['application_status'] === 'Rejected'
                ): ?>

                    <p class="error-text">
                        This application was rejected.
                    </p>

                <?php elseif (
                    $application['application_status'] === 'Pending Test'
                ): ?>

                    <p>
                        Waiting for the student to take the qualifying test.
                    </p>

                <?php elseif (
                    $application['application_status'] === 'Test Failed'
                ): ?>

                    <p class="error-text">
                        The student did not pass the qualifying test.
                    </p>

                <?php endif; ?>

                <!-- review date -->

                <?php if ($application['reviewed_at'] !== null): ?>

                    <p>
                        <strong>Reviewed At:</strong>

                        <?= escapeOutput($application['reviewed_at']) ?>
                    </p>

                <?php endif; ?>

            </div>

        <?php endforeach; ?>

    <?php endif; ?>

</div>

</body>
</html>
