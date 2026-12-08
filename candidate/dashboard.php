
<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireRole('candidate');

$adminId = currentUserId();

$stmt = $pdo->prepare(
    "SELECT u.full_name, u.email, u.phone, u.status,
            cp.id AS profile_id, cp.biography, cp.photo
     FROM users u
     LEFT JOIN candidate_profiles cp ON cp.user_id = u.id
     WHERE u.id = ? AND u.role = 'candidate'
     LIMIT 1"
);
$stmt->execute([$adminId]);
$candidate = $stmt->fetch();

if (!$candidate) {
    http_response_code(404);
    exit('Candidate profile not found.');
}

$stmt = $pdo->prepare(
    "SELECT e.title, e.election_type, e.start_date, e.end_date,
            e.status AS election_status,
            ec.id AS assignment_id,
            ec.symbol_name, ec.symbol_image, ec.manifesto,
            ec.approval_status
     FROM election_candidates ec
     JOIN elections e ON e.id = ec.election_id
     WHERE ec.candidate_id = ?
     ORDER BY e.created_at DESC"
);
$stmt->execute([$candidate['profile_id']]);
$elections = $stmt->fetchAll();

$totalElections = count($elections);
$approved = 0;
$pending = 0;
$rejected = 0;

foreach ($elections as $election) {
    if ($election['approval_status'] === 'approved') $approved++;
    if ($election['approval_status'] === 'pending') $pending++;
    if ($election['approval_status'] === 'rejected') $rejected++;
}

function candidateStatusClass(string $status): string {
    return match ($status) {
        'approved' => 'approved',
        'rejected' => 'rejected',
        default => 'pending'
    };
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Candidate Dashboard | VoteSphere</title>

<style>
:root {
    --scarlet:#C2183A;
    --rose:#F4A6B8;
    --lilac:#C9B6E4;
    --green:#287A45;
    --light-green:#E8F3E8;
    --cream:#FFFAF0;
    --ink:#26352D;
    --muted:#718078;
    --border:#E9E9E2;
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
    padding:28px 18px;
    background:#183C2B;
    color:white;
}

.brand {
    font-size:25px;
    font-weight:800;
    margin:0 12px 35px;
}

.brand span { color:var(--rose); }

.nav a {
    display:block;
    padding:14px;
    margin:7px 0;
    border-radius:10px;
    color:#E6EFE8;
}

.nav a.active,.nav a:hover {
    background:#2C6244;
    color:white;
}

.main {
    margin-left:245px;
    padding:32px;
    max-width:1450px;
}

.topbar {
    display:flex;
    justify-content:space-between;
    align-items:center;
    gap:15px;
    margin-bottom:25px;
}

h1 { margin:0 0 8px; font-size:29px; }

.subtitle { color:var(--muted); margin:0; }

.logout {
    padding:11px 17px;
    background:#FCE8EC;
    color:var(--scarlet);
    border-radius:9px;
    font-weight:700;
}

.welcome {
    background:linear-gradient(120deg,#183C2B,#287A45);
    color:white;
    border-radius:18px;
    padding:30px;
    margin-bottom:25px;
    position:relative;
    overflow:hidden;
}

.welcome h2 { font-size:25px; margin:0 0 10px; }

.welcome p {
    color:#E2EEE5;
    margin:0;
    line-height:1.7;
}

.stats {
    display:grid;
    grid-template-columns:repeat(4,minmax(0,1fr));
    gap:17px;
    margin-bottom:25px;
}

.stat {
    padding:21px;
    background:white;
    border:1px solid var(--border);
    border-radius:14px;
}

.stat small { color:var(--muted); }

.stat strong {
    display:block;
    font-size:27px;
    margin-top:11px;
}

.panel {
    background:white;
    border:1px solid var(--border);
    border-radius:15px;
    padding:24px;
    margin-bottom:23px;
}

.panel h2 { margin:0 0 20px; font-size:20px; }

.profile {
    display:flex;
    gap:20px;
    align-items:center;
}

.avatar {
    width:95px;
    height:95px;
    border-radius:16px;
    object-fit:cover;
    background:#F3EAF9;
}

.profile-details p {
    color:var(--muted);
    font-size:14px;
    margin:7px 0;
    overflow-wrap:anywhere;
}

.profile-details h3 { margin:0 0 8px; font-size:20px; }

.status {
    display:inline-block;
    padding:6px 10px;
    border-radius:20px;
    font-size:12px;
    font-weight:700;
    text-transform:capitalize;
}

.approved { background:var(--light-green); color:var(--green); }
.pending { background:#FFF2D9; color:#956300; }
.rejected { background:#FCE8EC; color:var(--scarlet); }

.election-list {
    display:grid;
    grid-template-columns:repeat(2,minmax(0,1fr));
    gap:17px;
}

.election {
    border:1px solid var(--border);
    border-radius:13px;
    padding:20px;
}

.election h3 { margin:0 0 9px; font-size:17px; }

.election p {
    color:var(--muted);
    font-size:13px;
    line-height:1.6;
}

.symbol {
    width:65px;
    height:65px;
    object-fit:contain;
    margin:12px 0;
    background:#FAFAF6;
    padding:7px;
    border-radius:10px;
}

.empty {
    text-align:center;
    padding:35px 15px;
    background:#FAFAF6;
    border-radius:12px;
    color:var(--muted);
}

.notice {
    font-size:13px;
    color:#614B85;
    background:#F3EDFC;
    padding:15px;
    border-radius:10px;
    line-height:1.6;
}

@media(max-width:1000px) {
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
        gap:5px;
        overflow:auto;
    }

    .nav a { white-space:nowrap; }

    .main { margin:0; padding:20px; }
}

@media(max-width:600px) {
    .stats,.election-list { grid-template-columns:1fr; }
    .topbar { align-items:flex-start; flex-direction:column; }
    .profile { align-items:flex-start; flex-direction:column; }
    .main { padding:14px; }
}
</style>
</head>

<body>

<aside class="sidebar">
    <div class="brand">Vote<span>Sphere</span></div>

    <nav class="nav">
        <a class="active" href="dashboard.php">⌂ Dashboard</a>
        <a href="#profile">♙ My Profile</a>
        <a href="#elections">▣ My Elections</a>
        <a href="../index.php">⌂ Public Website</a>
        <a href="../logout.php">↪ Logout</a>
    </nav>
</aside>

<main class="main">

    <header class="topbar">
        <div>
            <h1>Candidate Dashboard</h1>
            <p class="subtitle">Manage your candidate profile and election participation.</p>
        </div>

        <a href="../logout.php" class="logout">Logout ↗</a>
    </header>

    <section class="welcome">
        <h2>Welcome, <?= e($candidate['full_name']) ?>! 👋</h2>
        <p>
            Your voice and ideas matter. Keep your candidate information
            updated and follow your election participation status here.
        </p>
    </section>

    <section class="stats">

        <div class="stat">
            <small>Assigned Elections</small>
            <strong><?= $totalElections ?></strong>
        </div>

        <div class="stat">
            <small>Approved Applications</small>
            <strong><?= $approved ?></strong>
        </div>

        <div class="stat">
            <small>Pending Applications</small>
            <strong><?= $pending ?></strong>
        </div>

        <div class="stat">
            <small>Rejected Applications</small>
            <strong><?= $rejected ?></strong>
        </div>

    </section>

    <section class="panel" id="profile">
        <h2>My Candidate Profile</h2>

        <div class="profile">

            <?php if (!empty($candidate['photo'])): ?>
                <img
                    class="avatar"
                    src="../<?= e($candidate['photo']) ?>"
                    alt="Candidate profile photo"
                >
            <?php else: ?>
                <div class="avatar" style="display:grid;place-items:center;font-size:35px">♙</div>
            <?php endif; ?>

            <div class="profile-details">
                <h3><?= e($candidate['full_name']) ?></h3>
                <p>Email: <?= e($candidate['email']) ?></p>
                <p>Phone: <?= e($candidate['phone'] ?? 'Not provided') ?></p>
                <p>Account Status:
                    <span class="status approved"><?= e($candidate['status']) ?></span>
                </p>
            </div>

        </div>

        <div style="margin-top:20px">
            <h3>Biography</h3>
            <p style="color:#718078;line-height:1.7">
                <?= !empty($candidate['biography'])
                    ? nl2br(e($candidate['biography']))
                    : 'You have not added your candidate biography yet.' ?>
            </p>
        </div>

        <div class="notice">
            Candidate profile editing will be available through the dedicated
            profile management feature. Contact the administrator if your
            profile information needs correction.
        </div>
    </section>

    <section class="panel" id="elections">
        <h2>My Election Participation</h2>

        <?php if ($elections): ?>

            <div class="election-list">

                <?php foreach ($elections as $election): ?>

                    <article class="election">

                        <h3><?= e($election['title']) ?></h3>

                        <p>
                            Election Type:
                            <?= e(ucfirst($election['election_type'])) ?>
                        </p>

                        <p>
                            Election Status:
                            <?= e(ucfirst($election['election_status'])) ?>
                        </p>

                        <p>
                            Start:
                            <?= e(date('d M Y', strtotime($election['start_date']))) ?>
                        </p>

                        <p>
                            End:
                            <?= e(date('d M Y', strtotime($election['end_date']))) ?>
                        </p>

                        <span class="status <?= candidateStatusClass($election['approval_status']) ?>">
                            <?= e($election['approval_status']) ?>
                        </span>

                        <?php if (!empty($election['symbol_image'])): ?>
                            <div>
                                <img
                                    class="symbol"
                                    src="../<?= e($election['symbol_image']) ?>"
                                    alt="Election symbol"
                                >
                            </div>
                        <?php endif; ?>

                        <?php if (!empty($election['symbol_name'])): ?>
                            <strong><?= e($election['symbol_name']) ?></strong>
                        <?php endif; ?>

                        <?php if (!empty($election['manifesto'])): ?>
                            <p><?= nl2br(e($election['manifesto'])) ?></p>
                        <?php endif; ?>

                    </article>

                <?php endforeach; ?>

            </div>

        <?php else: ?>

            <div class="empty">
                <h3>No Election Assignments Yet</h3>
                <p>
                    Your election assignments will appear here
                    after an administrator adds your candidate profile to an election.
                </p>
            </div>

        <?php endif; ?>

    </section>

    <p style="text-align:center;color:#8A938D;font-size:12px">
        © <?= date('Y') ?> VoteSphere. All rights reserved.
    </p>

</main>

</body>
</html>
