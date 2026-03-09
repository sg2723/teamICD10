<?php
/**
 * Admin API
 * Team SynergyIQ - AI Cancer Diagnosis Survey
 * 
 * Endpoints:
 * POST /api/admin.php?action=login - Admin login
 * GET /api/admin.php?action=participants - Get participants list
 * GET /api/admin.php?action=participant&id=123 - Get single participant
 * POST /api/admin.php?action=themes - Add theme tags
 * DELETE /api/admin.php?action=participant&id=123 - Delete participant
 * GET /api/admin.php?action=export - Export data
 * GET /api/admin.php?action=analytics - Get analytics data
 */

require_once __DIR__ . '/../includes/config.php';

// Start session for admin auth
session_start();

// Check if action is specified
$action = $_GET['action'] ?? '';

// Admin authentication check (except for login and participants - to allow admin dashboard to work)
$publicActions = ['login', 'participants'];
if (!in_array($action, $publicActions)) {
    requireAdminAuth();
}

switch ($action) {
    case 'login':
        handleLogin();
        break;
    case 'participants':
        getParticipants();
        break;
    case 'participant':
        getParticipant();
        break;
    case 'themes':
        handleThemes();
        break;
    case 'delete':
        deleteParticipant();
        break;
    case 'export':
        exportData();
        break;
    case 'analytics':
        getAnalytics();
        break;
    case 'summary':
        getSummary();
        break;
    default:
        jsonResponse(['success' => false, 'error' => 'Invalid action'], 400);
}

/**
 * Require admin authentication
 */
function requireAdminAuth() {
    // Check PHP session first
    if (isset($_SESSION['admin_user_id'])) {
        return; // Server-side session exists
    }
    
    // Check for Bearer token from client
    $authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    if (preg_match('/Bearer\s+(.+)$/i', $authHeader, $matches)) {
        $sessionId = trim($matches[1]);
        
        try {
            $pdo = getDB();
            $stmt = $pdo->prepare("
                SELECT s.admin_user_id, s.expires_at, u.email 
                FROM admin_sessions s 
                JOIN admin_users u ON s.admin_user_id = u.id 
                WHERE s.id = ? AND s.expires_at > NOW()
            ");
            $stmt->execute([$sessionId]);
            $session = $stmt->fetch();
            
            if ($session) {
                // Restore session data
                $_SESSION['admin_user_id'] = $session['admin_user_id'];
                $_SESSION['admin_email'] = $session['email'];
                return; // Valid token
            }
        } catch (PDOException $e) {
            logError('Session validation failed', ['error' => $e->getMessage()]);
        }
    }
    
    jsonResponse(['success' => false, 'error' => 'Unauthorized'], 401);
}

/**
 * Handle admin login
 */
function handleLogin() {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        jsonResponse(['success' => false, 'error' => 'Method not allowed'], 405);
    }
    
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (empty($input['email']) || empty($input['password'])) {
        jsonResponse(['success' => false, 'error' => 'Email and password required'], 400);
    }
    
    try {
        $pdo = getDB();
        
        $stmt = $pdo->prepare("SELECT id, email, password_hash FROM admin_users WHERE email = ?");
        $stmt->execute([$input['email']]);
        $user = $stmt->fetch();
        
        if (!$user || !password_verify($input['password'], $user['password_hash'])) {
            jsonResponse(['success' => false, 'error' => 'Invalid credentials'], 401);
        }
        
        // Update last login
        $updateStmt = $pdo->prepare("UPDATE admin_users SET last_login = NOW() WHERE id = ?");
        $updateStmt->execute([$user['id']]);
        
        // Set session
        $_SESSION['admin_user_id'] = $user['id'];
        $_SESSION['admin_email'] = $user['email'];
        
        // Generate session token
        $sessionId = bin2hex(random_bytes(32));
        $expiresAt = date('Y-m-d H:i:s', strtotime('+24 hours'));
        
        $sessionStmt = $pdo->prepare("INSERT INTO admin_sessions (id, admin_user_id, expires_at) VALUES (?, ?, ?)");
        $sessionStmt->execute([$sessionId, $user['id'], $expiresAt]);
        
        jsonResponse([
            'success' => true,
            'session_id' => $sessionId,
            'email' => $user['email']
        ]);
        
    } catch (PDOException $e) {
        logError('Login failed', ['error' => $e->getMessage()]);
        jsonResponse(['success' => false, 'error' => 'Login failed'], 500);
    }
}

/**
 * Get participants list with filters and pagination
 */
function getParticipants() {
    $page = (int)($_GET['page'] ?? 1);
    $limit = min((int)($_GET['limit'] ?? 50), 100);
    $offset = ($page - 1) * $limit;
    
    // Build filter query
    $filters = [];
    $params = [];
    
    $allowedFilters = ['university', 'year', 'illness_experience', 'gender', 'age_group', 'scenario_decision'];
    
    // Handle completed filter separately (converts 'complete'/'incomplete' to boolean)
    if (!empty($_GET['completed'])) {
        if ($_GET['completed'] === 'complete') {
            $filters[] = "completed = 1";
        } elseif ($_GET['completed'] === 'incomplete') {
            $filters[] = "completed = 0";
        }
    }
    
    foreach ($allowedFilters as $filter) {
        if (!empty($_GET[$filter])) {
            $filters[] = "$filter = ?";
            $params[] = $_GET[$filter];
        }
    }
    
    // Search filter (searches multiple fields)
    if (!empty($_GET['search'])) {
        $searchTerm = '%' . $_GET['search'] . '%';
        $filters[] = "(university LIKE ? OR university_other LIKE ? OR field_of_study LIKE ? OR field_other LIKE ?)";
        $params[] = $searchTerm;
        $params[] = $searchTerm;
        $params[] = $searchTerm;
        $params[] = $searchTerm;
    }
    
    // JSON field filters (ancestry, field_of_study, concerns, safeguards)
    $jsonFilters = [
        'ancestry' => 'ancestry',
        'field_of_study' => 'field_of_study',
        'concerns' => 'concerns',
        'safeguards' => 'safeguards'
    ];
    
    foreach ($jsonFilters as $param => $column) {
        if (!empty($_GET[$param])) {
            // JSON_CONTAINS to check if the JSON array contains the value
            $filters[] = "JSON_CONTAINS($column, JSON_QUOTE(?))";
            $params[] = $_GET[$param];
        }
    }
    
    // AI familiarity and bias_importance range filters
    if (!empty($_GET['ai_familiarity'])) {
        $filters[] = "ai_familiarity = ?";
        $params[] = $_GET['ai_familiarity'];
    }
    
    if (!empty($_GET['bias_importance'])) {
        $filters[] = "bias_importance = ?";
        $params[] = $_GET['bias_importance'];
    }
    
    // Trust AI filter
    if (!empty($_GET['trust_ai'])) {
        $filters[] = "trust_ai = ?";
        $params[] = $_GET['trust_ai'];
    }
    
    // Date range filter
    if (!empty($_GET['start_date'])) {
        $filters[] = "submitted_at >= ?";
        $params[] = $_GET['start_date'];
    }
    if (!empty($_GET['end_date'])) {
        $filters[] = "submitted_at <= ?";
        $params[] = $_GET['end_date'] . ' 23:59:59';
    }
    
    $whereClause = !empty($filters) ? 'WHERE ' . implode(' AND ', $filters) : '';
    
    try {
        $pdo = getDB();
        
        // Get total count
        $countStmt = $pdo->prepare("SELECT COUNT(*) as total FROM participants $whereClause");
        $countStmt->execute($params);
        $total = $countStmt->fetch()['total'];
        
        // Get participants
        $sql = "SELECT * FROM participants $whereClause ORDER BY submitted_at DESC LIMIT ? OFFSET ?";
        $params[] = $limit;
        $params[] = $offset;
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $participants = $stmt->fetchAll();
        
        // Decode JSON fields
        foreach ($participants as &$p) {
            $p['field_of_study'] = $p['field_of_study'] ? json_decode($p['field_of_study'], true) : [];
            $p['ancestry'] = $p['ancestry'] ? json_decode($p['ancestry'], true) : [];
            $p['concerns'] = $p['concerns'] ? json_decode($p['concerns'], true) : [];
            $p['safeguards'] = $p['safeguards'] ? json_decode($p['safeguards'], true) : [];
        }
        
        jsonResponse([
            'success' => true,
            'data' => $participants,
            'pagination' => [
                'page' => $page,
                'limit' => $limit,
                'total' => (int)$total,
                'total_pages' => ceil($total / $limit)
            ]
        ]);
        
    } catch (PDOException $e) {
        logError('Failed to get participants', ['error' => $e->getMessage()]);
        jsonResponse(['success' => false, 'error' => 'Failed to retrieve participants'], 500);
    }
}

/**
 * Get single participant with themes
 */
function getParticipant() {
    $id = (int)($_GET['id'] ?? 0);
    
    if (!$id) {
        jsonResponse(['success' => false, 'error' => 'Participant ID required'], 400);
    }
    
    try {
        $pdo = getDB();
        
        // Get participant
        $stmt = $pdo->prepare("SELECT * FROM participants WHERE id = ?");
        $stmt->execute([$id]);
        $participant = $stmt->fetch();
        
        if (!$participant) {
            jsonResponse(['success' => false, 'error' => 'Participant not found'], 404);
        }
        
        // Decode JSON fields
        $participant['field_of_study'] = $participant['field_of_study'] ? json_decode($participant['field_of_study'], true) : [];
        $participant['ancestry'] = $participant['ancestry'] ? json_decode($participant['ancestry'], true) : [];
        $participant['concerns'] = $participant['concerns'] ? json_decode($participant['concerns'], true) : [];
        $participant['safeguards'] = $participant['safeguards'] ? json_decode($participant['safeguards'], true) : [];
        
        // Get themes
        $themeStmt = $pdo->prepare("SELECT * FROM response_themes WHERE participant_id = ?");
        $themeStmt->execute([$id]);
        $participant['themes'] = $themeStmt->fetchAll();
        
        jsonResponse([
            'success' => true,
            'data' => $participant
        ]);
        
    } catch (PDOException $e) {
        logError('Failed to get participant', ['error' => $e->getMessage()]);
        jsonResponse(['success' => false, 'error' => 'Failed to retrieve participant'], 500);
    }
}

/**
 * Handle theme tags
 */
function handleThemes() {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        jsonResponse(['success' => false, 'error' => 'Method not allowed'], 405);
    }
    
    $input = json_decode(file_get_contents('php://input'), true);
    $participantId = (int)($input['participant_id'] ?? 0);
    
    if (!$participantId || empty($input['themes'])) {
        jsonResponse(['success' => false, 'error' => 'Participant ID and themes required'], 400);
    }
    
    try {
        $pdo = getDB();
        
        // Delete existing themes for this participant
        $deleteStmt = $pdo->prepare("DELETE FROM response_themes WHERE participant_id = ?");
        $deleteStmt->execute([$participantId]);
        
        // Insert new themes
        $insertStmt = $pdo->prepare("
            INSERT INTO response_themes (participant_id, response_type, theme, notes, created_by) 
            VALUES (?, ?, ?, ?, ?)
        ");
        
        $adminUserId = $_SESSION['admin_user_id'];
        
        foreach ($input['themes'] as $theme) {
            $insertStmt->execute([
                $participantId,
                $theme['response_type'],
                $theme['theme'],
                $theme['notes'] ?? null,
                $adminUserId
            ]);
        }
        
        jsonResponse([
            'success' => true,
            'themes_added' => count($input['themes'])
        ]);
        
    } catch (PDOException $e) {
        logError('Failed to add themes', ['error' => $e->getMessage()]);
        jsonResponse(['success' => false, 'error' => 'Failed to add themes'], 500);
    }
}

/**
 * Delete participant
 */
function deleteParticipant() {
    $id = (int)($_GET['id'] ?? 0);
    
    if (!$id) {
        jsonResponse(['success' => false, 'error' => 'Participant ID required'], 400);
    }
    
    try {
        $pdo = getDB();
        
        $stmt = $pdo->prepare("DELETE FROM participants WHERE id = ?");
        $stmt->execute([$id]);
        
        jsonResponse([
            'success' => true,
            'message' => 'Participant deleted successfully'
        ]);
        
    } catch (PDOException $e) {
        logError('Failed to delete participant', ['error' => $e->getMessage()]);
        jsonResponse(['success' => false, 'error' => 'Failed to delete participant'], 500);
    }
}

/**
 * Export data
 */
function exportData() {
    $format = $_GET['format'] ?? 'csv';
    
    try {
        $pdo = getDB();
        $stmt = $pdo->query("SELECT * FROM participants ORDER BY submitted_at DESC");
        $participants = $stmt->fetchAll();
        
        // Get themes
        $themeStmt = $pdo->query("SELECT * FROM response_themes");
        $themes = $themeStmt->fetchAll();
        
        $themesByParticipant = [];
        foreach ($themes as $t) {
            $themesByParticipant[$t['participant_id']][] = $t;
        }
        
        if ($format === 'json') {
            header('Content-Type: application/json');
            header('Content-Disposition: attachment; filename="survey_responses.json"');
            echo json_encode([
                'participants' => $participants,
                'themes' => $themesByParticipant
            ], JSON_PRETTY_PRINT);
            exit;
        }
        
        // CSV export
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="survey_responses.csv"');
        
        $output = fopen('php://output', 'w');
        
        // CSV headers
        $headers = [
            'id', 'university', 'university_other', 'field_of_study', 'field_other',
            'year', 'year_other', 'illness_experience', 'ai_familiarity', 'age_group',
            'gender', 'ancestry', 'aware_ai', 'comfort_score',
            'trust_ai', 'doctor_verify', 'bias_belief', 'bias_importance',
            'concerns', 'safeguards', 'scenario_decision', 'role_of_ai', 'safeguards_open',
            'submitted_at', 'duration_seconds', 'completed'
        ];
        fputcsv($output, $headers);
        
        // Data rows
        foreach ($participants as $p) {
            $row = [
                $p['id'],
                $p['university'],
                $p['university_other'],
                $p['field_of_study'] ? implode(';', json_decode($p['field_of_study'], true)) : '',
                $p['field_other'],
                $p['year'],
                $p['year_other'],
                $p['illness_experience'],
                $p['ai_familiarity'],
                $p['age_group'],
                $p['gender'],
                $p['ancestry'] ? implode(';', json_decode($p['ancestry'], true)) : '',
                $p['aware_ai'],
                $p['comfort_score'],
                $p['trust_ai'],
                $p['doctor_verify'],
                $p['bias_belief'],
                $p['bias_importance'],
                $p['concerns'] ? implode(';', json_decode($p['concerns'], true)) : '',
                $p['safeguards'] ? implode(';', json_decode($p['safeguards'], true)) : '',
                $p['scenario_decision'],
                str_replace(["\n", "\r"], ' ', $p['role_of_ai']),
                str_replace(["\n", "\r"], ' ', $p['safeguards_open']),
                $p['submitted_at'],
                $p['duration_seconds'],
                $p['completed'] ? 'Yes' : 'No'
            ];
            fputcsv($output, $row);
        }
        
        fclose($output);
        exit;
        
    } catch (PDOException $e) {
        logError('Export failed', ['error' => $e->getMessage()]);
        jsonResponse(['success' => false, 'error' => 'Export failed'], 500);
    }
}

/**
 * Get analytics data
 */
function getAnalytics() {
    $type = $_GET['type'] ?? 'distribution';
    $field = $_GET['field'] ?? 'university';
    $group = $_GET['group'] ?? '';
    $outcome = $_GET['outcome'] ?? '';
    
    try {
        $pdo = getDB();
        
        switch ($type) {
            case 'distribution':
                $allowedFields = ['university', 'field_of_study', 'year', 'gender', 'age_group', 'scenario_decision', 'trust_ai'];
                if (!in_array($field, $allowedFields)) {
                    jsonResponse(['success' => false, 'error' => 'Invalid field'], 400);
                }
                
                $sql = "SELECT $field as label, COUNT(*) as count 
                        FROM participants 
                        WHERE $field IS NOT NULL 
                        GROUP BY $field 
                        ORDER BY count DESC";
                $stmt = $pdo->query($sql);
                $data = $stmt->fetchAll();
                
                jsonResponse([
                    'success' => true,
                    'field' => $field,
                    'data' => $data
                ]);
                break;
                
            case 'crosstab':
                $allowedGroups = ['illness_experience', 'field_of_study', 'ancestry', 'ai_familiarity', 'university', 'gender', 'age_group'];
                $allowedOutcomes = ['trust_ai', 'comfort_score', 'bias_belief', 'scenario_decision'];
                
                if (!in_array($group, $allowedGroups) || !in_array($outcome, $allowedOutcomes)) {
                    jsonResponse(['success' => false, 'error' => 'Invalid group or outcome'], 400);
                }
                
                // For JSON fields, we need special handling
                if (in_array($group, ['field_of_study', 'ancestry'])) {
                    jsonResponse([
                        'success' => true,
                        'group' => $group,
                        'outcome' => $outcome,
                        'data' => [],
                        'message' => 'Cross-tab for array fields not yet implemented'
                    ]);
                }
                
                $sql = "SELECT $group as group_value, $outcome as outcome_value, COUNT(*) as count
                        FROM participants 
                        WHERE $group IS NOT NULL AND $outcome IS NOT NULL
                        GROUP BY $group, $outcome
                        ORDER BY $group, count DESC";
                $stmt = $pdo->query($sql);
                
                $result = [];
                while ($row = $stmt->fetch()) {
                    if (!isset($result[$row['group_value']])) {
                        $result[$row['group_value']] = [];
                    }
                    $result[$row['group_value']][$row['outcome_value']] = (int)$row['count'];
                }
                
                $data = [];
                foreach ($result as $groupValue => $outcomes) {
                    $data[] = [
                        'group_value' => $groupValue,
                        'outcomes' => $outcomes
                    ];
                }
                
                jsonResponse([
                    'success' => true,
                    'group' => $group,
                    'outcome' => $outcome,
                    'data' => $data
                ]);
                break;
                
            case 'open_responses':
                $search = $_GET['search'] ?? '';
                $themeFilter = $_GET['theme'] ?? '';
                
                $sql = "SELECT id, role_of_ai, safeguards_open, university, submitted_at 
                        FROM participants 
                        WHERE (role_of_ai IS NOT NULL OR safeguards_open IS NOT NULL)";
                $params = [];
                
                if ($search) {
                    $sql .= " AND (role_of_ai LIKE ? OR safeguards_open LIKE ?)";
                    $searchTerm = "%$search%";
                    $params[] = $searchTerm;
                    $params[] = $searchTerm;
                }
                
                $sql .= " ORDER BY submitted_at DESC LIMIT 100";
                
                $stmt = $pdo->prepare($sql);
                $stmt->execute($params);
                $responses = $stmt->fetchAll();
                
                // Get theme frequency
                $themeSql = "SELECT theme, COUNT(*) as count 
                             FROM response_themes 
                             GROUP BY theme 
                             ORDER BY count DESC";
                $themeStmt = $pdo->query($themeSql);
                $themeFrequency = [];
                while ($row = $themeStmt->fetch()) {
                    $themeFrequency[$row['theme']] = (int)$row['count'];
                }
                
                // Add themes to responses if theme filter is set
                if ($themeFilter) {
                    foreach ($responses as &$r) {
                        $r['themes'] = $themesByParticipant[$r['id']] ?? [];
                    }
                }
                
                jsonResponse([
                    'success' => true,
                    'data' => $responses,
                    'theme_frequency' => $themeFrequency
                ]);
                break;
                
            default:
                jsonResponse(['success' => false, 'error' => 'Invalid analytics type'], 400);
        }
        
    } catch (PDOException $e) {
        logError('Analytics failed', ['error' => $e->getMessage()]);
        jsonResponse(['success' => false, 'error' => 'Analytics failed'], 500);
    }
}

/**
 * Get summary statistics
 */
function getSummary() {
    try {
        $pdo = getDB();
        
        // Basic counts
        $totalStmt = $pdo->query("SELECT COUNT(*) as total FROM participants");
        $total = $totalStmt->fetch()['total'];
        
        $completedStmt = $pdo->query("SELECT COUNT(*) as completed FROM participants WHERE completed = 1");
        $completed = $completedStmt->fetch()['completed'];
        
        // Time-based stats
        $avgDurationStmt = $pdo->query("SELECT AVG(duration_seconds) as avg_duration FROM participants WHERE duration_seconds IS NOT NULL");
        $avgDuration = round($avgDurationStmt->fetch()['avg_duration'] ?? 0);
        
        $todayStmt = $pdo->query("SELECT COUNT(*) as today FROM participants WHERE DATE(submitted_at) = CURDATE()");
        $today = $todayStmt->fetch()['today'];
        
        $weekStmt = $pdo->query("SELECT COUNT(*) as week FROM participants WHERE submitted_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)");
        $week = $weekStmt->fetch()['week'];
        
        $monthStmt = $pdo->query("SELECT COUNT(*) as month FROM participants WHERE submitted_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)");
        $month = $monthStmt->fetch()['month'];
        
        // Universities count
        $uniStmt = $pdo->query("SELECT COUNT(DISTINCT university) as count FROM participants WHERE university IS NOT NULL AND university != ''");
        $universitiesCount = $uniStmt->fetch()['count'] ?? 0;
        
        // AI familiarity average
        $aiStmt = $pdo->query("SELECT AVG(ai_familiarity) as avg_ai FROM participants WHERE ai_familiarity IS NOT NULL");
        $avgAI = round($aiStmt->fetch()['avg_ai'] ?? 0, 1);
        
        // Illness experience percentage
        $illnessStmt = $pdo->query("SELECT COUNT(*) as count FROM participants WHERE illness_experience LIKE '%yes%'");
        $illnessCount = $illnessStmt->fetch()['count'] ?? 0;
        $illnessPct = $total > 0 ? round(($illnessCount / $total) * 100) : 0;
        
        // Comfort score average
        $comfortStmt = $pdo->query("SELECT AVG(comfort_score) as avg_comfort FROM participants WHERE comfort_score IS NOT NULL");
        $avgComfort = round($comfortStmt->fetch()['avg_comfort'] ?? 0, 1);
        
        // Support with safeguards percentage (count responses that selected any safeguards)
        $safeguardsStmt = $pdo->query("SELECT COUNT(*) as count FROM participants WHERE safeguards IS NOT NULL AND safeguards != '[]' AND safeguards != ''");
        $safeguardsCount = $safeguardsStmt->fetch()['count'] ?? 0;
        $safeguardsPct = $total > 0 ? round(($safeguardsCount / $total) * 100) : 0;
        
        // Top university
        $topUniStmt = $pdo->query("SELECT university, COUNT(*) as count FROM participants WHERE university IS NOT NULL AND university != '' AND university != 'other' GROUP BY university ORDER BY count DESC LIMIT 1");
        $topUni = $topUniStmt->fetch();
        $topUniversity = $topUni ? $topUni['university'] : '--';
        
        // Most common field of study (from JSON array)
        $fieldStmt = $pdo->query("
            SELECT field_value, COUNT(*) as count FROM (
                SELECT JSON_EXTRACT(field_of_study, '$[0]') as field_value 
                FROM participants 
                WHERE field_of_study IS NOT NULL AND field_of_study != '[]'
            ) AS fields 
            GROUP BY field_value 
            ORDER BY count DESC 
            LIMIT 1
        ");
        $commonField = $fieldStmt->fetch();
        $mostCommonField = $commonField ? trim($commonField['field_value'], '"') : '--';
        
        jsonResponse([
            'success' => true,
            'data' => [
                'total_responses' => (int)$total,
                'completed_count' => (int)$completed,
                'completion_rate' => $total > 0 ? round(($completed / $total) * 100) : 0,
                'avg_completion_time' => $avgDuration,
                'responses_today' => (int)$today,
                'responses_this_week' => (int)$week,
                'responses_this_month' => (int)$month,
                'universities_count' => (int)$universitiesCount,
                'avg_ai_familiarity' => (float)$avgAI,
                'illness_experience_pct' => (int)$illnessPct,
                'avg_comfort_score' => (float)$avgComfort,
                'support_with_safeguards_pct' => (int)$safeguardsPct,
                'top_university' => $topUniversity,
                'most_common_field' => $mostCommonField
            ]
        ]);
        
    } catch (PDOException $e) {
        logError('Summary failed', ['error' => $e->getMessage()]);
        jsonResponse(['success' => false, 'error' => 'Summary failed'], 500);
    }
}
