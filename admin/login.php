
<?php
require_once __DIR__ . '/../includes/bootstrap.php';

if (isLoggedIn()) {
    if (currentUserRole() === 'admin') {
        redirect('dashboard.php');
    }

    redirect('../index.php');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrfToken();

    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($email === '' || $password === '') {
        $error = 'Please enter your administrator email and password.';
    } else {
        $stmt = $pdo->prepare("
            SELECT id, full_name, email, password_hash, role, status
            FROM users
            WHERE email = :email
              AND role = 'admin'
            LIMIT 1
        ");

        $stmt->execute(['email' => $email]);
        $admin = $stmt->fetch();

        if (
            $admin &&
            $admin['status'] === 'active' &&
            password_verify($password, $admin['password_hash'])
        ) {
            session_regenerate_id(true);

            $_SESSION['user_id'] = (int) $admin['id'];
            $_SESSION['user_name'] = $admin['full_name'];
            $_SESSION['user_role'] = $admin['role'];

            redirect('dashboard.php');
        } else {
            $error = 'Invalid administrator credentials or inactive account.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#C2183A">

    <title>Administrator Login | VoteSphere</title>

    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>

<header class="site-header">
    <div class="container header-inner">
        <a href="../index.php" class="logo">
            🗳️ Vote<span>Sphere</span>
        </a>

        <a href="../index.php" class="btn btn-outline">
            ← Back to Homepage
        </a>
    </div>
</header>

<main class="auth-section">
    <div class="container">

        <div class="auth-card">

            <div class="auth-header">
                <div class="portal-icon">⚙️</div>

                <span class="section-tag">Secure Administration</span>

                <h1>Administrator Login</h1>

                <p>
                    Sign in to manage elections, candidates and
                    platform settings.
                </p>
            </div>

            <?php if ($error !== ''): ?>
                <div class="alert alert-error">
                    <?= e($error) ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="" class="auth-form">

                <?= csrfField() ?>

                <div class="form-group">
                    <label for="email">Administrator Email</label>

                    <input
                        type="email"
                        id="email"
                        name="email"
                        placeholder="Enter administrator email"
                        value="<?= e($_POST['email'] ?? '') ?>"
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

                <button type="submit" class="btn btn-primary btn-block">
                    Sign In to Admin Portal →
                </button>

            </form>

            <div class="auth-footer">
                <a href="../index.php">Return to VoteSphere Homepage</a>
            </div>

        </div>

    </div>
</main>

<script src="../assets/js/app.js"></script>

</body>
</html>
