
<?php
require_once __DIR__ . '/../includes/bootstrap.php';

if (isLoggedIn() && currentUserRole() === 'candidate') {
    header('Location: dashboard.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken()) {
        $error = 'Your session expired. Please refresh and try again.';
    } else {
        $login = trim($_POST['login'] ?? '');
        $password = $_POST['password'] ?? '';

        if ($login === '' || $password === '') {
            $error = 'Please enter your email and password.';
        } else {
            $stmt = $pdo->prepare(
                "SELECT id, full_name, email, password_hash, role, status
                 FROM users
                 WHERE email = ? AND role = 'candidate'
                 LIMIT 1"
            );

            $stmt->execute([strtolower($login)]);
            $user = $stmt->fetch();

            if (
                $user &&
                $user['status'] === 'active' &&
                password_verify($password, $user['password_hash'])
            ) {
                session_regenerate_id(true);

                $_SESSION['user_id'] = (int)$user['id'];
                $_SESSION['user_name'] = $user['full_name'];
                $_SESSION['user_role'] = $user['role'];

                header('Location: dashboard.php');
                exit;
            }

            $error = 'Invalid email or password, or your account is not active.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Candidate Login | VoteSphere</title>

<style>
:root {
    --scarlet:#C2183A;
    --rose:#F4A6B8;
    --lilac:#C9B6E4;
    --green:#287A45;
    --cream:#FFFAF0;
    --ink:#26352D;
}

* { box-sizing:border-box; }

body {
    margin:0;
    min-height:100vh;
    display:grid;
    place-items:center;
    padding:25px;
    background:linear-gradient(135deg,#FFFAF0,#F8EAF0,#F0EAF8);
    font-family:Arial,sans-serif;
    color:var(--ink);
}

.login-container {
    width:100%;
    max-width:440px;
    background:white;
    padding:38px;
    border-radius:20px;
    box-shadow:0 18px 55px rgba(40,40,40,.10);
}

.brand {
    text-align:center;
    font-size:29px;
    font-weight:800;
    margin-bottom:8px;
}

.brand span { color:var(--scarlet); }

.tagline {
    text-align:center;
    color:#718078;
    font-size:13px;
    margin-bottom:30px;
}

.icon {
    width:65px;
    height:65px;
    display:grid;
    place-items:center;
    margin:0 auto 20px;
    border-radius:18px;
    background:#F5EAFB;
    color:#74529C;
    font-size:30px;
}

h1 {
    text-align:center;
    font-size:24px;
    margin:0 0 9px;
}

.description {
    text-align:center;
    color:#718078;
    font-size:14px;
    margin-bottom:27px;
}

label {
    display:block;
    font-weight:700;
    font-size:13px;
    margin-bottom:9px;
}

input {
    width:100%;
    padding:14px;
    border:1px solid #E1E5DF;
    border-radius:10px;
    margin-bottom:19px;
    font-size:14px;
}

input:focus {
    outline:2px solid var(--lilac);
    border-color:#A78BCB;
}

button {
    width:100%;
    padding:15px;
    border:0;
    border-radius:10px;
    background:var(--scarlet);
    color:white;
    font-size:15px;
    font-weight:700;
    cursor:pointer;
}

button:hover { filter:brightness(.92); }

.error {
    background:#FCE8EC;
    color:#A20F2E;
    padding:13px;
    border-radius:9px;
    font-size:13px;
    margin-bottom:18px;
}

.links {
    text-align:center;
    margin-top:23px;
    font-size:13px;
    line-height:2;
}

.links a {
    color:var(--green);
    font-weight:700;
    text-decoration:none;
}

.footer {
    text-align:center;
    color:#8A938D;
    font-size:11px;
    margin-top:25px;
}

@media(max-width:480px) {
    .login-container { padding:27px 22px; }
}
</style>
</head>

<body>

<div class="login-container">

    <div class="brand">Vote<span>Sphere</span></div>

    <div class="tagline">Together We Choose. Together We Rise.</div>

    <div class="icon">♙</div>

    <h1>Candidate Login</h1>

    <p class="description">
        Sign in to manage your candidate profile and election participation.
    </p>

    <?php if ($error): ?>
        <div class="error"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="POST" action="">
        <?= csrfField() ?>

        <label for="login">Email Address</label>
        <input
            type="email"
            id="login"
            name="login"
            placeholder="Enter your registered email"
            autocomplete="username"
            required
        >

        <label for="password">Password</label>
        <input
            type="password"
            id="password"
            name="password"
            placeholder="Enter your password"
            autocomplete="current-password"
            required
        >

        <button type="submit">Sign In to Candidate Portal →</button>
    </form>

    <div class="links">
        <a href="../index.php">← Back to VoteSphere Homepage</a>
        <br>
        <a href="../voter/login.php">Voter Login</a>
    </div>

    <div class="footer">
        © <?= date('Y') ?> VoteSphere. All rights reserved.
    </div>

</div>

</body>
</html>
