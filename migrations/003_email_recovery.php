<?php
// CLI only. Preview by default; --apply explicitly changes the schema.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../config.php';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$apply = in_array('--apply', $argv, true);
$schema = $conn->query('SELECT DATABASE()')->fetch_row()[0];
if (!$schema) {
    throw new RuntimeException('config.php must select the intended database.');
}
$changes = [];
foreach ([['users', 'email', 'VARCHAR(254) NULL DEFAULT NULL AFTER username'],
          ['programs', 'deleted_at', 'DATETIME NULL DEFAULT NULL'],
          ['programs', 'deleted_by', 'INT NULL DEFAULT NULL']] as [$table, $column, $definition]) {
    $stmt = $conn->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?');
    $stmt->bind_param('sss', $schema, $table, $column);
    $stmt->execute();
    $exists = (int) $stmt->get_result()->fetch_row()[0] > 0;
    $stmt->close();
    if (!$exists) {
        $changes[] = "ALTER TABLE `$table` ADD COLUMN `$column` $definition";
    }
}
foreach ([['users', 'uq_users_email', 'UNIQUE KEY uq_users_email (email)'],
          ['programs', 'idx_programs_deleted_at', 'KEY idx_programs_deleted_at (deleted_at)']] as [$table, $index, $definition]) {
    $stmt = $conn->prepare('SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND INDEX_NAME = ?');
    $stmt->bind_param('sss', $schema, $table, $index);
    $stmt->execute();
    $exists = (int) $stmt->get_result()->fetch_row()[0] > 0;
    $stmt->close();
    if (!$exists) {
        $changes[] = "ALTER TABLE `$table` ADD $definition";
    }
}
$changes[] = 'ALTER TABLE login_attempts MODIFY COLUMN username VARCHAR(254) NOT NULL';
$changes[] = "ALTER TABLE audit_logs MODIFY COLUMN action ENUM('add','edit','delete','restore') NOT NULL";
echo ($apply ? 'Applying to ' : 'Preview for ') . $schema . PHP_EOL;
foreach ($changes as $sql) {
    echo $sql . ';' . PHP_EOL;
    if ($apply) {
        $conn->query($sql);
    }
}
echo $apply ? "Migration completed.\n" : "No changes made. Back up the database, then use --apply.\n";
