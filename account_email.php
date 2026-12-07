<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/account_navigation.php';
$navigation = account_navigation('account_email.php');
if (current_user() === null) {
    $_SESSION['account_login_destination'] = $navigation['self'];
}
require_login();
require_once __DIR__ . '/login_rate_limit.php';
header('Cache-Control: no-store');
$user = current_user();
$userId = (int) $user['id'];
$message = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $email = is_string($_POST['email'] ?? null) ? strtolower(trim($_POST['email'])) : '';
    $password = is_string($_POST['current_password'] ?? null) ? $_POST['current_password'] : '';
    if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = 'Enter a valid email address.';
    } else {
        try {
            $result = rate_limited_login($conn, $user['username'], $password);
            if ($result['status'] === 'blocked') {
                http_response_code(429);
                header('Retry-After: ' . (int) $result['retry_after']);
                $message = 'Too many failed attempts. Please wait before trying again.';
            } elseif ($result['status'] !== 'success' || (int) $result['user']['id'] !== $userId) {
                $message = 'Your current password is incorrect.';
            } else {
                // Enrollment only: changing an established email needs a separate verification flow.
                $stmt = $conn->prepare('UPDATE users SET email = ? WHERE id = ? AND email IS NULL');
                $stmt->bind_param('si', $email, $userId);
                $stmt->execute();
                $saved = $stmt->affected_rows === 1;
                $stmt->close();
                $_SESSION['email_notice'] = $saved ? 'Login email saved. You can now sign in with it.' : 'Your account already has a login email.';
                header('Location: ' . $navigation['self'], true, 303);
                exit;
            }
        } catch (mysqli_sql_exception $error) {
            if ((int) $error->getCode() === 1062) {
                $message = 'That email address is unavailable.';
            } else {
                error_log('Email enrollment failed: ' . $error->getMessage());
                $message = 'Unable to save your email. Please try again later.';
            }
        }
    }
}
$stmt = $conn->prepare('SELECT email FROM users WHERE id = ?');
$stmt->bind_param('i', $userId);
$stmt->execute();
$savedEmail = $stmt->get_result()->fetch_assoc()['email'] ?? null;
$stmt->close();
$notice = $_SESSION['email_notice'] ?? '';
unset($_SESSION['email_notice']);
?>
<!DOCTYPE html>
<html lang="en"><head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Login email | Program Manager</title>
    <link rel="stylesheet" href="recovery.css">
</head><body><main class="recovery-page">
    <a href="<?= htmlspecialchars($navigation['back'], ENT_QUOTES, 'UTF-8') ?>">Back to programmes</a>
    <h1>Your login email</h1>
    <?php if ($notice): ?><p role="status"><?= htmlspecialchars($notice, ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
    <?php if ($message): ?><p role="alert"><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
    <?php if ($savedEmail !== null): ?>
        <p>Your login email: <strong><?= htmlspecialchars($savedEmail, ENT_QUOTES, 'UTF-8') ?></strong></p>
        <p>Your username remains your display name. Contact your administrator if this email is incorrect.</p>
    <?php else: ?>
        <p>Add an email you own. Your current password is required. This does not send a verification email.</p>
        <form class="account-form" method="post" action="<?= htmlspecialchars($navigation['self'], ENT_QUOTES, 'UTF-8') ?>">
            <?= csrf_field() ?>
            <label for="email">Email address</label>
            <input id="email" name="email" type="email" autocomplete="email" maxlength="254" required value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>">
            <label for="current-password">Current password</label>
            <input id="current-password" name="current_password" type="password" autocomplete="current-password" required>
            <button type="submit">Save login email</button>
        </form>
    <?php endif; ?>
</main></body></html>
