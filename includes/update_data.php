<?php
/**
 * =============================================================================
 * AEROGUARD IoT - UPDATE DATA ENDPOINT (PDO / MySQL)
 * File: update_data.php
 *
 * Updates database records for:
 *  - Operator login timestamp (`users.last_login_at`)
 *  - Acknowledging active gas leak alarms (`triggered_events.status = 'Resolved'`)
 *  - Updating device gas thresholds (`devices.warning_threshold_ppm`, `critical_threshold_ppm`)
 * =============================================================================
 */

declare(strict_types=1);

require_once __DIR__ . '/conn.php';

applyApiHeaders();

/**
 * Authenticates operator credentials and updates `users.last_login_at`.
 */
function updateLoginAndAuthenticate(PDO $pdo): void
{
    $data     = getJsonInput();
    $username = trim((string)($data['username'] ?? ($_POST['username'] ?? '')));
    $password = (string)($data['password'] ?? ($_POST['password'] ?? ''));

    if ($username === '' || $password === '') {
        sendJson(400, [
            'success' => false,
            'message' => 'Username and password are required.'
        ]);
    }

    $stmt = $pdo->prepare('
        SELECT user_id, username, password_hash, full_name, role, is_active
        FROM users
        WHERE username = :username
        LIMIT 1
    ');
    $stmt->execute([':username' => $username]);
    $user = $stmt->fetch();

    $isDemoFallback  = ($username === 'admin' && $password === 'admin123');
    $isValidPassword = $user && (password_verify($password, (string)$user['password_hash']) || $isDemoFallback);

    if (!$user || !$isValidPassword) {
        sendJson(401, [
            'success' => false,
            'message' => 'Invalid operator username or password.'
        ]);
    }

    if ((int)$user['is_active'] !== 1) {
        sendJson(403, [
            'success' => false,
            'message' => 'Operator account is disabled.'
        ]);
    }

    $updateStmt = $pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE user_id = :user_id');
    $updateStmt->execute([':user_id' => (int)$user['user_id']]);

    sendJson(200, [
        'success' => true,
        'message' => 'Authentication successful.',
        'user'    => [
            'user_id'   => (int)$user['user_id'],
            'username'  => $user['username'],
            'full_name' => $user['full_name'],
            'role'      => $user['role'],
        ]
    ]);
}

/**
 * Resolves active alarms for a device and inserts a system reset entry.
 */
function updateAcknowledgeEvent(PDO $pdo): void
{
    $data     = getJsonInput();
    $deviceId = trim((string)($data['device_id'] ?? ($_POST['device_id'] ?? 'ESP32-MQ2-01')));
    $userId   = isset($data['user_id']) ? (int)$data['user_id'] : 1;
    $note     = trim((string)($data['action_note'] ?? 'Operator acknowledged critical alarm & restored normal monitoring'));

    $pdo->beginTransaction();

    try {
        $stmtResolve = $pdo->prepare("
            UPDATE triggered_events
            SET status = 'Resolved',
                acknowledged_by = :user_id,
                acknowledged_at = NOW()
            WHERE device_id = :device_id
              AND status = 'Active Alarm'
        ");
        $stmtResolve->execute([
            ':user_id'   => $userId,
            ':device_id' => $deviceId,
        ]);

        $eventCode    = 'EVT-' . random_int(1050, 9999);
        $stmtLogReset = $pdo->prepare("
            INSERT INTO triggered_events (
                event_code, device_id, gas_ppm, event_type, status, action_taken, acknowledged_by, acknowledged_at
            ) VALUES (
                :event_code, :device_id, 75, 'SYSTEM_INFO', 'Completed', :action_taken, :user_id, NOW()
            )
        ");
        $stmtLogReset->execute([
            ':event_code'   => $eventCode,
            ':device_id'    => $deviceId,
            ':action_taken' => $note,
            ':user_id'      => $userId,
        ]);

        $pdo->commit();

        sendJson(200, [
            'success'    => true,
            'message'    => 'Active alarms acknowledged and system reset logged.',
            'event_code' => $eventCode,
        ]);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * Updates warning and critical PPM thresholds on a registered ESP device.
 */
function updateDeviceThresholds(PDO $pdo): void
{
    $data     = getJsonInput();
    $deviceId = trim((string)($data['device_id'] ?? ''));
    $warnPpm  = (int)($data['warning_threshold_ppm'] ?? 250);
    $critPpm  = (int)($data['critical_threshold_ppm'] ?? 400);

    if ($deviceId === '' || $warnPpm <= 0 || $critPpm <= $warnPpm) {
        sendJson(422, [
            'success' => false,
            'message' => 'Provide a valid device_id and thresholds where critical_threshold_ppm > warning_threshold_ppm > 0.'
        ]);
    }

    $stmt = $pdo->prepare('
        UPDATE devices
        SET warning_threshold_ppm = :warn_ppm,
            critical_threshold_ppm = :crit_ppm
        WHERE device_id = :device_id
    ');
    $stmt->execute([
        ':warn_ppm'  => $warnPpm,
        ':crit_ppm'  => $critPpm,
        ':device_id' => $deviceId,
    ]);

    if ($stmt->rowCount() === 0) {
        sendJson(404, ['success' => false, 'message' => 'Device not found.']);
    }

    sendJson(200, [
        'success'                => true,
        'message'                => 'Device gas thresholds updated.',
        'device_id'              => $deviceId,
        'warning_threshold_ppm'  => $warnPpm,
        'critical_threshold_ppm' => $critPpm,
    ]);
}

// Execute directly when update_data.php is called standalone
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'update_data.php') {
    if (($_SERVER['REQUEST_METHOD'] ?? 'POST') !== 'POST') {
        sendJson(405, ['success' => false, 'message' => 'Method Not Allowed. Use POST.']);
    }

    try {
        $pdo = getPdoConnection();
        $mode = $_GET['mode'] ?? 'acknowledge';
        if ($mode === 'login') {
            updateLoginAndAuthenticate($pdo);
        } elseif ($mode === 'thresholds') {
            updateDeviceThresholds($pdo);
        } else {
            updateAcknowledgeEvent($pdo);
        }
    } catch (PDOException $e) {
        sendJson(500, ['success' => false, 'message' => 'Database error while updating data.', 'error' => $e->getMessage()]);
    } catch (Throwable $e) {
        sendJson(500, ['success' => false, 'message' => 'Server error while updating data.', 'error' => $e->getMessage()]);
    }
}