<?php
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/lib/voting.php';
require_admin();
finalize_due_votes($pdo);
$verificationVisibility = (string)($pdo->query("SELECT setting_value FROM settings WHERE setting_key = 'verification_visibility' LIMIT 1")->fetchColumn() ?: 'private');

if (isset($_GET['export']) && $_GET['export'] === 'verification') {
    if (!in_array($verificationVisibility, ['instructor', 'class'], true)) { http_response_code(403); exit('Instructor verification mode is disabled.'); }
    $records = $pdo->query(
        'SELECT u.full_name, u.username, c.name AS candidate_name, v.receipt_code, v.created_at,
                v.finalized_at, v.revision_count, v.id, v.integrity_hash
         FROM votes v JOIN users u ON u.id = v.voter_id
         JOIN candidates c ON c.id = v.candidate_id
         WHERE v.finalized_at IS NOT NULL ORDER BY v.finalized_at ASC'
    )->fetchAll();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="digitalvote-instructor-verification.csv"');
    $out = fopen('php://output', 'wb');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Voter name', 'Username', 'Final candidate', 'Receipt reference', 'Submitted at UTC', 'Finalized at UTC', 'Corrections', 'Ledger valid', 'Ledger head']);
    foreach ($records as $record) {
        $chain = verify_vote_audit_chain($pdo, (int)$record['id'], (string)$record['receipt_code']);
        $values = [$record['full_name'], $record['username'], $record['candidate_name'], $record['receipt_code'], $record['created_at'], $record['finalized_at'], $record['revision_count'], $chain['valid'] ? 'yes' : 'no', $record['integrity_hash']];
        $safe = array_map(static function ($value) { $value = (string)($value ?? ''); return preg_match('/^[=+@\-]/', $value) ? "'" . $value : $value; }, $values);
        fputcsv($out, $safe);
    }
    fclose($out);
    exit;
}

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $rows = $pdo->query(
        'SELECT v.receipt_code, l.event_type, l.from_candidate_snapshot AS previous_candidate,
                l.to_candidate_snapshot AS selected_candidate, l.created_at, l.previous_hash, l.event_hash
         FROM vote_audit_logs l JOIN votes v ON v.id = l.vote_id
         ORDER BY l.id ASC'
    )->fetchAll();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="digitalvote-audit-ledger.csv"');
    $out = fopen('php://output', 'wb');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Receipt reference', 'Event', 'Previous candidate', 'Current candidate', 'Timestamp (UTC)', 'Previous hash', 'Event hash']);
    foreach ($rows as $row) {
        $safe = array_map(static function ($value) {
            $value = (string)($value ?? '');
            return preg_match('/^[=+@\-]/', $value) ? "'" . $value : $value;
        }, array_values($row));
        fputcsv($out, $safe);
    }
    fclose($out);
    exit;
}

$votes = $pdo->query('SELECT id, receipt_code FROM votes ORDER BY id DESC')->fetchAll();
$validChains = 0;
$invalidChains = 0;
foreach ($votes as $vote) {
    $check = verify_vote_audit_chain($pdo, (int)$vote['id'], (string)$vote['receipt_code']);
    if ($check['valid']) $validChains++; else $invalidChains++;
}
$events = $pdo->query(
    'SELECT l.id, v.receipt_code, l.event_type, l.from_candidate_snapshot AS previous_candidate,
            l.to_candidate_snapshot AS selected_candidate, l.created_at, l.event_hash
     FROM vote_audit_logs l JOIN votes v ON v.id = l.vote_id
     ORDER BY l.id DESC LIMIT 100'
)->fetchAll();
$verificationRecords = [];
if (in_array($verificationVisibility, ['instructor', 'class'], true)) {
    $verificationRecords = $pdo->query(
        'SELECT u.full_name, u.username, c.name AS candidate_name, v.receipt_code,
                v.created_at, v.finalized_at, v.revision_count, v.id
         FROM votes v JOIN users u ON u.id = v.voter_id
         JOIN candidates c ON c.id = v.candidate_id
         WHERE v.finalized_at IS NOT NULL ORDER BY v.finalized_at ASC'
    )->fetchAll();
    foreach ($verificationRecords as &$record) {
        $record['chain'] = verify_vote_audit_chain($pdo, (int)$record['id'], (string)$record['receipt_code']);
    }
    unset($record);
}
$pageTitle = 'Verification Ledger';
require __DIR__ . '/includes/header.php';
?>
<div class="page-heading"><div><div class="eyebrow">TAMPER-EVIDENT EVENT LEDGER</div><h1>Verification ledger.</h1><p class="muted">A verifiable sequence of ballot events, with optional restricted instructor verification after finalization.</p></div><a class="btn secondary" href="audit.php?export=csv">Export audit CSV ↓</a></div>
<div class="stats-grid"><div class="stat-card"><span class="stat-icon">✓</span><div class="stat-label">Valid chains</div><div class="stat-value"><?= $validChains ?></div><div class="stat-note">Every recorded event matched</div></div><div class="stat-card"><span class="stat-icon">!</span><div class="stat-label">Needs attention</div><div class="stat-value"><?= $invalidChains ?></div><div class="stat-note">Includes legacy records without event chains</div></div><div class="stat-card"><span class="stat-icon">◷</span><div class="stat-label">Displayed events</div><div class="stat-value"><?= count($events) ?></div><div class="stat-note">Latest 100 ledger events</div></div></div>
<?php if (in_array($verificationVisibility, ['instructor', 'class'], true)): ?>
<section class="content-card instructor-verification"><div class="section-head"><div><div class="eyebrow">RESTRICTED INSTRUCTOR VIEW</div><h2>Finalized submission verification</h2></div><a class="btn secondary" href="audit.php?export=verification">Export verification CSV ↓</a></div>
<div class="notice warning-notice"><strong>Identity-to-choice mapping is enabled.</strong><p>This table connects a voter account to its finalized choice. Keep it restricted to authorized instructors and use it only with informed participant consent. Do not publish it as a public results page.</p></div>
<?php if (!$verificationRecords): ?><p class="muted">No finalized submissions are available yet. Provisional ballots are intentionally omitted until the correction window closes.</p><?php else: ?><div class="table-scroll"><table class="audit-table"><thead><tr><th>Voter</th><th>Username</th><th>Final choice</th><th>Receipt</th><th>Finalized (WIB)</th><th>Integrity</th></tr></thead><tbody><?php foreach ($verificationRecords as $record): ?><tr><td><?= e($record['full_name']) ?></td><td><?= e($record['username']) ?></td><td><strong><?= e($record['candidate_name']) ?></strong><div class="muted small"><?= (int)$record['revision_count'] ?> correction(s)</div></td><td><code><?= e($record['receipt_code']) ?></code></td><td><?= e(format_local_datetime($record['finalized_at'])) ?></td><td><span class="status <?= $record['chain']['valid'] ? 'status-open' : 'status-closed' ?>"><?= $record['chain']['valid'] ? 'Verified' : 'Review' ?></span></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
</section>
<?php else: ?>
<section class="content-card"><div class="eyebrow">PRIVACY MODE</div><h2>Identity mapping is disabled</h2><p class="muted">Administrators can inspect receipt references and audit events, but this interface does not connect voter names to candidate choices. Enable instructor audit mode from Election Control Room only for a consent-based classroom verification exercise.</p></section>
<?php endif; ?>
<section class="content-card"><div class="section-head"><div><div class="eyebrow">RECENT EVENTS</div><h2>Submission chain</h2></div></div>
<?php if (!$events): ?><p class="muted">No new audit events have been recorded yet.</p><?php else: ?><div class="table-scroll"><table class="audit-table"><thead><tr><th>Receipt</th><th>Event</th><th>Selection evidence</th><th>Recorded at (WIB)</th><th>Hash fingerprint</th></tr></thead><tbody><?php foreach ($events as $event): ?><tr><td><code><?= e($event['receipt_code']) ?></code></td><td><span class="event-pill event-<?= e($event['event_type']) ?>"><?= e(ucfirst($event['event_type'])) ?></span></td><td><?= $event['event_type'] === 'corrected' ? e($event['previous_candidate']) . ' → ' . e($event['selected_candidate']) : e($event['selected_candidate']) ?></td><td><?= e(format_local_datetime($event['created_at'])) ?></td><td><code title="Full hash: <?= e($event['event_hash']) ?>"><?= e(substr($event['event_hash'], 0, 16)) ?>…</code></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
</section>
<p class="muted small"></p>
<?php require __DIR__ . '/includes/footer.php'; ?>
