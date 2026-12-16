<?php
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/lib/voting.php';
require_login();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: vote.php'); exit; }
verify_csrf();
if (($_SESSION['user']['role'] ?? '') === 'admin') { header('Location: dashboard.php'); exit; }
$candidateId = filter_input(INPUT_POST, 'candidate_id', FILTER_VALIDATE_INT);
if (!$candidateId) { header('Location: vote.php'); exit; }
$stmt = $pdo->prepare('SELECT id, name, position, program, vision, mission, description FROM candidates WHERE id = ? AND is_active = 1');
$stmt->execute([$candidateId]);
$candidate = $stmt->fetch();
if (!$candidate) { app_flash('error', 'The selected candidate is unavailable.'); header('Location: vote.php'); exit; }
$existingStmt = $pdo->prepare('SELECT id, candidate_id, receipt_code, correction_deadline, finalized_at FROM votes WHERE voter_id = ?');
$existingStmt->execute([$_SESSION['user']['id']]);
$existingVote = $existingStmt->fetch();
if (!$existingVote && election_status($pdo) !== 'open') { app_flash('error', 'The election is closed to new submissions.'); header('Location: dashboard.php'); exit; }
if ($existingVote && vote_status($existingVote) === 'finalized') { header('Location: dashboard.php'); exit; }
$pageTitle = 'Confirm Your Vote';
require __DIR__ . '/includes/header.php';
?>
<div class="confirm-wrap">
    <div class="confirm-icon">?</div>
    <div class="eyebrow"><?= $existingVote ? 'VOTE CORRECTION' : 'FINAL REVIEW BEFORE SUBMISSION' ?></div>
    <h1><?= $existingVote ? 'Confirm your correction.' : 'Confirm your choice.' ?></h1>
    <p class="muted">Please review the candidate information below. The selection shown here will be recorded.</p>
    <div class="confirm-candidate"><div class="candidate-avatar"><?= e(strtoupper(substr($candidate['name'], 0, 1))) ?></div><div><div class="candidate-number">YOUR SELECTED OPTION</div><h2><?= e($candidate['name']) ?></h2><p class="candidate-position"><?= e($candidate['position']) ?> · <?= e($candidate['program']) ?></p></div></div>
    <div class="confirm-detail"><strong>Vision</strong><p><?= nl2br(e($candidate['vision'] ?: $candidate['description'])) ?></p><strong>Mission</strong><p><?= nl2br(e($candidate['mission'] ?: 'Not provided.')) ?></p></div>
    <div class="warning-box"><?= $existingVote ? 'Confirming this correction replaces your previous active selection. The change is added to your audit history; the original correction deadline does not reset.' : 'After submission, you have a 10–15 minute correction window. When it expires, your latest selection is finalized.' ?></div>
    <form method="post" action="submit_vote.php" class="confirm-actions">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="candidate_id" value="<?= (int)$candidate['id'] ?>">
        <a class="btn secondary" href="vote.php">Go back</a>
        <button class="btn primary" type="submit"><?= $existingVote ? 'Confirm correction' : 'Submit vote' ?></button>
    </form>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
