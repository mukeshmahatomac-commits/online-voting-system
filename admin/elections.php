
<?php
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);

require_once __DIR__ . '/../includes/bootstrap.php';

requireRole('admin');

$success = '';
$error = '';
$editingElection = null;


function electionDateValid(string $start, string $end): bool
{
    return strtotime($end) > strtotime($start);
}

function logElectionAction(PDO $pdo, string $action, int $electionId): void
{
    try {
        $stmt = $pdo->prepare(
            "INSERT INTO audit_logs (user_id, action, details, ip_address, created_at)
             VALUES (?, ?, ?, ?, NOW())"
        );

        $stmt->execute([
            currentUserId(),
            $action,
            'Election ID: ' . $electionId,
            $_SERVER['REMOTE_ADDR'] ?? null
        ]);
    } catch (PDOException $ex) {
        error_log('Election audit log error: ' . $ex->getMessage());
    }
}

/*
|--------------------------------------------------------------------------
| HANDLE FORM SUBMISSIONS
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verifyCsrfToken()) {
        $error = 'Security verification failed. Please refresh the page and try again.';
    } else {

        $action = $_POST['action'] ?? '';

        try {

            /*
            | Create election
            */

            if ($action === 'create') {

                $title = trim($_POST['title'] ?? '');
                $type = $_POST['election_type'] ?? '';
                $description = trim($_POST['description'] ?? '');
                $start = str_replace('T', ' ', $_POST['start_date'] ?? '');
                $end = str_replace('T', ' ', $_POST['end_date'] ?? '');

                $allowedTypes = [
                    'national',
                    'local',
                    'party',
                    'organizational'
                ];

                if ($title === '' || strlen($title) > 200) {
                    throw new Exception('Enter an election title (maximum 200 characters).');
                }

                if (!in_array($type, $allowedTypes, true)) {
                    throw new Exception('Select a valid election type.');
                }

                if (!$start || !$end || !electionDateValid($start, $end)) {
                    throw new Exception('The election end date must be later than its start date.');
                }

                $stmt = $pdo->prepare(
                    "INSERT INTO elections
                    (title, election_type, description, start_date, end_date, status, created_by)
                    VALUES (?, ?, ?, ?, ?, 'draft', ?)"
                );

                $stmt->execute([
                    $title,
                    $type,
                    $description,
                    $start,
                    $end,
                    currentUserId()
                ]);

                $newId = (int) $pdo->lastInsertId();

                logElectionAction($pdo, 'Created election', $newId);

                $success = 'Election created successfully. It is currently a draft.';
            }

            /*
            | Update election details
            */

            elseif ($action === 'update') {

                $id = (int) ($_POST['election_id'] ?? 0);

                $stmt = $pdo->prepare(
                    "SELECT id, status FROM elections WHERE id = ?"
                );
                $stmt->execute([$id]);
                $existing = $stmt->fetch();

                if (!$existing) {
                    throw new Exception('Election not found.');
                }

                if (!in_array($existing['status'], ['draft', 'scheduled'], true)) {
                    throw new Exception('Only draft and scheduled elections can be edited.');
                }

                $title = trim($_POST['title'] ?? '');
                $type = $_POST['election_type'] ?? '';
                $description = trim($_POST['description'] ?? '');
                $start = str_replace('T', ' ', $_POST['start_date'] ?? '');
                $end = str_replace('T', ' ', $_POST['end_date'] ?? '');

                $allowedTypes = [
                    'national',
                    'local',
                    'party',
                    'organizational'
                ];

                if ($title === '' || strlen($title) > 200) {
                    throw new Exception('Enter an election title (maximum 200 characters).');
                }

                if (!in_array($type, $allowedTypes, true)) {
                    throw new Exception('Select a valid election type.');
                }

                if (!$start || !$end || !electionDateValid($start, $end)) {
                    throw new Exception('The election end date must be later than its start date.');
                }

                $stmt = $pdo->prepare(
                    "UPDATE elections
                     SET title = ?, election_type = ?, description = ?,
                         start_date = ?, end_date = ?
                     WHERE id = ? AND status IN ('draft', 'scheduled')"
                );

                $stmt->execute([
                    $title,
                    $type,
                    $description,
                    $start,
                    $end,
                    $id
                ]);

                logElectionAction($pdo, 'Updated election details', $id);

                $success = 'Election details updated successfully.';
            }

            /*
            | Change election status
            */

            elseif ($action === 'change_status') {

                $id = (int) ($_POST['election_id'] ?? 0);
                $newStatus = $_POST['new_status'] ?? '';

                $stmt = $pdo->prepare(
                    "SELECT id, status, start_date, end_date
                     FROM elections WHERE id = ? FOR UPDATE"
                );

                $pdo->beginTransaction();
                $stmt->execute([$id]);
                $election = $stmt->fetch();

                if (!$election) {
                    throw new Exception('Election not found.');
                }

                $oldStatus = $election['status'];
                $now = time();
                $startTime = strtotime($election['start_date']);
                $endTime = strtotime($election['end_date']);

                $allowed = false;

                if ($oldStatus === 'draft' && $newStatus === 'scheduled') {
                    $allowed = $startTime > $now && $endTime > $startTime;
                }

                if ($oldStatus === 'scheduled' && $newStatus === 'draft') {
                    $allowed = true;
                }

                if (
                    $oldStatus === 'scheduled'
                    && $newStatus === 'active'
                ) {
                    $allowed = $now >= $startTime && $now <= $endTime;
                }

                if (
                    $oldStatus === 'active'
                    && $newStatus === 'completed'
                ) {
                    $allowed = $now > $endTime;
                }

                if (
                    in_array($oldStatus, ['draft', 'scheduled', 'active'], true)
                    && $newStatus === 'cancelled'
                ) {
                    $allowed = true;
                }

                if (!$allowed) {
                    throw new Exception(
                        'This status change is not permitted. Check the election dates and current status.'
                    );
                }

                $update = $pdo->prepare(
                    "UPDATE elections SET status = ? WHERE id = ?"
                );

                $update->execute([$newStatus, $id]);

                $pdo->commit();

                logElectionAction(
                    $pdo,
                    'Changed election status to ' . $newStatus,
                    $id
                );

                $success = 'Election status updated to ' . ucfirst($newStatus) . '.';
            }

            else {
                throw new Exception('Invalid request.');
            }

        } catch (Throwable $ex) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $error = $ex->getMessage();
        }
    }
}

/*
|--------------------------------------------------------------------------
| LOAD ELECTION FOR EDITING
|--------------------------------------------------------------------------
*/

$editId = (int) ($_GET['edit'] ?? 0);

if ($editId > 0) {

    $stmt = $pdo->prepare(
        "SELECT * FROM elections WHERE id = ?"
    );

    $stmt->execute([$editId]);
    $editingElection = $stmt->fetch();

    if (
        $editingElection
        && !in_array($editingElection['status'], ['draft', 'scheduled'], true)
    ) {
        $editingElection = null;
        $error = 'This election can no longer be edited.';
    }
}

/*
|--------------------------------------------------------------------------
| LOAD ELECTIONS AND STATISTICS
|--------------------------------------------------------------------------
*/

$elections = $pdo->query(
    "SELECT id, title, election_type, description,
            start_date, end_date, status, created_at
     FROM elections
     ORDER BY created_at DESC"
)->fetchAll();

$total = count($elections);
$active = 0;
$scheduled = 0;
$completed = 0;

foreach ($elections as $item) {
    if ($item['status'] === 'active') $active++;
    if ($item['status'] === 'scheduled') $scheduled++;
    if ($item['status'] === 'completed') $completed++;
}

$token = csrfToken();

function datetimeLocalValue($value): string
{
    return $value ? date('Y-m-d\TH:i', strtotime($value)) : '';
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Election Management | VoteSphere Admin</title>

    <link rel="stylesheet" href="../assets/css/style.css">

    <style>
        .election-page {
            min-height: 100vh;
            background: var(--floral-white, #FFFAF0);
            padding-bottom: 50px;
        }

        .election-header {
            background: var(--green-dark, #205F36);
            color: white;
            padding: 20px 0;
        }

        .election-header-inner {
            max-width: 1200px;
            width: 92%;
            margin: auto;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
        }

        .election-header a {
            color: white;
            text-decoration: none;
        }

        .election-container {
            max-width: 1200px;
            width: 92%;
            margin: 35px auto;
        }

        .election-heading {
            margin-bottom: 25px;
        }

        .election-heading h1 {
            font-size: 30px;
            margin-bottom: 7px;
        }

        .election-heading p {
            color: #777;
        }

        .election-stats {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 16px;
            margin-bottom: 25px;
        }

        .election-stat,
        .election-panel {
            background: white;
            border: 1px solid #eadfe2;
            border-radius: 16px;
            padding: 22px;
            box-shadow: 0 6px 20px rgba(0,0,0,.035);
        }

        .election-stat span {
            display: block;
            color: #777;
            font-size: 13px;
        }

        .election-stat strong {
            display: block;
            font-size: 30px;
            margin-top: 8px;
            color: var(--scarlet, #C2183A);
        }

        .election-panel {
            margin-bottom: 25px;
        }

        .election-panel h2 {
            font-size: 21px;
            margin-bottom: 18px;
        }

        .election-form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 17px;
        }

        .election-field {
            display: flex;
            flex-direction: column;
            gap: 7px;
        }

        .election-field.full {
            grid-column: 1 / -1;
        }

        .election-field label {
            font-weight: 700;
            font-size: 13px;
        }

        .election-field input,
        .election-field select,
        .election-field textarea {
            width: 100%;
            padding: 12px;
            border: 1px solid #ded5d8;
            border-radius: 10px;
            font: inherit;
            background: white;
        }

        .election-field textarea {
            min-height: 100px;
            resize: vertical;
        }

        .election-button {
            display: inline-flex;
            justify-content: center;
            align-items: center;
            padding: 10px 16px;
            border: 0;
            border-radius: 9px;
            background: var(--scarlet, #C2183A);
            color: white;
            font-weight: 700;
            text-decoration: none;
            cursor: pointer;
            font-size: 13px;
        }

        .election-button.secondary {
            background: var(--green-dark, #205F36);
        }

        .election-button.light {
            background: #F0EAF8;
            color: #57436F;
        }

        .election-button.danger {
            background: #A51D32;
        }

        .election-actions {
            display: flex;
            gap: 7px;
            flex-wrap: wrap;
            margin-top: 12px;
        }

        .election-alert {
            padding: 13px 16px;
            border-radius: 10px;
            margin-bottom: 20px;
        }

        .election-alert.success {
            background: #E8F3E8;
            color: #205F36;
        }

        .election-alert.error {
            background: #FCE8EC;
            color: #A51D32;
        }

        .election-table-wrap {
            overflow-x: auto;
        }

        .election-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 750px;
        }

        .election-table th,
        .election-table td {
            padding: 14px 12px;
            text-align: left;
            border-bottom: 1px solid #eee6e8;
            font-size: 13px;
        }

        .election-table th {
            background: #E8F3E8;
            color: #205F36;
        }

        .election-status {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 30px;
            background: #F0EAF8;
            color: #57436F;
            font-size: 11px;
            font-weight: 800;
            text-transform: capitalize;
        }

        .election-status.active {
            background: #E8F3E8;
            color: #205F36;
        }

        .election-status.cancelled {
            background: #FCE8EC;
            color: #A51D32;
        }

        .election-status.completed {
            background: #E9E9E9;
            color: #555;
        }

        .election-empty {
            padding: 30px;
            text-align: center;
            color: #777;
        }

        .election-note {
            font-size: 12px;
            color: #777;
            margin-top: 15px;
        }

        @media(max-width: 750px) {
            .election-stats {
                grid-template-columns: 1fr 1fr;
            }

            .election-form-grid {
                grid-template-columns: 1fr;
            }

            .election-field.full {
                grid-column: auto;
            }

            .election-heading h1 {
                font-size: 25px;
            }
        }
    </style>
</head>

<body class="election-page">

<header class="election-header">
    <div class="election-header-inner">
        <a href="dashboard.php"><strong>🗳️ VoteSphere Admin</strong></a>
        <a href="dashboard.php">← Back to Dashboard</a>
    </div>
</header>

<main class="election-container">

    <div class="election-heading">
        <h1>Election Management</h1>
        <p>Create elections, manage schedules and control election status.</p>
    </div>

    <?php if ($success): ?>
        <div class="election-alert success">
            <?= e($success) ?>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="election-alert error">
            <?= e($error) ?>
        </div>
    <?php endif; ?>

    <section class="election-stats">

        <div class="election-stat">
            <span>Total Elections</span>
            <strong><?= $total ?></strong>
        </div>

        <div class="election-stat">
            <span>Active</span>
            <strong><?= $active ?></strong>
        </div>

        <div class="election-stat">
            <span>Scheduled</span>
            <strong><?= $scheduled ?></strong>
        </div>

        <div class="election-stat">
            <span>Completed</span>
            <strong><?= $completed ?></strong>
        </div>

    </section>

    <section class="election-panel" id="electionForm">

        <h2>
            <?= $editingElection ? 'Edit Election' : 'Create New Election' ?>
        </h2>

        <form method="POST">

            <input type="hidden" name="csrf_token" value="<?= e($token) ?>">

            <input
                type="hidden"
                name="action"
                value="<?= $editingElection ? 'update' : 'create' ?>"
            >

            <?php if ($editingElection): ?>
                <input
                    type="hidden"
                    name="election_id"
                    value="<?= (int) $editingElection['id'] ?>"
                >
            <?php endif; ?>

            <div class="election-form-grid">

                <div class="election-field full">
                    <label for="title">Election Title</label>
                    <input
                        type="text"
                        id="title"
                        name="title"
                        maxlength="200"
                        required
                        placeholder="Example: Student Council Election 2027"
                        value="<?= e($editingElection['title'] ?? '') ?>"
                    >
                </div>

                <div class="election-field">
                    <label for="election_type">Election Type</label>

                    <select name="election_type" id="election_type" required>
                        <?php
                        $types = [
                            'national' => 'National Election',
                            'local' => 'Local Election',
                            'party' => 'Party Election',
                            'organizational' => 'Organization Election'
                        ];

                        foreach ($types as $value => $label):
                        ?>
                            <option
                                value="<?= e($value) ?>"
                                <?= ($editingElection['election_type'] ?? '') === $value ? 'selected' : '' ?>
                            >
                                <?= e($label) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="election-field">
                    <label for="start_date">Start Date and Time</label>
                    <input
                        type="datetime-local"
                        id="start_date"
                        name="start_date"
                        required
                        value="<?= e(datetimeLocalValue($editingElection['start_date'] ?? '')) ?>"
                    >
                </div>

                <div class="election-field">
                    <label for="end_date">End Date and Time</label>
                    <input
                        type="datetime-local"
                        id="end_date"
                        name="end_date"
                        required
                        value="<?= e(datetimeLocalValue($editingElection['end_date'] ?? '')) ?>"
                    >
                </div>

                <div class="election-field full">
                    <label for="description">Election Description</label>
                    <textarea
                        id="description"
                        name="description"
                        placeholder="Write a short description of this election..."
                    ><?= e($editingElection['description'] ?? '') ?></textarea>
                </div>

            </div>

            <div class="election-actions">

                <button type="submit" class="election-button">
                    <?= $editingElection ? 'Save Changes' : 'Create Election' ?>
                </button>

                <?php if ($editingElection): ?>
                    <a href="elections.php" class="election-button light">
                        Cancel Editing
                    </a>
                <?php endif; ?>

            </div>

            <p class="election-note">
                New elections are created as drafts. You can schedule them after creation.
            </p>

        </form>

    </section>

    <section class="election-panel">

        <h2>All Elections</h2>

        <?php if (empty($elections)): ?>

            <div class="election-empty">
                <h3>No Elections Created Yet</h3>
                <p>Create your first election using the form above.</p>
            </div>

        <?php else: ?>

            <div class="election-table-wrap">

                <table class="election-table">

                    <thead>
                        <tr>
                            <th>Election</th>
                            <th>Type</th>
                            <th>Start</th>
                            <th>End</th>
                            <th>Status</th>
                            <th>Management</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php foreach ($elections as $election): ?>

                        <tr>

                            <td>
                                <strong><?= e($election['title']) ?></strong>
                            </td>

                            <td>
                                <?= e(ucfirst($election['election_type'])) ?>
                            </td>

                            <td>
                                <?= e(date('d M Y, h:i A', strtotime($election['start_date']))) ?>
                            </td>

                            <td>
                                <?= e(date('d M Y, h:i A', strtotime($election['end_date']))) ?>
                            </td>

                            <td>
                                <span class="election-status <?= e($election['status']) ?>">
                                    <?= e($election['status']) ?>
                                </span>
                            </td>

                            <td>

                                <div class="election-actions">

                                    <?php if (in_array($election['status'], ['draft', 'scheduled'], true)): ?>

                                        <a
                                            class="election-button light"
                                            href="elections.php?edit=<?= (int) $election['id'] ?>#electionForm"
                                        >
                                            Edit
                                        </a>

                                    <?php endif; ?>

                                    <?php if ($election['status'] === 'draft'): ?>

                                        <form method="POST">
                                            <input type="hidden" name="csrf_token" value="<?= e($token) ?>">
                                            <input type="hidden" name="action" value="change_status">
                                            <input type="hidden" name="election_id" value="<?= (int) $election['id'] ?>">
                                            <input type="hidden" name="new_status" value="scheduled">
                                            <button class="election-button secondary" type="submit">
                                                Schedule
                                            </button>
                                        </form>

                                    <?php elseif ($election['status'] === 'scheduled'): ?>

                                        <form method="POST">
                                            <input type="hidden" name="csrf_token" value="<?= e($token) ?>">
                                            <input type="hidden" name="action" value="change_status">
                                            <input type="hidden" name="election_id" value="<?= (int) $election['id'] ?>">
                                            <input type="hidden" name="new_status" value="active">
                                            <button class="election-button secondary" type="submit">
                                                Activate
                                            </button>
                                        </form>

                                        <form method="POST">
                                            <input type="hidden" name="csrf_token" value="<?= e($token) ?>">
                                            <input type="hidden" name="action" value="change_status">
                                            <input type="hidden" name="election_id" value="<?= (int) $election['id'] ?>">
                                            <input type="hidden" name="new_status" value="draft">
                                            <button class="election-button light" type="submit">
                                                Return to Draft
                                            </button>
                                        </form>

                                    <?php elseif ($election['status'] === 'active'): ?>

                                        <form method="POST">
                                            <input type="hidden" name="csrf_token" value="<?= e($token) ?>">
                                            <input type="hidden" name="action" value="change_status">
                                            <input type="hidden" name="election_id" value="<?= (int) $election['id'] ?>">
                                            <input type="hidden" name="new_status" value="completed">
                                            <button class="election-button secondary" type="submit">
                                                Complete
                                            </button>
                                        </form>

                                    <?php endif; ?>

                                    <?php if (in_array($election['status'], ['draft', 'scheduled', 'active'], true)): ?>

                                        <form method="POST" onsubmit="return confirm('Are you sure you want to cancel this election?');">
                                            <input type="hidden" name="csrf_token" value="<?= e($token) ?>">
                                            <input type="hidden" name="action" value="change_status">
                                            <input type="hidden" name="election_id" value="<?= (int) $election['id'] ?>">
                                            <input type="hidden" name="new_status" value="cancelled">
                                            <button class="election-button danger" type="submit">
                                                Cancel
                                            </button>
                                        </form>

                                    <?php endif; ?>

                                </div>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

        <?php endif; ?>

        <p class="election-note">
            Completed and cancelled elections are locked against further editing.
            Submitted voting records and ballots are not editable from this page.
        </p>

    </section>

</main>

</body>
</html>
