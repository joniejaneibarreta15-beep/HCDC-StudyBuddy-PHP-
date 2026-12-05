
<?php

require_once "../includes/auth.php";

requireStudent();

require_once "../config/database.php";

// GET search and filter values
$search = isset($_GET['search']) && is_string($_GET['search'])
    ? trim($_GET['search'])
    : '';

$category = isset($_GET['category']) && is_string($_GET['category'])
    ? trim($_GET['category'])
    : '';

// Pagination settings
$limit = 6;

$page = filter_input(
    INPUT_GET,
    'page',
    FILTER_VALIDATE_INT
);

$page = ($page !== false && $page !== null && $page > 0)
    ? $page
    : 1;

    $offset = ($page - 1) * $limit;

// Get available approved subject categories
$categorySql = "
    SELECT DISTINCT ta.category
    FROM tutor_applications ta
    INNER JOIN skills s
        ON ta.application_id = s.application_id
    WHERE ta.application_status = 'Approved'
    ORDER BY ta.category ASC
";

$categoryStmt = $pdo->prepare($categorySql);
$categoryStmt->execute();

$categories = $categoryStmt->fetchAll(PDO::FETCH_COLUMN);


// Validate selected category against available categories
if ($category !== '' && !in_array($category, $categories, true)) {
    $category = '';
}


// Build search conditions
$conditions = [
    "ta.application_status = 'Approved'"
];

$params = [];

if ($search !== '') {

    $conditions[] = "
        (
            s.title LIKE ?
            OR s.description LIKE ?
            OR u.full_name LIKE ?
        )
    ";

    $keyword = "%" . $search . "%";

    $params[] = $keyword;
    $params[] = $keyword;
    $params[] = $keyword;
}

if ($category !== '') {

    $conditions[] = "ta.category = ?";

    $params[] = $category;
}

$whereSql = implode(" AND ", $conditions);


// Count matching skill listings
$countSql = "
    SELECT COUNT(*)
    FROM skills s
    INNER JOIN tutor_applications ta
        ON s.application_id = ta.application_id
    INNER JOIN users u
        ON ta.user_id = u.user_id
    WHERE $whereSql
";

$countStmt = $pdo->prepare($countSql);
$countStmt->execute($params);

$totalSkills = (int) $countStmt->fetchColumn();

$totalPages = (int) ceil($totalSkills / $limit);


// Keep page within valid range
if ($totalPages > 0 && $page > $totalPages) {

    $page = $totalPages;

    $offset = ($page - 1) * $limit;

}

// Get matching skill listings
$skillsSql = "
    SELECT
        s.skill_id,
        s.title,
        s.description,
        s.availability_schedule,
        s.study_material,
        s.created_at,
        ta.category,
        ta.user_id AS tutor_user_id,
        u.full_name,
        u.year_level
    FROM skills s
    INNER JOIN tutor_applications ta
        ON s.application_id = ta.application_id
    INNER JOIN users u
        ON ta.user_id = u.user_id
    WHERE $whereSql
    ORDER BY s.created_at DESC
    LIMIT ? OFFSET ?
";

$skillsStmt = $pdo->prepare($skillsSql);

// Bind search and category parameters
$position = 1;

foreach ($params as $param) {

    $skillsStmt->bindValue(
        $position,
        $param,
        PDO::PARAM_STR
    );

    $position++;
}

// LIMIT and OFFSET must be integers
$skillsStmt->bindValue(
    $position++,
    $limit,
    PDO::PARAM_INT
);

$skillsStmt->bindValue(
    $position,
    $offset,
    PDO::PARAM_INT
);

$skillsStmt->execute();

$skills = $skillsStmt->fetchAll(PDO::FETCH_ASSOC);


// Helper for keeping filters when changing pages
function buildPageUrl($pageNumber, $search, $category) {

    $query = [
        'page' => $pageNumber,
        'search' => $search,
        'category' => $category
    ];

    return 'browse_skills.php?' . http_build_query($query);
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Browse Skills | HCDC StudyBuddy</title>

    <link rel="stylesheet" href="../assets/style.css">

</head>

<body>

<div class="container">

    <h1>Browse Tutoring Skills</h1>

    <p>
        Find students who can help you learn different subjects.
    </p>

    <a href="dashboard.php">Back to Dashboard</a>

    <!-- SEARCH AND FILTER FORM -->

    <div class="search-section">

        <h2>Find a Tutor</h2>

        <form method="GET" action="browse_skills.php">

            <label for="search">
                Search by keyword
            </label>

            <input
                type="text"
                name="search"
                id="search"
                placeholder="Search skills or tutors..."
                value="<?= escapeOutput($search); ?>"
            >

            <label for="category">
                Filter by Subject
            </label>

            <select name="category" id="category">

                <option value="">
                    All Subjects
                </option>

                <?php foreach ($categories as $item): ?>

                    <option
                        value="<?= escapeOutput($item); ?>"
                        <?= $category === $item ? 'selected' : ''; ?>
                    >
                        <?= escapeOutput($item); ?>
                    </option>

                <?php endforeach; ?>

            </select>

            <button type="submit">
                Search
            </button>

            <a href="browse_skills.php">
                Clear Filters
            </a>

        </form>

    </div>

<!-- DISPLAY RESULTS -->

    <div class="browse-results">

        <h2>Available Tutors</h2>

        <p>
            Total matching skills:
            <strong><?= escapeOutput($totalSkills); ?></strong>
        </p>


        <?php if (count($skills) > 0): ?>

            <div class="skills-grid">

                <?php foreach ($skills as $skill): ?>

                    <div class="browse-skill-card">

                        <h3>
                            <?= escapeOutput($skill['title']); ?>
                        </h3>

                        <p>
                            <strong>Subject:</strong>
                            <?= escapeOutput($skill['category']); ?>
                        </p>

                        <p>
                            <strong>Tutor:</strong>
                            <?= escapeOutput($skill['full_name']); ?>
                        </p>

                        <p>
                            <strong>Year Level:</strong>
                            <?= escapeOutput($skill['year_level']); ?>
                        </p>

                        <hr>

                        <p>
                            <strong>Description:</strong>
                        </p>

                        <p>
                            <?= nl2br(escapeOutput($skill['description'])); ?>
                        </p>

                        <p>
                            <strong>Availability:</strong>
                        </p>

                        <p>
                            <?= escapeOutput($skill['availability_schedule']); ?>
                        </p>

                        <?php if ((int) $skill['tutor_user_id'] !== (int) $_SESSION['user_id']): ?>

                                    <a
                                        href="request_session.php?skill_id=<?= escapeOutput($skill['skill_id']); ?>"
                                        class="request-session-button"
                                    >
                                        Request Tutoring Session
                                    </a>

                                <?php else: ?>

                                    <p>
                                        <em>This is your tutoring skill listing.</em>
                                    </p>

                                <?php endif; ?>

                        <?php if (!empty($skill['study_material'])): ?>

                            <p>
                                <strong>Study Material:</strong>
                            </p>

                            <p>
                                <?= nl2br(escapeOutput($skill['study_material'])); ?>
                            </p>

                        <?php endif; ?>

                        <p>
                            <small>
                                Posted:
                                <?= escapeOutput($skill['created_at']); ?>
                            </small>
                        </p>

                    </div>

                <?php endforeach; ?>

            </div>

            <!-- PAGINATION -->
            <?php if ($totalPages > 1): ?>

                <div class="pagination">

                    <?php if ($page > 1): ?>

                        <a href="<?= escapeOutput(
                            buildPageUrl($page - 1, $search, $category)
                        ); ?>">
                            Previous
                        </a>

                    <?php endif; ?>


                    <span>
                        Page <?= escapeOutput($page); ?>
                        of <?= escapeOutput($totalPages); ?>
                    </span>


                    <?php if ($page < $totalPages): ?>

                        <a href="<?= escapeOutput(
                            buildPageUrl($page + 1, $search, $category)
                        ); ?>">
                            Next
                        </a>

                    <?php endif; ?>

                </div>

            <?php endif; ?>


        <?php else: ?>

            <div class="message">

                <p>
                    No tutoring skills found.
                </p>

                <p>
                    Try another keyword or select a different subject.
                </p>

            </div>

        <?php endif; ?>

    </div>

</div>

</body>

</html>
