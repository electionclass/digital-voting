<?php
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/lib/voting.php';
require_admin();
finalize_due_votes($pdo);
$message = '';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $newStatus = (string)($_POST['status'] ?? '');
    $minutes = (int)($_POST['correction_minutes'] ?? 15);
    $visibility = (string)($_POST['verification_visibility'] ?? 'private');
    try {
        if (!in_array($newStatus, ['open', 'closed'], true)) throw new DomainException('Invalid election status.');
        if (!in_array($minutes, [10, 11, 12, 13, 14, 15], true)) throw new DomainException('Correction window must be between 10 and 15 minutes.');
        if (!in_array($visibility, ['private', 'instructor', 'class'], true)) throw new DomainException('Invalid submission verification mode.');
        if ($newStatus === 'open') {
            $active = (int)$pdo->query('SELECT COUNT(*) FROM candidates WHERE is_active = 1')->fetchColumn();
            if ($active < 2 || $active > 5) throw new DomainException('At least two and no more than five active candidates are required to open voting.');
        }
        $pdo->beginTransaction();
        $stmt = $pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES ('election_status', ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
        $stmt->execute([$newStatus]);
        $stmt = $pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES ('correction_minutes', ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
        $stmt->execute([(string)$minutes]);
        $stmt = $pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES ('verification_visibility', ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
        $stmt->execute([$visibility]);
        $pdo->commit();
        app_flash('success', 'Election settings saved. The correction window applies to new submissions only.');
    } catch (DomainException $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        app_flash('error', $exception->getMessage());
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('Election settings update failed: ' . $exception->getMessage());
        app_flash('error', 'Election settings could not be saved.');
    }
    header('Location: admin.php');
    exit;
}
$status = election_status($pdo);
$minutes = correction_window_minutes($pdo);
$visibility = (string)($pdo->query("SELECT setting_value FROM settings WHERE setting_key = 'verification_visibility' LIMIT 1")->fetchColumn() ?: 'private');
$candidates = $pdo->query('SELECT c.id, c.name, c.position, c.program, c.vision, c.mission, c.is_active, (SELECT COUNT(*) FROM votes v WHERE v.candidate_id = c.id) AS ballot_count FROM candidates c ORDER BY c.id')->fetchAll();
$hasBallots = (int)$pdo->query('SELECT COUNT(*) FROM votes')->fetchColumn() > 0;
$totalVotes = (int)$pdo->query('SELECT COUNT(*) FROM votes')->fetchColumn();
$totalFinalized = (int)$pdo->query('SELECT COUNT(*) FROM votes WHERE finalized_at IS NOT NULL')->fetchColumn();
$totalVoters = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'voter'")->fetchColumn();
$participation = $totalVoters > 0 ? (int)round($totalVotes / $totalVoters * 100) : 0;
$flash = consume_flash();
$pageTitle = 'Election Control Room';
require __DIR__ . '/includes/header.php';
?>
<div class="page-heading"><div><div class="eyebrow">ELECTION CONTROL ROOM</div><h1>Operate with evidence.</h1><p class="muted">Manage the ballot configuration and inspect aggregate activity—not private voter identities.</p></div><span class="status <?= $status === 'open' ? 'status-open' : 'status-closed' ?>"><i></i> <?= e(ucfirst($status)) ?></span></div>
<?php if ($flash): ?><div class="alert <?= e($flash['type']) ?>"><?= e($flash['message']) ?></div><?php endif; ?>
<div class="stats-grid stats-4">
    <div class="stat-card"><span class="stat-icon">◇</span><div class="stat-value"><?= count(array_filter($candidates, fn($c) => (int)$c['is_active'] === 1)) ?></div><div class="stat-label">Active candidates</div><div class="stat-note">2 to 5 needed to open</div></div>
    <div class="stat-card"><span class="stat-icon">▤</span><div class="stat-value"><?= $totalVotes ?></div><div class="stat-label">Total votes</div><div class="stat-note"><?= $totalFinalized ?> finalized</div></div>
    <div class="stat-card"><span class="stat-icon">☺</span><div class="stat-value"><?= $participation ?>%</div><div class="stat-label">Voter participation</div><div class="stat-note"><?= $totalVotes ?> of <?= $totalVoters ?> voters</div></div>
    <div class="stat-card"><span class="stat-icon">🔒</span><div class="stat-value small-value"><?= $hasBallots ? 'Locked' : 'Editable' ?></div><div class="stat-label">Ballot status</div><div class="stat-note"><?= $hasBallots ? 'Locked after first ballot' : 'Candidates can be edited' ?></div></div>
</div>
<section class="content-card admin-card"><div class="eyebrow">ELECTION RULES</div><h2>Ballot controls</h2><form method="post" class="admin-status-form admin-settings-form"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><label for="status">Election status<select id="status" name="status"><option value="open" <?= $status === 'open' ? 'selected' : '' ?>>Open</option><option value="closed" <?= $status === 'closed' ? 'selected' : '' ?>>Closed</option></select></label><label for="correction_minutes">Correction window<select id="correction_minutes" name="correction_minutes"><?php for ($i = 10; $i <= 15; $i++): ?><option value="<?= $i ?>" <?= $minutes === $i ? 'selected' : '' ?>><?= $i ?> minutes</option><?php endfor; ?></select></label><label for="verification_visibility">Submission verification<select id="verification_visibility" name="verification_visibility"><option value="private" <?= $visibility === 'private' ? 'selected' : '' ?>>Private · aggregate only</option><option value="instructor" <?= $visibility === 'instructor' ? 'selected' : '' ?>>Instructor audit · identity mapping after finalization</option><option value="class" <?= $visibility === 'class' ? 'selected' : '' ?>>Open to class · names and choices visible after finalization</option></select></label><button class="btn primary" type="submit">Save election rules</button></form><p class="muted small"></p></section>
<section class="content-card" id="candidates"><div class="section-head"><div><div class="eyebrow">BALLOT DESIGN</div><h2>Candidate Management</h2><p class="muted small" style="margin:4px 0 0">Manage election candidates (2–5 active options).</p></div><span class="badge <?= $hasBallots ? 'lock' : 'on' ?>"><?= $hasBallots ? '🔒 Ballot Locked' : 'Ballot Open for Editing' ?></span></div>
<div class="cm-list">
<?php foreach ($candidates as $i => $candidate): $num = str_pad((string)($i + 1), 2, '0', STR_PAD_LEFT); ?>
<?php if ($hasBallots): ?>
<article class="cm-card"><div class="cm-num"><?= $num ?></div><div class="cm-body">
    <div class="cm-head"><strong><?= e($candidate['name']) ?></strong><span class="badge <?= $candidate['is_active'] ? 'on' : 'off' ?>"><?= $candidate['is_active'] ? 'Active' : 'Inactive' ?></span></div>
    <div class="cm-sub"><?= e($candidate['position']) ?> · <?= e($candidate['program']) ?> · <?= (int)$candidate['ballot_count'] ?> ballot(s)</div>
    <div class="cm-text"><div><b>Vision</b><p><?= e($candidate['vision']) ?></p></div><div><b>Mission</b><p><?= e($candidate['mission']) ?></p></div></div>
</div></article>
<?php else: ?>
<article class="cm-card"><div class="cm-num"><?= $num ?></div><form method="post" action="candidate_action.php"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="save"><input type="hidden" name="candidate_id" value="<?= (int)$candidate['id'] ?>">
    <div class="cm-head"><strong><?= e($candidate['name']) ?></strong><label class="cm-toggle"><input type="checkbox" name="is_active" value="1" <?= $candidate['is_active'] ? 'checked' : '' ?>> Active</label></div>
    <div class="cm-form-grid"><label>Name<input name="name" maxlength="120" value="<?= e($candidate['name']) ?>" required></label><label>Position<input name="position" maxlength="160" value="<?= e($candidate['position']) ?>" required></label><label>Program<input name="program" maxlength="160" value="<?= e($candidate['program']) ?>" required></label><label class="span2">Vision<textarea name="vision" required><?= e($candidate['vision']) ?></textarea></label><label>Mission<textarea name="mission" required><?= e($candidate['mission']) ?></textarea></label></div>
    <button class="btn secondary" type="submit">Save changes</button>
</form></article>
<?php endif; ?>
<?php endforeach; ?>
<?php if (count($candidates) < 5 && !$hasBallots): ?>
<article class="cm-card cm-add"><div class="cm-num">＋</div><form method="post" action="candidate_action.php"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="save">
    <div class="cm-head"><strong>Add candidate</strong><label class="cm-toggle"><input type="checkbox" name="is_active" value="1" checked> Active</label></div>
    <div class="cm-form-grid"><label>Name<input name="name" maxlength="120" placeholder="Candidate name" required></label><label>Position<input name="position" maxlength="160" placeholder="Class Representative Candidate" required></label><label>Program<input name="program" maxlength="160" placeholder="Short platform" required></label><label class="span2">Vision<textarea name="vision" placeholder="Describe the intended future." required></textarea></label><label>Mission<textarea name="mission" placeholder="Describe concrete priorities." required></textarea></label></div>
    <button class="btn primary" type="submit">Add candidate</button>
</form></article>
<?php elseif (count($candidates) < 5 && $hasBallots): ?>
<article class="cm-card cm-add"><div class="cm-num">＋</div><div class="cm-body"><div class="cm-head"><strong>Add candidate</strong><span class="badge lock">Unavailable</span></div><p>New candidates can only be added before the first ballot is submitted, so recorded results stay verifiable.</p></div></article>
<?php endif; ?>
</div>
</section>
<section class="content-card dashboard-secondary"><div class="section-head"><div><div class="eyebrow">AUDIT & VERIFICATION</div><h2>Evidence, not just totals.</h2></div></div><p class="muted">Review the hash-linked record of submissions, corrections, and finalization. The audit view keeps identity mapping private by default; a restricted instructor view can be enabled with participant consent.</p><a class="btn primary" href="audit.php">Open verification ledger →</a></section>
<?php require __DIR__ . '/includes/footer.php'; ?>
