
<?php
require_once __DIR__ . '/../includes/bootstrap.php';

requireRole('voter');

$userId = currentUserId();
$userName = $_SESSION['user_name'] ?? 'Voter';

// Handle logout
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['logout'])) {
    if (verifyCsrfToken()) {
        logoutUser();
        redirect('/online-voting-system/voter/login.php');
    }
}

// Get elections that are scheduled or active
$stmt = $pdo->query(
    "SELECT id, title, election_type, description, start_date, end_date, status
     FROM elections
     WHERE status IN ('scheduled', 'active')
     ORDER BY start_date ASC"
);

$elections = $stmt->fetchAll();

// Count elections this voter has participated in
$voteStmt = $pdo->prepare(
    "SELECT COUNT(*) FROM voting_records WHERE voter_id = ?"
);
$voteStmt->execute([$userId]);
$voteCount = (int) $voteStmt->fetchColumn();

// Count available elections
$electionCount = count($elections);

// Find elections this voter has already voted in
$participationStmt = $pdo->prepare(
    "SELECT election_id FROM voting_records WHERE voter_id = ?"
);
$participationStmt->execute([$userId]);

$votedElections = array_map(
    'intval',
    $participationStmt->fetchAll(PDO::FETCH_COLUMN)
);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Voter Dashboard | VoteSphere</title>

    <link rel="stylesheet" href="../assets/css/style.css">
</head>

<body>

<header class="site-header">
    <div class="container nav-container">

        <a href="../index.php" class="logo">
            <span class="logo-icon">🗳️</span>
            <span>VoteSphere</span>
        </a>

        <nav class="nav-links">
            <a href="../index.php">Home</a>
            <a href="#elections">Elections</a>
        </nav>

        <form method="POST" action="">
            <?= csrfField() ?>

            <button type="submit"
                    name="logout"
                    value="1"
                    class="btn btn-outline">
                Logout
            </button>
        </form>

    </div>
</header>

<main class="dashboard-page">

    <div class="container">

        <section class="dashboard-welcome">

            <div>
                <p class="eyebrow">VOTER PORTAL</p>

                <h1>Welcome, <?= e($userName) ?>!</h1>

                <p>
                    Your voice matters. Explore elections and participate
                    in shaping tomorrow.
                </p>
            </div>

            <div class="welcome-icon">🗳️</div>

        </section>

        <section class="dashboard-stats">

            <article class="stat-card">
                <span class="stat-icon">🗳️</span>
                <h2><?= $electionCount ?></h2>
                <p>Available Elections</p>
            </article>

            <article class="stat-card">
                <span class="stat-icon">✓</span>
                <h2><?= $voteCount ?></h2>
                <p>Elections Participated</p>
            </article>

            <article class="stat-card">
                <span class="stat-icon">👤</span>
                <h2>Active</h2>
                <p>Account Status</p>
            </article>

        </section>

        <section class="dashboard-section" id="elections">

            <div class="section-heading">
                <div>
                    <p class="eyebrow">YOUR PARTICIPATION</p>

                    <h2>Available Elections</h2>

                    <p>
                        Review election details and cast your vote
                        when an election is open.
                    </p>
                </div>
            </div>

            <?php if (empty($elections)): ?>

                <div class="empty-state">
                    <span>📋</span>

                    <h3>No Elections Available</h3>

                    <p>
                        There are currently no scheduled or active elections.
                    </p>

                    <p>Please check again later.</p>
                </div>

            <?php else: ?>

                <div class="election-grid">

                    <?php foreach ($elections as $election): ?>

                        <?php
                        $hasVoted = in_array(
                            (int) $election['id'],
                            $votedElections,
                            true
                        );

                        $isActive =
                            $election['status'] === 'active'
                            && strtotime($election['start_date']) <= time()
                            && strtotime($election['end_date']) >= time();
                        ?>

                        <article class="election-card">

                            <span class="election-badge">
                                <?= e(ucfirst($election['status'])) ?>
                            </span>

                            <h3><?= e($election['title']) ?></h3>

                            <p>
                                <?= e($election['description'] ?? '') ?>
                            </p>

                            <p>
                                <strong>Type:</strong>
                                <?= e(ucfirst($election['election_type'])) ?>
                            </p>

                            <p>
                                <strong>Starts:</strong>
                                <?= e(formatDate($election['start_date'])) ?>
                            </p>

                            <p>
                                <strong>Ends:</strong>
                                <?= e(formatDate($election['end_date'])) ?>
                            </p>

                            <?php if ($hasVoted): ?>

                                <p class="auth-note">
                                    ✓ You have already participated in this election.
                                </p>

                            <?php elseif ($isActive): ?>

                                <a href="vote.php?election_id=<?= (int) $election['id'] ?>"
                                   class="btn btn-primary">
                                    Cast Your Vote →
                                </a>

                            <?php else: ?>

                                <p class="auth-note">
                                    Voting is not currently open for this election.
                                </p>

                            <?php endif; ?>

                        </article>

                    <?php endforeach; ?>

                </div>

            <?php endif; ?>

        </section>

        <section class="dashboard-notice">

            <h3>Important Notice</h3>

            <p>
                This is an independent voting system development project.
                It is not an official or certified public election service.
            </p>

        </section>

    </div>

</main>

<footer class="site-footer">

    <div class="container">
        <p>
            © <?= date('Y') ?> VoteSphere.
            Independent development project.
        </p>
    </div>

</footer>

<script src="../assets/js/app.js"></script>

</body>
</html>
