
<?php

require_once "includes/session.php";
require_once "includes/functions.php";

if (!isLoggedIn()) {

    redirect("auth/login.php");

}

if ($user['role'] === 'admin') {

    redirect("../admin/dashboard.php");

} elseif ($user['role'] === 'student') {

    redirect("../student/dashboard.php");

} else {

    session_unset();
    session_destroy();

    $errors[] = "Your account has an invalid role.";

}

?>