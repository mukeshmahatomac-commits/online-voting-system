
<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireRole('admin');

if (!isset($pdo) || !$pdo instanceof PDO) {
    die('Database connection unavailable.');
}

$message = '';
$error = '';

function voterAdminLog(PDO $pdo, string $action, string $details): void
{
    try {
        $stmt = $pdo->prepare(
            "INSERT INTO audit_logs
            (user_id, action, details, ip_address, created_at)
            VALUES (?, ?, ?, ?, NOW())"
        );

        $stmt->execute([
            currentUserId(),
            $action,
            $details,
            $_SERVER['REMOTE_ADDR'] ?? null
        ]);
    } catch (Throwable $e) {
        error_log('Voter audit log error: ' . $e->getMessage());
    }
}

// PROCESS ADMIN ACTIONS
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!verifyCsrfToken()) {
            throw new RuntimeException('Your session expired. Refresh the page and try again.');
        }

        $action = $_POST['action'] ?? '';
        $voterId = (int) ($_POST['voter_id'] ?? 0);

        if ($voterId < 1) {
            throw new RuntimeException('Invalid voter account.');
        }

        // Confirm that this is a voter account.
        $stmt = $pdo->prepare(
            "SELECT id, full_name FROM users
             WHERE id = ? AND role = 'voter'"
        );
        $stmt->execute([$voterId]);
        $voter = $stmt->fetch();

        if (!$voter) {
            throw new RuntimeException('Voter account not found.');
        }

        // UPDATE ACCOUNT STATUS
        if ($action === 'account_status') {
            $status = $_POST['status'] ?? '';

            if (!in_array($status, ['active', 'inactive', 'blocked'], true)) {
                throw new RuntimeException('Invalid account status.');
            }

            $stmt = $pdo->prepare(
                "UPDATE users SET status = ? WHERE id = ? AND role = 'voter'"
            );
            $stmt->execute([$status, $voterId]);

            voterAdminLog(
                $pdo,
                'voter_account_status_changed',
                'Voter ID ' . $voterId . ' status changed to ' . $status
            );

            $message = 'Voter account status updated successfully.';
        }

        // UPDATE VOTER VERIFICATION
        elseif ($action === 'verification_status') {
            $verification = $_POST['verification_status'] ?? '';

            if (!in_array($verification, ['pending', 'verified', 'rejected'], true)) {
                throw new RuntimeException('Invalid verification status.');
            }

            $stmt = $pdo->prepare(
                "UPDATE voter_profiles
                 SET verification_status = ?
                 WHERE user_id = ?"
            );
            $stmt->execute([$verification, $voterId]);

            if ($stmt->rowCount() === 0) {
                $check = $pdo->prepare(
                    "SELECT id FROM voter_profiles WHERE user_id = ?"
                );
                $check->execute([$voterId]);

                if (!$check->fetch()) {
                    throw new RuntimeException('This voter does not have a voter profile.');
                }
            }

            voterAdminLog(
                $pdo,
                'voter_verification_changed',
                'Voter ID ' . $voterId . ' verification changed to ' . $verification
            );

            $message = 'Voter verification status updated successfully.';
        }

        else {
            throw new RuntimeException('Invalid administrative action.');
        }

    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

// SEARCH
$search = trim($_GET['search'] ?? '');

$sql = "
    SELECT
        u.id,
        u.full_name,
        u.email,
        u.phone,
        u.status AS account_status,
        u.created_at,
        vp.voter_reference,
        vp.date_of_birth,
        vp.address,
        vp.verification_status
    FROM users u
    LEFT JOIN voter_profiles vp ON vp.user_id = u.id
    WHERE u.role = 'voter'
";

$params = [];

if ($search !== '') {
    $sql .= "
        AND (
            u.full_name LIKE ?
            OR u.email LIKE ?
            OR vp.voter_reference LIKE ?
        )
    ";

    $term = '%' . $search . '%';
    $params = [$term, $term, $term];
}

$sql .= " ORDER BY u.created_at DESC LIMIT 200";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$voters = $stmt->fetchAll();

// STATISTICS
$totalVoters = (int) $pdo->query(
    "SELECT COUNT(*) FROM users WHERE role = 'voter'"
)->fetchColumn();

$activeVoters = (int) $pdo->query(
    "SELECT COUNT(*) FROM users WHERE role = 'voter' AND status = 'active'"
)->fetchColumn();

$verifiedVoters = (int) $pdo->query(
    "SELECT COUNT(*)
     FROM voter_profiles vp
     JOIN users u ON u.id = vp.user_id
     WHERE u.role = 'voter' AND vp.verification_status = 'verified'"
)->fetchColumn();

$pendingVoters = (int) $pdo->query(
    "SELECT COUNT(*)
     FROM voter_profiles vp
     JOIN users u ON u.id = vp.user_id
     WHERE u.role = 'voter' AND vp.verification_status = 'pending'"
)->fetchColumn();

function voterStatusClass(string $status): string
{
    return match ($status) {
        'active', 'verified' => 'success',
        'blocked', 'inactive', 'rejected' => 'danger',
        default => 'pending'
    };
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Registered Voters | VoteSphere Admin</title>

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

.notice {
    padding:14px 17px;
    border-radius:10px;
    margin-bottom:18px;
}

.notice.success { background:var(--light-green); color:#205B35; }

.notice.error { background:#FCE8EC; color:#A20F2E; }

.search-form {
    display:flex;
    gap:10px;
    margin-top:18px;
}

input,select {
    padding:11px;
    border:1px solid #DDE3DC;
    border-radius:9px;
    font:inherit;
    background:white;
    min-width:0;
}

.search-form input { flex:1; }

button,.btn {
    border:0;
    border-radius:9px;
    background:var(--scarlet);
    color:white;
    padding:11px 15px;
    font-weight:700;
    cursor:pointer;
}

.btn-green { background:var(--green); }

.btn-soft { background:var(--light-green); color:var(--green); }

.btn-danger { background:#FCE8EC; color:#A20F2E; }

.table-wrap { overflow-x:auto; }

table {
    width:100%;
    border-collapse:collapse;
    min-width:1050px;
}

th,td {
    text-align:left;
    padding:14px 12px;
    border-bottom:1px solid var(--border);
    font-size:13px;
    vertical-align:top;
}

th {
    color:var(--muted);
    font-size:12px;
    text-transform:uppercase;
    letter-spacing:.04em;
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

.status.danger { background:#FCE8EC; color:#A20F2E; }

.action-form {
    display:flex;
    flex-direction:column;
    gap:7px;
    min-width:135px;
}

.action-form select { width:100%; }

.action-form button { width:100%; }

.name { font-weight:700; }

.muted { color:var(--muted); margin-top:5px; }

.privacy-note {
    background:#F3EDFC;
    color:#614B85;
    padding:15px;
    border-radius:10px;
    margin-top:15px;
    font-size:13px;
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
    .search-form { flex-direction:column; }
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
        <a class="active" href="voters.php">♧ Registered Voters</a>
        <a href="reports.php">▤ Reports & Results</a>
        <a href="settings.php">⚙ Settings</a>
        <a href="../logout.php">↪ Logout</a>
    </nav>
</aside>

<main class="main">

    <header class="topbar">
        <div>
            <h1>Registered Voters</h1>
            <p class="subtitle">Review voter registrations, verification and account status.</p>
        </div>

        <a class="back" href="dashboard.php">← Admin Dashboard</a>
    </header>

    <?php if ($message): ?>
        <div class="notice success"><?= e($message) ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="notice error"><?= e($error) ?></div>
    <?php endif; ?>

    <section class="stats">
        <div class="stat">
            <small>Total Registered Voters</small>
            <strong><?= $totalVoters ?></strong>
        </div>

        <div class="stat">
            <small>Active Accounts</small>
            <strong><?= $activeVoters ?></strong>
        </div>

        <div class="stat">
            <small>Verified Voters</small>
            <strong><?= $verifiedVoters ?></strong>
        </div>

        <div class="stat">
            <small>Pending Verification</small>
            <strong><?= $pendingVoters ?></strong>
        </div>
    </section>

    <section class="panel">
        <h2>Search Registered Voters</h2>

        <form method="GET" class="search-form">
            <input
                type="search"
                name="search"
                value="<?= e($search) ?>"
                placeholder="Search by name, email or voter reference..."
            >

            <button type="submit">Search Voters</button>

            <a href="voters.php" class="btn btn-soft">Clear</a>
        </form>

        <div class="privacy-note">
            <strong>Privacy protection:</strong>
            This page displays registration and verification information only.
            Individual ballot choices and submitted votes are not accessible here.
        </div>
    </section>

    <section class="panel">
        <h2>Voter Directory</h2>

        <p class="subtitle" style="margin-bottom:18px">
            Showing up to 200 matching voter accounts.
        </p>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Voter</th>
                        <th>Voter Reference</th>
                        <th>Contact</th>
                        <th>Address</th>
                        <th>Registration Date</th>
                        <th>Verification</th>
                        <th>Account</th>
                        <th>Manage Verification</th>
                        <th>Manage Account</th>
                    </tr>
                </thead>

                <tbody>
                <?php if (!$voters): ?>
                    <tr>
                        <td colspan="9">No registered voters found.</td>
                    </tr>
                <?php endif; ?>

                <?php foreach ($voters as $voter): ?>
                    <tr>
                        <td>
                            <div class="name"><?= e($voter['full_name']) ?></div>
                            <div class="muted">ID: <?= (int)$voter['id'] ?></div>
                        </td>

                        <td><?= e($voter['voter_reference'] ?? 'Not provided') ?></td>

                        <td>
                            <?= e($voter['email']) ?>
                            <?php if (!empty($voter['phone'])): ?>
                                <div class="muted"><?= e($voter['phone']) ?></div>
                            <?php endif; ?>
                        </td>

                        <td><?= e($voter['address'] ?? 'Not provided') ?></td>

                        <td>
                            <?= !empty($voter['created_at'])
                                ? e(date('d M Y', strtotime($voter['created_at'])))
                                : '—' ?>
                        </td>

                        <td>
                            <?php if ($voter['verification_status']): ?>
                                <span class="status <?= voterStatusClass($voter['verification_status']) ?>">
                                    <?= e($voter['verification_status']) ?>
                                </span>
                            <?php else: ?>
                                <span class="status pending">No profile</span>
                            <?php endif; ?>
                        </td>

                        <td>
                            <span class="status <?= voterStatusClass($voter['account_status']) ?>">
                                <?= e($voter['account_status']) ?>
                            </span>
                        </td>

                        <td>
                            <?php if ($voter['voter_reference'] !== null): ?>
                                <form method="POST" class="action-form">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="verification_status">
                                    <input type="hidden" name="voter_id" value="<?= (int)$voter['id'] ?>">

                                    <select name="verification_status">
                                        <option value="pending" <?= $voter['verification_status'] === 'pending' ? 'selected' : '' ?>>Pending</option>
                                        <option value="verified" <?= $voter['verification_status'] === 'verified' ? 'selected' : '' ?>>Verified</option>
                                        <option value="rejected" <?= $voter['verification_status'] === 'rejected' ? 'selected' : '' ?>>Rejected</option>
                                    </select>

                                    <button class="btn-green" type="submit">Save</button>
                                </form>
                            <?php else: ?>
                                <span class="muted">Profile unavailable</span>
                            <?php endif; ?>
                        </td>

                        <td>
                            <form method="POST" class="action-form">
                                <?= csrfField() ?>
                                <input type="hidden" name="action" value="account_status">
                                <input type="hidden" name="voter_id" value="<?= (int)$voter['id'] ?>">

                                <select name="status">
                                    <option value="active" <?= $voter['account_status'] === 'active' ? 'selected' : '' ?>>Active</option>
                                    <option value="inactive" <?= $voter['account_status'] === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                                    <option value="blocked" <?= $voter['account_status'] === 'blocked' ? 'selected' : '' ?>>Blocked</option>
                                </select>

                                <button class="btn-danger" type="submit">Update</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

</main>
</body>
</html>
