<?php
/**
 * Health Check Endpoint
 * Tests database connectivity
 * 
 * GET /api/health.php
 */

require_once __DIR__ . '/../includes/config.php';

header('Content-Type: application/json');

try {
    $pdo = getDB();
    
    // Test query
    $stmt = $pdo->query("SELECT 1 as test");
    $result = $stmt->fetch();
    
    if ($result && $result['test'] === 1) {
        echo json_encode([
            'success' => true,
            'message' => 'Database connection OK',
            'timestamp' => date('Y-m-d H:i:s')
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'error' => 'Unexpected database response'
        ]);
    }
} catch (PDOException $e) {
    // Log error but don't expose details
    error_log("Health check failed: " . $e->getMessage());
    
    echo json_encode([
        'success' => false,
        'error' => 'Database connection failed'
    ]);
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'error' => 'Unexpected error'
    ]);
}
