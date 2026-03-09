<?php
/**
 * Public Statistics API
 * Team SynergyIQ - AI Cancer Diagnosis Survey
 * 
 * Endpoint: GET /api/get-stats.php
 */

require_once __DIR__ . '/../includes/config.php';

// Only allow GET requests
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    jsonResponse(['success' => false, 'error' => 'Method not allowed'], 405);
}

try {
    $pdo = getDB();
    
    // Get total responses (needed for percentage calculations)
    $totalStmt = $pdo->query("SELECT COUNT(*) as total FROM participants WHERE completed = 1");
    $total = $totalStmt->fetch()['total'] ?? 0;
    
    // Admin-specific: Basic counts
    $completedStmt = $pdo->query("SELECT COUNT(*) as completed FROM participants WHERE completed = 1");
    $completed = $completedStmt->fetch()['completed'];
    
    // Admin-specific: Time-based stats
    $avgDurationStmt = $pdo->query("SELECT AVG(duration_seconds) as avg_duration FROM participants WHERE duration_seconds IS NOT NULL");
    $avgDuration = round($avgDurationStmt->fetch()['avg_duration'] ?? 0);
    
    $todayStmt = $pdo->query("SELECT COUNT(*) as today FROM participants WHERE DATE(submitted_at) = CURDATE()");
    $today = $todayStmt->fetch()['today'];
    
    $weekStmt = $pdo->query("SELECT COUNT(*) as week FROM participants WHERE submitted_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)");
    $week = $weekStmt->fetch()['week'];
    
    // Admin-specific: AI familiarity average
    $aiStmt = $pdo->query("SELECT AVG(ai_familiarity) as avg_ai FROM participants WHERE ai_familiarity IS NOT NULL");
    $avgAI = round($aiStmt->fetch()['avg_ai'] ?? 0, 1);
    
    // Admin-specific: Illness experience percentage
    $illnessStmt = $pdo->query("SELECT COUNT(*) as count FROM participants WHERE illness_experience LIKE '%yes%'");
    $illnessCount = $illnessStmt->fetch()['count'] ?? 0;
    $illnessPct = $total > 0 ? round(($illnessCount / $total) * 100) : 0;
    
    // Admin-specific: Support with safeguards percentage
    $safeguardsStmt = $pdo->query("SELECT COUNT(*) as count FROM participants WHERE safeguards IS NOT NULL AND safeguards != '[]' AND safeguards != ''");
    $safeguardsCount = $safeguardsStmt->fetch()['count'] ?? 0;
    $safeguardsPct = $total > 0 ? round(($safeguardsCount / $total) * 100) : 0;
    
    // Get universities count
    $uniStmt = $pdo->query("SELECT COUNT(DISTINCT university) as count FROM participants WHERE university IS NOT NULL");
    $universities = $uniStmt->fetch()['count'] ?? 0;
    
    // Get average comfort score
    $comfortStmt = $pdo->query("SELECT AVG(comfort_score) as avg FROM participants WHERE comfort_score IS NOT NULL");
    $avgComfort = round($comfortStmt->fetch()['avg'] ?? 0, 1);
    
    // Get trust distribution
    $trustStmt = $pdo->query("
        SELECT trust_ai, COUNT(*) as count 
        FROM participants 
        WHERE trust_ai IS NOT NULL 
        GROUP BY trust_ai
    ");
    $trustDistribution = [];
    while ($row = $trustStmt->fetch()) {
        $trustDistribution[$row['trust_ai']] = (int)$row['count'];
    }
    
    // Get scenario distribution
    $scenarioStmt = $pdo->query("
        SELECT scenario_decision, COUNT(*) as count 
        FROM participants 
        WHERE scenario_decision IS NOT NULL 
        GROUP BY scenario_decision
    ");
    $scenarioDistribution = [];
    while ($row = $scenarioStmt->fetch()) {
        $scenarioDistribution[$row['scenario_decision']] = (int)$row['count'];
    }
    
    // Get top safeguards
    $safeguardStmt = $pdo->query("
        SELECT safeguard, COUNT(*) as count 
        FROM participants,
        JSON_TABLE(
            COALESCE(safeguards, '[]'),
            '$[*]' COLUMNS (safeguard VARCHAR(100) PATH '$')
        ) AS safeguard_data
        GROUP BY safeguard
        ORDER BY count DESC
        LIMIT 5
    ");
    $safeguardPreferences = [];
    while ($row = $safeguardStmt->fetch()) {
        $safeguardPreferences[] = [
            'safeguard' => $row['safeguard'],
            'count' => (int)$row['count']
        ];
    }
    
    // Get top concerns
    $concernsStmt = $pdo->query("
        SELECT concern, COUNT(*) as count 
        FROM participants,
        JSON_TABLE(
            COALESCE(concerns, '[]'),
            '$[*]' COLUMNS (concern VARCHAR(100) PATH '$')
        ) AS concern_data
        GROUP BY concern
        ORDER BY count DESC
        LIMIT 5
    ");
    $topConcerns = [];
    while ($row = $concernsStmt->fetch()) {
        $topConcerns[] = [
            'concern' => $row['concern'],
            'count' => (int)$row['count']
        ];
    }
    
    // Get AI familiarity distribution
    $familiarityStmt = $pdo->query("
        SELECT ai_familiarity, COUNT(*) as count 
        FROM participants 
        WHERE ai_familiarity IS NOT NULL 
        GROUP BY ai_familiarity
    ");
    $familiarityDistribution = [];
    while ($row = $familiarityStmt->fetch()) {
        $familiarityDistribution[$row['ai_familiarity']] = (int)$row['count'];
    }
    
    // Get bias importance distribution
    $biasStmt = $pdo->query("
        SELECT bias_importance, COUNT(*) as count 
        FROM participants 
        WHERE bias_importance IS NOT NULL 
        GROUP BY bias_importance
    ");
    $biasDistribution = [];
    while ($row = $biasStmt->fetch()) {
        $biasDistribution[$row['bias_importance']] = (int)$row['count'];
    }
    
    jsonResponse([
        'success' => true,
        'data' => [
            // Basic stats (for both public and admin)
            'total_responses' => (int)$total,
            'universities_count' => (int)$universities,
            'avg_comfort_score' => (float)$avgComfort,
            'trust_distribution' => $trustDistribution,
            'scenario_distribution' => $scenarioDistribution,
            'safeguard_preferences' => $safeguardPreferences,
            'top_concerns' => $topConcerns,
            'familiarity_distribution' => $familiarityDistribution,
            'bias_distribution' => $biasDistribution,
            // Admin-specific stats
            'completed_count' => (int)$completed,
            'completion_rate' => $total > 0 ? round(($completed / $total) * 100) : 0,
            'avg_completion_time' => $avgDuration,
            'responses_today' => (int)$today,
            'responses_this_week' => (int)$week,
            'avg_ai_familiarity' => (float)$avgAI,
            'illness_experience_pct' => (int)$illnessPct,
            'support_with_safeguards_pct' => (int)$safeguardsPct
        ]
    ]);
    
} catch (PDOException $e) {
    logError('Failed to get stats', ['error' => $e->getMessage()]);
    jsonResponse(['success' => false, 'error' => 'Failed to retrieve statistics'], 500);
}
