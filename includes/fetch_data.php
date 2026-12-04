<?php
/**
 * =============================================================================
 * AEROGUARD IoT - FETCH DATA ENDPOINT (PDO / MySQL)
 * File: fetch_data.php
 *
 * Fetches:
 *  - Dashboard device status, latest sensor reading, active alarm & chart stream
 *  - Filtered triggered events history & global KPI counts
 * =============================================================================
 */

declare(strict_types=1);

require_once __DIR__ . '/conn.php';

applyApiHeaders();

/**
 * Fetches device info, latest MQ2 reading, active critical alarm, and chart stream.
 */
function fetchDashboardData(PDO $pdo): void
{
    $deviceId = trim((string)($_GET['device_id'] ?? 'ESP8266-MQ2-01'));
    $limit    = max(5, min(100, (int)($_GET['limit'] ?? 25)));

    $stmtDevice = $pdo->prepare('
        SELECT device_id, device_name, microcontroller, sensor_model, location_zone,
               warning_threshold_ppm, critical_threshold_ppm, is_online, last_rssi, last_seen_at
        FROM devices
        WHERE device_id = :device_id
        LIMIT 1
    ');
    $stmtDevice->execute([':device_id' => $deviceId]);
    $device = $stmtDevice->fetch();

    if (!$device) {
        sendJson(404, [
            'success' => false,
            'message' => "Device '{$deviceId}' not found."
        ]);
    }

    if ($device['last_seen_at'] !== null) {
        $lastSeenTs = strtotime((string)$device['last_seen_at']);
        $device['is_online'] = (time() - $lastSeenTs) <= 30 ? 1 : 0;
    }

    $stmtStream = $pdo->prepare("
        SELECT * FROM (
            SELECT telemetry_id, raw_adc, sensor_voltage, gas_ppm,
                   relay_shutoff_active, wifi_rssi, recorded_at
            FROM sensor_telemetry
            WHERE device_id = :device_id
            ORDER BY recorded_at DESC, telemetry_id DESC
            LIMIT :limit
        ) AS recent
        ORDER BY recent.recorded_at ASC, recent.telemetry_id ASC
    ");
    $stmtStream->bindValue(':device_id', $deviceId, PDO::PARAM_STR);
    $stmtStream->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmtStream->execute();
    $streamRows = $stmtStream->fetchAll();

    $formattedStream = array_map(static function (array $row): array {
        $dt = new DateTime((string)$row['recorded_at']);
        return [
            'telemetry_id'         => (int)$row['telemetry_id'],
            'raw_adc'              => (int)$row['raw_adc'],
            'sensor_voltage'       => (float)$row['sensor_voltage'],
            'gas_ppm'              => (int)$row['gas_ppm'],
            'relay_shutoff_active' => (int)$row['relay_shutoff_active'],
            'time_label'           => $dt->format('h:i:s A'),
            'recorded_at'          => $row['recorded_at'],
        ];
    }, $streamRows);

    $latestReading = !empty($formattedStream)
        ? $formattedStream[count($formattedStream) - 1]
        : null;

    $stmtActiveAlarm = $pdo->prepare("
        SELECT event_id, event_code, gas_ppm, action_taken, triggered_at
        FROM triggered_events
        WHERE device_id = :device_id
          AND event_type = 'CRITICAL_LEAK'
          AND status = 'Active Alarm'
        ORDER BY triggered_at DESC
        LIMIT 1
    ");
    $stmtActiveAlarm->execute([':device_id' => $deviceId]);
    $activeAlarm = $stmtActiveAlarm->fetch() ?: null;

    sendJson(200, [
        'success'        => true,
        'device'         => $device,
        'latest_reading' => $latestReading,
        'active_alarm'   => $activeAlarm,
        'stream'         => $formattedStream,
    ]);
}

/**
 * Fetches filtered triggered events and global KPI metrics.
 */
function fetchTriggeredEventsData(PDO $pdo): void
{
    $eventType = trim((string)($_GET['type'] ?? 'ALL'));
    $startDate = trim((string)($_GET['start_date'] ?? ''));
    $endDate   = trim((string)($_GET['end_date'] ?? ''));
    $search    = trim((string)($_GET['search'] ?? ''));

    $conditions = [];
    $params     = [];

    if ($eventType !== '' && $eventType !== 'ALL') {
        $conditions[]          = 'e.event_type = :event_type';
        $params[':event_type'] = $eventType;
    }

    if ($startDate !== '') {
        $conditions[]          = 'DATE(e.triggered_at) >= :start_date';
        $params[':start_date'] = $startDate;
    }

    if ($endDate !== '') {
        $conditions[]        = 'DATE(e.triggered_at) <= :end_date';
        $params[':end_date'] = $endDate;
    }

    if ($search !== '') {
        $conditions[] = '(e.event_code LIKE :search1 OR e.device_id LIKE :search2 OR e.action_taken LIKE :search3 OR e.status LIKE :search4)';
        $likeVal = '%' . $search . '%';
        $params[':search1'] = $likeVal;
        $params[':search2'] = $likeVal;
        $params[':search3'] = $likeVal;
        $params[':search4'] = $likeVal;
    }

    $whereClause = !empty($conditions) ? ('WHERE ' . implode(' AND ', $conditions)) : '';

    $sql = "
        SELECT
            e.event_id,
            e.event_code,
            e.device_id,
            e.gas_ppm,
            e.event_type,
            e.status,
            e.action_taken,
            e.triggered_at,
            e.acknowledged_at,
            u.username AS acknowledged_by_user
        FROM triggered_events e
        LEFT JOIN users u ON e.acknowledged_by = u.user_id
        {$whereClause}
        ORDER BY e.triggered_at DESC, e.event_id DESC
        LIMIT 500
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    $typeLabels = [
        'CRITICAL_LEAK' => 'Critical Gas Leakage',
        'WARNING_ALERT' => 'Elevated Gas Warning',
        'SYSTEM_INFO'   => 'System Online / Calibration',
    ];

    $events = array_map(static function (array $row) use ($typeLabels): array {
        $dt = new DateTime((string)$row['triggered_at']);
        return [
            'event_id'       => (int)$row['event_id'],
            'id'             => $row['event_code'],
            'nodeId'         => $row['device_id'],
            'ppm'            => (int)$row['gas_ppm'],
            'type'           => $row['event_type'],
            'typeLabel'      => $typeLabels[$row['event_type']] ?? $row['event_type'],
            'status'         => $row['status'],
            'action'         => $row['action_taken'],
            'isoDate'        => $dt->format('Y-m-d'),
            'formattedTime'  => $dt->format('M d, Y, h:i:s A'),
            'acknowledgedBy' => $row['acknowledged_by_user'],
        ];
    }, $rows);

    $kpiStmt = $pdo->query("
        SELECT
            COUNT(*) AS total_events,
            SUM(CASE WHEN event_type = 'CRITICAL_LEAK' THEN 1 ELSE 0 END) AS critical_count,
            SUM(CASE WHEN event_type = 'WARNING_ALERT' THEN 1 ELSE 0 END) AS warning_count,
            COALESCE(MAX(gas_ppm), 0) AS peak_ppm
        FROM triggered_events
    ");
    $kpis = $kpiStmt->fetch();

    sendJson(200, [
        'success' => true,
        'kpis'    => [
            'total_events'   => (int)($kpis['total_events'] ?? 0),
            'critical_count' => (int)($kpis['critical_count'] ?? 0),
            'warning_count'  => (int)($kpis['warning_count'] ?? 0),
            'peak_ppm'       => (int)($kpis['peak_ppm'] ?? 0),
        ],
        'count'   => count($events),
        'events'  => $events,
    ]);
}

// Execute directly when fetch_data.php is called standalone
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'fetch_data.php') {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
        sendJson(405, ['success' => false, 'message' => 'Method Not Allowed. Use GET.']);
    }

    try {
        $pdo = getPdoConnection();
        $scope = $_GET['scope'] ?? 'dashboard';
        if ($scope === 'events') {
            fetchTriggeredEventsData($pdo);
        } else {
            fetchDashboardData($pdo);
        }
    } catch (PDOException $e) {
        sendJson(500, ['success' => false, 'message' => 'Database error while fetching data.', 'error' => $e->getMessage()]);
    } catch (Throwable $e) {
        sendJson(500, ['success' => false, 'message' => 'Server error while fetching data.', 'error' => $e->getMessage()]);
    }
}