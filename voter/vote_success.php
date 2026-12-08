
<?php
require_once __DIR__ . '/../includes/bootstrap.php';

requireRole('voter');

$successMessage = getFlash('success');

if (!$successMessage) {
    redirect('/online-voting-system/voter/dashboard.php');
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Vote Submitted | VoteSphere</title>

    <link rel="stylesheet" href="../assets/css/style.css">

    <style>
        .success-page {
            min-height: 75vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 50px 20px;
        }

        .success-card {
            width: 100%;
            max-width: 600px;
            padding: 45px 35px;
            text-align: center;
            background: #fff;
            border: 1px solid #e1e9ef;
            border-radius: 24px;
            box-shadow: 0 15px 45px rgba(30, 70, 100, .10);
        }

        .success-icon {
            width: 95px;
            height: 95px;
            margin: 0 auto 25px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 50%;
            background: #e3f8ec;
            color: #168653;
            font-size: 48px;
        }

        .success-card h1 {
            margin-bottom: 15px;
        }

        .success-card p {
            color: #64717c;
            line-height: 1.7;
        }

        .success-card .btn {
            margin-top: 25px;
        }
    </style>
</head>

<body>

<main class="success-page">

    <section class="success-card">

        <div class="success-icon">✓</div>

        <p class="eyebrow">VOTE SUBMITTED</p>

        <h1>Thank You for Voting!</h1>

        <p><?= e($successMessage) ?></p>

        <p>
            Your participation has been recorded.
            You can return to your dashboard to explore other available elections.
        </p>

        <a href="dashboard.php" class="btn btn-primary">
            Return to Dashboard →
        </a>

    </section>

</main>

</body>
</html>
