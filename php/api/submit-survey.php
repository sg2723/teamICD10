<?php
/**
 * Survey Submission API
 * Team SynergyIQ - AI Cancer Diagnosis Survey
 * 
 * Endpoint: POST /api/submit-survey.php
 */

require_once __DIR__ . '/../includes/config.php';

// Only allow POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'error' => 'Method not allowed'], 405);
}

// Get JSON input
$input = json_decode(file_get_contents('php://input'), true);

if (json_last_error() !== JSON_ERROR_NONE) {
    jsonResponse(['success' => false, 'error' => 'Invalid JSON input'], 400);
}

// Validate required fields
$requiredFields = ['ai_familiarity', 'comfort_score', 'trust_ai', 'scenario_decision'];
$missingFields = [];

// University, field_of_study, and year are now optional - accept empty/null values
if (isset($input['university']) && $input['university'] === '') {
    $input['university'] = null;
}
if (!isset($input['field_of_study']) || empty($input['field_of_study'])) {
    $input['field_of_study'] = null;
}
if (isset($input['year']) && $input['year'] === '') {
    $input['year'] = null;
}

// Field name mappings for clearer error messages
$fieldLabels = [
    'university' => 'University',
    'ai_familiarity' => 'AI Familiarity (1-5)',
    'comfort_score' => 'Comfort Score (1-5)',
    'trust_ai' => 'Trust in AI',
    'scenario_decision' => 'Scenario Decision'
];

foreach ($requiredFields as $field) {
    if (!isset($input[$field]) || $input[$field] === '') {
        $missingFields[] = $field;
    }
}

if (!empty($missingFields)) {
    // Create human-readable list of missing fields
    $missingLabels = array_map(function($f) use ($fieldLabels) {
        return $fieldLabels[$f] ?? $f;
    }, $missingFields);
    
    jsonResponse([
        'success' => false,
        'error' => 'Please fill in all required fields',
        'details' => [
            'missing_fields' => $missingFields,
            'missing_labels' => $missingLabels
        ]
    ], 400);
}

// Validate numeric ranges (1-5 scale for sliders)
if (isset($input['ai_familiarity']) && ($input['ai_familiarity'] < 1 || $input['ai_familiarity'] > 5)) {
    jsonResponse(['success' => false, 'error' => 'AI familiarity must be between 1 and 5'], 400);
}

if (isset($input['comfort_score']) && ($input['comfort_score'] < 1 || $input['comfort_score'] > 5)) {
    jsonResponse(['success' => false, 'error' => 'Comfort score must be between 1 and 5'], 400);
}

if (isset($input['bias_importance']) && ($input['bias_importance'] < 1 || $input['bias_importance'] > 5)) {
    jsonResponse(['success' => false, 'error' => 'Bias importance must be between 1 and 5'], 400);
}

try {
    $pdo = getDB();
    
    // Check for duplicate submission (within last 24 hours)
    $fingerprint = generateFingerprint();
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $ipHash = hash('sha256', $ip);
    
    $checkStmt = $pdo->prepare("
        SELECT id FROM participants 
        WHERE browser_fingerprint = ? 
        AND submitted_at > DATE_SUB(NOW(), INTERVAL 24 HOUR)
        LIMIT 1
    ");
    $checkStmt->execute([$fingerprint]);
    
    if ($checkStmt->fetch()) {
        jsonResponse([
            'success' => false,
            'error' => 'Duplicate submission detected',
            'message' => 'A submission from this browser already exists'
        ], 409);
    }
    
    // Prepare data for insertion
    $data = [
        'university' => $input['university'] ?? null,
        'university_other' => $input['university_other'] ?? null,
        'field_of_study' => !empty($input['field_of_study']) ? json_encode($input['field_of_study']) : null,
        'field_other' => $input['field_other'] ?? null,
        'year' => $input['year'] ?? null,
        'year_other' => $input['year_other'] ?? null,
        'illness_experience' => $input['illness_experience'] ?? null,
        'ai_familiarity' => $input['ai_familiarity'] ?? null,
        'age_group' => $input['age_group'] ?? null,
        'gender' => $input['gender'] ?? null,
        'ancestry' => !empty($input['ancestry']) ? json_encode($input['ancestry']) : null,
        'aware_ai' => $input['aware_ai'] ?? null,
        'comfort_score' => $input['comfort_score'] ?? null,
        'trust_ai' => $input['trust_ai'] ?? null,
        'doctor_verify' => $input['doctor_verify'] ?? null,
        'bias_belief' => $input['bias_belief'] ?? null,
        'bias_importance' => $input['bias_importance'] ?? null,
        'concerns' => !empty($input['concerns']) ? json_encode($input['concerns']) : null,
        'safeguards' => !empty($input['safeguards']) ? json_encode($input['safeguards']) : null,
        'scenario_decision' => $input['scenario_decision'] ?? null,
        'role_of_ai' => $input['role_of_ai'] ?? null,
        'safeguards_open' => $input['safeguards_open'] ?? null,
        'duration_seconds' => $input['duration_seconds'] ?? null,
        'completed' => true,
        'browser_fingerprint' => $fingerprint,
        'ip_hash' => $ipHash,
        'submitted_at' => date('Y-m-d H:i:s')
    ];
    
    // Build INSERT statement
    $columns = array_keys($data);
    $placeholders = array_map(fn($col) => ':' . $col, $columns);
    
    $sql = "INSERT INTO participants (" . implode(', ', $columns) . ") 
            VALUES (" . implode(', ', $placeholders) . ")";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($data);
    
    $participantId = $pdo->lastInsertId();
    
    // Log successful submission
    error_log("Survey submitted successfully. ID: $participantId");
    
    jsonResponse([
        'success' => true,
        'participant_id' => $participantId,
        'message' => 'Survey submitted successfully'
    ], 201);
    
} catch (PDOException $e) {
    logError('Survey submission failed', ['error' => $e->getMessage(), 'input' => $input]);
    jsonResponse(['success' => false, 'error' => 'Database error'], 500);
}
