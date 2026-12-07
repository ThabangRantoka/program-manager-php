<?php
// Optional CLI cleanup. Preview by default; never installed into cron automatically.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/config.php';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
if (!in_array('--purge', $argv, true)) {
    $count = $conn->query('SELECT COUNT(*) FROM programs WHERE deleted_at <= DATE_SUB(NOW(), INTERVAL 24 HOUR)')->fetch_row()[0];
    echo "Expired programmes eligible for permanent removal: {$count}. No changes made.\n";
    exit;
}
$conn->query('DELETE FROM programs WHERE deleted_at <= DATE_SUB(NOW(), INTERVAL 24 HOUR)');
echo "Permanently removed {$conn->affected_rows} expired programme(s). Audit history retained.\n";
