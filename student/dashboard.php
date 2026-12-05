
<?php

// Load authentication and session protection
require_once "../includes/auth.php";

// Make sure the logged-in user is a student
requireStudent();

// Load database connection
require_once "../config/database.php";

$tutorId = $_SESSION['user_id'];

$errors = [];
$profileMessage = '';

$uploadDirectory = dirname(__DIR__) . '/uploads/profile_pic';

$allowedMimeTypes = [
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/webp' => 'webp'
];

$maxFileSize = 2 * 1024 * 1024; // 2 MB


// Handle profile picture upload
if ($_SERVER['REQUEST_METHOD'] === 'POST' &&
    ($_POST['action'] ?? '') === 'upload_profile') {

    $token = $_POST['csrf_token'] ?? '';

    if (!is_string($token) || !verifyCSRFToken($token)) {

        $errors[] = "Invalid security token. Please try again.";

    } elseif (
        !isset($_FILES['profile_pic']) ||
        !is_array($_FILES['profile_pic'])
    ) {

        $errors[] = "Please select a profile picture.";

    } else {

        $file = $_FILES['profile_pic'];

        if ($file['error'] === UPLOAD_ERR_NO_FILE) {

            $errors[] = "Please select a profile picture.";

        } elseif ($file['error'] !== UPLOAD_ERR_OK) {

            $errors[] = "There was a problem uploading your image.";

        } elseif ($file['size'] > $maxFileSize) {

            $errors[] = "Profile picture must not exceed 2 MB.";

        } elseif (!is_uploaded_file($file['tmp_name'])) {

            $errors[] = "Invalid uploaded file.";

        } else {

            try {

                // Check actual image MIME type
                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mimeType = $finfo->file($file['tmp_name']);

                if (!isset($allowedMimeTypes[$mimeType])) {

                    $errors[] = "Only JPG, PNG, and WEBP images are allowed.";

                } elseif (getimagesize($file['tmp_name']) === false) {

                    $errors[] = "The uploaded file is not a valid image.";

                } else {

                    // Create upload directory if it does not exist
                    if (
                        !is_dir($uploadDirectory) &&
                        !mkdir($uploadDirectory, 0755, true)
                    ) {
                        throw new RuntimeException(
                            "Unable to create upload directory."
                        );
                    }

                    // Generate a unique filename
                    $newFileName = bin2hex(random_bytes(16))
                        . '.' . $allowedMimeTypes[$mimeType];

                    $newFilePath = $uploadDirectory . '/' . $newFileName;

                    // Retrieve the current profile picture
                    $oldPictureStmt = $pdo->prepare("
                        SELECT profile_pic
                        FROM users
                        WHERE user_id = ?
                        LIMIT 1
                    ");

                    $oldPictureStmt->execute([$tutorId]);

                    $oldPicture = $oldPictureStmt->fetchColumn();

                    if ($oldPicture === false) {
                        throw new RuntimeException(
                            "Student account not found."
                        );
                    }

                    // Move uploaded image into the folder
                    if (!move_uploaded_file(
                        $file['tmp_name'],
                        $newFilePath
                    )) {
                        throw new RuntimeException(
                            "Unable to save profile picture."
                        );
                    }

                    try {

                        // Update database with new filename
                        $updateStmt = $pdo->prepare("
                            UPDATE users
                            SET profile_pic = ?
                            WHERE user_id = ?
                        ");

                        $updateStmt->execute([
                            $newFileName,
                            $tutorId
                        ]);

                    } catch (Throwable $e) {

                        // Remove new image if database update fails
                        if (file_exists($newFilePath)) {
                            unlink($newFilePath);
                        }

                        throw $e;
                    }

                    // Delete previous uploaded profile picture
                    if (
                        is_string($oldPicture) &&
                        $oldPicture !== '' &&
                        basename($oldPicture) === $oldPicture
                    ) {

                        $oldFilePath = $uploadDirectory . '/' . $oldPicture;

                        if (
                            is_file($oldFilePath) &&
                            realpath($oldFilePath) !== realpath($newFilePath)
                        ) {
                            unlink($oldFilePath);
                        }
                    }

                    // Redirect after successful upload
                    redirect("dashboard.php?message=profile_updated");

                }

            } catch (Throwable $e) {

                error_log("Profile picture upload error: " . $e->getMessage());

                $errors[] = "Unable to update your profile picture. Please try again.";

            }

        }

    }

}


// Display success message
if (
    isset($_GET['message']) &&
    is_string($_GET['message']) &&
    $_GET['message'] === 'profile_updated'
) {
    $profileMessage = "Profile picture updated successfully!";
}


// Get logged-in student's profile information
$stmt = $pdo->prepare("
    SELECT full_name, profile_pic
    FROM users
    WHERE user_id = ?
    LIMIT 1
");

$stmt->execute([$tutorId]);

$student = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {
    redirect("../auth/logout.php");
}


// Check if the student is an approved tutor
$tutorCheckSql = "
    SELECT 1
    FROM tutor_applications
    WHERE user_id = :user_id
      AND application_status = 'Approved'
    LIMIT 1
";

$tutorCheckStmt = $pdo->prepare($tutorCheckSql);

$tutorCheckStmt->execute([
    ':user_id' => $tutorId
]);

$isApprovedTutor = $tutorCheckStmt->fetchColumn() !== false;


// Generate CSRF token
$csrfToken = generateCSRFToken();

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Student Dashboard | HCDC StudyBuddy</title>

    <link rel="stylesheet" href="../assets/style.css">

</head>

<body>

<div class="container">

    <h1>
        Welcome,
        <?= escapeOutput($student['full_name']) ?>!
    </h1>

   <!-- profile pic section -->
    <div class="profile-section">

        <form
            method="POST"
            enctype="multipart/form-data"
            action="dashboard.php"
            class="profile-form"
        >

            <input
                type="hidden"
                name="csrf_token"
                value="<?= escapeOutput($csrfToken); ?>"
            >

            <input
                type="hidden"
                name="action"
                value="upload_profile"
            >

            <div class="profile-display">

                <?php if (!empty($student['profile_pic'])): ?>

                    <img
                        src="../uploads/profile_pic/<?= rawurlencode($student['profile_pic']); ?>"
                        alt="Profile Picture"
                        class="profile-picture"
                    >

                    <label for="profileUpload" class="profile-button">
                        Edit Profile
                    </label>

                <?php else: ?>

                    <img
                        src="../assets/default-profile.png"
                        alt="Default Profile"
                        class="profile-picture"
                    >

                    <label for="profileUpload" class="profile-button">
                        Choose File
                    </label>

                <?php endif; ?>

                <input
                    type="file"
                    name="profile_pic"
                    id="profileUpload"
                    accept="image/jpeg,image/png,image/webp"
                    required
                    hidden
                    onchange="this.form.submit()"
                >

            </div>

            <small class="profile-hint">
                JPG, PNG, or WEBP. Maximum file size: 2 MB.
            </small>

        </form>

        <?php if (!empty($errors)): ?>
            <div class="error">
                <?php foreach ($errors as $error): ?>
                    <p><?= escapeOutput($error); ?></p>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if ($profileMessage !== ''): ?>
            <div class="success">
                <?= escapeOutput($profileMessage); ?>
            </div>
        <?php endif; ?>

    </div>

    <p>You are logged in as a student.</p>

    <h2>Student Dashboard</h2>

    <!-- Dashboard links section -->

    <div class="dashboard-links">

        <?php if (!$isApprovedTutor): ?>

            <a href="apply_tutor.php">
                Apply to Become a Tutor
            </a>

        <?php endif; ?>

        <a href="my_applications.php">
            My Tutor Applications
        </a>

        <a href="browse_skills.php">
            Browse Tutoring Skills
        </a>

        <a href="my_sessions.php">
            My Tutoring Sessions
        </a>

        <?php if ($isApprovedTutor): ?>

            <a href="manage_skills.php">
                Manage My Tutoring Skills
            </a>

            <a href="../tutor/manage_session_requests.php">
                Manage Session Requests
            </a>

        <?php endif; ?>

    </div>

    <form action="../auth/logout.php" method="POST">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= escapeOutput($csrfToken); ?>"
        >

        <button type="submit">
            Logout
        </button>

    </form>

</div>

</body>
</html>
