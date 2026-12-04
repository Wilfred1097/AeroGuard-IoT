<?php
/**
 * =============================================================================
 * AEROGUARD IoT - ADD HARDWARE TELEMETRY DATA ENDPOINT
 * File: add_data.php
 *
 * Sample ESP Microcontroller URL (GET Query Parameters):
 *   https://www.aeroguard.com/includes/add_data.php?device_id=ESP32-MQ2-01&api_key=ag_live_9f8e7d6c5b4a3f2e1d0c9b8a7f6e5d4c&gas_ppm=465&raw_adc=1890&voltage=1.52&relay_shutoff_active=1&wifi_rssi=-54
 *
 * Sample ESP Microcontroller URL (POST Endpoint):
 *   https://www.aeroguard.com/includes/add_data.php
 *   Headers: Content-Type: application/json , X-API-Key: ag_live_9f8e7d6c5b4a3f2e1d0c9b8a7f6e5d4c
 *   Body: {"device_id":"ESP32-MQ2-01","gas_ppm":465,"raw_adc":1890,"voltage":1.52,"relay_shutoff_active":true,"wifi_rssi":-54}
 *
 * Sample Arduino (ESP8266 / ESP32) GET Snippet:
 *   String url = "https://www.aeroguard.com/includes/add_data.php?device_id=ESP32-MQ2-01"
 *                "&api_key=ag_live_9f8e7d6c5b4a3f2e1d0c9b8a7f6e5d4c"
 *                "&gas_ppm=" + String(gasPpm) + "&raw_adc=" + String(rawAdc) + "&voltage=" + String(voltage, 2);
 *   http.begin(url);
 *   int httpCode = http.GET();
 *
 * Accepts ESP8266 / ESP32 microcontroller parameters (via JSON body, POST, or
 * query string), verifies device_id + api_key against `devices` table, and
 * saves directly into `sensor_telemetry` (plus `triggered_events` if breached).
 * =============================================================================
 */

declare(strict_types=1);

require_once __DIR__ . '/conn.php';

applyApiHeaders();

/**
 * Verifies ESP microcontroller credentials (device_id & api_key) in MySQL.
 * Returns the verified device row or terminates with HTTP 401/403 JSON.
 */
function verifyEspMicrocontroller(PDO $pdo, array $data): array
{
    $deviceId = resolveParam($data, 'device_id', null, '');
    $apiKey   = resolveParam($data, 'api_key', 'HTTP_X_API_KEY', '');

    if ($deviceId === '' || $apiKey === '') {
        sendJson(401, [
            'success'  => false,
            'verified' => false,
            'message'  => 'Missing required microcontroller parameters: device_id and api_key (or X-API-Key header).'
        ]);
    }

    $stmt = $pdo->prepare('
        SELECT device_id, warning_threshold_ppm, critical_threshold_ppm, api_key
        FROM devices
        WHERE device_id = :device_id
        LIMIT 1
    ');
    $stmt->execute([':device_id' => $deviceId]);
    $device = $stmt->fetch();

    if (!$device || !hash_equals((string)$device['api_key'], $apiKey)) {
        sendJson(403, [
            'success'  => false,
            'verified' => false,
            'message'  => 'Verification failed: unregistered device_id or invalid api_key.'
        ]);
    }

    return $device;
}

/**
 * Validates, normalizes, and saves ESP MQ2 sensor parameters into database.
 */
function saveVerifiedEspTelemetry(PDO $pdo): void
{
    $data = getJsonInput();
    $device = verifyEspMicrocontroller($pdo, $data);

    $deviceId = (string)$device['device_id'];

    // Extract sensor parameters from JSON, POST, or GET query parameters
    $rawGasPpm = $data['gas_ppm'] ?? ($_POST['gas_ppm'] ?? ($_GET['gas_ppm'] ?? null));
    if ($rawGasPpm === null || $rawGasPpm === '' || !is_numeric((string)$rawGasPpm)) {
        sendJson(422, [
            'success'  => false,
            'verified' => true,
            'message'  => 'Invalid or missing numeric gas_ppm parameter from ESP microcontroller.'
        ]);
    }

    $gasPpm       = max(0, (int)$rawGasPpm);
    $rawAdc       = max(0, (int)($data['raw_adc'] ?? ($_POST['raw_adc'] ?? ($_GET['raw_adc'] ?? 0))));
    $voltageRaw   = $data['voltage'] ?? ($data['sensor_voltage'] ?? ($_POST['voltage'] ?? ($_GET['voltage'] ?? 0.0)));
    $voltage      = round((float)$voltageRaw, 2);
    $relayRaw     = $data['relay_shutoff_active'] ?? ($_POST['relay_shutoff_active'] ?? ($_GET['relay_shutoff_active'] ?? 0));
    $relayActive  = filter_var($relayRaw, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
    $relayInt     = ($relayActive === true || (int)$relayRaw === 1) ? 1 : 0;

    $rssiRaw      = $data['wifi_rssi'] ?? ($_POST['wifi_rssi'] ?? ($_GET['wifi_rssi'] ?? null));
    $wifiRssi     = ($rssiRaw !== null && $rssiRaw !== '') ? (int)$rssiRaw : null;

    $warnThreshold = (int)$device['warning_threshold_ppm'];
    $critThreshold = (int)$device['critical_threshold_ppm'];

    $pdo->beginTransaction();

    try {
        // 1. Save verified ESP telemetry directly into sensor_telemetry
        $stmtInsert = $pdo->prepare('
            INSERT INTO sensor_telemetry (
                device_id, raw_adc, sensor_voltage, gas_ppm, relay_shutoff_active, wifi_rssi
            ) VALUES (
                :device_id, :raw_adc, :sensor_voltage, :gas_ppm, :relay_shutoff_active, :wifi_rssi
            )
        ');
        $stmtInsert->execute([
            ':device_id'            => $deviceId,
            ':raw_adc'              => $rawAdc,
            ':sensor_voltage'       => $voltage,
            ':gas_ppm'              => $gasPpm,
            ':relay_shutoff_active' => $relayInt,
            ':wifi_rssi'            => $wifiRssi,
        ]);
        $telemetryId = (int)$pdo->lastInsertId();

        // 2. Update device online status & last heartbeat
        $stmtDevice = $pdo->prepare('
            UPDATE devices
            SET is_online = 1,
                last_rssi = COALESCE(:wifi_rssi, last_rssi),
                last_seen_at = NOW()
            WHERE device_id = :device_id
        ');
        $stmtDevice->execute([
            ':wifi_rssi' => $wifiRssi,
            ':device_id' => $deviceId,
        ]);

        // 3. Automatically record event when PPM crosses Warning or Critical threshold
        $triggeredEvent = null;
        if ($gasPpm >= $warnThreshold) {
            $eventType = ($gasPpm >= $critThreshold) ? 'CRITICAL_LEAK' : 'WARNING_ALERT';

            $stmtCooldown = $pdo->prepare('
                SELECT event_id
                FROM triggered_events
                WHERE device_id = :device_id
                  AND event_type = :event_type
                  AND triggered_at >= DATE_SUB(NOW(), INTERVAL 60 SECOND)
                LIMIT 1
            ');
            $stmtCooldown->execute([
                ':device_id'  => $deviceId,
                ':event_type' => $eventType,
            ]);

            if (!$stmtCooldown->fetch()) {
                $eventCode   = 'EVT-' . random_int(1050, 9999);
                $actionTaken = ($eventType === 'CRITICAL_LEAK')
                    ? 'Critical gas threshold exceeded; solenoid shutoff & alarm engaged'
                    : 'Elevated gas concentration detected; ventilation standby alerted';

                $stmtEvent = $pdo->prepare('
                    INSERT INTO triggered_events (
                        event_code, device_id, gas_ppm, event_type, status, action_taken
                    ) VALUES (
                        :event_code, :device_id, :gas_ppm, :event_type, :status, :action_taken
                    )
                ');
                $stmtEvent->execute([
                    ':event_code'   => $eventCode,
                    ':device_id'    => $deviceId,
                    ':gas_ppm'      => $gasPpm,
                    ':event_type'   => $eventType,
                    ':status'       => 'Active Alarm',
                    ':action_taken' => $actionTaken,
                ]);

                $triggeredEvent = [
                    'event_code' => $eventCode,
                    'event_type' => $eventType,
                    'gas_ppm'    => $gasPpm,
                ];
            }
        }

        $pdo->commit();

        sendJson(201, [
            'success'         => true,
            'verified'        => true,
            'message'         => 'ESP microcontroller verified and telemetry saved to database.',
            'telemetry_id'    => $telemetryId,
            'device_id'       => $deviceId,
            'gas_ppm'         => $gasPpm,
            'alarm_state'     => $gasPpm >= $critThreshold ? 'CRITICAL' : ($gasPpm >= $warnThreshold ? 'WARNING' : 'SAFE'),
            'triggered_event' => $triggeredEvent,
        ]);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

// Execute directly when add_data.php is called standalone
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'add_data.php') {
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if (!in_array($method, ['POST', 'GET'], true)) {
        sendJson(405, ['success' => false, 'message' => 'Method Not Allowed. Use POST or GET.']);
    }

    try {
        $pdo = getPdoConnection();
        saveVerifiedEspTelemetry($pdo);
    } catch (PDOException $e) {
        sendJson(500, ['success' => false, 'message' => 'Database error while saving telemetry.', 'error' => $e->getMessage()]);
    } catch (Throwable $e) {
        sendJson(500, ['success' => false, 'message' => 'Server error while saving telemetry.', 'error' => $e->getMessage()]);
    }
}