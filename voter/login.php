<?php
require_once __DIR__ . '/../includes/bootstrap.php';

if (isLoggedIn()) {
    redirect('/online-voting-system/voter/dashboard.php');
}

$errors = [];
$login = '';

$successMessage = getFlash('success');
$errorMessage = getFlash('error');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken()) {
        $errors[] = 'Invalid request. Please refresh the page and try again.';
    } else {
        $login = trim($_POST['login'] ?? '');
        $password = $_POST['password'] ?? '';

        if ($login === '' || $password === '') {
            $errors[] = 'Please enter your email or phone number and password.';
        } else {
            $stmt = $pdo->prepare(
                "SELECT id, full_name, email, phone, password_hash, role, status
                 FROM users
                 WHERE email = ? OR phone = ?
                 LIMIT 1"
            );

            $stmt->execute([$login, $login]);
            $user = $stmt->fetch();

            if (
                $user &&
                $user['role'] === 'voter' &&
                $user['status'] === 'active' &&
                password_verify($password, $user['password_hash'])
            ) {
                session_regenerate_id(true);

                $_SESSION['user_id'] = (int) $user['id'];
                $_SESSION['user_name'] = $user['full_name'];
                $_SESSION['user_role'] = $user['role'];

                redirect('/online-voting-system/voter/dashboard.php');
            } else {
                $errors[] = 'Invalid login details or account is not active.';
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
    <title>Voter Login | Online Voting System</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>

<main class="auth-page">
    <section class="auth-card">

        <a href="../index.php" class="auth-back">← Back to Home</a>

        <div class="auth-heading">
            <span class="auth-icon">🗳️</span>
            <h1>Voter Login</h1>
            <p>Sign in to access your voter dashboard.</p>
        </div>

        <?php if ($successMessage): ?>
            <div class="alert alert-success">
                <?= e($successMessage) ?>
            </div>
        <?php endif; ?>

        <?php if ($errorMessage): ?>
            <div class="alert alert-error">
                <?= e($errorMessage) ?>
            </div>
        <?php endif; ?>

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
                <label for="login">Email or Phone Number</label>
                <input
                    type="text"
                    id="login"
                    name="login"
                    value="<?= e($login) ?>"
                    placeholder="Enter your email or phone"
                    autocomplete="username"
                    required
                >
            </div>

            <div class="form-group">
                <label for="password">Password</label>
                <input
                    type="password"
                    id="password"
                    name="password"
                    placeholder="Enter your password"
                    autocomplete="current-password"
                    required
                >
            </div>

            <button type="submit" class="btn btn-primary auth-submit">
                Sign In
            </button>
        </form>

        <p class="auth-switch">
            Don't have an account?
            <a href="register.php">Register here</a>
        </p>

        <p class="auth-note">
            Independent development project. Not an official or certified public election service.
        </p>

    </section>
</main>

</body>
</html>