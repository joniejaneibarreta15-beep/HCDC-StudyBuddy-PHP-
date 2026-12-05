
<?php

require_once __DIR__ . "/session.php";
require_once __DIR__ . "/functions.php";


// login requirement

function requireLogin() {

    if (!isLoggedIn()) {

        redirect("../auth/login.php");

    }

}


// role requirement
function requireRole($role) {

    // Check authentication first
    requireLogin();

    // Check authorization
    if (
        !isset($_SESSION['role']) ||
        $_SESSION['role'] !== $role
    ) {

        http_response_code(403);

        exit("403 Forbidden: You do not have permission to access this page.");

    }

}


// admin requirement
function requireAdmin() {

    requireRole('admin');

}


// student requirement
function requireStudent() {

    requireRole('student');

}

?>
