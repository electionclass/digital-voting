<?php
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/lib/voting.php';
require_login();
finalize_due_votes($pdo);

$isAdmin = (($_SESSION['user']['role'] ?? '') === 'admin');
$visibilityRow = $pdo->query("SELECT setting_value FROM settings WHERE setting_key = 'verification_visibility' LIMIT 1")->fetchColumn();
$visibility = $visibilityRow ?: 'private';
$openToClass = ($visibility === 'class');
$showNames = $openToClass || ($isAdmin && $visibility === 'instructor');

$candidates = $pdo->query('SELECT id, name, program FROM candidates WHERE is_active = 1 OR id IN (SELECT candidate_id FROM votes) ORDER BY id')->fetchAll();
$rows = $pdo->query(
    'SELECT v.id, v.voter_id, v.receipt_code, v.finalized_at, v.integrity_hash, v.revision_count, v.candidate_id, u.full_name, u.username
     FROM votes v JOIN users u ON u.id = v.voter_id
     WHERE v.finalized_at IS NOT NULL ORDER BY v.finalized_at ASC, v.id ASC'
)->fetchAll();
$pending = (int)$pdo->query('SELECT COUNT(*) FROM votes WHERE finalized_at IS NULL')->fetchColumn();

$byCandidate = [];
$validCount = 0;
$invalidCount = 0;
$lines = [];
foreach ($rows as $row) {
    $check = verify_vote_audit_chain($pdo, (int)$row['id'], (string)$row['receipt_code']);
    $row['valid'] = !empty($check['valid']);
    if ($row['valid']) { $validCount++; } else { $invalidCount++; }
    $byCandidate[(int)$row['candidate_id']][] = $row;
    $lines[] = $row['receipt_code'] . '|' . $row['candidate_id'] . '|' . $row['integrity_hash'];
}
sort($lines);
$total = count($rows);
$resultFingerprint = hash('sha256', implode("\n", $lines));

if (($_GET['export'] ?? '') === 'csv') {
    $safe = static function ($value): string {
        $value = (string)$value;
        return preg_match('/^[=+\-@\t\r]/', $value) ? "'" . $value : $value;
    };
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="digital-voting-final-recap.csv"');
    $out = fopen('php://output', 'wb');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Candidate', 'Receipt reference', 'Finalized at (UTC)', 'Corrections', 'Ledger valid', 'Ledger head']);
    foreach ($candidates as $candidate) {
        foreach ($byCandidate[(int)$candidate['id']] ?? [] as $r) {
            fputcsv($out, [$safe($candidate['name']), $r['receipt_code'], $r['finalized_at'], (int)$r['revision_count'], $r['valid'] ? 'yes' : 'no', $r['integrity_hash']]);
        }
    }
    fputcsv($out, []);
    fputcsv($out, ['Result fingerprint (SHA-256)', $resultFingerprint]);
    fclose($out);
    exit;
}

$pageTitle = 'Final Recap';
require __DIR__ . '/includes/header.php';
?>
<div class="page-heading recap-heading">
    <div>
        <div class="eyebrow">PUBLIC PROOF OF THE RESULT</div>
        <h1>Final recap of all submissions.</h1>
        <p class="muted">Only finalized ballots are listed. Every classmate can find their own receipt reference to confirm that their submission is counted. <?= $openToClass ? 'After finalization the submissions are open to the class, as agreed.' : 'Identities are not published.' ?></p>
    </div>
    <a class="btn secondary" href="recap.php?export=csv">Download CSV</a>
</div>

<div class="stats-grid stats-4">
    <div class="stat-card"><span class="stat-icon">▤</span><div class="stat-value"><?= $total ?></div><div class="stat-label">Finalized ballots</div><div class="stat-note">Locked as final evidence</div></div>
    <div class="stat-card"><span class="stat-icon">◔</span><div class="stat-value"><?= $pending ?></div><div class="stat-label">In correction window</div><div class="stat-note">Listed after their deadline</div></div>
    <div class="stat-card"><span class="stat-icon">✓</span><div class="stat-value"><?= $validCount ?><span class="stat-of"> / <?= $total ?></span></div><div class="stat-label">Ledger verified</div><div class="stat-note"><?= $invalidCount > 0 ? e((string)$invalidCount) . ' need attention' : 'Every record matches' ?></div></div>
    <div class="stat-card"><span class="stat-icon">◇</span><div class="stat-value"><?= count($candidates) ?></div><div class="stat-label">Candidates</div><div class="stat-note">Shown in ballot order</div></div>
</div>

<section class="content-card fp-card">
    <div class="eyebrow">RESULT FINGERPRINT</div>
    <h2>One code for the whole result.</h2>
    <code class="fp-box"><?= e($resultFingerprint) ?></code>
    <p class="muted small">SHA-256 of every line <b>receipt | candidate id | ledger head</b>, sorted alphabetically and joined by new lines. If any submission is added, removed, or changed, this code changes.</p>
</section>

<?php foreach ($candidates as $candidate): ?>
<?php
$cid = (int)$candidate['id'];
$list = $byCandidate[$cid] ?? [];
$count = count($list);
$pct = $total > 0 ? $count / $total * 100 : 0;
?>
<section class="content-card recap-card">
    <div class="recap-head">
        <div><div class="eyebrow">CANDIDATE</div><h2><?= e($candidate['name']) ?></h2><span class="muted small"><?= e($candidate['program']) ?></span></div>
        <div class="recap-count"><strong><?= $count ?></strong><span><?= number_format($pct, 1) ?>%</span></div>
    </div>
    <div class="recap-bar"><span style="width: <?= number_format($pct, 1, '.', '') ?>%"></span></div>
    <?php if (!$list): ?>
        <p class="muted small">No finalized ballots for this candidate yet.</p>
    <?php else: ?>
        <div class="table-scroll"><table class="recap-table"><thead><tr><th>#</th><th>Receipt reference</th><?php if ($showNames): ?><th>Voter</th><?php endif; ?><th>Finalized (WIB)</th><th>Corrections</th><th>Ledger</th></tr></thead><tbody>
        <?php foreach ($list as $n => $r): ?>
            <tr class="<?= (int)$r['voter_id'] === (int)($_SESSION['user']['id'] ?? 0) ? 'recap-mine' : '' ?>">
                <td><?= $n + 1 ?></td>
                <td><code><?= e($r['receipt_code']) ?></code><?php if ((int)$r['voter_id'] === (int)($_SESSION['user']['id'] ?? 0)): ?> <span class="badge on">Your vote</span><?php endif; ?></td>
                <?php if ($showNames): ?><td><?= e($r['full_name']) ?> <span class="muted small">(<?= e($r['username']) ?>)</span></td><?php endif; ?>
                <td><?= e(format_local_datetime($r['finalized_at'])) ?></td>
                <td><?= (int)$r['revision_count'] ?></td>
                <td><span class="badge <?= $r['valid'] ? 'on' : 'off' ?>"><?= $r['valid'] ? 'Verified' : 'Check' ?></span></td>
            </tr>
        <?php endforeach; ?>
        </tbody></table></div>
    <?php endif; ?>
</section>
<?php endforeach; ?>

<section class="content-card">
    <div class="eyebrow">HOW TO VERIFY</div>
    <h2>Check it yourself.</h2>
    <ol class="recap-steps">
        <li>Open <b>My history</b> and copy your receipt reference.</li>
        <li>Find that reference in the table above. It must be under the candidate you chose.</li>
        <li>Download the CSV and recompute the result fingerprint to confirm nothing changed.</li>
    </ol>
    <?php if ($openToClass): ?><p class="muted small">Open mode is on: after finalization, names and choices are visible to the whole class.</p><?php elseif ($showNames): ?><p class="muted small">Instructor mode is on: voter names are visible to administrators only.</p><?php endif; ?>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
