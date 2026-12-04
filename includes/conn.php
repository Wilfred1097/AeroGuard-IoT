<?php
/**
 * =============================================================================
 * AEROGUARD IoT - PDO DATABASE CONNECTION & SHARED API HELPERS
 * File: conn.php
 * =============================================================================
 */

declare(strict_types=1);

date_default_timezone_set('Asia/Manila');

// Database Configuration
const DB_HOST    = 'localhost';
const DB_NAME    = 'aeroguard_iot';
const DB_USER    = 'root';
const DB_PASS    = '';
const DB_CHARSET = 'utf8mb4';

/**
 * Configures CORS and JSON headers for REST/API endpoints.
 */
function applyApiHeaders(): void
{
    header('Content-Type: application/json; charset=utf-8');
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization, X-API-Key');

    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
        http_response_code(204);
        exit;
    }
}

/**
 * Establishes and returns a singleton PDO instance with prepared statements
 * and exception mode enabled.
 */
function getPdoConnection(): PDO
{
    static $pdo = null;

    if ($pdo === null) {
        $dsn = sprintf(
            'mysql:host=%s;dbname=%s;charset=%s',
            DB_HOST,
            DB_NAME,
            DB_CHARSET
        );

        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];

        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        $pdo->exec("SET time_zone = '+08:00'");
    }

    return $pdo;
}

/**
 * Sends a standardized JSON response and exits.
 */
function sendJson(int $statusCode, array $payload): void
{
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * Safely parses incoming JSON request body into an associative array.
 */
function getJsonInput(): array
{
    $rawBody = file_get_contents('php://input');
    if ($rawBody === false || trim($rawBody) === '') {
        return [];
    }

    $decoded = json_decode($rawBody, true);
    if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
        sendJson(400, [
            'success' => false,
            'message' => 'Invalid JSON payload: ' . json_last_error_msg()
        ]);
    }

    return $decoded;
}

/**
 * Extracts a parameter from JSON body, POST form data, GET query string, or HTTP header.
 */
function resolveParam(array $jsonData, string $key, ?string $headerName = null, string $default = ''): string
{
    if ($headerName !== null && !empty($_SERVER[$headerName])) {
        return trim((string)$_SERVER[$headerName]);
    }
    if (isset($jsonData[$key]) && $jsonData[$key] !== '') {
        return trim((string)$jsonData[$key]);
    }
    if (isset($_POST[$key]) && $_POST[$key] !== '') {
        return trim((string)$_POST[$key]);
    }
    if (isset($_GET[$key]) && $_GET[$key] !== '') {
        return trim((string)$_GET[$key]);
    }
    return $default;
}