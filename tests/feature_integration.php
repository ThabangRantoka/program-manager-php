<?php
// Run only against an empty disposable database named pm_features_test.
if (PHP_SAPI !== 'cli' || getenv('PM_TEST_DB') !== 'pm_features_test') {
    exit("Set PM_TEST_DB=pm_features_test for a disposable test database.\n");
}
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$conn = new mysqli(getenv('PM_TEST_HOST') ?: '127.0.0.1',
    getenv('PM_TEST_USER') ?: 'root', getenv('PM_TEST_PASSWORD') ?: '', 'pm_features_test',
    (int) (getenv('PM_TEST_PORT') ?: 3306));
$conn->set_charset('utf8mb4');
if ($conn->query('SHOW TABLES')->num_rows !== 0) {
    throw new RuntimeException('Refusing to run: test database must be empty.');
}
$conn->query("CREATE TABLE users (id INT PRIMARY KEY AUTO_INCREMENT, username VARCHAR(50) NOT NULL UNIQUE, email VARCHAR(254) UNIQUE, password_hash VARCHAR(255) NOT NULL, role ENUM('viewer','scheduler','admin') NOT NULL) ENGINE=InnoDB COLLATE=utf8mb4_general_ci");
$conn->query('CREATE TABLE login_attempts (username VARCHAR(254) PRIMARY KEY, failed_attempts INT UNSIGNED NOT NULL DEFAULT 0, blocked_until DATETIME NULL, last_attempt_at DATETIME NULL) ENGINE=InnoDB COLLATE=utf8mb4_general_ci');
$conn->query('CREATE TABLE programs (id INT PRIMARY KEY AUTO_INCREMENT, name VARCHAR(255) NOT NULL, description TEXT, duration INT NOT NULL, time_slot VARCHAR(5) NOT NULL, channel VARCHAR(50) NOT NULL, deleted_at DATETIME NULL, deleted_by INT NULL) ENGINE=InnoDB');
$conn->query("CREATE TABLE audit_logs (id BIGINT PRIMARY KEY AUTO_INCREMENT, actor_user_id INT NOT NULL, actor_username VARCHAR(50) NOT NULL, action ENUM('add','edit','delete','restore') NOT NULL, program_id INT NOT NULL, program_name VARCHAR(255) NOT NULL, source ENUM('php','api') NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB");
require_once __DIR__ . '/../login_rate_limit.php';
require_once __DIR__ . '/../program_recovery.php';
function check(bool $ok, string $label): void {
    if (!$ok) { throw new RuntimeException('FAIL: ' . $label); }
    echo 'PASS: ' . $label . PHP_EOL;
}
$password = bin2hex(random_bytes(20));
$hash = password_hash($password, PASSWORD_DEFAULT);
$stmt = $conn->prepare("INSERT INTO users (username,email,password_hash,role) VALUES ('test_admin','admin@example.test',?,'admin')");
$stmt->bind_param('s', $hash);
$stmt->execute();
$stmt->close();
$actor = ['id' => 1, 'username' => 'test_admin', 'role' => 'admin'];
check(rate_limited_login($conn, 'ADMIN@example.test', $password)['status'] === 'success', 'email login is case insensitive');
check(rate_limited_login($conn, 'test_admin', $password)['status'] === 'success', 'username compatibility during enrollment');
for ($i = 1; $i <= 5; $i++) {
    $identifier = $i % 2 ? 'admin@example.test' : 'test_admin';
    $result = rate_limited_login($conn, $identifier, 'incorrect');
    check($result['status'] === ($i === 5 ? 'blocked' : 'invalid'), 'shared failed attempt ' . $i);
}
$result = rate_limited_login($conn, 'admin@example.test', $password);
check($result['status'] === 'blocked' && $result['retry_after'] <= 900, 'correct password cannot bypass active lockout');
$conn->query("UPDATE login_attempts SET blocked_until = DATE_SUB(NOW(), INTERVAL 1 SECOND) WHERE username = 'test_admin'");
check(rate_limited_login($conn, 'admin@example.test', $password)['status'] === 'success', 'expired block allows login');
check((int) $conn->query("SELECT failed_attempts FROM login_attempts WHERE username='test_admin'")->fetch_row()[0] === 0, 'successful login clears failures');
for ($i = 0; $i < 5; $i++) { $unknown = rate_limited_login($conn, 'missing@example.test', 'incorrect'); }
check($unknown['status'] === 'blocked', 'unknown email is rate limited');
check(rate_limited_login($conn, 'not valid', $password)['status'] === 'invalid', 'invalid identifier rejected');
$conn->query("INSERT INTO programs (name,description,duration,time_slot,channel,deleted_at,deleted_by) VALUES ('Recover me','Preserve this description',30,'12:00','SABC1',DATE_SUB(NOW(), INTERVAL 23 HOUR),1),('Expired',NULL,30,'13:00','SABC1',DATE_SUB(NOW(), INTERVAL 24 HOUR),1),('Atomic',NULL,30,'14:00','SABC1',NOW(),1)");
check(restore_program($conn, $actor, 1), 'admin restores before deadline');
$restored = $conn->query('SELECT * FROM programs WHERE id=1')->fetch_assoc();
check($restored['deleted_at'] === null && $restored['deleted_by'] === null && $restored['description'] === 'Preserve this description', 'restore preserves programme fields');
check(!restore_program($conn, $actor, 1), 'duplicate restore rejected');
check(!restore_program($conn, $actor, 2), 'restore at or beyond 24 hours rejected');
check(!restore_program($conn, $actor, 9999), 'missing programme rejected');
try {
    restore_program($conn, ['id' => 1, 'username' => 'test_admin', 'role' => 'viewer'], 3);
    throw new RuntimeException('FAIL: viewer restored a programme');
} catch (InvalidArgumentException $expected) { echo "PASS: viewer restore denied\n"; }
check((int) $conn->query("SELECT COUNT(*) FROM audit_logs WHERE action='restore'")->fetch_row()[0] === 1, 'exactly one restore audit entry');
$conn->query('RENAME TABLE audit_logs TO unavailable_audit_logs');
try {
    restore_program($conn, $actor, 3);
    throw new RuntimeException('FAIL: restore succeeded without audit');
} catch (mysqli_sql_exception $expected) { echo "PASS: audit failure aborts restoration\n"; }
check($conn->query('SELECT deleted_at FROM programs WHERE id=3')->fetch_row()[0] !== null, 'failed audit rolls back programme restoration');
echo "All integration checks passed.\n";
