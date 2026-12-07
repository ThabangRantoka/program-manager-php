<?php
declare(strict_types=1);

require_once __DIR__ . '/audit.php';

/** Restore and audit atomically. The database clock enforces the deadline. */
function restore_program(mysqli $conn, array $actor, int $id): bool
{
    if (($actor['role'] ?? '') !== 'admin' || $id < 1) {
        throw new InvalidArgumentException('Admin access and a valid ID are required.');
    }
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $conn->begin_transaction();
    try {
        $stmt = $conn->prepare(
            'SELECT name FROM programs WHERE id = ? AND deleted_at IS NOT NULL FOR UPDATE'
        );
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $program = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$program) {
            $conn->rollback();
            return false;
        }
        $stmt = $conn->prepare(
            'UPDATE programs SET deleted_at = NULL, deleted_by = NULL
             WHERE id = ? AND deleted_at > DATE_SUB(NOW(), INTERVAL 24 HOUR)'
        );
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $restored = $stmt->affected_rows === 1;
        $stmt->close();
        if (!$restored) {
            $conn->rollback();
            return false;
        }
        record_program_audit($conn, $actor, 'restore', $id, $program['name'], 'php');
        $conn->commit();
        return true;
    } catch (Throwable $error) {
        $conn->rollback();
        throw $error;
    }
}
