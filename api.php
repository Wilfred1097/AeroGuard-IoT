<?php
/**
 * =============================================================================
 * AEROGUARD IoT - MODULAR API ROUTER
 * File: api.php
 *
 * Delegates requests to:
 *  - conn.php        -> PDO connection & shared helpers
 *  - add_data.php    -> Verifies ESP microcontroller & inserts telemetry data
 *  - fetch_data.php  -> Fetches dashboard readings & filtered event logs
 *  - update_data.php -> Authenticates login, acknowledges alarms & updates config
 * =============================================================================
 */

declare(strict_types=1);

require_once __DIR__ . 'includes/conn.php';
require_once __DIR__ . 'includes/add_data.php';
require_once __DIR__ . 'includes/fetch_data.php';
require_once __DIR__ . 'includes/update_data.php';

applyApiHeaders();

$action = $_GET['action'] ?? '';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    $pdo = getPdoConnection();

    switch ($action) {
        case 'ingest_telemetry':
        case 'add_data':
            if (!in_array($method, ['POST', 'GET'], true)) {
                sendJson(405, ['success' => false, 'message' => 'Method Not Allowed. Use POST or GET.']);
            }
            saveVerifiedEspTelemetry($pdo);
            break;

        case 'get_dashboard':
        case 'fetch_dashboard':
            if ($method !== 'GET') {
                sendJson(405, ['success' => false, 'message' => 'Method Not Allowed. Use GET.']);
            }
            fetchDashboardData($pdo);
            break;

        case 'get_events':
        case 'fetch_events':
            if ($method !== 'GET') {
                sendJson(405, ['success' => false, 'message' => 'Method Not Allowed. Use GET.']);
            }
            fetchTriggeredEventsData($pdo);
            break;

        case 'login':
            if ($method !== 'POST') {
                sendJson(405, ['success' => false, 'message' => 'Method Not Allowed. Use POST.']);
            }
            updateLoginAndAuthenticate($pdo);
            break;

        case 'acknowledge_event':
            if ($method !== 'POST') {
                sendJson(405, ['success' => false, 'message' => 'Method Not Allowed. Use POST.']);
            }
            updateAcknowledgeEvent($pdo);
            break;

        case 'update_thresholds':
            if ($method !== 'POST') {
                sendJson(405, ['success' => false, 'message' => 'Method Not Allowed. Use POST.']);
            }
            updateDeviceThresholds($pdo);
            break;

        default:
            sendJson(404, [
                'success' => false,
                'message' => 'Unknown API action.',
                'actions' => [
                    'ingest_telemetry (add_data.php)',
                    'get_dashboard (fetch_data.php)',
                    'get_events (fetch_data.php)',
                    'login (update_data.php)',
                    'acknowledge_event (update_data.php)',
                    'update_thresholds (update_data.php)'
                ]
            ]);
    }
} catch (PDOException $e) {
    sendJson(500, [
        'success' => false,
        'message' => 'Database error occurred.',
        'error'   => $e->getMessage()
    ]);
} catch (Throwable $e) {
    sendJson(500, [
        'success' => false,
        'message' => 'Server error occurred.',
        'error'   => $e->getMessage()
    ]);
}