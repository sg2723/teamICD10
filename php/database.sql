-- Team SynergyIQ - Survey Database Schema
-- MySQL Database


-- Participants table - One row per respondent
CREATE TABLE IF NOT EXISTS participants (
    id INT AUTO_INCREMENT PRIMARY KEY,
    
    -- Demographics
    university VARCHAR(100) DEFAULT NULL,
    university_other TEXT DEFAULT NULL,
    field_of_study JSON DEFAULT NULL,  -- Array of selected fields
    field_other TEXT DEFAULT NULL,
    year VARCHAR(50) DEFAULT NULL,
    year_other TEXT DEFAULT NULL,
    
    -- Personal Background
    illness_experience ENUM('yes', 'no') DEFAULT NULL,
    ai_familiarity TINYINT DEFAULT NULL,  -- 1-5 scale
    age_group VARCHAR(50) DEFAULT NULL,
    gender VARCHAR(50) DEFAULT NULL,
    ancestry JSON DEFAULT NULL,  -- Array of selected ancestries
    
    -- AI Attitudes
    aware_ai ENUM('yes', 'no') DEFAULT NULL,
    comfort_score TINYINT DEFAULT NULL,  -- 0-10 scale
    trust_ai VARCHAR(50) DEFAULT NULL,  -- Scale from strongly distrust to strongly trust
    doctor_verify ENUM('yes', 'no') DEFAULT NULL,
    
    -- Bias & Ethics
    bias_belief ENUM('yes', 'no') DEFAULT NULL,
    bias_importance TINYINT DEFAULT NULL,  -- 0-10 scale
    
    -- Decision Making
    concerns JSON DEFAULT NULL,  -- Array of selected concerns
    safeguards JSON DEFAULT NULL,  -- Array of selected safeguards
    scenario_decision VARCHAR(100) DEFAULT NULL,
    
    -- Open-ended Responses
    role_of_ai TEXT DEFAULT NULL,
    safeguards_open TEXT DEFAULT NULL,
    
    -- Metadata
    submitted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    duration_seconds INT DEFAULT NULL,
    completed BOOLEAN DEFAULT TRUE,
    
    -- Quality Control
    browser_fingerprint VARCHAR(64) DEFAULT NULL,
    ip_hash VARCHAR(64) DEFAULT NULL,
    is_migrated BOOLEAN DEFAULT FALSE,
    migration_source_id INT DEFAULT NULL,
    
    -- Indexes
    INDEX idx_university (university),
    INDEX idx_submitted_at (submitted_at),
    INDEX idx_completed (completed),
    INDEX idx_fingerprint (browser_fingerprint)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Response Themes Table - For coding open-ended responses
CREATE TABLE IF NOT EXISTS response_themes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    participant_id INT NOT NULL,
    response_type ENUM('role_of_ai', 'safeguards_open') NOT NULL,
    theme VARCHAR(100) NOT NULL,  -- human_oversight, fairness, transparency, privacy, regulation, trust
    notes TEXT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    created_by INT DEFAULT NULL,
    
    FOREIGN KEY (participant_id) REFERENCES participants(id) ON DELETE CASCADE,
    INDEX idx_participant (participant_id),
    INDEX idx_theme (theme)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Admin Users Table
CREATE TABLE IF NOT EXISTS admin_users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(255) UNIQUE NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role VARCHAR(50) DEFAULT 'admin',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    last_login TIMESTAMP NULL,
    
    INDEX idx_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Admin Sessions Table
CREATE TABLE IF NOT EXISTS admin_sessions (
    id VARCHAR(64) PRIMARY KEY,
    admin_user_id INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    expires_at TIMESTAMP NOT NULL,
    
    FOREIGN KEY (admin_user_id) REFERENCES admin_users(id) ON DELETE CASCADE,
    INDEX idx_expires (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- API Keys Table - For programmatic access
CREATE TABLE IF NOT EXISTS api_keys (
    id INT AUTO_INCREMENT PRIMARY KEY,
    key_hash VARCHAR(64) UNIQUE NOT NULL,
    name VARCHAR(100) DEFAULT NULL,
    admin_user_id INT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    last_used TIMESTAMP NULL,
    is_active BOOLEAN DEFAULT TRUE,
    
    FOREIGN KEY (admin_user_id) REFERENCES admin_users(id) ON DELETE SET NULL,
    INDEX idx_key_hash (key_hash),
    INDEX idx_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Sessions Table - For admin session management
CREATE TABLE IF NOT EXISTS admin_sessions (
    id VARCHAR(64) PRIMARY KEY,
    admin_user_id INT NOT NULL,
    expires_at TIMESTAMP NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    FOREIGN KEY (admin_user_id) REFERENCES admin_users(id) ON DELETE CASCADE,
    INDEX idx_expires (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Insert default admin user 
-- IMPORTANT: Change the password immediately after setup!
-- To set a new password, use: UPDATE admin_users SET password_hash = WHERE email = 'admin@synergyiq.com';
-- Generate a bcrypt hash using: password_hash('YourPassword', PASSWORD_BCRYPT)

-- Default admin (password must be set manually)
INSERT INTO admin_users (email, password_hash) 
SELECT 'admin@synergyiq.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi'
WHERE NOT EXISTS (SELECT 1 FROM admin_users WHERE email = 'admin@synergyiq.com');

-- View for aggregated statistics
CREATE OR REPLACE VIEW v_public_stats AS
SELECT 
    COUNT(*) as total_responses,
    COUNT(DISTINCT university) as universities_count,
    AVG(comfort_score) as avg_comfort_score,
    AVG(ai_familiarity) as avg_ai_familiarity,
    SUM(CASE WHEN completed = 1 THEN 1 ELSE 0 END) as completed_count,
    AVG(duration_seconds) as avg_duration
FROM participants;

-- View for scenario distribution
CREATE OR REPLACE VIEW v_scenario_distribution AS
SELECT 
    scenario_decision,
    COUNT(*) as count,
    ROUND(COUNT(*) * 100.0 / (SELECT COUNT(*) FROM participants WHERE scenario_decision IS NOT NULL), 1) as percentage
FROM participants
WHERE scenario_decision IS NOT NULL
GROUP BY scenario_decision
ORDER BY count DESC;

-- View for safeguard preferences
CREATE OR REPLACE VIEW v_safeguard_preferences AS
SELECT 
    safeguard,
    COUNT(*) as count
FROM participants,
JSON_TABLE(
    COALESCE(safeguards, '[]'),
    '$[*]' COLUMNS (safeguard VARCHAR(100) PATH '$')
) AS safeguard_data
GROUP BY safeguard
ORDER BY count DESC;
