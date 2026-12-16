<?php
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/lib/voting.php';
require_login();
$voteStmt = $pdo->prepare(
    'SELECT v.id, v.candidate_id, v.receipt_code, v.created_at, v.correction_deadline, v.finalized_at,
            v.revision_count, v.integrity_hash, c.name AS candidate_name
     FROM votes v JOIN candidates c ON c.id = v.candidate_id WHERE v.voter_id = ? LIMIT 1'
);
$voteStmt->execute([$_SESSION['user']['id']]);
$vote = $voteStmt->fetch();
if (!$vote) { header('Location: dashboard.php'); exit; }
$state = vote_status($vote);
$pageTitle = 'Submission Receipt';
require __DIR__ . '/includes/header.php';
?>
<div class="confirm-wrap receipt-wrap">
    <div class="success-icon large">✓</div><div class="eyebrow">YOUR PERSONAL RECEIPT</div>
    <h1>Submission recorded.</h1>
    <p class="muted">The server confirmed your ballot transaction. Keep this reference for your own verification.</p>
    <div class="receipt-code"><span>RECEIPT REFERENCE</span><strong><?= e($vote['receipt_code']) ?></strong><button type="button" class="copy-button" data-copy="<?= e($vote['receipt_code']) ?>">Copy</button></div>
    <div class="receipt-details">
        <div><span>Recorded selection</span><strong><?= e($vote['candidate_name']) ?></strong></div>
        <div><span>Submission time</span><strong><?= e(format_local_datetime($vote['created_at'])) ?></strong></div>
        <div><span>Correction deadline</span><strong><?= e(format_local_datetime($vote['correction_deadline'])) ?></strong></div>
        <div><span>Current state</span><strong><?= $state === 'finalized' ? 'Finalized' : 'Correction window open' ?></strong></div>
        <div class="receipt-proof"><span>Ledger fingerprint (proof)</span><strong><?= e($vote['integrity_hash']) ?></strong></div>
    </div>
    <?php if ($state === 'correction_open'): ?><div class="notice"><strong>Correction is available.</strong><p>You can replace this selection until the displayed deadline. A correction does not restart the timer.</p><a href="vote.php" class="btn primary">Review or correct my vote</a></div><?php endif; ?>
    <div class="notify-row"><button type="button" class="btn secondary notify-btn" id="notifyMe" data-candidate="<?= e($vote['candidate_name']) ?>" data-receipt="<?= e($vote['receipt_code']) ?>" data-fp="<?= e(substr((string)$vote['integrity_hash'], 0, 16)) ?>" data-correct-until="<?= e(format_local_datetime($vote['correction_deadline'])) ?>"><span class="notify-icon">🔔</span><span id="notifyLabel">Enable notification</span></button><span id="notificationStatus" class="sr-only" aria-live="polite"></span></div>
    <div class="receipt-actions"><a href="history.php" class="text-link">My history →</a><a href="dashboard.php" class="btn secondary">Back to dashboard</a></div>
</div>
<script src="assets/receipt-notification.js" defer></script>
<?php require __DIR__ . '/includes/footer.php'; ?>
