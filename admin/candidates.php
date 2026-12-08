
<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireRole('admin');

$pdo = $pdo ?? null;

if (!$pdo instanceof PDO) {
    die('Database connection unavailable.');
}

$message = '';
$error = '';

function candidateUpload(string $field, string $folder): ?string
{
    if (
        !isset($_FILES[$field]) ||
        $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE
    ) {
        return null;
    }

    if ($_FILES[$field]['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('File upload failed.');
    }

    if ($_FILES[$field]['size'] > 3 * 1024 * 1024) {
        throw new RuntimeException('Images must be smaller than 3 MB.');
    }

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($_FILES[$field]['tmp_name']);

    $extensions = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp'
    ];

    if (!isset($extensions[$mime])) {
        throw new RuntimeException('Only JPG, PNG and WEBP images are allowed.');
    }

    $directory = __DIR__ . '/../assets/images/' . $folder;

    if (!is_dir($directory) &&
        !mkdir($directory, 0755, true) &&
        !is_dir($directory)) {
        throw new RuntimeException('Unable to create image directory.');
    }

    $filename = bin2hex(random_bytes(16)) . '.' . $extensions[$mime];

    if (!move_uploaded_file(
        $_FILES[$field]['tmp_name'],
        $directory . '/' . $filename
    )) {
        throw new RuntimeException('Unable to save uploaded image.');
    }

    return 'assets/images/' . $folder . '/' . $filename;
}

function candidateLog(PDO $pdo, string $action, string $details): void
{
    try {
        $stmt = $pdo->prepare(
            "INSERT INTO audit_logs (user_id, action, details, ip_address, created_at)
             VALUES (?, ?, ?, ?, NOW())"
        );

        $stmt->execute([
            currentUserId(),
            $action,
            $details,
            $_SERVER['REMOTE_ADDR'] ?? null
        ]);
    } catch (Throwable $e) {
        error_log('Candidate audit log error: ' . $e->getMessage());
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!verifyCsrfToken()) {
            throw new RuntimeException('Your session expired. Please refresh and try again.');
        }

        $action = $_POST['action'] ?? '';

        // CREATE A CANDIDATE ACCOUNT AND PROFILE
        if ($action === 'create_candidate') {
            $name = trim($_POST['full_name'] ?? '');
            $email = strtolower(trim($_POST['email'] ?? ''));
            $password = $_POST['password'] ?? '';
            $biography = trim($_POST['biography'] ?? '');

            if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('Enter a valid candidate name and email.');
            }

            if (strlen($password) < 12) {
                throw new RuntimeException('Candidate password must contain at least 12 characters.');
            }

            $check = $pdo->prepare("SELECT id FROM users WHERE email = ?");
            $check->execute([$email]);

            if ($check->fetch()) {
                throw new RuntimeException('This email address is already registered.');
            }

            $photo = candidateUpload('photo', 'candidates');

            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                "INSERT INTO users (full_name, email, password_hash, role, status, created_at)
                 VALUES (?, ?, ?, 'candidate', 'active', NOW())"
            );

            $stmt->execute([
                $name,
                $email,
                password_hash($password, PASSWORD_DEFAULT)
            ]);

            $userId = (int) $pdo->lastInsertId();

            $stmt = $pdo->prepare(
                "INSERT INTO candidate_profiles (user_id, biography, photo)
                 VALUES (?, ?, ?)"
            );

            $stmt->execute([$userId, $biography, $photo]);

            $pdo->commit();

            candidateLog($pdo, 'candidate_created', 'Created candidate account: ' . $email);
            $message = 'Candidate account and profile created successfully.';
        }

        // UPDATE CANDIDATE PROFILE
        elseif ($action === 'update_profile') {
            $profileId = (int) ($_POST['profile_id'] ?? 0);
            $biography = trim($_POST['biography'] ?? '');

            $stmt = $pdo->prepare(
                "SELECT id, photo FROM candidate_profiles WHERE id = ?"
            );
            $stmt->execute([$profileId]);
            $profile = $stmt->fetch();

            if (!$profile) {
                throw new RuntimeException('Candidate profile not found.');
            }

            $photo = candidateUpload('photo', 'candidates');
            $photo = $photo ?? $profile['photo'];

            $stmt = $pdo->prepare(
                "UPDATE candidate_profiles SET biography = ?, photo = ? WHERE id = ?"
            );
            $stmt->execute([$biography, $photo, $profileId]);

            candidateLog($pdo, 'candidate_profile_updated', 'Updated profile ID: ' . $profileId);
            $message = 'Candidate profile updated successfully.';
        }

        // ASSIGN CANDIDATE TO AN ELECTION
        elseif ($action === 'assign_candidate') {
            $profileId = (int) ($_POST['profile_id'] ?? 0);
            $electionId = (int) ($_POST['election_id'] ?? 0);
            $symbolName = trim($_POST['symbol_name'] ?? '');
            $manifesto = trim($_POST['manifesto'] ?? '');

            if ($profileId < 1 || $electionId < 1 || $symbolName === '') {
                throw new RuntimeException('Select a candidate, election and symbol name.');
            }

            $stmt = $pdo->prepare(
                "SELECT id FROM elections WHERE id = ? AND status IN ('draft', 'scheduled')"
            );
            $stmt->execute([$electionId]);

            if (!$stmt->fetch()) {
                throw new RuntimeException('Candidate assignment is only allowed for draft or scheduled elections.');
            }

            $symbolImage = candidateUpload('symbol_image', 'symbols');

            $check = $pdo->prepare(
                "SELECT id FROM election_candidates WHERE election_id = ? AND candidate_id = ?"
            );
            $check->execute([$electionId, $profileId]);

            if ($check->fetch()) {
                throw new RuntimeException('This candidate is already assigned to that election.');
            }

            $stmt = $pdo->prepare(
                "INSERT INTO election_candidates
                (election_id, candidate_id, symbol_name, symbol_image, manifesto, approval_status)
                VALUES (?, ?, ?, ?, ?, 'pending')"
            );

            $stmt->execute([
                $electionId,
                $profileId,
                $symbolName,
                $symbolImage,
                $manifesto
            ]);

            candidateLog($pdo, 'candidate_assigned', 'Profile ' . $profileId . ' assigned to election ' . $electionId);
            $message = 'Candidate assigned to the election. Approval is pending.';
        }

        // APPROVE OR REJECT ELECTION CANDIDATE
        elseif ($action === 'review_candidate') {
            $assignmentId = (int) ($_POST['assignment_id'] ?? 0);
            $decision = $_POST['decision'] ?? '';

            if (!in_array($decision, ['approved', 'rejected'], true)) {
                throw new RuntimeException('Invalid approval decision.');
            }

            $stmt = $pdo->prepare(
                "SELECT ec.id, e.status
                 FROM election_candidates ec
                 JOIN elections e ON e.id = ec.election_id
                 WHERE ec.id = ?"
            );
            $stmt->execute([$assignmentId]);
            $assignment = $stmt->fetch();

            if (!$assignment || !in_array($assignment['status'], ['draft', 'scheduled'], true)) {
                throw new RuntimeException('This candidate application can no longer be reviewed.');
            }

            $stmt = $pdo->prepare(
                "UPDATE election_candidates SET approval_status = ? WHERE id = ?"
            );
            $stmt->execute([$decision, $assignmentId]);

            candidateLog($pdo, 'candidate_' . $decision, 'Election candidate assignment: ' . $assignmentId);
            $message = 'Candidate application ' . $decision . ' successfully.';
        }

        else {
            throw new RuntimeException('Invalid request.');
        }

    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        $error = $e->getMessage();
    }
}

// CANDIDATE LIST
$candidates = $pdo->query(
    "SELECT cp.id AS profile_id, cp.biography, cp.photo,
            u.full_name, u.email, u.status
     FROM candidate_profiles cp
     JOIN users u ON u.id = cp.user_id
     ORDER BY cp.id DESC"
)->fetchAll();

// CANDIDATE ACCOUNTS WITHOUT PROFILES
$unprofiled = $pdo->query(
    "SELECT u.id, u.full_name, u.email
     FROM users u
     LEFT JOIN candidate_profiles cp ON cp.user_id = u.id
     WHERE u.role = 'candidate' AND cp.id IS NULL
     ORDER BY u.full_name"
)->fetchAll();

// ELECTIONS OPEN FOR CANDIDATE MANAGEMENT
$elections = $pdo->query(
    "SELECT id, title, status FROM elections
     WHERE status IN ('draft', 'scheduled')
     ORDER BY created_at DESC"
)->fetchAll();

// ALL ELECTION CANDIDATE ASSIGNMENTS
$assignments = $pdo->query(
    "SELECT ec.id, ec.symbol_name, ec.approval_status,
            e.title AS election_title, e.status AS election_status,
            u.full_name, cp.photo
     FROM election_candidates ec
     JOIN elections e ON e.id = ec.election_id
     JOIN candidate_profiles cp ON cp.id = ec.candidate_id
     JOIN users u ON u.id = cp.user_id
     ORDER BY ec.id DESC"
)->fetchAll();

$totalCandidates = count($candidates);
$pendingCount = 0;
$approvedCount = 0;

foreach ($assignments as $assignment) {
    if ($assignment['approval_status'] === 'pending') $pendingCount++;
    if ($assignment['approval_status'] === 'approved') $approvedCount++;
}

function candidateStatusClass(string $status): string
{
    return match ($status) {
        'approved', 'active' => 'success',
        'rejected', 'blocked', 'inactive' => 'danger',
        default => 'pending'
    };
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Manage Candidates | VoteSphere Admin</title>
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
*{box-sizing:border-box}
body{margin:0;background:#F7F8F3;color:var(--ink);font-family:Arial,sans-serif}
a{text-decoration:none;color:inherit}
.sidebar{position:fixed;left:0;top:0;bottom:0;width:245px;background:#183C2B;color:white;padding:28px 18px}
.brand{font-size:24px;font-weight:800;margin:0 12px 35px}
.brand span{color:var(--rose)}
.nav a{display:block;padding:14px 15px;margin:7px 0;border-radius:10px;color:#E6EFE8}
.nav a.active,.nav a:hover{background:#2C6244;color:white}
.main{margin-left:245px;padding:32px;max-width:1500px}
.topbar{display:flex;justify-content:space-between;align-items:center;gap:15px;margin-bottom:28px}
h1{font-size:29px;margin:0 0 7px}
.subtitle{color:var(--muted);margin:0}
.back{color:var(--green);font-weight:700}
.stats{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:17px;margin-bottom:25px}
.stat,.panel{background:white;border:1px solid var(--border);border-radius:16px;padding:22px}
.stat small{color:var(--muted)}
.stat strong{display:block;font-size:30px;margin-top:9px;color:var(--green)}
.panel{margin-bottom:22px}
.panel h2{font-size:19px;margin:0 0 18px}
.form-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:15px}
.field{display:flex;flex-direction:column;gap:7px}
.field.full{grid-column:1/-1}
label{font-size:13px;font-weight:700}
input,select,textarea{width:100%;padding:12px;border:1px solid #DDE3DC;border-radius:9px;font:inherit;background:#fff}
textarea{min-height:90px;resize:vertical}
input:focus,select:focus,textarea:focus{outline:2px solid #C9B6E4;border-color:#9A7CC4}
button,.btn{border:0;border-radius:9px;background:var(--scarlet);color:white;padding:12px 18px;font-weight:700;cursor:pointer;display:inline-block}
button:hover,.btn:hover{filter:brightness(.92)}
.btn-green{background:var(--green)}
.btn-soft{background:var(--light-green);color:var(--green)}
.btn-danger{background:#FCE8EC;color:#A20F2E}
.notice{padding:14px 17px;border-radius:10px;margin-bottom:18px}
.notice.success{background:var(--light-green);color:#205B35}
.notice.error{background:#FCE8EC;color:#A20F2E}
.table-wrap{overflow-x:auto}
table{width:100%;border-collapse:collapse;min-width:700px}
th,td{text-align:left;padding:14px 12px;border-bottom:1px solid var(--border);font-size:14px;vertical-align:middle}
th{color:var(--muted);font-size:12px;text-transform:uppercase;letter-spacing:.04em}
.person{display:flex;align-items:center;gap:11px;min-width:190px}
.person img{width:45px;height:45px;border-radius:50%;object-fit:cover;background:var(--light-green)}
.person strong{display:block}
.person small{color:var(--muted)}
.status{display:inline-block;padding:6px 10px;border-radius:30px;font-size:12px;font-weight:700;text-transform:capitalize}
.status.success{background:var(--light-green);color:var(--green)}
.status.pending{background:#F3EDFC;color:#71539C}
.status.danger{background:#FCE8EC;color:#A20F2E}
.actions{display:flex;gap:7px;flex-wrap:wrap}
.inline-form{display:inline}
hr{border:0;border-top:1px solid var(--border);margin:22px 0}
@media(max-width:900px){.sidebar{position:static;width:auto;padding:16px}.brand{margin:0 0 12px}.nav{display:flex;overflow:auto;gap:5px}.nav a{white-space:nowrap}.main{margin:0;padding:20px}.stats{grid-template-columns:1fr 1fr}}
@media(max-width:600px){.form-grid,.stats{grid-template-columns:1fr}.topbar{align-items:flex-start;flex-direction:column}.main{padding:14px}}
</style>
</head>
<body>

<aside class="sidebar">
    <div class="brand">Vote<span>Sphere</span></div>
    <nav class="nav">
        <a href="dashboard.php">⌂ Dashboard</a>
        <a href="elections.php">▣ Manage Elections</a>
        <a class="active" href="candidates.php">♙ Manage Candidates</a>
        <a href="voters.php">♧ Registered Voters</a>
        <a href="reports.php">▤ Reports & Results</a>
        <a href="settings.php">⚙ Settings</a>
        <a href="../logout.php">↪ Logout</a>
    </nav>
</aside>

<main class="main">
    <header class="topbar">
        <div>
            <h1>Manage Candidates</h1>
            <p class="subtitle">Create candidate profiles, manage election nominations and review applications.</p>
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
        <div class="stat"><small>Total Candidate Profiles</small><strong><?= $totalCandidates ?></strong></div>
        <div class="stat"><small>Pending Applications</small><strong><?= $pendingCount ?></strong></div>
        <div class="stat"><small>Approved Applications</small><strong><?= $approvedCount ?></strong></div>
    </section>

    <section class="panel">
        <h2>＋ Create Candidate Account</h2>
        <p class="subtitle">Create a candidate login and their public profile. Give the candidate their login credentials securely.</p>
        <form method="POST" enctype="multipart/form-data">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="create_candidate">
            <div class="form-grid">
                <div class="field">
                    <label>Candidate Full Name</label>
                    <input name="full_name" required maxlength="150" placeholder="Enter full name">
                </div>
                <div class="field">
                    <label>Candidate Email</label>
                    <input type="email" name="email" required placeholder="candidate@example.com">
                </div>
                <div class="field">
                    <label>Initial Password (minimum 12 characters)</label>
                    <input type="password" name="password" minlength="12" required autocomplete="new-password">
                </div>
                <div class="field">
                    <label>Candidate Photograph (JPG, PNG or WEBP)</label>
                    <input type="file" name="photo" accept="image/jpeg,image/png,image/webp">
                </div>
                <div class="field full">
                    <label>Candidate Biography</label>
                    <textarea name="biography" placeholder="Write a short candidate biography..."></textarea>
                </div>
                <div class="field full">
                    <button type="submit">Create Candidate Profile</button>
                </div>
            </div>
        </form>
    </section>

    <?php if ($unprofiled): ?>
    <section class="panel">
        <h2>Candidate Accounts Without Profiles</h2>
        <p class="subtitle">These accounts have the candidate role but do not yet have a candidate profile. Contact the administrator before creating duplicate accounts.</p>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Name</th><th>Email</th></tr></thead>
                <tbody>
                <?php foreach ($unprofiled as $person): ?>
                    <tr>
                        <td><?= e($person['full_name']) ?></td>
                        <td><?= e($person['email']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
    <?php endif; ?>

    <section class="panel">
        <h2>Candidate Profiles</h2>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Candidate</th><th>Account Status</th><th>Biography</th><th>Update Profile</th></tr></thead>
                <tbody>
                <?php if (!$candidates): ?>
                    <tr><td colspan="4">No candidate profiles have been created yet.</td></tr>
                <?php endif; ?>

                <?php foreach ($candidates as $candidate): ?>
                    <tr>
                        <td>
                            <div class="person">
                                <?php if ($candidate['photo']): ?>
                                    <img src="../<?= e($candidate['photo']) ?>" alt="Candidate photograph">
                                <?php else: ?>
                                    <img src="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 50 50'%3E%3Crect width='50' height='50' fill='%23E8F3E8'/%3E%3Ctext x='25' y='32' text-anchor='middle' font-size='23' fill='%23287A45'%3E?%3C/text%3E%3C/svg%3E" alt="No photograph">
                                <?php endif; ?>
                                <div><strong><?= e($candidate['full_name']) ?></strong><small><?= e($candidate['email']) ?></small></div>
                            </div>
                        </td>
                        <td><span class="status <?= candidateStatusClass($candidate['status']) ?>"><?= e($candidate['status']) ?></span></td>
                        <td><?= e(mb_strimwidth($candidate['biography'] ?? '', 0, 65, '…')) ?></td>
                        <td>
                            <form method="POST" enctype="multipart/form-data">
                                <?= csrfField() ?>
                                <input type="hidden" name="action" value="update_profile">
                                <input type="hidden" name="profile_id" value="<?= (int)$candidate['profile_id'] ?>">
                                <textarea name="biography" placeholder="Candidate biography"><?= e($candidate['biography'] ?? '') ?></textarea>
                                <input type="file" name="photo" accept="image/jpeg,image/png,image/webp">
                                <button class="btn-green" type="submit">Save Profile</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="panel">
        <h2>＋ Assign Candidate to an Election</h2>
        <form method="POST" enctype="multipart/form-data">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="assign_candidate">
            <div class="form-grid">
                <div class="field">
                    <label>Candidate</label>
                    <select name="profile_id" required>
                        <option value="">Select candidate</option>
                        <?php foreach ($candidates as $candidate): ?>
                            <option value="<?= (int)$candidate['profile_id'] ?>"><?= e($candidate['full_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label>Election</label>
                    <select name="election_id" required>
                        <option value="">Select election</option>
                        <?php foreach ($elections as $election): ?>
                            <option value="<?= (int)$election['id'] ?>"><?= e($election['title']) ?> (<?= e($election['status']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label>Election Symbol Name</label>
                    <input name="symbol_name" required placeholder="e.g. Car, Laptop, Tree">
                </div>
                <div class="field">
                    <label>Election Symbol Image</label>
                    <input type="file" name="symbol_image" accept="image/jpeg,image/png,image/webp">
                </div>
                <div class="field full">
                    <label>Election Manifesto</label>
                    <textarea name="manifesto" placeholder="Candidate's promises and election programme..."></textarea>
                </div>
                <div class="field full">
                    <button type="submit">Assign Candidate to Election</button>
                </div>
            </div>
        </form>
    </section>

    <section class="panel">
        <h2>Election Candidate Applications</h2>
        <p class="subtitle">Review candidate nominations for draft and scheduled elections.</p>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Candidate</th><th>Election</th><th>Symbol</th><th>Approval</th><th>Review</th></tr></thead>
                <tbody>
                <?php if (!$assignments): ?>
                    <tr><td colspan="5">No election candidate assignments yet.</td></tr>
                <?php endif; ?>

                <?php foreach ($assignments as $assignment): ?>
                    <tr>
                        <td><?= e($assignment['full_name']) ?></td>
                        <td><?= e($assignment['election_title']) ?></td>
                        <td><?= e($assignment['symbol_name']) ?></td>
                        <td><span class="status <?= candidateStatusClass($assignment['approval_status']) ?>"><?= e($assignment['approval_status']) ?></span></td>
                        <td>
                            <?php if (in_array($assignment['election_status'], ['draft', 'scheduled'], true)): ?>
                                <form method="POST" class="inline-form">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="review_candidate">
                                    <input type="hidden" name="assignment_id" value="<?= (int)$assignment['id'] ?>">
                                    <button class="btn-green" name="decision" value="approved" type="submit">Approve</button>
                                    <button class="btn-danger" name="decision" value="rejected" type="submit">Reject</button>
                                </form>
                            <?php else: ?>
                                <span class="subtitle">Review locked</span>
                            <?php endif; ?>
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
