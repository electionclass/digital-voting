<?php
require_once __DIR__ . '/config/config.php';
if (!empty($_SESSION['user'])) {
    header('Location: dashboard.php'); exit;
}
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $fullName = trim($_POST['full_name'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';
    $nik = preg_replace('/\s+/', '', $_POST['nik'] ?? '');
    $address = trim($_POST['address'] ?? '');

    if ($fullName === '' || $username === '' || $address === '') {
        $error = 'Please complete all fields.';
    } elseif (!preg_match('/^[a-zA-Z0-9_.]{4,30}$/', $username)) {
        $error = 'Username must be 4–30 characters and may contain letters, numbers, dots, or underscores.';
    } elseif (!preg_match('/^[0-9A-Za-z]{5,20}$/', $nik)) {
        $error = 'Student ID (NIM) must contain 5–20 letters or digits.';
    } elseif (strlen($password) < 8) {
        $error = 'Password must contain at least 8 characters.';
    } elseif ($password !== $confirmPassword) {
        $error = 'Password confirmation does not match.';
    } else {
        $nikHash = hash_hmac('sha256', strtoupper($nik), app_integrity_key());
        $check = $pdo->prepare('SELECT id FROM users WHERE username = ? OR nik_hash = ? LIMIT 1');
        $check->execute([$username, $nikHash]);
        if ($check->fetch()) {
            $error = 'That username or student ID is already registered.';
        } else {
            try {
                $insert = $pdo->prepare("INSERT INTO users (username, password_hash, full_name, role, nik_hash, address) VALUES (?, ?, ?, 'voter', ?, ?)");
                $insert->execute([$username, password_hash($password, PASSWORD_DEFAULT), $fullName, $nikHash, $address]);
                header('Location: login.php?registered=1'); exit;
            } catch (PDOException $e) {
                $error = 'Registration could not be completed. Please try again.';
            }
        }
    }
}
$pageTitle = 'Create Account';
require __DIR__ . '/includes/header.php';
?>
<section class="register-wrap">
    <div class="register-heading">
        <div class="eyebrow">CLASS REGISTRATION</div>
        <h1>Create your account.</h1>
        <p class="muted">Register with your student ID (NIM) to take part in the class election.</p>
    </div>
    <div class="register-card">
        <?php if ($error): ?><div class="alert error"><?= e($error) ?></div><?php endif; ?>
        <form method="post" class="register-form" autocomplete="on">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <label class="wide">Full name
                <input name="full_name" type="text" maxlength="120" placeholder="Enter your full name" value="<?= e($_POST['full_name'] ?? '') ?>" required>
            </label>
            <label>Username
                <input name="username" type="text" maxlength="30" placeholder="Choose a username" value="<?= e($_POST['username'] ?? '') ?>" required>
            </label>
            <label>Student ID (NIM)
                <input name="nik" type="text" maxlength="20" minlength="5" pattern="[0-9A-Za-z]{5,20}" placeholder="Your student ID (NIM)" value="<?= e($_POST['nik'] ?? '') ?>" required>
            </label>
            <label>Password
                <input name="password" type="password" minlength="8" placeholder="At least 8 characters" required>
            </label>
            <label>Confirm password
                <input name="confirm_password" type="password" minlength="8" placeholder="Re-enter your password" required>
            </label>
            <label class="wide">Class / study program
                <textarea name="address" rows="2" maxlength="500" placeholder="e.g. Government Information System · Group 2" required><?= e($_POST['address'] ?? '') ?></textarea>
            </label>
            <button class="btn primary wide" type="submit">Create account</button>
        </form>
        <p class="register-login">Already have an account? <a href="login.php">Sign in</a></p>
    </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
