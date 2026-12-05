
<?php

require_once "../includes/auth.php";

requireStudent();

require_once "../config/database.php";

// get all applications for the logged-in student
$applications = [];
$databaseError = false;

try {

    $sql = "
        SELECT
            ta.application_id,
            ta.category,
            ta.application_status,
            ta.applied_at,
            qt.score,
            qt.passing_score,
            qt.result,
            qt.date_taken

        FROM tutor_applications AS ta

        LEFT JOIN qualifying_tests AS qt
            ON ta.application_id = qt.application_id

        WHERE ta.user_id = :user_id

        ORDER BY ta.applied_at DESC
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        ':user_id' => $_SESSION['user_id']
    ]);

    $applications = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    error_log("My applications error: " . $e->getMessage());

    $databaseError = true;
}

// application status descriptions for display
$statusDescriptions = [
    'Pending Test' =>
        'You still need to take the qualifying test.',

    'Awaiting Review' =>
        'You passed the qualifying test. Your application is waiting for admin review.',

    'Test Failed' =>
        'You did not reach the required passing score.',

    'Approved' =>
        'Your application was approved. You can now manage your tutoring skills.',

    'Rejected' =>
        'Your application was not approved by the administrator.'
];

// validate and retrieve test result from session if available
$testResult = $_SESSION['test_result'] ?? null;

if (
    !is_array($testResult) ||
    !isset(
        $testResult['result'],
        $testResult['score'],
        $testResult['category']
    ) ||
    !is_string($testResult['result']) ||
    !is_numeric($testResult['score']) ||
    !is_string($testResult['category']) ||
    !in_array($testResult['result'], ['Passed', 'Failed'], true)
) {
    $testResult = null;
}

// check if the student can apply for another subject

// Currently, only Java Programming is available.
// Add another subject to this list when its test is ready.
$availableSubjects = [
    "Java Programming"
];

$appliedSubjects = array_column($applications, 'category');

$canApplyAnotherSubject = false;

foreach ($availableSubjects as $subject) {

    if (!in_array($subject, $appliedSubjects, true)) {
        $canApplyAnotherSubject = true;
        break;
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <title>My Applications | StudyBuddy</title>
    <link rel="stylesheet" href="../assets/style.css">
</head>

<body>

<div class="container">

    <h2>My Tutor Applications</h2>

    <p>
        View your tutor application status and qualifying test results.
    </p>

    <!-- Display test result message if available -->
    <?php if ($testResult !== null): ?>

        <div class="<?= $testResult['result'] === 'Passed'
            ? 'success' : 'error' ?>">

            <h3>Qualifying Test Result</h3>

            <p>
                Subject:
                <?= escapeOutput($testResult['category']) ?>
            </p>

            <p>
                Score:
                <?= escapeOutput($testResult['score']) ?>/10
            </p>

            <p>
                Result:
                <?= escapeOutput($testResult['result']) ?>
            </p>

            <?php if ($testResult['result'] === 'Passed'): ?>

                <p>
                    Congratulations! Your application is now
                    waiting for admin review.
                </p>

            <?php else: ?>

                <p>
                    Unfortunately, you did not reach the
                    required passing score.
                </p>

            <?php endif; ?>

        </div>

        <?php unset($_SESSION['test_result']); ?>

    <?php endif; ?>

    <!--db error message-->

    <?php if ($databaseError): ?>

        <div class="error">
            <p>
                Unable to load your applications.
                Please try again later.
            </p>
        </div>

    <?php elseif (empty($applications)): ?>

        <p>
            You have not submitted any tutor applications.
        </p>

    <?php else: ?>

        <!-- Display each application in a card format -->

        <?php foreach ($applications as $application): ?>

            <div class="application-card">

                <h3>
                    <?= escapeOutput($application['category']) ?>
                </h3>

                <p>
                    Application ID:
                    <?= escapeOutput($application['application_id']) ?>
                </p>

                <p>
                    Applied:
                    <?= escapeOutput($application['applied_at']) ?>
                </p>

                <hr>

                <h4>Qualifying Test</h4>

                <p>
                    Test Score:

                    <?php if ($application['score'] !== null): ?>

                        <?= escapeOutput($application['score']) ?>/<?= escapeOutput($application['passing_score']) ?>

                    <?php else: ?>

                        Not yet taken

                    <?php endif; ?>

                </p>

                <p>
                    Test Result:

                    <?= escapeOutput(
                        $application['result'] ?? 'Not yet taken'
                    ) ?>

                </p>

                <?php if ($application['date_taken'] !== null): ?>

                    <p>
                        Date Taken:
                        <?= escapeOutput($application['date_taken']) ?>
                    </p>

                <?php endif; ?>

                <hr>

                <h4>Application Status</h4>

                <p>
                    <strong>
                        <?= escapeOutput(
                            $application['application_status']
                        ) ?>
                    </strong>
                </p>

                <p>
                    <?= escapeOutput(
                        $statusDescriptions[
                            $application['application_status']
                        ] ?? 'Please contact the administrator for more information.'
                    ) ?>
                </p>

            </div>

        <?php endforeach; ?>

    <?php endif; ?>

    <!--navigation-->

    <?php if ($canApplyAnotherSubject && !$databaseError): ?>

        <p>
            <a href="apply_tutor.php">
                Apply for Another Subject
            </a>
        </p>

    <?php endif; ?>

    <p>
        <a href="dashboard.php">Back to Dashboard</a>
    </p>

</div>

</body>
</html>
