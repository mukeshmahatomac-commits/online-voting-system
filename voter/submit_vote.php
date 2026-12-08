
<?php
require_once __DIR__ . '/../includes/bootstrap.php';

requireRole('voter');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('/online-voting-system/voter/dashboard.php');
}

if (!verifyCsrfToken()) {
    setFlash('error', 'Your session has expired. Please try again.');
    redirect('/online-voting-system/voter/dashboard.php');
}

$userId = (int) currentUserId();
$electionId = filter_input(INPUT_POST, 'election_id', FILTER_VALIDATE_INT);
$candidateId = filter_input(INPUT_POST, 'candidate_id', FILTER_VALIDATE_INT);

if (!$electionId || !$candidateId) {
    setFlash('error', 'Please select a valid candidate.');
    redirect('/online-voting-system/voter/dashboard.php');
}

try {
    $pdo->beginTransaction();

    // Lock and validate the election
    $electionStmt = $pdo->prepare(
        "SELECT id, title, status, start_date, end_date
         FROM elections
         WHERE id = ?
         FOR UPDATE"
    );
    $electionStmt->execute([$electionId]);
    $election = $electionStmt->fetch();

    if (!$election) {
        throw new RuntimeException('Election not found.');
    }

    $now = time();

    if (
        $election['status'] !== 'active'
        || strtotime($election['start_date']) > $now
        || strtotime($election['end_date']) < $now
    ) {
        throw new RuntimeException('This election is not currently open.');
    }

    // Confirm that this candidate is approved for this election
    $candidateStmt = $pdo->prepare(
        "SELECT candidate_id
         FROM election_candidates
         WHERE election_id = ?
           AND candidate_id = ?
           AND approval_status = 'approved'
         LIMIT 1"
    );
    $candidateStmt->execute([$electionId, $candidateId]);

    if (!$candidateStmt->fetch()) {
        throw new RuntimeException('The selected candidate is not approved for this election.');
    }

    // Prevent duplicate participation
    $existingStmt = $pdo->prepare(
        "SELECT id
         FROM voting_records
         WHERE election_id = ? AND voter_id = ?
         LIMIT 1"
    );
    $existingStmt->execute([$electionId, $userId]);

    if ($existingStmt->fetch()) {
        throw new RuntimeException('You have already voted in this election.');
    }

    // Record that the voter has participated
    $recordStmt = $pdo->prepare(
        "INSERT INTO voting_records (election_id, voter_id)
         VALUES (?, ?)"
    );
    $recordStmt->execute([$electionId, $userId]);

    // Store the anonymous ballot
    $ballotReference = bin2hex(random_bytes(32));

    $ballotStmt = $pdo->prepare(
        "INSERT INTO ballots
         (election_id, candidate_id, ballot_reference)
         VALUES (?, ?, ?)"
    );
    $ballotStmt->execute([
        $electionId,
        $candidateId,
        $ballotReference
    ]);

    $pdo->commit();

setFlash(
    'success',
    'Your vote was successfully submitted. Thank you for participating!'
);

redirect('/online-voting-system/voter/vote_success.php');
} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('Vote submission error: ' . $e->getMessage());

    if ($e instanceof PDOException && $e->getCode() === '23000') {
        setFlash('error', 'A vote has already been recorded for this election.');
    } elseif ($e instanceof RuntimeException) {
        setFlash('error', $e->getMessage());
    } else {
        setFlash('error', 'Unable to submit your vote. Please try again.');
    }

    redirect('/online-voting-system/voter/dashboard.php');
}
