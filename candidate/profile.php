
<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireRole('candidate');

$candidateId = currentUserId();
$message = '';
$error = '';

function profileUpload(): ?string
{
    if (
        !isset($_FILES['photo']) ||
        $_FILES['photo']['error'] === UPLOAD_ERR_NO_FILE
    ) {
        return null;
    }

    if ($_FILES['photo']['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Photo upload failed. Please try again.');
    }

    if ($_FILES['photo']['size'] > 3 * 1024 * 1024) {
        throw new RuntimeException('Photo must be smaller than 3 MB.');
    }

    $imageInfo = getimagesize($_FILES['photo']['tmp_name']);

    if ($imageInfo === false) {
        throw new RuntimeException('Please upload a valid image.');
    }

    $allowedTypes = [
        IMAGETYPE_JPEG => 'jpg',
        IMAGETYPE_PNG => 'png',
        IMAGETYPE_WEBP => 'webp'
    ];

    $imageType = $imageInfo[2];

    if (!isset($allowedTypes[$imageType])) {
        throw new RuntimeException('Only JPG, PNG and WEBP images are allowed.');
    }

    $directory = __DIR__ . '/../assets/images/candidates/';

    if (!is_dir($directory) && !mkdir($directory, 0755, true)) {
        throw new RuntimeException('Unable to create the candidate image folder.');
    }

    $filename = 'candidate_' . $candidateId . '_' .
        bin2hex(random_bytes(12)) . '.' . $allowedTypes[$imageType];

    if (!move_uploaded_file(
        $_FILES['photo']['tmp_name'],
        $directory . $filename
    )) {
        throw new RuntimeException('Unable to save the uploaded photograph.');
    }

    return 'assets/images/candidates/' . $filename;
}

function profileAudit(PDO $pdo, string $details): void
{
    try {
        $stmt = $pdo->prepare(
            "INSERT INTO audit_logs
            (user_id, action, details, ip_address, created_at)
            VALUES (?, ?, ?, ?, NOW())"
        );

        $stmt->execute([
            currentUserId(),
            'candidate_profile_updated',
            $details,
            $_SERVER['REMOTE_ADDR'] ?? null
        ]);
    } catch (Throwable $e) {
        error_log('Candidate profile audit error: ' . $e->getMessage());
    }
}

// Retrieve candidate account and profile.
$stmt = $pdo->prepare(
    "SELECT u.id, u.full_name, u.email, u.phone, u.status,
            cp.id AS profile_id, cp.biography, cp.photo
     FROM users u
     LEFT JOIN candidate_profiles cp ON cp.user_id = u.id
     WHERE u.id = ? AND u.role = 'candidate'
     LIMIT 1"
);
$stmt->execute([$candidateId]);
$candidate = $stmt->fetch();

if (!$candidate) {
    http_response_code(404);
    exit('Candidate account not found.');
}

// Create a missing profile record if necessary.
if (empty($candidate['profile_id'])) {
    $stmt = $pdo->prepare(
        "INSERT INTO candidate_profiles (user_id, biography, photo)
         VALUES (?, '', NULL)"
    );
    $stmt->execute([$candidateId]);

    $candidate['profile_id'] = (int)$pdo->lastInsertId();
}

// Handle profile update.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $newPhoto = null;

    try {
        if (!verifyCsrfToken()) {
            throw new RuntimeException(
                'Your session expired. Refresh the page and try again.'
            );
        }

        $name = trim($_POST['full_name'] ?? '');
        $email = strtolower(trim($_POST['email'] ?? ''));
        $phone = trim($_POST['phone'] ?? '');
        $biography = trim($_POST['biography'] ?? '');

        if ($name === '') {
            throw new RuntimeException('Full name is required.');
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Enter a valid email address.');
        }

        if (mb_strlen($name) > 150) {
            throw new RuntimeException('Name is too long.');
        }

        if (mb_strlen($biography) > 3000) {
            throw new RuntimeException('Biography must not exceed 3000 characters.');
        }

        // Check email uniqueness.
        $stmt = $pdo->prepare(
            "SELECT id FROM users WHERE email = ? AND id <> ? LIMIT 1"
        );
        $stmt->execute([$email, $candidateId]);

        if ($stmt->fetch()) {
            throw new RuntimeException('This email address is already registered.');
        }

        // Check phone uniqueness.
        if ($phone !== '') {
            $stmt = $pdo->prepare(
                "SELECT id FROM users WHERE phone = ? AND id <> ? LIMIT 1"
            );
            $stmt->execute([$phone, $candidateId]);

            if ($stmt->fetch()) {
                throw new RuntimeException('This phone number is already registered.');
            }
        }

        // Save uploaded photo if provided.
        $newPhoto = profileUpload();

        $pdo->beginTransaction();

        $stmt = $pdo->prepare(
            "UPDATE users
             SET full_name = ?, email = ?, phone = ?
             WHERE id = ? AND role = 'candidate'"
        );

        $stmt->execute([
            $name,
            $email,
            $phone !== '' ? $phone : null,
            $candidateId
        ]);

        if ($newPhoto !== null) {
            $stmt = $pdo->prepare(
                "UPDATE candidate_profiles
                 SET biography = ?, photo = ?
                 WHERE user_id = ?"
            );

            $stmt->execute([
                $biography,
                $newPhoto,
                $candidateId
            ]);
        } else {
            $stmt = $pdo->prepare(
                "UPDATE candidate_profiles
                 SET biography = ?
                 WHERE user_id = ?"
            );

            $stmt->execute([
                $biography,
                $candidateId
            ]);
        }

        profileAudit(
            $pdo,
            'Candidate updated their personal profile and biography.'
        );

        $pdo->commit();

        $_SESSION['user_name'] = $name;

        $message = 'Your candidate profile has been updated successfully.';

    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        if ($newPhoto !== null) {
            $savedPath = __DIR__ . '/../' . $newPhoto;

            if (is_file($savedPath)) {
                unlink($savedPath);
            }
        }

        $error = $e->getMessage();
    }

    // Reload updated profile.
    $stmt = $pdo->prepare(
        "SELECT u.id, u.full_name, u.email, u.phone, u.status,
                cp.id AS profile_id, cp.biography, cp.photo
         FROM users u
         LEFT JOIN candidate_profiles cp ON cp.user_id = u.id
         WHERE u.id = ? AND u.role = 'candidate'
         LIMIT 1"
    );
    $stmt->execute([$candidateId]);
    $candidate = $stmt->fetch();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>My Profile | VoteSphere</title>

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
    margin-bottom:25px;
}

h1 {
    margin:0 0 8px;
    font-size:29px;
}

.subtitle {
    color:var(--muted);
    margin:0;
}

.panel {
    background:white;
    border:1px solid var(--border);
    border-radius:16px;
    padding:27px;
    margin-bottom:22px;
}

.panel h2 {
    font-size:20px;
    margin:0 0 9px;
}

.description {
    color:var(--muted);
    font-size:13px;
    line-height:1.7;
    margin:0 0 23px;
}

.profile-preview {
    display:flex;
    align-items:center;
    gap:22px;
    padding:20px;
    background:#FAFAF6;
    border-radius:13px;
    margin-bottom:25px;
}

.photo {
    width:110px;
    height:110px;
    border-radius:16px;
    object-fit:cover;
    background:#F3EAF9;
}

.photo-placeholder {
    display:grid;
    place-items:center;
    font-size:42px;
    color:#74529C;
}

.profile-preview h3 {
    margin:0 0 8px;
}

.profile-preview p {
    margin:0;
    color:var(--muted);
    font-size:13px;
}

.form-grid {
    display:grid;
    grid-template-columns:repeat(2,minmax(0,1fr));
    gap:19px;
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

input,textarea {
    width:100%;
    padding:13px;
    border:1px solid #DDE3DC;
    border-radius:9px;
    font:inherit;
    background:white;
}

textarea {
    min-height:145px;
    resize:vertical;
    line-height:1.6;
}

input:focus,textarea:focus {
    outline:2px solid var(--lilac);
    border-color:#9A7CC4;
}

input[type="file"] {
    padding:10px;
    background:#FAFAF6;
}

.help {
    color:var(--muted);
    font-size:11px;
}

button {
    border:0;
    border-radius:9px;
    background:var(--scarlet);
    color:white;
    padding:14px 21px;
    font-weight:700;
    cursor:pointer;
}

button:hover { filter:brightness(.93); }

.notice {
    padding:14px 17px;
    border-radius:10px;
    margin-bottom:20px;
    font-size:13px;
}

.success {
    background:var(--light-green);
    color:#205B35;
}

.error {
    background:#FCE8EC;
    color:#A20F2E;
}

.security-note {
    background:#F3EDFC;
    color:#614B85;
    padding:16px;
    border-radius:11px;
    font-size:13px;
    line-height:1.7;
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
    .form-grid { grid-template-columns:1fr; }
    .field.full { grid-column:auto; }
    .profile-preview { align-items:flex-start; flex-direction:column; }
    .main { padding:14px; }
    .panel { padding:19px; }
}
</style>
</head>

<body>

<aside class="sidebar">
    <div class="brand">Vote<span>Sphere</span></div>

    <nav class="nav">
        <a href="dashboard.php">⌂ Dashboard</a>
        <a class="active" href="profile.php">♙ My Profile</a>
        <a href="dashboard.php#elections">▣ My Elections</a>
        <a href="../index.php">⌂ Public Website</a>
        <a href="../logout.php">↪ Logout</a>
    </nav>
</aside>

<main class="main">

    <header class="topbar">
        <h1>My Candidate Profile</h1>
        <p class="subtitle">
            Manage your personal details, photograph and candidate biography.
        </p>
    </header>

    <?php if ($message): ?>
        <div class="notice success"><?= e($message) ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="notice error"><?= e($error) ?></div>
    <?php endif; ?>

    <section class="panel">

        <h2>Profile Information</h2>

        <p class="description">
            Keep your candidate information accurate and up to date.
            Your changes will update your candidate account profile.
        </p>

        <div class="profile-preview">

            <?php if (!empty($candidate['photo'])): ?>

                <img
                    class="photo"
                    src="../<?= e($candidate['photo']) ?>"
                    alt="Your candidate photograph"
                >

            <?php else: ?>

                <div class="photo photo-placeholder">♙</div>

            <?php endif; ?>

            <div>
                <h3><?= e($candidate['full_name']) ?></h3>
                <p><?= e($candidate['email']) ?></p>
            </div>

        </div>

        <form method="POST" enctype="multipart/form-data">

            <?= csrfField() ?>

            <div class="form-grid">

                <div class="field">
                    <label for="full_name">Full Name</label>

                    <input
                        type="text"
                        id="full_name"
                        name="full_name"
                        maxlength="150"
                        value="<?= e($candidate['full_name']) ?>"
                        required
                    >
                </div>

                <div class="field">
                    <label for="email">Email Address</label>

                    <input
                        type="email"
                        id="email"
                        name="email"
                        value="<?= e($candidate['email']) ?>"
                        required
                    >
                </div>

                <div class="field">
                    <label for="phone">Phone Number</label>

                    <input
                        type="tel"
                        id="phone"
                        name="phone"
                        value="<?= e($candidate['phone'] ?? '') ?>"
                        placeholder="Enter your phone number"
                    >
                </div>

                <div class="field">
                    <label for="photo">Candidate Photograph</label>

                    <input
                        type="file"
                        id="photo"
                        name="photo"
                        accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                    >

                    <span class="help">
                        JPG, PNG or WEBP. Maximum file size: 3 MB.
                    </span>
                </div>

                <div class="field full">
                    <label for="biography">Candidate Biography</label>

                    <textarea
                        id="biography"
                        name="biography"
                        maxlength="3000"
                        placeholder="Write about your background, experience, goals and vision..."
                    ><?= e($candidate['biography'] ?? '') ?></textarea>

                    <span class="help">
                        Maximum 3000 characters.
                    </span>
                </div>

                <div class="field full">
                    <button type="submit">
                        Save Profile Changes →
                    </button>
                </div>

            </div>

        </form>

    </section>

    <section class="panel">
        <h2>Account Protection</h2>

        <div class="security-note">
            Your candidate account cannot change its own election approval
            status, assigned elections, election symbols or submitted votes.
            These functions remain under authorized election administration.
        </div>
    </section>

    <p style="text-align:center;color:#8A938D;font-size:12px">
        © <?= date('Y') ?> VoteSphere. All rights reserved.
    </p>

</main>

</body>
</html>
