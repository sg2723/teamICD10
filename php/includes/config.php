<?php
/**
 * Database Configuration
 * Team SynergyIQ - AI Cancer Diagnosis Survey
 * 
 * Configuration priority:
 * 1. Environment variables (recommended for production)
 * 2. Default values (for development only)
 */

// Database settings - use environment variables in production
define('DB_HOST', getenv('DB_HOST') ?: 'localhost');
define('DB_NAME', getenv('DB_NAME') ?: 'synergyiq_survey');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') ?: 'root');
define('DB_CHARSET', 'utf8mb4');

// Create logs directory
$logDir = __DIR__ . '/../logs';
if (!is_dir($logDir)) {
    mkdir($logDir, 0755, true);
}
define('LOG_FILE', $logDir . '/error.log');

// Session configuration for admin auth
ini_set('session.cookie_httponly', 1);
ini_set('session.cookie_secure', isset($_SERVER['HTTPS']));
ini_set('session.cookie_samesite', 'Lax');
ini_set('session.use_strict_mode', 1);

// CORS headers - use specific origin in production
$allowedOrigin = getenv('CORS_ORIGIN') ?: '*';
if (isset($_SERVER['HTTP_ORIGIN']) && $_SERVER['HTTP_ORIGIN'] !== '*') {
    $allowedOrigin = $_SERVER['HTTP_ORIGIN'];
}
header('Access-Control-Allow-Origin: ' . $allowedOrigin);
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Access-Control-Allow-Credentials: true');

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

/**
 * Get database connection
 */
function getDB() {
    static $pdo = null;
    
    if ($pdo === null) {
        try {
            $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
            $options = [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ];
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            // Log the actual error server-side (don't expose to user)
            $errorMsg = "Database connection error: " . $e->getMessage();
            error_log($errorMsg);
            
            // Write to custom log file
            $timestamp = date('Y-m-d H:i:s');
            $logEntry = "[$timestamp] DB Error: " . $e->getMessage() . "\n";
            @file_put_contents(LOG_FILE, $logEntry, FILE_APPEND);
            
            http_response_code(500);
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'error' => 'Database connection failed']);
            exit;
        }
    }
    
    return $pdo;
}

/**
 * JSON response helper
 */
function jsonResponse($data, $statusCode = 200) {
    http_response_code($statusCode);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

/**
 * Generate browser fingerprint for duplicate detection
 */
function generateFingerprint() {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? '';
    return hash('sha256', $ip . $userAgent);
}

/**
 * Log error to file
 */
function logError($message, $context = []) {
    $timestamp = date('Y-m-d H:i:s');
    $contextStr = !empty($context) ? ' - ' . json_encode($context) : '';
    
    $logMessage = "[$timestamp] $message$contextStr\n";
    @file_put_contents(LOG_FILE, $logMessage, FILE_APPEND);
}
