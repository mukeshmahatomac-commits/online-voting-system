
<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireRole('admin');

if (!isset($pdo) || !$pdo instanceof PDO) {
    die('Database connection unavailable.');
}

$message = '';
$error = '';

$adminId = currentUserId();

$stmt = $pdo->prepare(
    "SELECT id, full_name, email, phone, status, created_at
     FROM users
     WHERE id = ? AND role = 'admin'
     LIMIT 1"
);
$stmt->execute([$adminId]);
$admin = $stmt->fetch();

if (!$admin) {
    http_response_code(403);
    exit('Administrator account not found.');
}

function settingsAudit(PDO $pdo, string $action, string $details): void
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
        error_log('Settings audit error: ' . $e->getMessage());
    }
}

// PROCESS SETTINGS FORMS
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!verifyCsrfToken()) {
            throw new RuntimeException('Your session expired. Refresh the page and try again.');
        }

        $action = $_POST['action'] ?? '';

        // UPDATE ADMINISTRATOR PROFILE
        if ($action === 'update_profile') {
            $name = trim($_POST['full_name'] ?? '');
            $email = strtolower(trim($_POST['email'] ?? ''));
            $phone = trim($_POST['phone'] ?? '');

            if ($name === '') {
                throw new RuntimeException('Administrator name is required.');
            }

            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('Enter a valid email address.');
            }

            $check = $pdo->prepare(
                "SELECT id FROM users WHERE email = ? AND id <> ?"
            );
            $check->execute([$email, $adminId]);

            if ($check->fetch()) {
                throw new RuntimeException('This email address is already in use.');
            }

            $check = $pdo->prepare(
                "SELECT id FROM users WHERE phone = ? AND id <> ?"
            );
            $check->execute([$phone, $adminId]);

            if ($phone !== '' && $check->fetch()) {
                throw new RuntimeException('This phone number is already in use.');
            }

            $stmt = $pdo->prepare(
                "UPDATE users
                 SET full_name = ?, email = ?, phone = ?
                 WHERE id = ? AND role = 'admin'"
            );

            $stmt->execute([
                $name,
                $email,
                $phone !== '' ? $phone : null,
                $adminId
            ]);

            $_SESSION['user_name'] = $name;

            settingsAudit(
                $pdo,
                'admin_profile_updated',
                'Administrator profile information updated.'
            );

            $message = 'Administrator profile updated successfully.';
        }

        // CHANGE ADMINISTRATOR PASSWORD
        elseif ($action === 'change_password') {
            $currentPassword = $_POST['current_password'] ?? '';
            $newPassword = $_POST['new_password'] ?? '';
            $confirmPassword = $_POST['confirm_password'] ?? '';

            $stmt = $pdo->prepare(
                "SELECT password_hash
                 FROM users
                 WHERE id = ? AND role = 'admin'
                 LIMIT 1"
            );
            $stmt->execute([$adminId]);
            $account = $stmt->fetch();

            if (!$account || !password_verify($currentPassword, $account['password_hash'])) {
                throw new RuntimeException('Your current password is incorrect.');
            }

            if (strlen($newPassword) < 12) {
                throw new RuntimeException('New password must contain at least 12 characters.');
            }

            if ($newPassword !== $confirmPassword) {
                throw new RuntimeException('New password and confirmation do not match.');
            }

            if (password_verify($newPassword, $account['password_hash'])) {
                throw new RuntimeException('Choose a password different from your current password.');
            }

            $newHash = password_hash($newPassword, PASSWORD_DEFAULT);

            $stmt = $pdo->prepare(
                "UPDATE users
                 SET password_hash = ?
                 WHERE id = ? AND role = 'admin'"
            );
            $stmt->execute([$newHash, $adminId]);

            // Invalidate other sessions when supported by the application.
            session_regenerate_id(true);

            settingsAudit(
                $pdo,
                'admin_password_changed',
                'Administrator password changed.'
            );

            $message = 'Password changed successfully. Please keep your new password safe.';
        }

        else {
            throw new RuntimeException('Invalid settings request.');
        }

        // Refresh administrator details after a successful profile update.
        $stmt = $pdo->prepare(
            "SELECT id, full_name, email, phone, status, created_at
             FROM users
             WHERE id = ? AND role = 'admin'
             LIMIT 1"
        );
        $stmt->execute([$adminId]);
        $admin = $stmt->fetch();

    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Settings | VoteSphere Admin</title>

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
    max-width:1250px;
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

h3 { font-size:15px; margin:0 0 8px; }

.subtitle { color:var(--muted); margin:0; }

.back { color:var(--green); font-weight:700; }

.panel {
    background:white;
    border:1px solid var(--border);
    border-radius:16px;
    padding:25px;
    margin-bottom:22px;
}

.panel-description {
    color:var(--muted);
    font-size:13px;
    line-height:1.7;
    margin:-8px 0 20px;
}

.form-grid {
    display:grid;
    grid-template-columns:repeat(2,minmax(0,1fr));
    gap:16px;
}

.field {
    display:flex;
    flex-direction:column;
    gap:8px;
}

.field.full { grid-column:1/-1; }

label {
    font-size:13px;
    font-weight:700;
}

input {
    width:100%;
    padding:13px;
    border:1px solid #DDE3DC;
    border-radius:9px;
    font:inherit;
    background:white;
}

input:focus {
    outline:2px solid var(--lilac);
    border-color:#9A7CC4;
}

button {
    border:0;
    border-radius:9px;
    background:var(--scarlet);
    color:white;
    padding:13px 19px;
    font-weight:700;
    cursor:pointer;
}

button:hover { filter:brightness(.93); }

.notice {
    padding:15px 18px;
    border-radius:10px;
    margin-bottom:20px;
}

.notice.success { background:var(--light-green); color:#205B35; }

.notice.error { background:#FCE8EC; color:#A20F2E; }

.info-grid {
    display:grid;
    grid-template-columns:repeat(2,minmax(0,1fr));
    gap:14px;
}

.info-card {
    padding:18px;
    background:#FAFAF6;
    border:1px solid var(--border);
    border-radius:12px;
}

.info-card small {
    display:block;
    color:var(--muted);
    margin-bottom:8px;
}

.info-card strong {
    font-size:14px;
    overflow-wrap:anywhere;
}

.security-note {
    padding:17px;
    border-radius:12px;
    background:#F3EDFC;
    color:#614B85;
    font-size:13px;
    line-height:1.7;
}

.brand-preview {
    display:flex;
    align-items:center;
    gap:15px;
    padding:20px;
    background:#183C2B;
    color:white;
    border-radius:13px;
}

.brand-icon {
    width:48px;
    height:48px;
    display:grid;
    place-items:center;
    border-radius:14px;
    background:var(--rose);
    color:#183C2B;
    font-size:24px;
    font-weight:800;
}

.brand-preview strong { font-size:21px; }

.brand-preview strong span { color:var(--rose); }

.brand-preview small {
    display:block;
    margin-top:5px;
    color:#DCE8DF;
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
    .form-grid,.info-grid { grid-template-columns:1fr; }
    .topbar { align-items:flex-start; flex-direction:column; }
    .main { padding:14px; }
    .panel { padding:18px; }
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
        <a href="reports.php">▤ Reports & Results</a>
        <a class="active" href="settings.php">⚙ Settings</a>
        <a href="../logout.php">↪ Logout</a>
    </nav>
</aside>

<main class="main">

    <header class="topbar">
        <div>
            <h1>Settings</h1>
            <p class="subtitle">Manage your administrator account and application information.</p>
        </div>

        <a class="back" href="dashboard.php">← Admin Dashboard</a>
    </header>

    <?php if ($message): ?>
        <div class="notice success"><?= e($message) ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="notice error"><?= e($error) ?></div>
    <?php endif; ?>

    <section class="panel">
        <h2>Administrator Profile</h2>

        <p class="panel-description">
            Update the personal details associated with your administrator account.
        </p>

        <form method="POST">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="update_profile">

            <div class="form-grid">

                <div class="field">
                    <label>Full Name</label>
                    <input
                        type="text"
                        name="full_name"
                        value="<?= e($admin['full_name']) ?>"
                        maxlength="150"
                        required
                    >
                </div>

                <div class="field">
                    <label>Email Address</label>
                    <input
                        type="email"
                        name="email"
                        value="<?= e($admin['email']) ?>"
                        required
                    >
                </div>

                <div class="field">
                    <label>Phone Number</label>
                    <input
                        type="tel"
                        name="phone"
                        value="<?= e($admin['phone'] ?? '') ?>"
                        placeholder="Enter phone number"
                    >
                </div>

                <div class="field">
                    <label>Account Role</label>
                    <input type="text" value="Administrator" disabled>
                </div>

                <div class="field full">
                    <button type="submit">Save Profile Changes</button>
                </div>

            </div>
        </form>
    </section>

    <section class="panel">
        <h2>Change Administrator Password</h2>

        <p class="panel-description">
            Use your current password to authorize a password change.
            Choose a strong password with at least 12 characters.
        </p>

        <form method="POST">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="change_password">

            <div class="form-grid">

                <div class="field full">
                    <label>Current Password</label>
                    <input
                        type="password"
                        name="current_password"
                        autocomplete="current-password"
                        required
                    >
                </div>

                <div class="field">
                    <label>New Password</label>
                    <input
                        type="password"
                        name="new_password"
                        minlength="12"
                        autocomplete="new-password"
                        required
                    >
                </div>

                <div class="field">
                    <label>Confirm New Password</label>
                    <input
                        type="password"
                        name="confirm_password"
                        minlength="12"
                        autocomplete="new-password"
                        required
                    >
                </div>

                <div class="field full">
                    <button type="submit">Change Password</button>
                </div>

            </div>
        </form>
    </section>

    <section class="panel">
        <h2>Application Branding</h2>

        <p class="panel-description">
            Current VoteSphere application identity and visual theme.
            These details are informational and do not change your application configuration.
        </p>

        <div class="brand-preview">
            <div class="brand-icon">V</div>

            <div>
                <strong>Vote<span>Sphere</span></strong>
                <small>A Better Tomorrow Begins With Your Vote.</small>
            </div>
        </div>

        <div class="info-grid" style="margin-top:17px">
            <div class="info-card">
                <small>Application Name</small>
                <strong>VoteSphere</strong>
            </div>

            <div class="info-card">
                <small>Application Type</small>
                <strong>Online Voting Platform</strong>
            </div>

            <div class="info-card">
                <small>Primary Colour</small>
                <strong>Scarlet — #C2183A</strong>
            </div>

            <div class="info-card">
                <small>Secondary Colours</small>
                <strong>Rose Pink, Lilac and Leaf Green</strong>
            </div>
        </div>
    </section>

    <section class="panel">
        <h2>Account Information</h2>

        <div class="info-grid">

            <div class="info-card">
                <small>Administrator ID</small>
                <strong>#<?= (int)$admin['id'] ?></strong>
            </div>

            <div class="info-card">
                <small>Account Status</small>
                <strong><?= e(ucfirst($admin['status'])) ?></strong>
            </div>

            <div class="info-card">
                <small>Account Created</small>
                <strong>
                    <?= $admin['created_at']
                        ? e(date('d M Y', strtotime($admin['created_at'])))
                        : 'Not available' ?>
                </strong>
            </div>

            <div class="info-card">
                <small>Access Level</small>
                <strong>Administrator</strong>
            </div>

        </div>
    </section>

    <section class="panel">
        <h2>Security Information</h2>

        <div class="security-note">
            <strong>Protect your administrator account</strong>
            <ul>
                <li>Never share your administrator password.</li>
                <li>Use a unique password with at least 12 characters.</li>
                <li>Always log out when using a shared computer.</li>
                <li>Keep XAMPP, PHP and database software updated.</li>
                <li>Use HTTPS and secure server configuration before deployment.</li>
                <li>Back up your database and application files regularly.</li>
            </ul>

            <strong>Voting integrity</strong>
            <p>
                VoteSphere does not provide administrator controls for
                changing submitted ballots or vote records. Application-level
                restrictions must be reinforced with database permissions,
                independent audits and secure deployment practices.
            </p>
        </div>
    </section>

</main>
</body>
</html>
