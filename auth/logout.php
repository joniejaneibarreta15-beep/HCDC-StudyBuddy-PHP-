<?php

session_start();

require_once "../includes/functions.php";

// Only allow POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit("Method not allowed.");
}

// Verify CSRF token
$token = $_POST['csrf_token'] ?? '';

if (!is_string($token) || !verifyCSRFToken($token)) {
    http_response_code(403);
    exit("Invalid request.");
}

// Regenerate session ID before destroying the session
session_regenerate_id(true);

// Clear all session data
$_SESSION = [];

// Remove session cookie
if (ini_get("session.use_cookies")) {

    $params = session_get_cookie_params();

    setcookie(
        session_name(),
        '',
        [
            'expires' => time() - 42000,
            'path' => $params['path'],
            'domain' => $params['domain'],
            'secure' => $params['secure'],
            'httponly' => $params['httponly'],
            'samesite' => 'Lax'
        ]
    );

}

// Destroy session
session_destroy();

// Redirect to login page
header("Location: login.php");
exit();

?>