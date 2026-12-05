
<?php

// sanitize input
function sanitizeInput($data) {
    return trim($data);
}

// validations
// email format
function validateEmail($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}


// password strength
function validatePassword($password) {
    return strlen($password) >= 8;
}


// escape output
function escapeOutput($data) {
    return htmlspecialchars(
        (string) $data,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}


// csrf token generation
function generateCSRFToken() {

    if (empty($_SESSION['csrf_token'])) {

        $_SESSION['csrf_token'] = bin2hex(
            random_bytes(32)
        );

    }

    return $_SESSION['csrf_token'];
}


// csrf token verification
function verifyCSRFToken($token) {

    return isset($_SESSION['csrf_token'])
        && is_string($token)
        && hash_equals($_SESSION['csrf_token'], $token);

}


// check if user is logged in
function isLoggedIn() {

    $idle_limit = 1800; // 30 minutes

    // Check if user ID exists
    if (!isset($_SESSION['user_id'])) {
        return false;
    }

    // Check last activity
    if (
        !isset($_SESSION['last_activity']) ||
        (time() - $_SESSION['last_activity']) > $idle_limit
    ) {

        // Clear session data
        $_SESSION = [];

        // Delete session cookie
        if (ini_get("session.use_cookies")) {

            $params = session_get_cookie_params();

            setcookie(
                session_name(),
                '',
                [
                    'expires' => time() - 3600,
                    'path' => $params['path'],
                    'domain' => $params['domain'],
                    'secure' => $params['secure'],
                    'httponly' => $params['httponly'],
                    'samesite' => $params['samesite']
                ]
            );

        }

        // Destroy expired session
        session_destroy();

        return false;

    }

    // Update activity timestamp
    $_SESSION['last_activity'] = time();

    return true;
}


// redirect to a different page
function redirect($location) {

    header("Location: " . $location);
    exit();

}

?>
