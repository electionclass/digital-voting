<?php
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/lib/voting.php';
require_login();
if (($_SESSION['user']['role'] ?? '') === 'admin') { header('Location: audit.php'); exit; }
finalize_due_votes($pdo);
$voteStmt = $pdo->prepare('SELECT v.id, v.receipt_code, v.candidate_id, v.correction_deadline, v.finalized_at, v.created_at, v.integrity_hash, c.name AS candidate_name FROM votes v JOIN candidates c ON c.id = v.candidate_id WHERE v.voter_id = ? LIMIT 1');
$voteStmt->execute([$_SESSION['user']['id']]);
$vote = $voteStmt->fetch();
$pageTitle = 'My Verification History';
require __DIR__ . '/includes/header.php';
?>
<div class="page-heading"><div><div class="eyebrow">PERSONAL PROOF LEDGER</div><h1>My voting history.</h1><p class="muted">A chronological record of your submission, corrections, and finalization.</p></div></div>
<?php if (!$vote): ?>
<div class="notice"><h3>No submission yet</h3><p>Your verification history will appear here after you submit a ballot.</p></div>
<?php else: ?>
<?php
$chain = verify_vote_audit_chain($pdo, (int)$vote['id'], (string)$vote['receipt_code']);
$eventsStmt = $pdo->prepare(
    'SELECT l.event_type, l.from_candidate_snapshot AS old_name,
            l.to_candidate_snapshot AS new_name, l.created_at
     FROM vote_audit_logs l WHERE l.vote_id = ? ORDER BY l.id ASC'
);
$eventsStmt->execute([$vote['id']]);
$events = $eventsStmt->fetchAll();
?>
<section class="content-card audit-overview">
    <div class="audit-overview-top"><div><div class="eyebrow">RECEIPT REFERENCE</div><h2><?= e($vote['receipt_code']) ?></h2></div><span class="status <?= $chain['valid'] ? 'status-open' : 'status-closed' ?>"><i></i><?= $chain['valid'] ? 'Integrity verified' : 'Verification needs attention' ?></span></div>
    <p class="muted small"><?= e($chain['message']) ?> <?= (int)$chain['events'] ?> event(s) checked.</p>
    <?php $fingerprintStmt = $pdo->prepare('SELECT integrity_hash FROM votes WHERE id = ?'); $fingerprintStmt->execute([$vote['id']]); $fingerprint = (string)$fingerprintStmt->fetchColumn(); ?>
    <div class="integrity-hash"><span>Latest ledger fingerprint</span><code><?= e($fingerprint) ?></code></div>
</section>
<section class="content-card"><div class="section-head"><div><div class="eyebrow">EVENT TIMELINE</div><h2>Submission trace</h2></div></div>
<?php if (!$events): ?><p class="muted">This is a legacy ballot created before the audit ledger was installed.</p><?php else: ?>
<div class="timeline">
<?php foreach ($events as $event): ?>
    <div class="timeline-item"><span class="timeline-dot"></span><div><strong><?= e(ucfirst($event['event_type'])) ?></strong><p><?= $event['event_type'] === 'submitted' ? 'Initial selection: ' . e($event['new_name']) : ($event['event_type'] === 'corrected' ? 'Selection changed from ' . e($event['old_name']) . ' to ' . e($event['new_name']) : 'Finalized selection: ' . e($event['new_name'])) ?></p><span class="muted small"><?= e(format_local_datetime($event['created_at'])) ?></span></div></div>
<?php endforeach; ?>
</div>
<?php endif; ?>
</section>
<?php if ($vote && !empty($vote['finalized_at'])): ?>
<div id="finalProof" hidden data-receipt="<?= e($vote['receipt_code']) ?>" data-candidate="<?= e($vote['candidate_name']) ?>" data-fp="<?= e(substr((string)$vote['integrity_hash'], 0, 16)) ?>" data-time="<?= e(format_local_datetime($vote['finalized_at'])) ?>"></div>
<script src="assets/final-notification.js"></script>
<?php endif; ?>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
