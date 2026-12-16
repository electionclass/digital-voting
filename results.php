<?php
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/lib/voting.php';
require_login();
finalize_due_votes($pdo);
$status = election_status($pdo);
$pageTitle = 'Live Voting Results';
require __DIR__ . '/includes/header.php';
?>
<div class="page-heading"><div><div class="eyebrow">LIVE ELECTION MONITOR</div><h1>Results, as they happen.</h1><p class="muted">This page refreshes the aggregate counts automatically. No voter names or individual selections are published.</p></div><span class="status <?= $status === 'open' ? 'status-open' : 'status-closed' ?>"><i></i> Voting <?= e(ucfirst($status)) ?></span></div>
<div class="result-summary"><div><div class="stat-label">Submitted ballots</div><div class="stat-value" id="totalSubmitted">—</div></div><div><div class="stat-label">Finalized ballots</div><div class="stat-value" id="totalFinalized">—</div></div><div class="result-summary-note">Live count includes submissions still inside their correction window. Finalized count includes locked ballots only.</div></div>
<section class="content-card"><div class="section-head"><div><div class="eyebrow">CANDIDATE DISTRIBUTION</div><h2>Current vote share</h2></div><span class="live-indicator"><i></i> Live updates</span></div>
<div id="resultsList" aria-live="polite"><p class="muted">Loading current results…</p></div>
<p class="result-footnote muted small">Last updated: <span id="resultsUpdated">Waiting for first update</span>. Refresh interval: 8 seconds.</p>
</section>
<section class="content-card dashboard-secondary"><div class="eyebrow">HOW TO READ THESE RESULTS</div><h2>Provisional is not final.</h2><p class="muted">A ballot may change during its 10–15 minute correction period. Submitted totals therefore update immediately, while finalized totals only increase after the correction deadline. The audit ledger records each state transition.</p></section>
<script src="assets/results.js" defer></script>
<?php require __DIR__ . '/includes/footer.php'; ?>
