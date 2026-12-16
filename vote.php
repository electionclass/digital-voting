<?php
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/lib/voting.php';
require_login();
if (($_SESSION['user']['role'] ?? '') === 'admin') {
    header('Location: dashboard.php'); exit;
}
finalize_due_votes($pdo);

$voteStmt = $pdo->prepare('SELECT id, candidate_id, receipt_code, correction_deadline, finalized_at FROM votes WHERE voter_id = ? LIMIT 1');
$voteStmt->execute([$_SESSION['user']['id']]);
$existingVote = $voteStmt->fetch();
$currentElectionStatus = election_status($pdo);
if (!$existingVote && $currentElectionStatus !== 'open') {
    app_flash('error', 'The election is closed to new submissions.');
    header('Location: dashboard.php'); exit;
}
if ($existingVote && vote_status($existingVote) === 'finalized') {
    app_flash('error', 'Your vote is finalized and can no longer be changed.');
    header('Location: dashboard.php'); exit;
}
$candidates = $pdo->query('SELECT id, name, position, program, vision, mission, description FROM candidates WHERE is_active = 1 ORDER BY id LIMIT 5')->fetchAll();
$pageTitle = $existingVote ? 'Correct Your Vote' : 'Cast Your Vote';
require __DIR__ . '/includes/header.php';
?>
<div class="page-heading">
    <div><div class="eyebrow">CLASS BALLOT ROOM</div><h1><?= $existingVote ? 'Review your selection.' : 'Choose with intention.' ?></h1><p class="muted">Compare each candidate’s vision and mission. You may select one candidate from the available options.</p></div>
    <span class="status status-open"><i></i> <?= $existingVote ? 'Correction Open' : 'Voting Open' ?></span>
</div>
<?php if ($existingVote): ?>
<div class="notice correction-notice"><strong>Correction window is active.</strong><p>Your current receipt is <?= e($existingVote['receipt_code']) ?>. You can replace your selection until <?= e(format_local_datetime($existingVote['correction_deadline'])) ?>. Each change is recorded in the audit history.</p></div>
<?php endif; ?>
<?php $flash = consume_flash(); if ($flash): ?><div class="alert <?= e($flash['type']) ?>"><?= e($flash['message']) ?></div><?php endif; ?>
<form action="confirm.php" method="post" id="voteForm">
    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
    <div class="candidate-grid">
    <?php foreach ($candidates as $index => $candidate): ?>
        <label class="candidate-card">
            <input type="radio" name="candidate_id" value="<?= (int)$candidate['id'] ?>" <?= $existingVote && (int)$existingVote['candidate_id'] === (int)$candidate['id'] ? 'checked' : '' ?> required>
            <div class="candidate-top"><div class="candidate-avatar avatar-<?= $index % 4 ?>"><?= e(strtoupper(substr($candidate['name'], 0, 1))) ?></div><span class="select-indicator">✓</span></div>
            <div class="candidate-number">OPTION <?= str_pad((string)($index + 1), 2, '0', STR_PAD_LEFT) ?></div>
            <h3><?= e($candidate['name']) ?></h3>
            <div class="candidate-position"><?= e($candidate['position']) ?></div>
            <div class="candidate-program"><?= e($candidate['program']) ?></div>
            <div class="candidate-detail"><strong>Vision</strong><p><?= nl2br(e($candidate['vision'] ?: $candidate['description'])) ?></p></div>
            <div class="candidate-detail"><strong>Mission</strong><p><?= nl2br(e($candidate['mission'] ?: 'Candidate information has not been provided yet.')) ?></p></div>
            <div class="choose-label">Select this candidate <span>→</span></div>
        </label>
    <?php endforeach; ?>
    </div>
    <?php if (!$candidates): ?><div class="notice">No active candidates are available yet. Please contact the election administrator.</div><?php endif; ?>
    <div class="vote-actions"><span class="muted small">One voter account · One active ballot · Up to 5 candidate options</span><button class="btn primary" type="submit" <?= !$candidates ? 'disabled' : '' ?>>Review selection <span>→</span></button></div>
</form>
<?php require __DIR__ . '/includes/footer.php'; ?>
