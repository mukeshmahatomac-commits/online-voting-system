
<?php
require_once __DIR__ . '/../includes/bootstrap.php';

requireRole('voter');

$userId = currentUserId();

$electionId = filter_input(INPUT_GET, 'election_id', FILTER_VALIDATE_INT);

if (!$electionId || $electionId < 1) {
    setFlash('error', 'Invalid election selected.');
    redirect('/online-voting-system/voter/dashboard.php');
}

// Get election details
$stmt = $pdo->prepare(
    "SELECT id, title, election_type, description, start_date, end_date, status
     FROM elections
     WHERE id = ?
     LIMIT 1"
);
$stmt->execute([$electionId]);
$election = $stmt->fetch();

if (!$election) {
    setFlash('error', 'Election not found.');
    redirect('/online-voting-system/voter/dashboard.php');
}

// Check election availability
$now = time();

if (
    $election['status'] !== 'active'
    || strtotime($election['start_date']) > $now
    || strtotime($election['end_date']) < $now
) {
    setFlash('error', 'This election is not currently open for voting.');
    redirect('/online-voting-system/voter/dashboard.php');
}

// Check whether the voter has already participated
$voteCheck = $pdo->prepare(
    "SELECT id
     FROM voting_records
     WHERE election_id = ? AND voter_id = ?
     LIMIT 1"
);
$voteCheck->execute([$electionId, $userId]);

if ($voteCheck->fetch()) {
    setFlash('error', 'You have already voted in this election.');
    redirect('/online-voting-system/voter/dashboard.php');
}

// Get approved candidates
$candidateStmt = $pdo->prepare(
    "SELECT
        ec.candidate_id,
        ec.symbol_name,
        ec.symbol_image,
        ec.manifesto,
        cp.user_id,
        u.full_name,
        cp.photo
     FROM election_candidates ec
     INNER JOIN candidate_profiles cp
        ON cp.id = ec.candidate_id
     INNER JOIN users u
        ON u.id = cp.user_id
     WHERE ec.election_id = ?
       AND ec.approval_status = 'approved'
     ORDER BY u.full_name ASC"
);

$candidateStmt->execute([$electionId]);
$candidates = $candidateStmt->fetchAll();

if (empty($candidates)) {
    setFlash('error', 'No approved candidates are available for this election.');
    redirect('/online-voting-system/voter/dashboard.php');
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Cast Your Vote | VoteSphere</title>

    <link rel="stylesheet" href="../assets/css/style.css">

    <style>
        .ballot-page {
            padding: 55px 0 80px;
            min-height: 75vh;
        }

        .ballot-heading {
            text-align: center;
            margin-bottom: 35px;
        }

        .ballot-heading h1 {
            margin: 12px 0;
        }

        .ballot-instructions {
            max-width: 680px;
            margin: 0 auto 30px;
            padding: 18px 22px;
            background: #eaf8ff;
            border-left: 5px solid #269acb;
            border-radius: 12px;
        }

        .ballot-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 22px;
        }

        .ballot-card {
            position: relative;
            display: block;
            padding: 20px;
            background: #ffffff;
            border: 2px solid #dce5eb;
            border-radius: 20px;
            cursor: pointer;
            transition: 0.2s ease;
        }

        .ballot-card:hover {
            transform: translateY(-4px);
            border-color: #269acb;
            box-shadow: 0 12px 28px rgba(30, 90, 120, 0.12);
        }

        .ballot-card:has(input:checked) {
            border-color: #1679b5;
            background: #effaff;
            box-shadow: 0 0 0 3px rgba(38, 154, 203, 0.13);
        }

        .ballot-radio {
            position: absolute;
            top: 18px;
            right: 18px;
            width: 22px;
            height: 22px;
            accent-color: #1679b5;
        }

        .candidate-photo {
            width: 100%;
            max-width: 210px;
            margin: 0 auto 18px;
            overflow: hidden;
            border-radius: 14px;
            background: #eaf2f7;
        }

        .candidate-photo img {
            display: block;
            width: 100%;
            aspect-ratio: 1 / 1;
            object-fit: cover;
        }

        .candidate-info {
            text-align: center;
        }

        .candidate-info h3 {
            margin: 8px 0;
        }

        .candidate-symbol {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 10px;
            margin: 15px 0;
            font-weight: 700;
        }

        .candidate-symbol img {
            width: 48px;
            height: 48px;
            object-fit: contain;
        }

        .candidate-manifesto {
            margin-top: 12px;
            color: #64717c;
            font-size: 14px;
            line-height: 1.6;
        }

        .ballot-submit {
            display: flex;
            justify-content: center;
            margin-top: 35px;
        }

        .ballot-submit button {
            min-width: 240px;
        }

        @media (max-width: 650px) {
            .ballot-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>

<body>

<header class="site-header">
    <div class="container nav-container">
        <a href="../index.php" class="logo">
            <span class="logo-icon">🗳️</span>
            <span>VoteSphere</span>
        </a>

        <nav class="nav-links">
            <a href="../index.php">Home</a>
            <a href="dashboard.php">Dashboard</a>
        </nav>

        <a href="dashboard.php" class="btn btn-outline">
            Back to Dashboard
        </a>
    </div>
</header>

<main class="ballot-page">

    <div class="container">

        <section class="ballot-heading">
            <p class="eyebrow">OFFICIAL BALLOT PAGE</p>

            <h1><?= e($election['title']) ?></h1>

            <p>
                <?= e(ucfirst($election['election_type'])) ?> Election
            </p>
        </section>

        <div class="ballot-instructions">
            <strong>Before you vote:</strong>
            <p>
                Review the candidates carefully and select exactly one
                candidate. You cannot change your selection after submitting.
            </p>
        </div>

        <form method="POST" action="submit_vote.php">

            <?= csrfField() ?>

            <input type="hidden"
                   name="election_id"
                   value="<?= (int) $election['id'] ?>">

            <div class="ballot-grid">

                <?php foreach ($candidates as $candidate): ?>

                    <?php
                    $photo = $candidate['photo'] ?? '';
                    $symbol = $candidate['symbol_image'] ?? '';

                    $photoUrl = $photo !== ''
                        ? '../' . ltrim($photo, '/')
                        : '';

                    $symbolUrl = $symbol !== ''
                        ? '../' . ltrim($symbol, '/')
                        : '';
                    ?>

                    <label class="ballot-card">

                        <input
                            class="ballot-radio"
                            type="radio"
                            name="candidate_id"
                            value="<?= (int) $candidate['candidate_id'] ?>"
                            required
                        >

                        <div class="candidate-photo">
                            <?php if ($photoUrl !== ''): ?>
                                <img
                                    src="<?= e($photoUrl) ?>"
                                    alt="<?= e($candidate['full_name']) ?>"
                                >
                            <?php else: ?>
                                <div style="padding:70px 10px;text-align:center;font-size:55px;">
                                    👤
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="candidate-info">

                            <h3><?= e($candidate['full_name']) ?></h3>

                            <div class="candidate-symbol">

                                <?php if ($symbolUrl !== ''): ?>
                                    <img
                                        src="<?= e($symbolUrl) ?>"
                                        alt="<?= e($candidate['symbol_name']) ?>"
                                    >
                                <?php endif; ?>

                                <span><?= e($candidate['symbol_name']) ?></span>

                            </div>

                            <?php if (!empty($candidate['manifesto'])): ?>
                                <p class="candidate-manifesto">
                                    <?= e($candidate['manifesto']) ?>
                                </p>
                            <?php endif; ?>

                        </div>

                    </label>

                <?php endforeach; ?>

            </div>

            <div class="ballot-submit">
                <button type="submit" class="btn btn-primary">
                    Continue to Vote Confirmation →
                </button>
            </div>

        </form>

    </div>

</main>

<footer class="site-footer">
    <div class="container">
        <p>© <?= date('Y') ?> VoteSphere. Independent development project.</p>
    </div>
</footer>

</body>
</html>
