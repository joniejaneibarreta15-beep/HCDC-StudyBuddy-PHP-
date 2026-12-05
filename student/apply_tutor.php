
<?php

require_once "../includes/auth.php";

requireStudent();

require_once "../config/database.php";

// Available subjects with prepared qualifying tests
$subjects = [
    "Java Programming"
];

$errors = [];
$selectedCategory = "";

// Handle application submission
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // Get submitted values safely
    $categoryInput = $_POST['category'] ?? '';
    $csrf_token = $_POST['csrf_token'] ?? '';

    $selectedCategory = is_string($categoryInput)
        ? trim($categoryInput)
        : '';

    // Validate CSRF token
    if (
        !is_string($csrf_token) ||
        !verifyCSRFToken($csrf_token)
    ) {
        $errors[] = "Invalid form submission.";
    }

    // Validate selected subject
    if (!in_array($selectedCategory, $subjects, true)) {
        $errors[] = "Please select a valid subject.";
    }

    if (empty($errors)) {

        try {

            // Check whether the student already applied
            // for this subject
            $check = $pdo->prepare("
                SELECT application_id
                FROM tutor_applications
                WHERE user_id = :user_id
                  AND category = :category
                LIMIT 1
            ");

            $check->execute([
                ':user_id' => $_SESSION['user_id'],
                ':category' => $selectedCategory
            ]);

            if ($check->fetch(PDO::FETCH_ASSOC)) {

                $errors[] =
                    "You have already applied for this subject.";

            } else {

                // Create a new tutor application
                $sql = "
                    INSERT INTO tutor_applications
                    (
                        user_id,
                        category,
                        application_status
                    )
                    VALUES
                    (
                        :user_id,
                        :category,
                        'Pending Test'
                    )
                ";

                $stmt = $pdo->prepare($sql);

                $stmt->execute([
                    ':user_id' => $_SESSION['user_id'],
                    ':category' => $selectedCategory
                ]);

                // Get the newly created application ID
                $applicationId = (int) $pdo->lastInsertId();

                // Redirect to the qualifying test
                redirect(
                    "qualifying_test.php?application_id="
                    . $applicationId
                );
            }

        } catch (PDOException $e) {

            error_log(
                "Tutor application error: " . $e->getMessage()
            );

            $errors[] =
                "Unable to submit your application. Please try again.";
        }
    }
}

// Generate CSRF token for the form
$csrf_token = generateCSRFToken();

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <title>Apply as Tutor | StudyBuddy</title>
    <link rel="stylesheet" href="../assets/style.css">
</head>

<body>

<div class="container">

    <h2>Become a StudyBuddy Tutor</h2>

    <p>
        Share your knowledge and help fellow BSIT students
        improve their skills.
    </p>

    <?php if (!empty($errors)): ?>

        <div class="error">

            <?php foreach ($errors as $error): ?>

                <p><?= escapeOutput($error) ?></p>

            <?php endforeach; ?>

        </div>

    <?php endif; ?>

    <form method="POST">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= escapeOutput($csrf_token) ?>"
        >

        <label>Select Subject to Teach</label>

        <select name="category" required>

            <option value="">Choose a subject</option>

            <?php foreach ($subjects as $subject): ?>

                <option
                    value="<?= escapeOutput($subject) ?>"
                    <?= $selectedCategory === $subject ? 'selected' : '' ?>
                >
                    <?= escapeOutput($subject) ?>
                </option>

            <?php endforeach; ?>

        </select>

        <p>
            You must pass the qualifying test before
            your application can be reviewed by an admin.
        </p>

        <button type="submit">
            Apply as Tutor
        </button>

    </form>

    <p>
        <a href="dashboard.php">Back to Dashboard</a>
    </p>

</div>

</body>
</html>
