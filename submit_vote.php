<?php
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/lib/voting.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: dashboard.php');
    exit;
}
verify_csrf();
if (($_SESSION['user']['role'] ?? '') === 'admin') {
    app_flash('error', 'Voting is not available for this account or election.');
    header('Location: dashboard.php');
    exit;
}

$candidateId = filter_input(INPUT_POST, 'candidate_id', FILTER_VALIDATE_INT);
if (!$candidateId) {
    app_flash('error', 'Please select a valid candidate.');
    header('Location: vote.php');
    exit;
}

try {
    $pdo->beginTransaction();
    $candidateStmt = $pdo->prepare('SELECT id FROM candidates WHERE id = ? AND is_active = 1 FOR UPDATE');
    $candidateStmt->execute([$candidateId]);
    if (!$candidateStmt->fetchColumn()) {
        throw new DomainException('The selected candidate is no longer available.');
    }

    $existingStmt = $pdo->prepare('SELECT id, candidate_id, receipt_code, correction_deadline, finalized_at FROM votes WHERE voter_id = ? FOR UPDATE');
    $existingStmt->execute([$_SESSION['user']['id']]);
    $existing = $existingStmt->fetch();
    $now = gmdate('Y-m-d H:i:s');

    if (!$existing && election_status($pdo) !== 'open') {
        throw new DomainException('The election is closed to new submissions.');
    }

    if ($existing) {
        if (!empty($existing['finalized_at']) || strtotime((string)$existing['correction_deadline'] . ' UTC') <= time()) {
            throw new DomainException('Your correction window has closed. Your vote is finalized.');
        }
        if ((int)$existing['candidate_id'] === (int)$candidateId) {
            $pdo->commit();
            app_flash('success', 'Your current selection is unchanged.');
            header('Location: thank_you.php');
            exit;
        }
        $fromCandidateId = (int)$existing['candidate_id'];
        $update = $pdo->prepare('UPDATE votes SET candidate_id = ?, revision_count = revision_count + 1, updated_at = ? WHERE id = ?');
        $update->execute([$candidateId, $now, $existing['id']]);
        append_vote_audit($pdo, (int)$existing['id'], (string)$existing['receipt_code'], 'corrected', $fromCandidateId, (int)$candidateId, $now);
    } else {
        $minutes = correction_window_minutes($pdo);
        $deadline = gmdate('Y-m-d H:i:s', time() + ($minutes * 60));
        $receiptCode = 'AVD-' . strtoupper(bin2hex(random_bytes(6)));
        // Insert a temporary 64-character hash; append_vote_audit replaces it with the first ledger hash.
        $insert = $pdo->prepare(
            'INSERT INTO votes (voter_id, candidate_id, receipt_code, correction_deadline, integrity_hash, created_at)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $insert->execute([
            $_SESSION['user']['id'],
            $candidateId,
            $receiptCode,
            $deadline,
            str_repeat('0', 64),
            $now,
        ]);
        $voteId = (int)$pdo->lastInsertId();
        append_vote_audit($pdo, $voteId, $receiptCode, 'submitted', null, (int)$candidateId, $now);
    }

    $pdo->commit();
    header('Location: thank_you.php');
    exit;
} catch (DomainException $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    app_flash('error', $exception->getMessage());
    header('Location: dashboard.php');
    exit;
} catch (PDOException $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('Vote submission failed: ' . $exception->getMessage());
    app_flash('error', 'Your vote could not be recorded. Please try again or contact the administrator.');
    header('Location: dashboard.php');
    exit;
}
