
<?php
require_once __DIR__ . '/../includes/bootstrap.php';

requireRole('admin');

// Dashboard statistics
$totalElections = (int) $pdo->query(
    "SELECT COUNT(*) FROM elections"
)->fetchColumn();

$totalVoters = (int) $pdo->query(
    "SELECT COUNT(*) FROM users WHERE role = 'voter'"
)->fetchColumn();

$totalCandidates = (int) $pdo->query(
    "SELECT COUNT(DISTINCT candidate_id) FROM election_candidates"
)->fetchColumn();

$activeElections = (int) $pdo->query(
    "SELECT COUNT(*) FROM elections WHERE status = 'active'"
)->fetchColumn();

// Recent elections
$recentElections = $pdo->query("
    SELECT id, title, status, start_date, end_date
    FROM elections
    ORDER BY id DESC
    LIMIT 5
")->fetchAll();

$adminName = $_SESSION['user_name'] ?? 'Administrator';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#C2183A">

    <title>Admin Dashboard | VoteSphere</title>

    <link rel="stylesheet" href="../assets/css/style.css">
</head>

<body>

<div class="admin-layout">

    <!-- SIDEBAR -->
    <aside class="admin-sidebar">

        <a href="../index.php" class="logo">
            🗳️ Vote<span>Sphere</span>
        </a>

        <div class="admin-sidebar-profile">
            <div class="admin-avatar">A</div>

            <div>
                <strong><?= e($adminName) ?></strong>
                <small>Platform Administrator</small>
            </div>
        </div>

        <nav class="admin-navigation">

            <a href="dashboard.php" class="active">
                <span>▦</span> Dashboard
            </a>

            <a href="elections.php">
                <span>🏛️</span> Manage Elections
            </a>

            <a href="candidates.php">
                <span>👥</span> Manage Candidates
            </a>

            <a href="voters.php">
                <span>👤</span> Registered Voters
            </a>

            <a href="reports.php">
                <span>📊</span> Reports & Results
            </a>

            <a href="settings.php">
                <span>⚙️</span> Settings
            </a>

        </nav>

        <div class="admin-sidebar-bottom">
            <a href="../index.php">← Visit Website</a>

            <a href="../logout.php">Sign Out</a>
        </div>

    </aside>


    <!-- MAIN CONTENT -->
    <main class="admin-main">

        <div class="admin-topbar">
            <div>
                <span class="section-tag">Administration</span>
                <h1>Dashboard</h1>
                <p>Welcome back, <?= e($adminName) ?>.</p>
            </div>

            <div class="admin-date">
                <?= date('d M Y') ?>
            </div>
        </div>


        <!-- STATISTICS -->
        <section class="admin-grid">

            <article class="admin-card">
                <div class="admin-card-icon">🏛️</div>
                <span>Total Elections</span>
                <strong><?= number_format($totalElections) ?></strong>
                <small>All created elections</small>
            </article>

            <article class="admin-card">
                <div class="admin-card-icon">🟢</div>
                <span>Active Elections</span>
                <strong><?= number_format($activeElections) ?></strong>
                <small>Currently marked active</small>
            </article>

            <article class="admin-card">
                <div class="admin-card-icon">👥</div>
                <span>Total Candidates</span>
                <strong><?= number_format($totalCandidates) ?></strong>
                <small>Unique election candidates</small>
            </article>

            <article class="admin-card">
                <div class="admin-card-icon">👤</div>
                <span>Registered Voters</span>
                <strong><?= number_format($totalVoters) ?></strong>
                <small>Voter accounts</small>
            </article>

        </section>


        <!-- QUICK ACTIONS -->
        <section class="admin-section">

            <div class="admin-section-heading">
                <div>
                    <span class="section-tag">Quick Access</span>
                    <h2>Administration Centre</h2>
                    <p>Manage the main parts of your voting platform.</p>
                </div>
            </div>


            <div class="admin-grid">

                <a href="elections.php" class="admin-card admin-action-card">
                    <div class="admin-card-icon">➕</div>
                    <h3>Create an Election</h3>
                    <p>Create and configure a new election.</p>
                    <span>Manage Elections →</span>
                </a>


                <a href="candidates.php" class="admin-card admin-action-card">
                    <div class="admin-card-icon">🎖️</div>
                    <h3>Manage Candidates</h3>
                    <p>Add candidates, photos, symbols and profiles.</p>
                    <span>Manage Candidates →</span>
                </a>


                <a href="voters.php" class="admin-card admin-action-card">
                    <div class="admin-card-icon">👥</div>
                    <h3>Voter Accounts</h3>
                    <p>Review registered voter accounts.</p>
                    <span>View Voters →</span>
                </a>


                <a href="reports.php" class="admin-card admin-action-card">
                    <div class="admin-card-icon">📈</div>
                    <h3>Reports & Results</h3>
                    <p>Review election participation and results.</p>
                    <span>View Reports →</span>
                </a>

            </div>

        </section>


        <!-- RECENT ELECTIONS -->
        <section class="admin-section">

            <div class="admin-section-heading">
                <div>
                    <span class="section-tag">Overview</span>
                    <h2>Recent Elections</h2>
                </div>

                <a href="elections.php" class="admin-text-link">
                    View All →
                </a>
            </div>


            <div class="admin-table-wrap">

                <table class="admin-table">

                    <thead>
                        <tr>
                            <th>Election</th>
                            <th>Status</th>
                            <th>Start Date</th>
                            <th>End Date</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if (empty($recentElections)): ?>

                        <tr>
                            <td colspan="4">
                                No elections have been created yet.
                            </td>
                        </tr>

                    <?php else: ?>

                        <?php foreach ($recentElections as $election): ?>

                            <tr>

                                <td>
                                    <strong><?= e($election['title']) ?></strong>
                                </td>

                                <td>
                                    <span class="status-badge">
                                        <?= e(ucfirst($election['status'])) ?>
                                    </span>
                                </td>

                                <td>
                                    <?= e(date('d M Y', strtotime($election['start_date']))) ?>
                                </td>

                                <td>
                                    <?= e(date('d M Y', strtotime($election['end_date']))) ?>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </section>


        <footer class="admin-footer">
            VoteSphere Administration · <?= date('Y') ?>
        </footer>

    </main>

</div>

</body>
</html>
