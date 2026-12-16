<?php
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/lib/voting.php';
require_login();
finalize_due_votes($pdo);
$status = election_status($pdo);
$totalVotes = (int)$pdo->query('SELECT COUNT(*) FROM votes')->fetchColumn();
$totalFinalized = (int)$pdo->query('SELECT COUNT(*) FROM votes WHERE finalized_at IS NOT NULL')->fetchColumn();
$totalCandidates = (int)$pdo->query('SELECT COUNT(*) FROM candidates WHERE is_active = 1')->fetchColumn();
$voteStmt = $pdo->prepare(
    'SELECT v.id, v.candidate_id, v.receipt_code, v.created_at, v.correction_deadline, v.finalized_at,
            v.revision_count, v.integrity_hash, c.name AS candidate_name
     FROM votes v JOIN candidates c ON c.id = v.candidate_id WHERE v.voter_id = ? LIMIT 1'
);
$voteStmt->execute([$_SESSION['user']['id']]);
$myVote = $voteStmt->fetch();
$isAdmin = (($_SESSION['user']['role'] ?? '') === 'admin');
$activeCandidates = $pdo->query('SELECT COUNT(*) FROM candidates WHERE is_active = 1')->fetchColumn();
$flash = consume_flash();
$pageTitle = 'Dashboard';
require __DIR__ . '/includes/header.php';
?>
<?php if ($flash): ?><div class="alert <?= e($flash['type']) ?>"><?= e($flash['message']) ?></div><?php endif; ?>
<div class="page-heading">
    <div><div class="eyebrow">YOUR CLASS ELECTION</div><h1>Welcome back, <?= e($_SESSION['user']['full_name']) ?>.</h1><p class="muted">Your class, your choice, and a receipt to prove it.</p></div>
    <span class="status <?= $status === 'open' ? 'status-open' : 'status-closed' ?>"><i></i> Election <?= e(ucfirst($status)) ?></span>
</div>
<div class="stats-grid">
    <div class="stat-card"><span class="stat-icon">◷</span><div class="stat-label">Election status</div><div class="stat-value small-value"><?= e(ucfirst($status)) ?></div><div class="stat-note">Current ballot availability</div></div>
    <div class="stat-card"><span class="stat-icon">◇</span><div class="stat-label">Candidate options</div><div class="stat-value"><?= (int)$totalCandidates ?></div><div class="stat-note">Maximum 5 active candidates</div></div>
    <div class="stat-card"><span class="stat-icon">▤</span><div class="stat-label">Finalized / submitted</div><div class="stat-value"><?= $totalFinalized ?> / <?= $totalVotes ?></div><div class="stat-note">Finalized records are locked</div></div>
</div>
<section class="content-card">
    <div class="section-head"><div><div class="eyebrow">PARTICIPATION STATUS</div><h2><?= $isAdmin ? 'Election operations' : 'Your ballot record' ?></h2></div></div>
    <?php if ($isAdmin): ?>
        <div class="notice"><h3>Administrator workspace</h3><p>Manage the active candidate slate, set the correction window, monitor participation, and verify the audit ledger. Do not request or publish voters’ personal selections.</p><a class="btn primary" href="admin.php">Manage election settings →</a></div>
    <?php elseif ($myVote): ?>
        <?php $voteState = vote_status($myVote); ?>
        <div class="success-panel"><div class="success-icon">✓</div><div><h3><?= $voteState === 'finalized' ? 'Your vote is finalized' : 'Your submission is in its correction window' ?></h3><p class="muted">Current selection: <strong><?= e($myVote['candidate_name']) ?></strong>. Receipt: <code><?= e($myVote['receipt_code']) ?></code>.</p><p class="muted small">Submitted <?= e(format_local_datetime($myVote['created_at'])) ?> · <?= (int)$myVote['revision_count'] ?> correction(s).</p>
        <?php if ($voteState === 'correction_open'): ?><p class="correction-countdown" data-deadline="<?= e($myVote['correction_deadline']) ?>">Correction closes at <?= e(format_local_datetime($myVote['correction_deadline'])) ?>.</p><a class="btn primary" href="vote.php">Review or correct selection</a><?php else: ?><a class="btn secondary" href="history.php">Open my verification history →</a><?php endif; ?>
        </div></div>
    <?php elseif ($status === 'open' && (int)$activeCandidates >= 2): ?>
        <div class="notice"><h3>Your ballot is ready</h3><p>There are <?= (int)$activeCandidates ?> active candidate options. Select one, review it, and submit. A <?= correction_window_minutes($pdo) ?>-minute correction window starts after submission.</p><a class="btn primary" href="vote.php">Enter ballot room →</a></div>
    <?php else: ?>
        <div class="notice"><h3>Voting is not available yet</h3><p><?= $status !== 'open' ? 'The election has been closed by the administrator.' : 'At least two active candidates are required before the election can open.' ?></p><a class="text-link" href="results.php">View current results →</a></div>
    <?php endif; ?>
</section>
<?php if (!$isAdmin): ?>
<section class="content-card dashboard-secondary"><div class="section-head"><div><div class="eyebrow">TRUST & TRACEABILITY</div><h2>Your personal verification record</h2></div></div><p class="muted">Your history records the submission, any correction, and finalization. It lets you check your own receipt without publishing your identity alongside your choice.</p><a class="text-link" href="history.php">Review submission history and integrity status →</a> &nbsp; &nbsp; <a class="text-link" href="recap.php">Final recap of all submissions →</a></section>
<?php endif; ?>
<?php if ($myVote && !$isAdmin && vote_status($myVote) === 'finalized'): ?>
<div id="finalProof" hidden data-receipt="<?= e($myVote['receipt_code']) ?>" data-candidate="<?= e($myVote['candidate_name']) ?>" data-fp="<?= e(substr((string)$myVote['integrity_hash'], 0, 16)) ?>" data-time="<?= e(format_local_datetime($myVote['finalized_at'])) ?>"></div>
<script src="assets/final-notification.js"></script>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
