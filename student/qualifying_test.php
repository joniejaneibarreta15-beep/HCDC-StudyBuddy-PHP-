
<?php

require_once "../includes/auth.php";

requireStudent();

require_once "../config/database.php";

// get application ID from GET parameter
$application_id = filter_input(
    INPUT_GET,
    'application_id',
    FILTER_VALIDATE_INT
);

if (!$application_id || $application_id < 1) {
    exit("Invalid application.");
}

// find the application and check if it belongs to the logged-in student
try {

    $stmt = $pdo->prepare("
        SELECT application_id, user_id, category, application_status
        FROM tutor_applications
        WHERE application_id = :application_id
          AND user_id = :user_id
        LIMIT 1
    ");

    $stmt->execute([
        ':application_id' => $application_id,
        ':user_id' => $_SESSION['user_id']
    ]);

    $application = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$application) {
        http_response_code(404);
        exit("Application not found.");
    }

    // check application status
    if ($application['application_status'] !== 'Pending Test') {
        exit("This application is not available for testing.");
    }

    // check existing test result for this application
    $check = $pdo->prepare("
        SELECT test_id
        FROM qualifying_tests
        WHERE application_id = :application_id
        LIMIT 1
    ");

    $check->execute([
        ':application_id' => $application_id
    ]);

    if ($check->fetch()) {
        exit("You have already taken this test.");
    }

} catch (PDOException $e) {

    error_log("Qualifying test loading error: " . $e->getMessage());

    exit("Unable to load the qualifying test. Please try again.");
}

// question bank for each subject category
$questionBank = [

    "Java Programming" => [

        1 => [
            "question" => "Which keyword is used to create a class in Java?",
            "options" => [
                "A" => "function",
                "B" => "class",
                "C" => "define",
                "D" => "object"
            ],
            "answer" => "B"
        ],

        2 => [
            "question" => "Which method is the entry point of a Java program?",
            "options" => [
                "A" => "start()",
                "B" => "run()",
                "C" => "main()",
                "D" => "execute()"
            ],
            "answer" => "C"
        ],

        3 => [
            "question" => "Which data type stores whole numbers in Java?",
            "options" => [
                "A" => "int",
                "B" => "String",
                "C" => "boolean",
                "D" => "char"
            ],
            "answer" => "A"
        ],

        4 => [
            "question" => "Which symbol is used to end a Java statement?",
            "options" => [
                "A" => ":",
                "B" => ".",
                "C" => ",",
                "D" => ";"
            ],
            "answer" => "D"
        ],

        5 => [
            "question" => "Which keyword is used to inherit a class in Java?",
            "options" => [
                "A" => "implements",
                "B" => "extends",
                "C" => "inherits",
                "D" => "super"
            ],
            "answer" => "B"
        ],

        6 => [
            "question" => "Which data type stores true or false values?",
            "options" => [
                "A" => "int",
                "B" => "double",
                "C" => "boolean",
                "D" => "String"
            ],
            "answer" => "C"
        ],

        7 => [
            "question" => "Which operator checks equality between two values?",
            "options" => [
                "A" => "==",
                "B" => "=",
                "C" => "!=",
                "D" => "+"
            ],
            "answer" => "A"
        ],

        8 => [
            "question" => "Which loop executes while a condition is true?",
            "options" => [
                "A" => "switch",
                "B" => "if",
                "C" => "class",
                "D" => "while"
            ],
            "answer" => "D"
        ],

        9 => [
            "question" => "Which keyword creates an object in Java?",
            "options" => [
                "A" => "this",
                "B" => "new",
                "C" => "void",
                "D" => "static"
            ],
            "answer" => "B"
        ],

        10 => [
            "question" => "Which access modifier allows access from any class?",
            "options" => [
                "A" => "private",
                "B" => "protected",
                "C" => "public",
                "D" => "default"
            ],
            "answer" => "C"
        ]

    ]

];

// check category and load questions
$category = $application['category'];

if (!isset($questionBank[$category])) {
    exit("The qualifying test for this subject is not available yet.");
}

$questions = $questionBank[$category];

$errors = [];
$submittedAnswers = [];

// process form submission
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $csrf_token = $_POST['csrf_token'] ?? '';

    // Validate CSRF token
    if (
        !is_string($csrf_token) ||
        !verifyCSRFToken($csrf_token)
    ) {
        $errors[] = "Invalid form submission.";
    }

    // Get submitted answers
    $answers = $_POST['answers'] ?? [];

    if (!is_array($answers)) {
        $errors[] = "Invalid test answers.";
        $answers = [];
    }

    // Keep only the answer array for safe form redisplay
    $submittedAnswers = $answers;

    // Require exactly 10 answers
    if (count($answers) !== count($questions)) {
        $errors[] = "Please answer all 10 questions.";
    }

    // Validate every answer
    foreach ($questions as $number => $question) {

        $selected = $answers[$number] ?? '';

        if (
            !is_string($selected) ||
            !array_key_exists($selected, $question['options'])
        ) {
            $errors[] =
                "Please provide a valid answer for question $number.";
        }
    }

    // calculate score and determine result if no errors
    if (empty($errors)) {

        $score = 0;

        foreach ($questions as $number => $question) {

            if ($answers[$number] === $question['answer']) {
                $score++;
            }
        }

        $passing_score = 7;

        $result = ($score >= $passing_score)
            ? 'Passed'
            : 'Failed';

        $application_status = ($result === 'Passed')
            ? 'Awaiting Review'
            : 'Test Failed';

        // save results to database
        try {

            $pdo->beginTransaction();

            // Lock the application to prevent duplicate submissions
            $lock = $pdo->prepare("
                SELECT application_status
                FROM tutor_applications
                WHERE application_id = :id
                  AND user_id = :user_id
                FOR UPDATE
            ");

            $lock->execute([
                ':id' => $application_id,
                ':user_id' => $_SESSION['user_id']
            ]);

            $current_application = $lock->fetch(PDO::FETCH_ASSOC);

            if (
                !$current_application ||
                $current_application['application_status'] !== 'Pending Test'
            ) {
                throw new Exception(
                    "This application has already been processed."
                );
            }

            // Check again for an existing test
            $existing = $pdo->prepare("
                SELECT test_id
                FROM qualifying_tests
                WHERE application_id = :id
                LIMIT 1
            ");

            $existing->execute([
                ':id' => $application_id
            ]);

            if ($existing->fetch()) {
                throw new Exception(
                    "You have already taken this test."
                );
            }

            // Insert test result
            $insert = $pdo->prepare("
                INSERT INTO qualifying_tests
                (
                    application_id,
                    score,
                    passing_score,
                    result
                )
                VALUES
                (
                    :application_id,
                    :score,
                    :passing_score,
                    :result
                )
            ");

            $insert->execute([
                ':application_id' => $application_id,
                ':score' => $score,
                ':passing_score' => $passing_score,
                ':result' => $result
            ]);

            // Update application status
            $update = $pdo->prepare("
                UPDATE tutor_applications
                SET application_status = :status
                WHERE application_id = :application_id
                  AND user_id = :user_id
            ");

            $update->execute([
                ':status' => $application_status,
                ':application_id' => $application_id,
                ':user_id' => $_SESSION['user_id']
            ]);

            if ($update->rowCount() !== 1) {
                throw new Exception(
                    "Unable to update application status."
                );
            }

            $pdo->commit();

            // Store result for display on the next page
            $_SESSION['test_result'] = [
                'score' => $score,
                'result' => $result,
                'category' => $category
            ];

            redirect("my_applications.php");

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log(
                "Qualifying test submission error: " . $e->getMessage()
            );

            $errors[] =
                "Unable to save your test result. Please try again.";
        }
    }
}

// Generate CSRF token
$csrf_token = generateCSRFToken();

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <title>Qualifying Test | StudyBuddy</title>
    <link rel="stylesheet" href="../assets/style.css">
</head>

<body>

<div class="container">

    <h2><?= escapeOutput($category) ?> Qualifying Test</h2>

    <p>
        Answer all 10 multiple-choice questions.
        You need at least 7 correct answers to pass.
    </p>

    <p><strong>Passing Score: 7/10 (70%)</strong></p>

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

        <?php foreach ($questions as $number => $question): ?>

            <div class="question">

                <h3>
                    <?= $number ?>.
                    <?= escapeOutput($question['question']) ?>
                </h3>

                <?php foreach ($question['options'] as $letter => $option): ?>

                    <label class="option">

                        <input
                            type="radio"
                            name="answers[<?= $number ?>]"
                            value="<?= escapeOutput($letter) ?>"
                            <?= (
                                isset($submittedAnswers[$number]) &&
                                is_string($submittedAnswers[$number]) &&
                                $submittedAnswers[$number] === $letter
                            ) ? 'checked' : '' ?>
                            required
                        >

                        <?= escapeOutput($letter . '. ' . $option) ?>

                    </label>

                <?php endforeach; ?>

            </div>

        <?php endforeach; ?>

        <button type="submit">
            Submit Qualifying Test
        </button>

    </form>

</div>

</body>
</html>
