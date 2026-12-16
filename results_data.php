<?php
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/lib/voting.php';
require_login();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');
try {
    finalize_due_votes($pdo);
    $results = $pdo->query(
        'SELECT c.id, c.name, c.program, COUNT(v.id) AS submitted_count,
                SUM(CASE WHEN v.finalized_at IS NOT NULL THEN 1 ELSE 0 END) AS finalized_count
         FROM candidates c LEFT JOIN votes v ON v.candidate_id = c.id
         WHERE c.is_active = 1 GROUP BY c.id, c.name, c.program ORDER BY submitted_count DESC, c.id ASC'
    )->fetchAll();
    $totalSubmitted = 0;
    $totalFinalized = 0;
    foreach ($results as &$result) {
        $result['submitted_count'] = (int)$result['submitted_count'];
        $result['finalized_count'] = (int)$result['finalized_count'];
        $totalSubmitted += $result['submitted_count'];
        $totalFinalized += $result['finalized_count'];
    }
    unset($result);
    echo json_encode([
        'ok' => true,
        'election_status' => election_status($pdo),
        'total_submitted' => $totalSubmitted,
        'total_finalized' => $totalFinalized,
        'results' => $results,
        'updated_at' => gmdate('c'),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $exception) {
    error_log('Live results endpoint failed: ' . $exception->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Results are temporarily unavailable.']);
}
