<?php

require_once "../includes/session.php";
require_once "../config/database.php";
require_once "../includes/functions.php";

// Prevent logged-in users from registering again
if (isLoggedIn()) {
    redirect("../index.php");
}

$errors = [];

$profilePicture = null;
$uploadedFilePath = null;

$uploadDirectory = dirname(__DIR__) . '/uploads/profile_pic';

$allowedMimeTypes = [
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/webp' => 'webp'
];

$maxFileSize = 2 * 1024 * 1024; // 2 MB

$full_name = "";
$student_id = "";
$year_level = "";
$email = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // Get and sanitize form inputs
    $full_name = trim(sanitizeInput($_POST['full_name'] ?? ''));
    $student_id = trim(sanitizeInput($_POST['student_id'] ?? ''));
    $year_level = trim(sanitizeInput($_POST['year_level'] ?? ''));
    $email = strtolower(trim($_POST['email'] ?? ''));

    // Passwords should not be sanitized or modified
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    // csrf token validation
    $csrf_token = $_POST['csrf_token'] ?? '';

    if (!verifyCSRFToken($csrf_token)) {
        $errors[] = "Invalid form submission. Please try again.";
    }

    // Profile picture upload validation
    // Optional profile picture validation
    if (isset($_FILES['profile_picture'])) {

        $file = $_FILES['profile_picture'];

        if ($file['error'] !== UPLOAD_ERR_NO_FILE) {

            if ($file['error'] !== UPLOAD_ERR_OK) {

                $errors[] = "There was a problem uploading your profile picture.";

            } elseif ($file['size'] > $maxFileSize) {

                $errors[] = "Profile picture must not exceed 2 MB.";

            } else {

                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mimeType = $finfo->file($file['tmp_name']);

                if (!isset($allowedMimeTypes[$mimeType])) {

                    $errors[] = "Only JPG, PNG, and WEBP images are allowed.";

                } elseif (!is_uploaded_file($file['tmp_name'])) {

                    $errors[] = "Invalid uploaded file.";

                } else {

                    $profilePicture = bin2hex(random_bytes(16))
                        . '.' . $allowedMimeTypes[$mimeType];

                }
            }
        }

    }

    // full name validation
    if ($full_name === '') {

        $errors[] = "Full name is required.";

    } elseif (strlen($full_name) > 100) {

        $errors[] = "Full name must not exceed 100 characters.";

    }

    // student ID validation
    if ($student_id === '') {

        $errors[] = "Student ID is required.";

    } elseif (strlen($student_id) > 30) {

        $errors[] = "Student ID must not exceed 30 characters.";

    }

    // year level validation
    $allowed_years = [
        "First Year",
        "Second Year",
        "Third Year",
        "Fourth Year"
    ];

    if (!in_array($year_level, $allowed_years, true)) {

        $errors[] = "Please select a valid year level.";

    }

    // email validation
    if ($email === '') {

        $errors[] = "Email is required.";

    } elseif (!validateEmail($email)) {

        $errors[] = "Please enter a valid email address.";

    } elseif (strlen($email) > 100) {

        $errors[] = "Email must not exceed 100 characters.";

    }

    // password validation
    if ($password === '') {

        $errors[] = "Password is required.";

    } elseif (!validatePassword($password)) {

        $errors[] = "Password must contain at least 8 characters.";

    }

    // confirm password validation
    if ($confirm_password === '') {

        $errors[] = "Please confirm your password.";

    } elseif ($password !== $confirm_password) {

        $errors[] = "Passwords do not match.";

    }

    // db operations
    if (empty($errors)) {

        try {

            // Check duplicate email or student ID
            $check = $pdo->prepare(
                "SELECT user_id
                 FROM users
                 WHERE email = :email
                 OR student_id = :student_id
                 LIMIT 1"
            );

            $check->execute([
                ':email' => $email,
                ':student_id' => $student_id
            ]);

            if ($check->fetch()) {

                $errors[] = "Email or Student ID is already registered.";

            } else {

                // Hash password before storing
                $password_hash = password_hash(
                    $password,
                    PASSWORD_DEFAULT
                );

                if ($password_hash === false) {
                    throw new RuntimeException("Password hashing failed.");
                }

                // Insert new student account (update with profile picture if provided)
                // Save profile picture if one was uploaded
                if ($profilePicture !== null) {

                    if (
                        !is_dir($uploadDirectory) &&
                        !mkdir($uploadDirectory, 0755, true)
                    ) {
                        throw new RuntimeException("Unable to create upload directory.");
                    }

                    $uploadedFilePath = $uploadDirectory . '/' . $profilePicture;

                    if (!move_uploaded_file(
                        $_FILES['profile_pic']['tmp_name'],
                        $uploadedFilePath
                    )) {
                        throw new RuntimeException("Unable to save profile picture.");
                    }
                }

                // Insert new student account
                $sql = "INSERT INTO users
                        (
                            full_name,
                            student_id,
                            year_level,
                            email,
                            password_hash,
                            profile_pic,
                            role
                        )
                        VALUES
                        (
                            :full_name,
                            :student_id,
                            :year_level,
                            :email,
                            :password_hash,
                            :profile_pic,
                            'student'
                        )";

                $stmt = $pdo->prepare($sql);

                $stmt->execute([
                    ':full_name' => $full_name,
                    ':student_id' => $student_id,
                    ':year_level' => $year_level,
                    ':email' => $email,
                    ':password_hash' => $password_hash,
                    ':profile_pic' => $profilePicture
                ]);

                // Registration successful
                unset($_SESSION['csrf_token']);

                $_SESSION['success'] =
                    "Registration successful! You can now log in.";

                redirect("login.php");

            }

        } catch (PDOException $e) {

            if ($uploadedFilePath !== null && file_exists($uploadedFilePath)) {
                unlink($uploadedFilePath);
            }

            // Log database error
            error_log($e->getMessage());

            // Handle duplicate database entries
            if ($e->getCode() === '23000') {

                $errors[] =
                    "Email or Student ID is already registered.";

            } else {

                $errors[] =
                    "Registration failed. Please try again.";

            }

        } catch (Throwable $e) {

            if ($uploadedFilePath !== null && file_exists($uploadedFilePath)) {
                unlink($uploadedFilePath);
            }

            error_log($e->getMessage());

            $errors[] =
                "Registration failed. Please try again.";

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
    <title>StudyBuddy Registration</title>
    <link rel="stylesheet" href="../assets/style.css">
</head>

<body>

<div class="container">

    <h2>Create Your StudyBuddy Account</h2>

    <?php if (!empty($errors)): ?>

        <div class="error">

            <?php foreach ($errors as $error): ?>

                <p><?= escapeOutput($error) ?></p>

            <?php endforeach; ?>

        </div>

    <?php endif; ?>

    <form method="POST" enctype="multipart/form-data">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= escapeOutput($csrf_token) ?>"
        >

        <label>Full Name</label>
        <input
            type="text"
            name="full_name"
            value="<?= escapeOutput($full_name) ?>"
            maxlength="100"
            required
        >

        <label>Student ID</label>
        <input
            type="text"
            name="student_id"
            value="<?= escapeOutput($student_id) ?>"
            maxlength="30"
            required
        >

        <label>Year Level</label>

        <select name="year_level" required>

            <option value="">Select Year Level</option>

            <?php
            $years = [
                "First Year",
                "Second Year",
                "Third Year",
                "Fourth Year"
            ];

            foreach ($years as $year):
            ?>

                <option
                    value="<?= escapeOutput($year) ?>"
                    <?= $year_level === $year ? 'selected' : '' ?>
                >
                    <?= escapeOutput($year) ?>
                </option>

            <?php endforeach; ?>

        </select>

        <label>Email</label>
        <input
            type="email"
            name="email"
            value="<?= escapeOutput($email) ?>"
            maxlength="100"
            required
        >

        <label for="profile_picture">Profile Picture (Optional)</label>

            <input
                type="file"
                name="profile_picture"
                id="profile_picture"
                accept="image/jpeg,image/png,image/webp"
            >

            <small>
                You can skip this and upload a profile picture later.
                Maximum file size: 2 MB.
            </small>

        <label>Password</label>
        <input
            type="password"
            name="password"
            minlength="8"
            required
        >

        <label>Confirm Password</label>
        <input
            type="password"
            name="confirm_password"
            minlength="8"
            required
        >

        <button type="submit">Register</button>

    </form>

    <p>
        Already have an account?
        <a href="login.php">Login here</a>
    </p>

</div>

</body>
</html>
