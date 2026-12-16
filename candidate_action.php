<?php
require_once __DIR__ . '/config/config.php';
require_admin();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: admin.php'); exit; }
verify_csrf();
$action = (string)($_POST['action'] ?? '');
$name = trim((string)($_POST['name'] ?? ''));
$position = trim((string)($_POST['position'] ?? ''));
$program = trim((string)($_POST['program'] ?? ''));
$vision = trim((string)($_POST['vision'] ?? ''));
$mission = trim((string)($_POST['mission'] ?? ''));
$isActive = isset($_POST['is_active']) ? 1 : 0;

try {
    if ($action === 'save') {
        $id = filter_input(INPUT_POST, 'candidate_id', FILTER_VALIDATE_INT);
        if ($name === '' || $position === '' || $program === '' || $vision === '' || $mission === '') {
            throw new DomainException('Complete every candidate field before saving.');
        }
        if ($id) {
            $totalBallots = (int)$pdo->query('SELECT COUNT(*) FROM votes')->fetchColumn();
            if ($totalBallots > 0) throw new DomainException('The candidate slate is locked after the first ballot is submitted.');
            $check = $pdo->prepare('SELECT id, is_active FROM candidates WHERE id = ?');
            $check->execute([$id]);
            $currentCandidate = $check->fetch();
            if (!$currentCandidate) throw new DomainException('Candidate not found.');
            $ballotCountStmt = $pdo->prepare('SELECT COUNT(*) FROM votes WHERE candidate_id = ?');
            $ballotCountStmt->execute([$id]);
            if ((int)$ballotCountStmt->fetchColumn() > 0) {
                throw new DomainException('This candidate profile is locked because ballots have already been cast. Candidate details must remain stable for result verification.');
            }
            if ($isActive) {
                $activeCount = (int)$pdo->query('SELECT COUNT(*) FROM candidates WHERE is_active = 1 AND id <> ' . (int)$id)->fetchColumn();
                if ($activeCount >= 5) throw new DomainException('A maximum of five candidates can be active.');
            }
            if (!$isActive && (int)$currentCandidate['is_active'] === 1) {
                $hasRecordedVotes = $pdo->prepare('SELECT COUNT(*) FROM votes WHERE candidate_id = ?');
                $hasRecordedVotes->execute([$id]);
                if ((int)$hasRecordedVotes->fetchColumn() > 0) throw new DomainException('A candidate with recorded ballots cannot be deactivated; preserve the historical result.');
            }
            if (!$isActive && election_status($pdo) === 'open') {
                $activeCount = (int)$pdo->query('SELECT COUNT(*) FROM candidates WHERE is_active = 1 AND id <> ' . (int)$id)->fetchColumn();
                if ($activeCount < 2) throw new DomainException('Keep at least two active candidates while the election is open.');
            }
            $stmt = $pdo->prepare('UPDATE candidates SET name = ?, position = ?, program = ?, vision = ?, mission = ?, is_active = ? WHERE id = ?');
            $stmt->execute([$name, $position, $program, $vision, $mission, $isActive, $id]);
            app_flash('success', 'Candidate details updated.');
        } else {
            $totalBallots = (int)$pdo->query('SELECT COUNT(*) FROM votes')->fetchColumn();
            if ($totalBallots > 0) throw new DomainException('The candidate slate is locked after the first ballot is submitted.');
            $activeCount = (int)$pdo->query('SELECT COUNT(*) FROM candidates WHERE is_active = 1')->fetchColumn();
            if ($activeCount >= 5) throw new DomainException('A maximum of five candidates can be active.');
            $stmt = $pdo->prepare('INSERT INTO candidates (name, position, program, vision, mission, is_active, description) VALUES (?, ?, ?, ?, ?, ?, ?)');
            $stmt->execute([$name, $position, $program, $vision, $mission, $isActive, $program]);
            app_flash('success', 'Candidate added to the ballot.');
        }
    } else {
        throw new DomainException('Unknown candidate action.');
    }
} catch (DomainException $exception) {
    app_flash('error', $exception->getMessage());
} catch (PDOException $exception) {
    error_log('Candidate management failed: ' . $exception->getMessage());
    app_flash('error', 'Candidate information could not be saved.');
}
header('Location: admin.php#candidates');
exit;
