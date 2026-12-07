<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/account_navigation.php';
$navigation = account_navigation('recycle_bin.php');
if (current_user() === null) {
    $_SESSION['account_login_destination'] = $navigation['self'];
}
require_role(['admin']);
require_once __DIR__ . '/program_recovery.php';
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $id = filter_var($_POST['program_id'] ?? null, FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]);
    try {
        $restored = $id && restore_program($conn, current_user(), (int) $id);
        $_SESSION['recycle_notice'] = $restored
            ? 'Programme restored successfully.'
            : 'Cannot restore: the programme is missing, already restored, or its 24-hour window expired.';
    } catch (Throwable $error) {
        error_log('Programme restore failed: ' . $error->getMessage());
        $_SESSION['recycle_notice'] = 'Restore failed. No changes were saved. Please try again.';
    }
    header('Location: ' . $navigation['self'], true, 303);
    exit;
}
$notice = $_SESSION['recycle_notice'] ?? '';
unset($_SESSION['recycle_notice']);
$page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1, 'max_range' => 1000000, 'default' => 1]]);
$offset = ($page - 1) * 50;
$stmt = $conn->prepare(
    'SELECT p.id, p.name, p.channel, p.deleted_at, u.username AS deleted_by_name,
            DATE_ADD(p.deleted_at, INTERVAL 24 HOUR) AS restore_until,
            p.deleted_at > DATE_SUB(NOW(), INTERVAL 24 HOUR) AS can_restore
     FROM programs p LEFT JOIN users u ON u.id = p.deleted_by
     WHERE p.deleted_at IS NOT NULL
     ORDER BY p.deleted_at DESC, p.id DESC LIMIT 51 OFFSET ?'
);
$stmt->bind_param('i', $offset);
$stmt->execute();
$rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();
$hasNext = count($rows) > 50;
$rows = array_slice($rows, 0, 50);
function recycle_escape($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Recycle Bin | Program Manager</title>
    <link rel="stylesheet" href="recovery.css">
</head>
<body><main class="recovery-page">
    <a href="<?= htmlspecialchars($navigation['back'], ENT_QUOTES, 'UTF-8') ?>">Back to programmes</a>
    <h1>Recycle Bin</h1>
    <p>Only admins can restore programmes, within 24 hours of deletion. Times use the database clock.</p>
    <p>Expired items cannot be restored here. Audit history is retained.</p>
    <?php if ($notice): ?><p role="status"><?= recycle_escape($notice) ?></p><?php endif; ?>
    <?php if (!$rows): ?><p>No deleted programmes on this page.</p><?php else: ?>
    <div class="table-scroll" tabindex="0" role="region" aria-label="Deleted programmes">
    <table>
        <caption>Deleted programmes — page <?= (int) $page ?></caption>
        <thead><tr><th scope="col">Programme</th><th scope="col">Channel</th><th scope="col">Deleted by</th><th scope="col">Deleted at</th><th scope="col">Restore before</th><th scope="col">Action</th></tr></thead>
        <tbody><?php foreach ($rows as $row): ?><tr>
            <td><?= recycle_escape($row['name']) ?></td>
            <td><?= recycle_escape($row['channel']) ?></td>
            <td><?= recycle_escape($row['deleted_by_name'] ?? 'Deleted account') ?></td>
            <td><?= recycle_escape($row['deleted_at']) ?></td>
            <td><?= recycle_escape($row['restore_until']) ?></td>
            <td><?php if ($row['can_restore']): ?>
                <form method="post" action="<?= htmlspecialchars($navigation['self'], ENT_QUOTES, 'UTF-8') ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="program_id" value="<?= (int) $row['id'] ?>">
                    <button type="submit" aria-label="Restore <?= recycle_escape($row['name']) ?>">Restore</button>
                </form>
            <?php else: ?>Expired<?php endif; ?></td>
        </tr><?php endforeach; ?></tbody>
    </table></div><?php endif; ?>
    <nav aria-label="Recycle Bin pages">
        <?php if ($page > 1): ?><a href="?page=<?= $page - 1 ?><?= htmlspecialchars($navigation['pagination'], ENT_QUOTES, 'UTF-8') ?>">Previous</a><?php endif; ?>
        <?php if ($hasNext): ?><a href="?page=<?= $page + 1 ?><?= htmlspecialchars($navigation['pagination'], ENT_QUOTES, 'UTF-8') ?>">Next</a><?php endif; ?>
    </nav>
</main></body></html>
