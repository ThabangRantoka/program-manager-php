<?php
// Fixed destinations only: never redirect to a URL supplied by the browser.
function account_navigation(string $page): array
{
    $mode = $_GET['return_to'] ?? '';
    if (!is_string($mode) || !in_array($mode, ['angular-dev', 'angular'], true)) {
        $mode = '';
    }
    $query = $mode === '' ? '' : '?return_to=' . $mode;
    return [
        'self' => $page . $query,
        'back' => $mode === 'angular-dev' ? '/' : ($mode === 'angular' ? '/app/' : 'index.php'),
        'pagination' => $mode === '' ? '' : '&return_to=' . $mode,
    ];
}

function account_login_destination(): string
{
    $destination = $_SESSION['account_login_destination'] ?? '';
    unset($_SESSION['account_login_destination']);
    foreach (['account_email.php', 'recycle_bin.php'] as $page) {
        foreach (['', '?return_to=angular-dev', '?return_to=angular'] as $query) {
            if ($destination === $page . $query) {
                return $destination;
            }
        }
    }
    return 'index.php';
}
