<?php

require_once "../includes/session.php";
require_once "../config/database.php";
require_once "../includes/functions.php";

// Prevent logged-in users from accessing login again
if (isLoggedIn()) {
    redirect("../index.php");
}

$errors = [];

// Remember previously saved email
$email = $_COOKIE['remember_email'] ?? '';

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    //get the email and password from the form submission
    $email = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';

    //csrf token validation
    $csrf_token = $_POST['csrf_token'] ?? '';

    if (!verifyCSRFToken($csrf_token)) {
        $errors[] = "Invalid form submission. Please try again.";
    }

    //email validation

    if ($email === '') {

        $errors[] = "Email is required.";

    } elseif (!validateEmail($email)) {

        $errors[] = "Please enter a valid email address.";

    }

    //password validation
    if ($password === '') {

        $errors[] = "Password is required.";

    }

    //db authentication
    if (empty($errors)) {

        try {

            // Find account using prepared statement
            $sql = "SELECT
                        user_id,
                        full_name,
                        email,
                        password_hash,
                        role
                    FROM users
                    WHERE email = :email
                    LIMIT 1";

            $stmt = $pdo->prepare($sql);

            $stmt->execute([
                ':email' => $email
            ]);

            $user = $stmt->fetch();

            // Verify password
            if (
                $user &&
                password_verify(
                    $password,
                    $user['password_hash']
                )
            ) {

                //validate user role
                if (!in_array(
                    $user['role'],
                    ['admin', 'student'],
                    true
                )) {

                    error_log(
                        "Invalid user role for account ID: "
                        . $user['user_id']
                    );

                    $errors[] =
                        "Unable to access your account. Please contact the administrator.";

                } else {

                    //update password hash if needed
                    if (password_needs_rehash(
                        $user['password_hash'],
                        PASSWORD_DEFAULT
                    )) {

                        $new_hash = password_hash(
                            $password,
                            PASSWORD_DEFAULT
                        );

                        if ($new_hash === false) {
                            throw new RuntimeException(
                                "Password rehash failed."
                            );
                        }

                        $update = $pdo->prepare(
                            "UPDATE users
                             SET password_hash = :password_hash
                             WHERE user_id = :user_id"
                        );

                        $update->execute([
                            ':password_hash' => $new_hash,
                            ':user_id' => $user['user_id']
                        ]);

                    }

                    //regenerate session ID to prevent session fixation
                    session_regenerate_id(true);

                    // Generate a new CSRF token after authentication
                    unset($_SESSION['csrf_token']);
                    generateCSRFToken();

                    // Store authenticated user information
                    $_SESSION['user_id'] = $user['user_id'];
                    $_SESSION['full_name'] = $user['full_name'];
                    $_SESSION['role'] = $user['role'];

                    // Track session activity
                    $_SESSION['last_activity'] = time();

                    //remember email cookie handling
                    $cookie_options = [
                        'expires' => isset($_POST['remember_email'])
                            ? time() + (30 * 24 * 60 * 60)
                            : time() - 3600,

                        'path' => '/',
                        'secure' => !empty($_SERVER['HTTPS'])
                            && $_SERVER['HTTPS'] !== 'off',
                        'httponly' => true,
                        'samesite' => 'Lax'
                    ];

                    if (isset($_POST['remember_email'])) {

                        setcookie(
                            'remember_email',
                            $email,
                            $cookie_options
                        );

                    } else {

                        setcookie(
                            'remember_email',
                            '',
                            $cookie_options
                        );

                    }

                    //redirect based on user role

                    if ($user['role'] === 'admin') {

                        redirect("../admin/dashboard.php");

                    } elseif ($user['role'] === 'student') {

                        redirect("../student/dashboard.php");

                    }

                }

            } else {

                // Same error for unknown email or incorrect password
                $errors[] =
                    "Incorrect email or password.";

            }

        } catch (PDOException $e) {

            error_log($e->getMessage());

            $errors[] =
                "Login failed. Please try again.";

        } catch (Throwable $e) {

            error_log($e->getMessage());

            $errors[] =
                "Login failed. Please try again.";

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
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Student Dashboard | HCDC StudyBuddy</title>

    <link rel="stylesheet" href="../assets/style.css">
</head>

<body>

<div class="container">

    <h2>Welcome Back!</h2>
    <p>Login to your StudyBuddy account.</p>

    <?php if (!empty($_SESSION['success'])): ?>

        <p class="success">
            <?= escapeOutput($_SESSION['success']) ?>
        </p>

        <?php unset($_SESSION['success']); ?>

    <?php endif; ?>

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

        <label>Email</label>

        <input
            type="email"
            name="email"
            value="<?= escapeOutput($email) ?>"
            required
        >

        <label>Password</label>

        <input
            type="password"
            name="password"
            required
        >

        <label class="remember">

            <input
                type="checkbox"
                name="remember_email"
                value="1"
            >

            Remember my email

        </label>

        <button type="submit">Login</button>

    </form>

    <p>
        Don't have an account?
        <a href="register.php">Register here</a>
    </p>

</div>

</body>
</html>
