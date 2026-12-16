<?php
require_once __DIR__ . '/config/config.php';
if (!empty($_SESSION['user'])) {
    header('Location: dashboard.php'); exit;
}
$error = '';
$registered = isset($_GET['registered']);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $stmt = $pdo->prepare('SELECT id, username, password_hash, full_name, role FROM users WHERE username = ? LIMIT 1');
    $stmt->execute([$username]);
    $account = $stmt->fetch();
    if ($account && password_verify($password, $account['password_hash'])) {
        session_regenerate_id(true);
        unset($account['password_hash']);
        $_SESSION['user'] = $account;
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
        header('Location: dashboard.php'); exit;
    }
    $error = 'Username or password is incorrect.';
}
$pageTitle = 'Login';
require __DIR__ . '/includes/header.php';
?>
<section class="auth-wrap">
    <div class="auth-panel">
        <div class="eyebrow">VERIFIABLE CLASSROOM VOTING</div>
        <h1>Vote. Verify.<br><span class="accent">Trust the result.</span></h1>
        <p class="muted">Sign in to vote in your class representative election, correct your choice within the time window, and verify that your submission was counted.</p>
        <?php if ($registered): ?><div class="alert success">Your account has been created. You can sign in now.</div><?php endif; ?>
        <?php if ($error): ?><div class="alert error"><?= e($error) ?></div><?php endif; ?>
        <form method="post" class="form-stack">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <label>Username
                <input name="username" type="text" placeholder="Enter your username" required autocomplete="username">
            </label>
            <label>Password
                <input name="password" type="password" placeholder="Enter your password" required autocomplete="current-password">
            </label>
            <button class="btn primary full" type="submit">Sign in <span>→</span></button>
        </form>
        <p class="register-login">Don't have an account? <a href="register.php">Create one</a></p>
    </div>
    <div class="auth-art">
        <div class="art-orbit orbit-one"></div><div class="art-orbit orbit-two"></div>
        <div class="vote-card">
            <div class="vote-card-top"><span class="live-dot"></span> EVERY VOTE HAS A RECEIPT</div>
            <div class="check-circle">✓</div>
            <h2>Every vote.<br>Verifiable.</h2>
            <p>Submit, correct within the time window, and prove your result with a receipt and a hash-linked audit trail.</p>
            <div class="mini-bars"><i></i><i></i><i></i><i></i><i></i><i></i><i></i></div>
        </div>
        <div class="art-caption"></div>
    </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
