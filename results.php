
<?php
require_once __DIR__ . '/includes/bootstrap.php';

// Only completed elections are displayed publicly.
$stmt = $pdo->query("
    SELECT
        e.id AS election_id,
        e.title AS election_title,
        e.election_type,
        e.description,
        e.start_date,
        e.end_date,
        ec.id AS election_candidate_id,
        ec.symbol_name,
        ec.symbol_image,
        cp.photo,
        u.full_name,
        COUNT(b.id) AS total_votes
    FROM elections e
    LEFT JOIN election_candidates ec
        ON ec.election_id = e.id
       AND ec.approval_status = 'approved'
    LEFT JOIN candidate_profiles cp
        ON cp.id = ec.candidate_id
    LEFT JOIN users u
        ON u.id = cp.user_id
    LEFT JOIN ballots b
        ON b.candidate_id = ec.id
       AND b.election_id = e.id
    WHERE e.status = 'completed'
    GROUP BY
        e.id,
        e.title,
        e.election_type,
        e.description,
        e.start_date,
        e.end_date,
        ec.id,
        ec.symbol_name,
        ec.symbol_image,
        cp.photo,
        u.full_name
    ORDER BY e.end_date DESC, e.id DESC
");

$rows = $stmt->fetchAll();

$elections = [];

foreach ($rows as $row) {
    $id = (int) $row['election_id'];

    if (!isset($elections[$id])) {
        $elections[$id] = [
            'title' => $row['election_title'],
            'type' => $row['election_type'],
            'description' => $row['description'],
            'start_date' => $row['start_date'],
            'end_date' => $row['end_date'],
            'candidates' => [],
            'total_votes' => 0
        ];
    }

    if ($row['election_candidate_id'] !== null) {
        $votes = (int) $row['total_votes'];

        $elections[$id]['candidates'][] = [
            'name' => $row['full_name'] ?? 'Candidate',
            'photo' => $row['photo'],
            'symbol' => $row['symbol_name'],
            'symbol_image' => $row['symbol_image'],
            'votes' => $votes
        ];

        $elections[$id]['total_votes'] += $votes;
    }
}

// Sort each election's candidates by vote total.
foreach ($elections as &$election) {
    usort(
        $election['candidates'],
        fn($a, $b) => $b['votes'] <=> $a['votes']
    );
}
unset($election);

function resultPercentage(int $votes, int $total): float
{
    return $total > 0 ? ($votes / $total) * 100 : 0;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#C2183A">

    <title>Election Results | VoteSphere</title>

    <link rel="stylesheet" href="assets/css/style.css">

    <style>
        .results-hero {
            padding: 65px 20px;
            text-align: center;
            background: linear-gradient(135deg, #FCE8ED, #F0EAF8, #E8F3E8);
        }

        .results-hero h1 {
            margin: 12px 0;
            color: #287A45;
            font-size: clamp(30px, 5vw, 46px);
        }

        .results-hero p {
            max-width: 650px;
            margin: 0 auto;
            color: #52685A;
            line-height: 1.7;
        }

        .results-section {
            padding: 55px 0;
            background: #FFFAF0;
        }

        .results-list {
            display: grid;
            gap: 30px;
        }

        .result-election {
            padding: 30px;
            background: white;
            border: 1px solid #EADFE3;
            border-radius: 22px;
            box-shadow: 0 8px 28px rgba(40, 122, 69, .07);
        }

        .result-election-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 15px;
            flex-wrap: wrap;
            margin-bottom: 20px;
        }

        .result-election h2 {
            margin: 0 0 8px;
            color: #287A45;
        }

        .result-election-header p {
            margin: 0;
            color: #718078;
        }

        .completed-label {
            display: inline-block;
            padding: 8px 13px;
            color: #287A45;
            background: #E8F3E8;
            border-radius: 30px;
            font-size: 12px;
            font-weight: 800;
        }

        .result-total {
            margin: 20px 0;
            padding: 18px;
            background: #F0EAF8;
            border-radius: 15px;
        }

        .result-total strong {
            display: block;
            color: #7655A6;
            font-size: 27px;
        }

        .result-total span {
            color: #6B6275;
            font-size: 13px;
        }

        .result-candidates {
            display: grid;
            gap: 16px;
        }

        .result-candidate {
            padding: 17px;
            border: 1px solid #EFE6E9;
            border-radius: 16px;
        }

        .result-candidate-top {
            display: flex;
            align-items: center;
            gap: 14px;
            margin-bottom: 13px;
        }

        .result-photo {
            width: 65px;
            height: 65px;
            object-fit: cover;
            border-radius: 14px;
            background: #FCE8ED;
        }

        .result-candidate-info {
            flex: 1;
            min-width: 0;
        }

        .result-candidate-info h3 {
            margin: 0 0 5px;
            color: #287A45;
            font-size: 16px;
        }

        .result-candidate-info p {
            margin: 0;
            color: #7C8580;
            font-size: 13px;
        }

        .result-symbol {
            width: 48px;
            height: 48px;
            object-fit: contain;
        }

        .result-votes {
            text-align: right;
            color: #C2183A;
            font-weight: 800;
        }

        .result-votes small {
            display: block;
            color: #7C8580;
            font-weight: 500;
        }

        .result-bar {
            height: 10px;
            overflow: hidden;
            background: #F4E9EC;
            border-radius: 20px;
        }

        .result-bar-fill {
            height: 100%;
            background: linear-gradient(90deg, #C2183A, #F4A6B8);
            border-radius: 20px;
        }

        .result-percentage {
            display: flex;
            justify-content: space-between;
            margin-top: 7px;
            color: #718078;
            font-size: 12px;
        }

        .no-results {
            padding: 55px 25px;
            text-align: center;
            background: white;
            border-radius: 20px;
        }

        .no-results-icon {
            font-size: 55px;
        }

        .no-results h2 {
            color: #287A45;
        }

        .no-results p {
            color: #718078;
            line-height: 1.7;
        }

        @media (max-width: 600px) {
            .result-election {
                padding: 20px 15px;
            }

            .result-candidate {
                padding: 13px;
            }

            .result-photo {
                width: 52px;
                height: 52px;
            }

            .result-symbol {
                width: 36px;
                height: 36px;
            }

            .result-candidate-info h3 {
                font-size: 14px;
            }
        }
    </style>
</head>

<body>

<header class="site-header">
    <div class="container header-inner">

        <a href="index.php" class="logo">
            🗳️ Vote<span>Sphere</span>
        </a>

        <nav class="nav-links">
            <a href="index.php">Home</a>
            <a href="index.php#elections">Elections</a>
            <a href="index.php#candidates">Candidates</a>
            <a href="results.php">Results</a>
        </nav>

        <div class="header-actions">
            <a href="voter/login.php" class="btn btn-primary">
                Voter Login
            </a>
        </div>

    </div>
</header>


<section class="results-hero">

    <span class="section-tag">Election Transparency</span>

    <h1>Election Results</h1>

    <p>
        Explore the published results of completed elections.
        Every displayed total is calculated from recorded ballots.
    </p>

</section>


<main class="results-section">

    <div class="container">

        <div class="results-list">

            <?php if (empty($elections)): ?>

                <div class="no-results">

                    <div class="no-results-icon">📊</div>

                    <h2>No Published Results Yet</h2>

                    <p>
                        Results will appear here when an election
                        has been completed and its results are
                        made available.
                    </p>

                    <a href="index.php" class="btn btn-primary">
                        Return to Homepage →
                    </a>

                </div>

            <?php else: ?>

                <?php foreach ($elections as $election): ?>

                    <article class="result-election">

                        <div class="result-election-header">

                            <div>
                                <span class="section-tag">
                                    <?= e(ucfirst($election['type'])) ?> Election
                                </span>

                                <h2><?= e($election['title']) ?></h2>

                                <p>
                                    Completed:
                                    <?= e(date('d M Y', strtotime($election['end_date']))) ?>
                                </p>
                            </div>

                            <span class="completed-label">
                                ✓ Completed
                            </span>

                        </div>


                        <?php if (!empty($election['description'])): ?>
                            <p><?= e($election['description']) ?></p>
                        <?php endif; ?>


                        <div class="result-total">

                            <strong>
                                <?= number_format($election['total_votes']) ?>
                            </strong>

                            <span>Total recorded ballots</span>

                        </div>


                        <?php if (empty($election['candidates'])): ?>

                            <p>No approved candidates were found for this election.</p>

                        <?php else: ?>

                            <div class="result-candidates">

                                <?php foreach ($election['candidates'] as $index => $candidate): ?>

                                    <?php
                                    $percentage = resultPercentage(
                                        $candidate['votes'],
                                        $election['total_votes']
                                    );

                                    $photo = $candidate['photo']
                                        ? $candidate['photo']
                                        : 'assets/images/default-candidate.png';

                                    $symbol = $candidate['symbol_image'];
                                    ?>

                                    <div class="result-candidate">

                                        <div class="result-candidate-top">

                                            <img
                                                class="result-photo"
                                                src="<?= e($photo) ?>"
                                                alt="<?= e($candidate['name']) ?>"
                                                onerror="this.onerror=null;this.src='assets/images/default-candidate.png';"
                                            >

                                            <div class="result-candidate-info">

                                                <h3>
                                                    <?= e($candidate['name']) ?>
                                                </h3>

                                                <p>
                                                    <?= e($candidate['symbol']) ?> Symbol
                                                </p>

                                            </div>

                                            <?php if (!empty($symbol)): ?>
                                                <img
                                                    class="result-symbol"
                                                    src="<?= e($symbol) ?>"
                                                    alt="<?= e($candidate['symbol']) ?> symbol"
                                                >
                                            <?php endif; ?>

                                            <div class="result-votes">

                                                <?= number_format($candidate['votes']) ?>

                                                <small>Votes</small>

                                            </div>

                                        </div>


                                        <div class="result-bar">

                                            <div
                                                class="result-bar-fill"
                                                style="width: <?= number_format($percentage, 2, '.', '') ?>%"
                                            ></div>

                                        </div>


                                        <div class="result-percentage">

                                            <span>
                                                <?= number_format($percentage, 2) ?>%
                                            </span>

                                            <span>
                                                <?= $index === 0 && $election['total_votes'] > 0
                                                    ? 'Highest vote total'
                                                    : 'Vote share' ?>
                                            </span>

                                        </div>

                                    </div>

                                <?php endforeach; ?>

                            </div>

                        <?php endif; ?>

                    </article>

                <?php endforeach; ?>

            <?php endif; ?>

        </div>

    </div>

</main>


<footer class="site-footer">

    <div class="container">

        <div class="footer-bottom">
            <span>
                © <?= date('Y') ?> VoteSphere. All rights reserved.
            </span>

            <a href="index.php">Back to Homepage</a>
        </div>

    </div>

</footer>

</body>
</html>
