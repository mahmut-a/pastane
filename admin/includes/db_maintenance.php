<?php
/**
 * Database maintenance helpers
 */

function db_setting_value(PDO $db, string $key): ?string {
    $stmt = $db->prepare("SELECT value FROM settings WHERE key = :key");
    $stmt->execute([':key' => $key]);
    $value = $stmt->fetchColumn();
    return $value === false ? null : (string) $value;
}

function db_touch_setting(PDO $db, string $key, string $value = '', bool $rawValue = true): void {
    if ($rawValue) {
        // Güvenli: prepared statement ile — SQL injection yok (A03)
        $stmt = $db->prepare("INSERT OR REPLACE INTO settings (key, value, updated_at) VALUES (:key, datetime('now'), datetime('now'))");
        $stmt->execute([':key' => $key]);
        return;
    }

    $stmt = $db->prepare("INSERT OR REPLACE INTO settings (key, value, updated_at) VALUES (:key, :value, datetime('now'))");
    $stmt->execute([':key' => $key, ':value' => $value]);
}

function db_run_fast_maintenance(PDO $db): void {
    $lastCleanup = db_setting_value($db, '_last_rate_limit_cleanup');
    if ($lastCleanup && strtotime($lastCleanup) > strtotime('-5 minutes')) {
        return;
    }

    $db->exec("DELETE FROM rate_limits WHERE created_at < datetime('now', '-1 hour')");
    db_touch_setting($db, '_last_rate_limit_cleanup');
}

function db_maybe_run_maintenance(?PDO $dbConn = null): void {
    $db = $dbConn ?? get_db();
    db_run_fast_maintenance($db);

    $lastMaint = db_setting_value($db, '_last_maintenance');
    if ($lastMaint && strtotime($lastMaint) > strtotime('-1 day')) {
        return;
    }

    $shouldRunNow = PHP_SAPI === 'cli';
    if (!$shouldRunNow) {
        try {
            $shouldRunNow = random_int(1, 100) === 1;
        } catch (Exception $e) {
            $shouldRunNow = mt_rand(1, 100) === 1;
        }
    }

    if (!$shouldRunNow) {
        return;
    }

    db_maintenance($db);
}

function db_maintenance(?PDO $dbConn = null): void {
    $db = $dbConn ?? get_db();
    db_run_fast_maintenance($db);

    $db->exec("DELETE FROM security_events WHERE created_at < datetime('now', '-90 day') AND severity != 'critical'");
    $db->exec("DELETE FROM security_events WHERE created_at < datetime('now', '-365 day')");
    $db->exec("DELETE FROM login_logs WHERE created_at < datetime('now', '-90 day')");
    $db->exec("DELETE FROM password_reset_tokens WHERE used = 1 OR expires_at < datetime('now', '-7 day')");
    $db->exec("DELETE FROM reviews WHERE status = 'rejected' AND moderated_at < datetime('now', '-30 day')");
    $db->exec("DELETE FROM orders WHERE status = 'cancelled' AND created_at < datetime('now', '-365 day')");

    $db->exec("PRAGMA optimize");
    $db->exec("PRAGMA auto_vacuum = INCREMENTAL");
    $db->exec("PRAGMA incremental_vacuum(100)");

    $lastVacuum = db_setting_value($db, '_last_vacuum');
    if (!$lastVacuum || strtotime($lastVacuum) < strtotime('-7 day')) {
        $db->exec("VACUUM");
        db_touch_setting($db, '_last_vacuum');
    }

    $errorLog = DATA_DIR . '/error.log';
    if (file_exists($errorLog) && filesize($errorLog) > 5 * 1024 * 1024) {
        @rename($errorLog, $errorLog . '.old');
        @file_put_contents($errorLog, '');
    }

    db_touch_setting($db, '_last_maintenance');
}
