
<?php
require_once __DIR__ . '/../includes/bootstrap.php';

if (isLoggedIn()) {
    redirect('/online-voting-system/voter/dashboard.php');
}

$errors = [];
$fullName = '';
$email = '';
$phone = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken()) {
        $errors[] = 'Invalid request. Please refresh the page and try again.';
    } else {
        $fullName = trim($_POST['full_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $password = $_POST['password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';

        if ($fullName === '' || $email === '' || $phone === '' || $password === '' || $confirmPassword === '') {
            $errors[] = 'Please complete all fields.';
        }

        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Please enter a valid email address.';
        }

        if (strlen($password) < 8) {
            $errors[] = 'Password must contain at least 8 characters.';
        }

        if ($password !== $confirmPassword) {
            $errors[] = 'Passwords do not match.';
        }

        if (empty($errors)) {
            $check = $pdo->prepare(
                "SELECT id FROM users WHERE email = ? OR phone = ? LIMIT 1"
            );
            $check->execute([$email, $phone]);

            if ($check->fetch()) {
                $errors[] = 'An account with this email or phone number already exists.';
            } else {
                $passwordHash = password_hash($password, PASSWORD_DEFAULT);

                $insert = $pdo->prepare(
                    "INSERT INTO users
                    (full_name, email, phone, password_hash, role, status)
                    VALUES (?, ?, ?, ?, 'voter', 'active')"
                );

                $insert->execute([
                    $fullName,
                    $email,
                    $phone,
                    $passwordHash
                ]);

                setFlash('success', 'Your account has been created. Please sign in.');

                redirect('/online-voting-system/voter/login.php');
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Voter Registration | VoteSphere</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>

<main class="auth-page">
    <section class="auth-card">

        <a href="../index.php" class="auth-back">← Back to Home</a>

        <div class="auth-heading">
            <span class="auth-icon">🗳️</span>
            <h1>Create Voter Account</h1>
            <p>Register to access the online voting platform.</p>
        </div>

        <?php if (!empty($errors)): ?>
            <div class="alert alert-error">
                <?php foreach ($errors as $error): ?>
                    <p><?= e($error) ?></p>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="">
            <?= csrfField() ?>

            <div class="form-group">
                <label for="full_name">Full Name</label>
                <input
                    type="text"
                    id="full_name"
                    name="full_name"
                    value="<?= e($fullName) ?>"
                    placeholder="Enter your full name"
                    autocomplete="name"
                    required
                >
            </div>

            <div class="form-group">
                <label for="email">Email Address</label>
                <input
                    type="email"
                    id="email"
                    name="email"
                    value="<?= e($email) ?>"
                    placeholder="Enter your email"
                    autocomplete="email"
                    required
                >
            </div>

            <div class="form-group">
                <label for="phone">Phone Number</label>
                <input
                    type="tel"
                    id="phone"
                    name="phone"
                    value="<?= e($phone) ?>"
                    placeholder="Enter your phone number"
                    autocomplete="tel"
                    required
                >
            </div>

            <div class="form-group">
                <label for="password">Password</label>
                <input
                    type="password"
                    id="password"
                    name="password"
                    placeholder="At least 8 characters"
                    autocomplete="new-password"
                    minlength="8"
                    required
                >
            </div>

            <div class="form-group">
                <label for="confirm_password">Confirm Password</label>
                <input
                    type="password"
                    id="confirm_password"
                    name="confirm_password"
                    placeholder="Enter password again"
                    autocomplete="new-password"
                    required
                >
            </div>

            <button type="submit" class="btn btn-primary auth-submit">
                Create Account
            </button>
        </form>

        <p class="auth-switch">
            Already registered?
            <a href="login.php">Sign in here</a>
        </p>

        <p class="auth-note">
            Independent development project. Not an official or certified public election service.
        </p>

    </section>
</main>

</body>
</html>
