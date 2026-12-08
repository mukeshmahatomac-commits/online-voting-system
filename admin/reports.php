
<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireRole('admin');

if (!isset($pdo) || !$pdo instanceof PDO) {
    die('Database connection unavailable.');
}

/*
|--------------------------------------------------------------------------
| READ-ONLY REPORTING
|--------------------------------------------------------------------------
| This page only reads elections, voting_records and ballots.
| It contains no INSERT, UPDATE or DELETE operations on voting data.
*/

// Export completed election results as CSV.
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $exportQuery = $pdo->query(
        "SELECT
            e.title AS election_title,
            e.election_type,
            e.start_date,
            e.end_date,
            u.full_name AS candidate_name,
            ec.symbol_name,
            COUNT(b.id) AS vote_total
         FROM elections e
         LEFT JOIN election_candidates ec
            ON ec.election_id = e.id
            AND ec.approval_status = 'approved'
         LEFT JOIN candidate_profiles cp
            ON cp.id = ec.candidate_id
         LEFT JOIN users u
            ON u.id = cp.user_id
         LEFT JOIN ballots b
            ON b.candidate_id = ec.id
            AND b.election_id = e.id
         WHERE e.status = 'completed'
         GROUP BY
            e.id, e.title, e.election_type,
            e.start_date, e.end_date,
            ec.id, u.full_name, ec.symbol_name
         ORDER BY e.id DESC, vote_total DESC"
    );

    $rows = $exportQuery->fetchAll();

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="votesphere-election-results.csv"');

    $output = fopen('php://output', 'w');

    // UTF-8 BOM helps spreadsheet applications display text correctly.
    fwrite($output, "\xEF\xBB\xBF");

    fputcsv($output, [
        'Election',
        'Election Type',
        'Start Date',
        'End Date',
        'Candidate',
        'Election Symbol',
        'Vote Total'
    ]);

    foreach ($rows as $row) {
        fputcsv($output, [
            $row['election_title'],
            $row['election_type'],
            $row['start_date'],
            $row['end_date'],
            $row['candidate_name'] ?? '',
            $row['symbol_name'] ?? '',
            $row['vote_total']
        ]);
    }

    fclose($output);
    exit;
}

// Overall statistics.
$totalElections = (int) $pdo->query(
    "SELECT COUNT(*) FROM elections"
)->fetchColumn();

$completedElections = (int) $pdo->query(
    "SELECT COUNT(*) FROM elections WHERE status = 'completed'"
)->fetchColumn();

$totalVoters = (int) $pdo->query(
    "SELECT COUNT(*) FROM users WHERE role = 'voter'"
)->fetchColumn();

$totalParticipation = (int) $pdo->query(
    "SELECT COUNT(*) FROM voting_records"
)->fetchColumn();

// Election summaries.
$electionQuery = $pdo->query(
    "SELECT
        e.id,
        e.title,
        e.election_type,
        e.start_date,
        e.end_date,
        e.status,
        (
            SELECT COUNT(*)
            FROM voting_records vr
            WHERE vr.election_id = e.id
        ) AS participation_count,
        (
            SELECT COUNT(*)
            FROM election_candidates ec
            WHERE ec.election_id = e.id
              AND ec.approval_status = 'approved'
        ) AS candidate_count
     FROM elections e
     ORDER BY e.id DESC"
);

$elections = $electionQuery->fetchAll();

// Completed election candidate results.
// Candidate totals are read from ballots, not voting_records.
$resultQuery = $pdo->query(
    "SELECT
        e.id AS election_id,
        e.title AS election_title,
        ec.id AS assignment_id,
        ec.symbol_name,
        cp.photo,
        u.full_name AS candidate_name,
        COUNT(b.id) AS vote_total
     FROM elections e
     JOIN election_candidates ec
        ON ec.election_id = e.id
        AND ec.approval_status = 'approved'
     JOIN candidate_profiles cp
        ON cp.id = ec.candidate_id
     JOIN users u
        ON u.id = cp.user_id
     LEFT JOIN ballots b
        ON b.candidate_id = ec.id
        AND b.election_id = e.id
     WHERE e.status = 'completed'
     GROUP BY
        e.id, e.title, ec.id, ec.symbol_name,
        cp.photo, u.full_name
     ORDER BY e.id DESC, vote_total DESC"
);

$resultRows = $resultQuery->fetchAll();

// Group results by election.
$resultsByElection = [];

foreach ($resultRows as $row) {
    $electionId = (int) $row['election_id'];

    if (!isset($resultsByElection[$electionId])) {
        $resultsByElection[$electionId] = [
            'title' => $row['election_title'],
            'candidates' => [],
            'total_votes' => 0
        ];
    }

    $resultsByElection[$electionId]['candidates'][] = $row;
    $resultsByElection[$electionId]['total_votes'] += (int) $row['vote_total'];
}

// Count only participating voters in completed elections for
// the completed-election participation percentage.
$completedParticipation = (int) $pdo->query(
    "SELECT COUNT(*)
     FROM voting_records vr
     JOIN elections e ON e.id = vr.election_id
     WHERE e.status = 'completed'"
)->fetchColumn();

$completedElectionVoters = (int) $pdo->query(
    "SELECT COUNT(DISTINCT vr.voter_id)
     FROM voting_records vr
     JOIN elections e ON e.id = vr.election_id
     WHERE e.status = 'completed'"
)->fetchColumn();

$participationRate = $totalVoters > 0
    ? min(100, round(($completedElectionVoters / $totalVoters) * 100, 1))
    : 0;

function reportStatusClass(string $status): string
{
    return match ($status) {
        'completed' => 'success',
        'active' => 'active',
        'cancelled' => 'danger',
        default => 'pending'
    };
}

function reportDate(?string $date): string
{
    if (!$date) {
        return '—';
    }

    return date('d M Y', strtotime($date));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Reports & Results | VoteSphere Admin</title>

<style>
:root {
    --scarlet:#C2183A;
    --rose:#F4A6B8;
    --lilac:#C9B6E4;
    --green:#287A45;
    --light-green:#E8F3E8;
    --cream:#FFFAF0;
    --ink:#27352D;
    --muted:#718078;
    --border:#E8E8DF;
}

* { box-sizing:border-box; }

body {
    margin:0;
    background:#F7F8F3;
    color:var(--ink);
    font-family:Arial,sans-serif;
}

a { text-decoration:none; color:inherit; }

.sidebar {
    position:fixed;
    left:0;
    top:0;
    bottom:0;
    width:245px;
    background:#183C2B;
    color:white;
    padding:28px 18px;
}

.brand {
    font-size:24px;
    font-weight:800;
    margin:0 12px 35px;
}

.brand span { color:var(--rose); }

.nav a {
    display:block;
    padding:14px 15px;
    margin:7px 0;
    border-radius:10px;
    color:#E6EFE8;
}

.nav a.active,
.nav a:hover {
    background:#2C6244;
    color:white;
}

.main {
    margin-left:245px;
    padding:32px;
    max-width:1500px;
}

.topbar {
    display:flex;
    justify-content:space-between;
    align-items:center;
    gap:15px;
    margin-bottom:28px;
}

h1 { font-size:29px; margin:0 0 7px; }

h2 { font-size:19px; margin:0 0 18px; }

.subtitle { color:var(--muted); margin:0; }

.back { color:var(--green); font-weight:700; }

.stats {
    display:grid;
    grid-template-columns:repeat(4,minmax(0,1fr));
    gap:17px;
    margin-bottom:25px;
}

.stat,.panel {
    background:white;
    border:1px solid var(--border);
    border-radius:16px;
    padding:22px;
}

.stat small { color:var(--muted); }

.stat strong {
    display:block;
    font-size:30px;
    margin-top:9px;
    color:var(--green);
}

.panel { margin-bottom:22px; }

.panel-heading {
    display:flex;
    justify-content:space-between;
    align-items:center;
    gap:12px;
    margin-bottom:18px;
}

.panel-heading h2 { margin:0; }

.btn {
    display:inline-block;
    background:var(--scarlet);
    color:white;
    padding:12px 17px;
    border-radius:9px;
    font-size:13px;
    font-weight:700;
}

.btn-green { background:var(--green); }

.btn:hover { filter:brightness(.93); }

.notice {
    padding:15px;
    border-radius:10px;
    background:#F3EDFC;
    color:#614B85;
    margin-bottom:20px;
    font-size:13px;
    line-height:1.6;
}

.table-wrap { overflow-x:auto; }

table {
    width:100%;
    border-collapse:collapse;
    min-width:750px;
}

th,td {
    text-align:left;
    padding:14px 12px;
    border-bottom:1px solid var(--border);
    font-size:13px;
    vertical-align:middle;
}

th {
    color:var(--muted);
    font-size:11px;
    text-transform:uppercase;
    letter-spacing:.05em;
}

.status {
    display:inline-block;
    padding:6px 10px;
    border-radius:30px;
    font-size:11px;
    font-weight:700;
    text-transform:capitalize;
}

.status.success { background:var(--light-green); color:var(--green); }
.status.pending { background:#F3EDFC; color:#71539C; }
.status.active { background:#E4F0FA; color:#28618C; }
.status.danger { background:#FCE8EC; color:#A20F2E; }

.result-card {
    border:1px solid var(--border);
    border-radius:13px;
    padding:19px;
    margin-top:15px;
}

.result-title {
    display:flex;
    justify-content:space-between;
    align-items:center;
    gap:10px;
    flex-wrap:wrap;
    margin-bottom:17px;
}

.result-title h3 { margin:0; font-size:17px; }

.candidate-result {
    display:grid;
    grid-template-columns: minmax(150px,1fr) 2fr 75px;
    align-items:center;
    gap:14px;
    margin:16px 0;
}

.candidate-name {
    font-size:13px;
    font-weight:700;
}

.candidate-symbol {
    color:var(--muted);
    font-size:11px;
    margin-top:4px;
}

.bar-track {
    height:12px;
    border-radius:20px;
    background:#F0F0EB;
    overflow:hidden;
}

.bar-fill {
    height:100%;
    border-radius:20px;
    background:var(--green);
}

.vote-number {
    text-align:right;
    font-size:13px;
    font-weight:700;
}

.result-total {
    margin-top:18px;
    padding-top:14px;
    border-top:1px solid var(--border);
    display:flex;
    justify-content:space-between;
    font-weight:700;
}

.empty {
    color:var(--muted);
    padding:20px 0;
}

@media(max-width:1050px) {
    .stats { grid-template-columns:repeat(2,minmax(0,1fr)); }
}

@media(max-width:900px) {
    .sidebar {
        position:static;
        width:auto;
        padding:16px;
    }

    .brand { margin:0 0 12px; }

    .nav {
        display:flex;
        overflow:auto;
        gap:5px;
    }

    .nav a { white-space:nowrap; }

    .main { margin:0; padding:20px; }
}

@media(max-width:600px) {
    .stats { grid-template-columns:1fr 1fr; }
    .topbar { align-items:flex-start; flex-direction:column; }
    .main { padding:14px; }

    .candidate-result {
        grid-template-columns:1fr 65px;
    }

    .candidate-result .bar-track {
        grid-column:1/-1;
        grid-row:2;
    }

    .candidate-result .vote-number {
        grid-column:2;
        grid-row:1;
    }
}

@media print {
    .sidebar,.topbar .back,.export-button {
        display:none !important;
    }

    .main {
        margin:0;
        padding:0;
        max-width:none;
    }

    body { background:white; }

    .panel,.stat {
        break-inside:avoid;
        box-shadow:none;
    }
}
</style>
</head>

<body>

<aside class="sidebar">
    <div class="brand">Vote<span>Sphere</span></div>

    <nav class="nav">
        <a href="dashboard.php">⌂ Dashboard</a>
        <a href="elections.php">▣ Manage Elections</a>
        <a href="candidates.php">♙ Manage Candidates</a>
        <a href="voters.php">♧ Registered Voters</a>
        <a class="active" href="reports.php">▤ Reports & Results</a>
        <a href="settings.php">⚙ Settings</a>
        <a href="../logout.php">↪ Logout</a>
    </nav>
</aside>

<main class="main">

    <header class="topbar">
        <div>
            <h1>Reports & Results</h1>
            <p class="subtitle">Election performance, voter participation and completed election results.</p>
        </div>

        <a class="back" href="dashboard.php">← Admin Dashboard</a>
    </header>

    <section class="stats">
        <div class="stat">
            <small>Total Elections</small>
            <strong><?= $totalElections ?></strong>
        </div>

        <div class="stat">
            <small>Completed Elections</small>
            <strong><?= $completedElections ?></strong>
        </div>

        <div class="stat">
            <small>Registered Voters</small>
            <strong><?= $totalVoters ?></strong>
        </div>

        <div class="stat">
            <small>Completed-Election Participation</small>
            <strong><?= $participationRate ?>%</strong>
        </div>
    </section>

    <section class="panel">
        <div class="panel-heading">
            <h2>Election Overview</h2>

            <button class="btn btn-green export-button" onclick="window.print()">
                Print Report
            </button>
        </div>

        <p class="subtitle" style="margin-bottom:18px">
            Participation counts represent recorded voter participation across each election.
        </p>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Election</th>
                        <th>Category</th>
                        <th>Start Date</th>
                        <th>End Date</th>
                        <th>Status</th>
                        <th>Approved Candidates</th>
                        <th>Participations</th>
                    </tr>
                </thead>

                <tbody>
                <?php if (!$elections): ?>
                    <tr><td colspan="7">No elections have been created yet.</td></tr>
                <?php endif; ?>

                <?php foreach ($elections as $election): ?>
                    <tr>
                        <td><strong><?= e($election['title']) ?></strong></td>
                        <td><?= e(ucfirst($election['election_type'])) ?></td>
                        <td><?= e(reportDate($election['start_date'])) ?></td>
                        <td><?= e(reportDate($election['end_date'])) ?></td>
                        <td>
                            <span class="status <?= reportStatusClass($election['status']) ?>">
                                <?= e($election['status']) ?>
                            </span>
                        </td>
                        <td><?= (int)$election['candidate_count'] ?></td>
                        <td><?= (int)$election['participation_count'] ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="panel">
        <div class="panel-heading">
            <h2>Completed Election Results</h2>

            <a class="btn export-button" href="reports.php?export=csv">
                Export CSV
            </a>
        </div>

        <div class="notice">
            Results are displayed only for elections marked as completed.
            Active and scheduled election results remain hidden.
            Candidate totals are calculated from ballot records.
        </div>

        <?php if (!$resultsByElection): ?>
            <p class="empty">
                No completed election results are available yet.
                Once an election is completed, its candidate totals will appear here.
            </p>
        <?php endif; ?>

        <?php foreach ($resultsByElection as $electionId => $result): ?>

            <div class="result-card">
                <div class="result-title">
                    <h3><?= e($result['title']) ?></h3>
                    <span class="status success">Completed</span>
                </div>

                <?php
                $totalVotes = (int)$result['total_votes'];
                $highestVotes = 0;

                foreach ($result['candidates'] as $candidate) {
                    $highestVotes = max(
                        $highestVotes,
                        (int)$candidate['vote_total']
                    );
                }
                ?>

                <?php foreach ($result['candidates'] as $candidate): ?>

                    <?php
                    $votes = (int)$candidate['vote_total'];

                    $percentage = $totalVotes > 0
                        ? round(($votes / $totalVotes) * 100, 1)
                        : 0;

                    $barWidth = $highestVotes > 0
                        ? round(($votes / $highestVotes) * 100, 1)
                        : 0;
                    ?>

                    <div class="candidate-result">
                        <div>
                            <div class="candidate-name">
                                <?= e($candidate['candidate_name']) ?>
                            </div>

                            <div class="candidate-symbol">
                                Symbol: <?= e($candidate['symbol_name'] ?? 'Not specified') ?>
                            </div>
                        </div>

                        <div class="bar-track">
                            <div class="bar-fill" style="width:<?= $barWidth ?>%"></div>
                        </div>

                        <div class="vote-number">
                            <?= number_format($votes) ?>
                            <div class="candidate-symbol"><?= $percentage ?>%</div>
                        </div>
                    </div>

                <?php endforeach; ?>

                <div class="result-total">
                    <span>Total Recorded Ballots</span>
                    <span><?= number_format($totalVotes) ?></span>
                </div>
            </div>

        <?php endforeach; ?>

    </section>

    <section class="panel">
        <h2>Reporting Information</h2>

        <p class="subtitle" style="line-height:1.8">
            VoteSphere reports use separate data sources for voter participation
            and candidate ballot totals. Participation is counted from
            <strong>voting_records</strong>, while candidate totals are counted
            from <strong>ballots</strong>.
        </p>

        <div class="notice" style="margin-top:18px;margin-bottom:0">
            <strong>Read-only protection:</strong>
            This reporting page does not provide any operation to create,
            edit, delete or manipulate submitted votes or ballots.
            Reports should still be independently audited before being used
            for official election decisions.
        </div>
    </section>

</main>
</body>
</html>
