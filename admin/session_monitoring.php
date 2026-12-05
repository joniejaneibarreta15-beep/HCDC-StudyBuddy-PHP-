<?php

require_once "../includes/auth.php";

// Only admins can access this page
requireAdmin();

require_once "../config/database.php";

// Set timezone
date_default_timezone_set("Asia/Manila");

// Pagination settings
$limit = 10;
$page = filter_input(
    INPUT_GET,
    'page',
    FILTER_VALIDATE_INT
);

$page = ($page !== false && $page !== null && $page > 0)
    ? $page
    : 1;

$offset = ($page - 1) * $limit;

// Search keyword
$search = isset($_GET['search']) && is_string($_GET['search'])
    ? trim($_GET['search'])
    : '';
// Status filter
$status = isset($_GET['status']) && is_string($_GET['status'])
    ? trim($_GET['status'])
    : '';
// Category filter
$category = isset($_GET['category']) && is_string($_GET['category'])
    ? trim($_GET['category'])
    : '';
// Date filter
$sessionDate = isset($_GET['session_date']) && is_string($_GET['session_date'])
    ? trim($_GET['session_date'])
    : '';

// Allowed session statuses
$allowedStatuses = [
    'Pending',
    'Accepted',
    'Rejected',
    'Cancelled',
    'Completed'
];

// Validate status
if (!in_array($status, $allowedStatuses, true)) {
    $status = '';
}

// Validate actual date
if ($sessionDate !== '') {

    $dateObject = DateTime::createFromFormat('!Y-m-d', $sessionDate);

    if (
        !$dateObject ||
        $dateObject->format('Y-m-d') !== $sessionDate
    ) {
        $sessionDate = '';
    }
}

$whereConditions = [];
$params = [];

if ($search !== '') {

    $whereConditions[] = "
        (
            student.full_name LIKE :student_search
            OR tutor.full_name LIKE :tutor_search
            OR sk.title LIKE :skill_search
        )
    ";

    $keyword = "%$search%";

    $params['student_search'] = $keyword;
    $params['tutor_search'] = $keyword;
    $params['skill_search'] = $keyword;
}

if ($status !== '') {
    $whereConditions[] = "s.session_status = :status";
    $params['status'] = $status;
}

if ($category !== '') {
    $whereConditions[] = "ta.category = :category";
    $params['category'] = $category;
}

if ($sessionDate !== '') {
    $whereConditions[] = "s.session_date = :session_date";
    $params['session_date'] = $sessionDate;
}

$whereSQL = '';

if (!empty($whereConditions)) {
    $whereSQL = " WHERE " . implode(" AND ", $whereConditions);
}

// Get session statistics
$statsSql = "
    SELECT
        COUNT(*) AS total_sessions,

        COALESCE(SUM(session_status = 'Pending'), 0) AS pending_sessions,

        COALESCE(SUM(session_status = 'Accepted'), 0) AS accepted_sessions,

        COALESCE(SUM(session_status = 'Rejected'), 0) AS rejected_sessions,

        COALESCE(SUM(session_status = 'Cancelled'), 0) AS cancelled_sessions,

        COALESCE(SUM(session_status = 'Completed'), 0) AS completed_sessions

    FROM sessions
";

$statsStmt = $pdo->prepare($statsSql);
$statsStmt->execute();

$stats = $statsStmt->fetch(PDO::FETCH_ASSOC);

// Get available tutoring categories
$categorySql = "
    SELECT DISTINCT category
    FROM tutor_applications
    ORDER BY category ASC
";

$categoryStmt = $pdo->prepare($categorySql);
$categoryStmt->execute();

$categories = $categoryStmt->fetchAll(PDO::FETCH_COLUMN);

//Count filtered sessions
$countSql = "
    SELECT COUNT(*)
    FROM sessions s

    INNER JOIN skills sk
        ON s.skill_id = sk.skill_id

    INNER JOIN tutor_applications ta
        ON sk.application_id = ta.application_id

    INNER JOIN users student
        ON s.student_id = student.user_id

    INNER JOIN users tutor
        ON ta.user_id = tutor.user_id

    $whereSQL
";

$countStmt = $pdo->prepare($countSql);
$countStmt->execute($params);

$totalRecords = $countStmt->fetchColumn();

$totalPages = max(1, (int) ceil($totalRecords / $limit));

if ($page > $totalPages) {
    $page = $totalPages;
    $offset = ($page - 1) * $limit;
}

$sessionSql = "
    SELECT
        s.session_id,
        s.session_date,
        s.start_time,
        s.end_time,
        s.request_message,
        s.session_status,
        s.created_at,

        sk.title AS skill_title,

        ta.category,

        student.full_name AS student_name,
        student.student_id AS student_number,
        student.year_level AS student_year,

        tutor.full_name AS tutor_name,
        tutor.student_id AS tutor_number,
        tutor.year_level AS tutor_year

    FROM sessions s

    INNER JOIN skills sk
        ON s.skill_id = sk.skill_id

    INNER JOIN tutor_applications ta
        ON sk.application_id = ta.application_id

    INNER JOIN users student
        ON s.student_id = student.user_id

    INNER JOIN users tutor
        ON ta.user_id = tutor.user_id

    $whereSQL

    ORDER BY s.created_at DESC

    LIMIT $limit OFFSET $offset
";

$sessionStmt = $pdo->prepare($sessionSql);
$sessionStmt->execute($params);

$sessions = $sessionStmt->fetchAll(PDO::FETCH_ASSOC);

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Session Monitoring | HCDC StudyBuddy</title>

    <link rel="stylesheet" href="../assets/style.css">
</head>

<body>

<div class="container">

    <h1>Session Monitoring</h1>

    <p>
        Monitor all tutoring sessions across HCDC StudyBuddy.
    </p>

    <!-- Display session statistics -->

    <div class="dashboard-links">

        <div class="card">
            <h3>Total Sessions</h3>
            <h2><?= (int) $stats['total_sessions'] ?></h2>
        </div>

        <div class="card">
            <h3>Pending</h3>
            <h2><?= (int) $stats['pending_sessions'] ?></h2>
        </div>

        <div class="card">
            <h3>Accepted</h3>
            <h2><?= (int) $stats['accepted_sessions'] ?></h2>
        </div>

        <div class="card">
            <h3>Rejected</h3>
            <h2><?= (int) $stats['rejected_sessions'] ?></h2>
        </div>

        <div class="card">
            <h3>Cancelled</h3>
            <h2><?= (int) $stats['cancelled_sessions'] ?></h2>
        </div>

        <div class="card">
            <h3>Completed</h3>
            <h2><?= (int) $stats['completed_sessions'] ?></h2>
        </div>

    </div>

    <hr>

    <!-- Search and filter form -->

    <h2>Search and Filter Sessions</h2>

    <form method="GET" action="session_monitoring.php">

        <div>
            <label>Search:</label>

            <input
                type="text"
                name="search"
                placeholder="Student, tutor, or skill"
                value="<?= escapeOutput($search) ?>"
            >
        </div>

        <div>
            <label>Session Status:</label>

            <select name="status">

                <option value="">All Statuses</option>

                <?php foreach ($allowedStatuses as $item): ?>

                    <option
                        value="<?= escapeOutput($item) ?>"
                        <?= $status === $item ? 'selected' : '' ?>
                    >
                        <?= escapeOutput($item) ?>
                    </option>

                <?php endforeach; ?>

            </select>
        </div>

        <div>
            <label>Category:</label>

            <select name="category">

                <option value="">All Categories</option>

                <?php foreach ($categories as $item): ?>

                    <option
                        value="<?= escapeOutput($item) ?>"
                        <?= $category === $item ? 'selected' : '' ?>
                    >
                        <?= escapeOutput($item) ?>
                    </option>

                <?php endforeach; ?>

            </select>
        </div>

        <div>
            <label>Session Date:</label>

            <input
                type="date"
                name="session_date"
                value="<?= escapeOutput($sessionDate) ?>"
            >
        </div>

        <button type="submit">Apply Filters</button>

        <a href="session_monitoring.php">Clear Filters</a>

    </form>

    <hr>

    <!-- Display session records -->

    <h2>All Tutoring Sessions</h2>

    <p>
        Showing <?= count($sessions) ?> of
        <?= (int) $totalRecords ?> matching records.
    </p>

    <?php if (empty($sessions)): ?>

        <p>No tutoring sessions found.</p>

    <?php else: ?>

        <div class="table-container">

            <table>

                <thead>
                    <tr>
                        <th>Session ID</th>
                        <th>Student</th>
                        <th>Tutor</th>
                        <th>Skill</th>
                        <th>Category</th>
                        <th>Session Date</th>
                        <th>Time</th>
                        <th>Status</th>
                        <th>Request Message</th>
                        <th>Date Requested</th>
                    </tr>
                </thead>

                <tbody>

                    <?php foreach ($sessions as $session): ?>

                        <tr>

                            <td>
                                <?= (int) $session['session_id'] ?>
                            </td>

                            <td>
                                <?= escapeOutput($session['student_name']) ?>
                                <br>
                                <small>
                                    <?= escapeOutput($session['student_number']) ?>
                                    - Year <?= escapeOutput($session['student_year']) ?>
                                </small>
                            </td>

                            <td>
                                <?= escapeOutput($session['tutor_name']) ?>
                                <br>
                                <small>
                                    <?= escapeOutput($session['tutor_number']) ?>
                                    - Year <?= escapeOutput($session['tutor_year']) ?>
                                </small>
                            </td>

                            <td>
                                <?= escapeOutput($session['skill_title']) ?>
                            </td>

                            <td>
                                <?= escapeOutput($session['category']) ?>
                            </td>

                            <td>
                                <?= date(
                                    'M d, Y',
                                    strtotime($session['session_date'])
                                ) ?>
                            </td>

                            <td>
                                <?= date(
                                    'h:i A',
                                    strtotime($session['start_time'])
                                ) ?>

                                -

                                <?= date(
                                    'h:i A',
                                    strtotime($session['end_time'])
                                ) ?>
                            </td>

                            <td>
                                <span class="status">
                                    <?= escapeOutput($session['session_status']) ?>
                                </span>
                            </td>

                            <td>
                                <?= nl2br(
                                    escapeOutput($session['request_message'])
                                ) ?>
                            </td>

                            <td>
                                <?= date(
                                    'M d, Y h:i A',
                                    strtotime($session['created_at'])
                                ) ?>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                </tbody>

            </table>

        </div>

    <?php endif; ?>

    <!-- Pagination controls -->

    <?php if ($totalPages > 1): ?>

        <div class="pagination">

            <?php if ($page > 1): ?>

                <a href="?<?= escapeOutput(http_build_query(array_merge($_GET, [
                    'page' => $page - 1
                ]))) ?>">
                    Previous
                </a>

            <?php endif; ?>

            <span>
                Page <?= $page ?> of <?= $totalPages ?>
            </span>

            <?php if ($page < $totalPages): ?>

                <a href="?<?= escapeOutput(http_build_query(array_merge($_GET, [
                    'page' => $page + 1
                ]))) ?>">
                    Next
                </a>

            <?php endif; ?>

        </div>

    <?php endif; ?>

    <br>

    <a href="dashboard.php">Back to Admin Dashboard</a>

</div>

</body>
</html>