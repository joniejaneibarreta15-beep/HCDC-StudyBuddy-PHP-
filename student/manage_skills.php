
<?php

// Load authentication, session, and helper functions
require_once "../includes/auth.php";

// Only students can access this page
requireStudent();

// Load database connection
require_once "../config/database.php";

$userId = $_SESSION['user_id'];

try {

    // Get all approved tutor applications of the logged-in student
    $approvedSql = "
        SELECT application_id, category
        FROM tutor_applications
        WHERE user_id = ?
          AND application_status = 'Approved'
        ORDER BY category ASC
    ";

    $approvedStmt = $pdo->prepare($approvedSql);
    $approvedStmt->execute([$userId]);

    $approvedApplications = $approvedStmt->fetchAll(PDO::FETCH_ASSOC);


    // Handle Add, Update, and Delete
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {

        // Verify CSRF token
        $token = $_POST['csrf_token'] ?? '';

        if (!verifyCSRFToken($token)) {
            redirect("manage_skills.php?message=csrf");
        }

        $action = $_POST['action'] ?? '';

        // ADD SKILL
        if ($action === 'add') {

            $applicationId = filter_input(
                INPUT_POST,
                'application_id',
                FILTER_VALIDATE_INT
            );

            $title = trim($_POST['title'] ?? '');
            $description = trim($_POST['description'] ?? '');
            $availability = trim($_POST['availability_schedule'] ?? '');
            $studyMaterial = trim($_POST['study_material'] ?? '');

            // Validate required fields and maximum lengths
            if (
                !$applicationId ||
                $title === '' ||
                $description === '' ||
                $availability === ''
            ) {
                redirect("manage_skills.php?message=required");
            }

            if (
                strlen($title) > 150 ||
                strlen($availability) > 255
            ) {
                redirect("manage_skills.php?message=invalid");
            }

            // Verify that the application belongs to this student
            // and has been approved
            $checkSql = "
                SELECT application_id
                FROM tutor_applications
                WHERE application_id = ?
                  AND user_id = ?
                  AND application_status = 'Approved'
                LIMIT 1
            ";

            $checkStmt = $pdo->prepare($checkSql);
            $checkStmt->execute([$applicationId, $userId]);

            if (!$checkStmt->fetch()) {
                redirect("manage_skills.php?message=unauthorized");
            }

            // Insert new skill
            $insertSql = "
                INSERT INTO skills (
                    application_id,
                    title,
                    description,
                    availability_schedule,
                    study_material
                )
                VALUES (?, ?, ?, ?, ?)
            ";

            $insertStmt = $pdo->prepare($insertSql);

            $insertStmt->execute([
                $applicationId,
                $title,
                $description,
                $availability,
                $studyMaterial !== '' ? $studyMaterial : null
            ]);

            redirect("manage_skills.php?message=added");
        }

        // UPDATE SKILL
        elseif ($action === 'update') {

            $skillId = filter_input(
                INPUT_POST,
                'skill_id',
                FILTER_VALIDATE_INT
            );

            $title = trim($_POST['title'] ?? '');
            $description = trim($_POST['description'] ?? '');
            $availability = trim($_POST['availability_schedule'] ?? '');
            $studyMaterial = trim($_POST['study_material'] ?? '');

            if (
                !$skillId ||
                $title === '' ||
                $description === '' ||
                $availability === ''
            ) {
                redirect("manage_skills.php?message=required");
            }

            if (
                strlen($title) > 150 ||
                strlen($availability) > 255
            ) {
                redirect("manage_skills.php?message=invalid");
            }

            // Update only if the skill belongs to this student
            // and its tutor application is still approved
            $updateSql = "
                UPDATE skills AS s
                SET
                    title = ?,
                    description = ?,
                    availability_schedule = ?,
                    study_material = ?
                WHERE s.skill_id = ?
                  AND EXISTS (
                      SELECT 1
                      FROM tutor_applications ta
                      WHERE ta.application_id = s.application_id
                        AND ta.user_id = ?
                        AND ta.application_status = 'Approved'
                  )
            ";

            $updateStmt = $pdo->prepare($updateSql);

            $updateStmt->execute([
                $title,
                $description,
                $availability,
                $studyMaterial !== '' ? $studyMaterial : null,
                $skillId,
                $userId
            ]);

            if ($updateStmt->rowCount() === 0) {

                // Check whether the skill is still accessible
                $checkSql = "
                    SELECT s.skill_id
                    FROM skills s
                    INNER JOIN tutor_applications ta
                        ON s.application_id = ta.application_id
                    WHERE s.skill_id = ?
                      AND ta.user_id = ?
                      AND ta.application_status = 'Approved'
                ";

                $checkStmt = $pdo->prepare($checkSql);
                $checkStmt->execute([$skillId, $userId]);

                if (!$checkStmt->fetch()) {
                    redirect("manage_skills.php?message=unauthorized");
                }
            }

            redirect("manage_skills.php?message=updated");
        }

        // DELETE SKILL
        elseif ($action === 'delete') {

            $skillId = filter_input(
                INPUT_POST,
                'skill_id',
                FILTER_VALIDATE_INT
            );

            if (!$skillId) {
                redirect("manage_skills.php?message=invalid");
            }

            // Delete only if the skill belongs to this student
            // and the tutor application is still approved
            $deleteSql = "
                DELETE s
                FROM skills s
                INNER JOIN tutor_applications ta
                    ON s.application_id = ta.application_id
                WHERE s.skill_id = ?
                  AND ta.user_id = ?
                  AND ta.application_status = 'Approved'
            ";

            $deleteStmt = $pdo->prepare($deleteSql);
            $deleteStmt->execute([$skillId, $userId]);

            if ($deleteStmt->rowCount() === 0) {
                redirect("manage_skills.php?message=unauthorized");
            }

            redirect("manage_skills.php?message=deleted");
        }

        else {
            redirect("manage_skills.php?message=invalid");
        }
    }


    // Get the skill being edited, if any
    $editSkill = null;

    if (isset($_GET['edit'])) {

        $editId = filter_input(
            INPUT_GET,
            'edit',
            FILTER_VALIDATE_INT
        );

        if (!$editId) {
            redirect("manage_skills.php?message=invalid");
        }

        $editSql = "
            SELECT
                s.skill_id,
                s.application_id,
                s.title,
                s.description,
                s.availability_schedule,
                s.study_material,
                ta.category
            FROM skills s
            INNER JOIN tutor_applications ta
                ON s.application_id = ta.application_id
            WHERE s.skill_id = ?
              AND ta.user_id = ?
              AND ta.application_status = 'Approved'
            LIMIT 1
        ";

        $editStmt = $pdo->prepare($editSql);
        $editStmt->execute([$editId, $userId]);

        $editSkill = $editStmt->fetch(PDO::FETCH_ASSOC);

        if (!$editSkill) {
            redirect("manage_skills.php?message=unauthorized");
        }
    }


    // Get all skills belonging to the logged-in approved tutor
    $skillsSql = "
        SELECT
            s.skill_id,
            s.title,
            s.description,
            s.availability_schedule,
            s.study_material,
            s.created_at,
            ta.category
        FROM skills s
        INNER JOIN tutor_applications ta
            ON s.application_id = ta.application_id
        WHERE ta.user_id = ?
          AND ta.application_status = 'Approved'
        ORDER BY s.created_at DESC
    ";

    $skillsStmt = $pdo->prepare($skillsSql);
    $skillsStmt->execute([$userId]);

    $skills = $skillsStmt->fetchAll(PDO::FETCH_ASSOC);


} catch (PDOException $e) {

    error_log("Tutor skill management error: " . $e->getMessage());

    redirect("manage_skills.php?message=error");
}


// Display messages
$messages = [
    'added' => 'Skill successfully added.',
    'updated' => 'Skill successfully updated.',
    'deleted' => 'Skill successfully deleted.',
    'required' => 'Please complete all required fields.',
    'unauthorized' => 'You are not authorized to manage this skill.',
    'csrf' => 'Invalid security token. Please try again.',
    'invalid' => 'Invalid request. Please check your information.',
    'error' => 'Something went wrong. Please try again.'
];

$messageKey = $_GET['message'] ?? '';

if (!is_string($messageKey)) {
    $messageKey = '';
}

$message = $messages[$messageKey] ?? '';

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Manage My Skills | HCDC StudyBuddy</title>

    <link rel="stylesheet" href="../assets/style.css">
</head>

<body>

<div class="container">

    <h1>Manage My Skills</h1>

    <p>
        Add and manage the tutoring skills you offer.
    </p>

    <a href="dashboard.php">Back to Dashboard</a>

    <?php if ($message !== ''): ?>

        <div class="message">
            <?= escapeOutput($message); ?>
        </div>

    <?php endif; ?>


    <?php if (count($approvedApplications) > 0): ?>

        <!-- Skill form for adding or editing skills -->

        <div class="skill-form">

            <h2>
                <?= $editSkill ? 'Edit Skill' : 'Add a New Skill'; ?>
            </h2>

            <form method="POST" action="manage_skills.php">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= escapeOutput(generateCSRFToken()); ?>"
                >

                <?php if ($editSkill): ?>

                    <input
                        type="hidden"
                        name="action"
                        value="update"
                    >

                    <input
                        type="hidden"
                        name="skill_id"
                        value="<?= escapeOutput($editSkill['skill_id']); ?>"
                    >

                    <p>
                        <strong>Approved Subject:</strong>
                        <?= escapeOutput($editSkill['category']); ?>
                    </p>

                <?php else: ?>

                    <input
                        type="hidden"
                        name="action"
                        value="add"
                    >

                    <label for="application_id">
                        Select Approved Subject
                    </label>

                    <select
                        name="application_id"
                        id="application_id"
                        required
                    >

                        <option value="">Select a subject</option>

                        <?php foreach ($approvedApplications as $app): ?>

                            <option value="<?= escapeOutput($app['application_id']); ?>">

                                <?= escapeOutput($app['category']); ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                <?php endif; ?>


                <label for="title">
                    Skill Title
                </label>

                <input
                    type="text"
                    name="title"
                    id="title"
                    maxlength="150"
                    placeholder="Example: Basic Java Programming"
                    value="<?= escapeOutput($editSkill['title'] ?? ''); ?>"
                    required
                >


                <label for="description">
                    Description
                </label>

                <textarea
                    name="description"
                    id="description"
                    rows="5"
                    placeholder="Describe what you can teach..."
                    required
                ><?= escapeOutput($editSkill['description'] ?? ''); ?></textarea>


                <label for="availability_schedule">
                    Availability Schedule
                </label>

                <input
                    type="text"
                    name="availability_schedule"
                    id="availability_schedule"
                    maxlength="255"
                    placeholder="Example: Monday to Friday, 1 PM - 5 PM"
                    value="<?= escapeOutput($editSkill['availability_schedule'] ?? ''); ?>"
                    required
                >


                <label for="study_material">
                    Study Material (Optional)
                </label>

                <textarea
                    name="study_material"
                    id="study_material"
                    rows="3"
                    placeholder="Enter a study material link or resource details..."
                ><?= escapeOutput($editSkill['study_material'] ?? ''); ?></textarea>


                <button type="submit">
                    <?= $editSkill ? 'Save Changes' : 'Add Skill'; ?>
                </button>

                <?php if ($editSkill): ?>

                    <a href="manage_skills.php">
                        Cancel
                    </a>

                <?php endif; ?>

            </form>

        </div>

    <?php else: ?>

        <div class="message">
            You do not have an approved tutor application yet.
            Pass the qualifying test and wait for admin approval
            before adding tutoring skills.
        </div>

    <?php endif; ?>

    <!-- Display the list of skills added by the student -->

    <div class="my-skills">

        <h2>My Skill Listings</h2>

        <?php if (count($skills) > 0): ?>

            <?php foreach ($skills as $skill): ?>

                <div class="skill-card">

                    <h3>
                        <?= escapeOutput($skill['title']); ?>
                    </h3>

                    <p>
                        <strong>Subject:</strong>
                        <?= escapeOutput($skill['category']); ?>
                    </p>

                    <p>
                        <strong>Description:</strong>
                        <?= nl2br(escapeOutput($skill['description'])); ?>
                    </p>

                    <p>
                        <strong>Availability:</strong>
                        <?= escapeOutput($skill['availability_schedule']); ?>
                    </p>

                    <?php if (!empty($skill['study_material'])): ?>

                        <p>
                            <strong>Study Material:</strong>
                            <?= nl2br(escapeOutput($skill['study_material'])); ?>
                        </p>

                    <?php endif; ?>

                    <p>
                        <small>
                            Created:
                            <?= escapeOutput($skill['created_at']); ?>
                        </small>
                    </p>

                    <a href="manage_skills.php?edit=<?= escapeOutput($skill['skill_id']); ?>">
                        Edit
                    </a>

                    <form
                        method="POST"
                        action="manage_skills.php"
                        onsubmit="return confirm('Are you sure you want to delete this skill?');"
                    >

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= escapeOutput(generateCSRFToken()); ?>"
                        >

                        <input
                            type="hidden"
                            name="skill_id"
                            value="<?= escapeOutput($skill['skill_id']); ?>"
                        >

                        <input
                            type="hidden"
                            name="action"
                            value="delete"
                        >

                        <button type="submit">
                            Delete
                        </button>

                    </form>

                </div>

            <?php endforeach; ?>

        <?php else: ?>

            <p>You have not added any tutoring skills yet.</p>

        <?php endif; ?>

    </div>

</div>

</body>
</html>
