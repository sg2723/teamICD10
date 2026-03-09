# Survey Application API Specification

## Overview
This document defines the API specification for the Team SynergyIQ AI Cancer Diagnosis Survey application. The user will implement the backend.

## Base URL
```
https://your-backend-api.com/api/v1
```

---

## 1. Database Schema

### 1.1 Participants Table
Main table storing survey responses. One row per respondent.

```sql
CREATE TABLE participants (
    id SERIAL PRIMARY KEY,
    
    -- Demographics
    university VARCHAR(100),
    university_other TEXT,
    field_of_study TEXT,  -- Stored as JSON array for multi-select
    field_other TEXT,
    year VARCHAR(50),
    year_other TEXT,
    
    -- Personal Background
    illness_experience VARCHAR(10),  -- 'yes', 'no'
    ai_familiarity INTEGER,  -- 1-5 scale
    age_group VARCHAR(50),
    gender VARCHAR(50),
    gender_other TEXT,
    ancestry TEXT,  -- Stored as JSON array for multi-select
    
    -- AI Attitudes
    aware_ai VARCHAR(10),  -- 'yes', 'no'
    comfort_score INTEGER,  -- 0-10 scale
    trust_ai VARCHAR(50),  -- 'strongly distrust' to 'strongly trust'
    doctor_verify VARCHAR(10),  -- 'yes', 'no'
    
    -- Bias & Ethics
    bias_belief VARCHAR(10),  -- 'yes', 'no'
    bias_importance INTEGER,  -- 0-10 scale
    
    -- Decision Making
    concerns TEXT,  -- Stored as JSON array for multi-select
    safeguards TEXT,  -- Stored as JSON array for multi-select
    scenario_decision VARCHAR(100),
    
    -- Open-ended Responses
    role_of_ai TEXT,
    safeguards_open TEXT,
    
    -- Metadata
    submitted_at TIMESTAMP DEFAULT NOW(),
    duration_seconds INTEGER,
    completed BOOLEAN DEFAULT TRUE,
    
    -- Quality Control
    browser_fingerprint VARCHAR(64),  -- SHA256 hash
    ip_hash VARCHAR(64),  -- Hashed IP for duplicate detection
    is_migrated BOOLEAN DEFAULT FALSE,
    migration_source_id INTEGER  -- Reference to original IndexedDB ID
);

-- Indexes for filtering
CREATE INDEX idx_participants_university ON participants(university);
CREATE INDEX idx_participants_field_of_study ON participants(field_of_study);
CREATE INDEX idx_participants_completed ON participants(completed);
CREATE INDEX idx_participants_submitted_at ON participants(submitted_at);
```

### 1.2 Theme Tags Table
For coding open-ended responses.

```sql
CREATE TABLE response_themes (
    id SERIAL PRIMARY KEY,
    participant_id INTEGER REFERENCES participants(id) ON DELETE CASCADE,
    response_type VARCHAR(20),  -- 'role_of_ai' or 'safeguards_open'
    theme VARCHAR(100),  -- e.g., 'human_oversight', 'fairness', 'transparency'
    notes TEXT,
    created_at TIMESTAMP DEFAULT NOW(),
    created_by INTEGER  -- Admin user ID
);

CREATE INDEX idx_themes_participant ON response_themes(participant_id);
CREATE INDEX idx_themes_theme ON response_themes(theme);
```

### 1.3 Admin Users Table

```sql
CREATE TABLE admin_users (
    id SERIAL PRIMARY KEY,
    email VARCHAR(255) UNIQUE NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role VARCHAR(50) DEFAULT 'admin',
    created_at TIMESTAMP DEFAULT NOW(),
    last_login TIMESTAMP
);

-- Seed initial admin (user must change password on first login)
INSERT INTO admin_users (email, password_hash) 
VALUES ('admin@example.com', '$2b$10$...');  -- bcrypt hash
```

### 1.4 API Keys Table
For programmatic access.

```sql
CREATE TABLE api_keys (
    id SERIAL PRIMARY KEY,
    key_hash VARCHAR(64) UNIQUE NOT NULL,
    name VARCHAR(100),
    admin_user_id INTEGER REFERENCES admin_users(id),
    created_at TIMESTAMP DEFAULT NOW(),
    last_used TIMESTAMP,
    is_active BOOLEAN DEFAULT TRUE
);
```

---

## 2. API Endpoints

### 2.1 Public Endpoints

#### Submit Survey Response
```
POST /participants

Headers:
Content-Type: application/json

Body:
{
    "university": "utoronto",
    "university_other": "",
    "field_of_study": ["Computer Science", "Biology"],
    "field_other": "",
    "year": "3rd year",
    "year_other": "",
    "illness_experience": "yes",
    "ai_familiarity": 4,
    "age_group": "18-24",
    "gender": "Female",
    "gender_other": "",
    "ancestry": ["East Asian", "South Asian"],
    "aware_ai": "yes",
    "comfort_score": 7,
    "trust_ai": "Somewhat trust",
    "doctor_verify": "yes",
    "bias_belief": "yes",
    "bias_importance": 8,
    "concerns": ["Bias in algorithms", "Lack of transparency"],
    "safeguards": ["Human oversight", "Regular audits"],
    "scenario_decision": "Yes, but only with safeguards",
    "role_of_ai": "AI should assist doctors but not replace them...",
    "safeguards_open": "I would want human doctors to always have final say...",
    "duration_seconds": 420
}

Response (201 Created):
{
    "success": true,
    "participant_id": 123,
    "message": "Survey submitted successfully"
}

Response (400 Bad Request):
{
    "success": false,
    "error": "Validation failed",
    "details": {
        "university": "Required field missing",
        "comfort_score": "Must be between 0 and 10"
    }
}

Response (409 Conflict):
{
    "success": false,
    "error": "Duplicate submission detected",
    "message": "A submission from this browser already exists"
}
```

#### Get Public Statistics (Aggregated)
```
GET /stats/public

Response (200 OK):
{
    "total_responses": 456,
    "universities_count": 12,
    "avg_comfort_score": 6.5,
    "avg_trust_score": 3.2,
    "scenario_distribution": {
        "Yes": 15,
        "Yes, but only with safeguards": 56,
        "No": 18,
        "Unsure": 11
    },
    "safeguard_preferences": [
        {"safeguard": "Human oversight", "count": 234},
        {"safeguard": "Regular audits", "count": 189}
    ]
}
```

### 2.2 Admin Endpoints (Require Authentication)

#### Admin Login
```
POST /auth/login

Body:
{
    "email": "admin@example.com",
    "password": "secure_password_here"
}

Response (200 OK):
{
    "success": true,
    "token": "eyJhbGciOiJIUzI1NiIs...",
    "expires_in": 3600
}

Response (401 Unauthorized):
{
    "success": false,
    "error": "Invalid credentials"
}
```

#### Get All Responses (Paginated)
```
GET /admin/participants?page=1&limit=50&university=utoronto&field=health

Headers:
Authorization: Bearer <token>

Query Parameters:
- page (default: 1)
- limit (default: 50, max: 100)
- university
- field_of_study
- year
- illness_experience
- ai_familiarity
- gender
- age_group
- ancestry
- completed (true/false)
- start_date (ISO date)
- end_date (ISO date)

Response (200 OK):
{
    "success": true,
    "data": [
        {
            "id": 123,
            "university": "utoronto",
            "field_of_study": ["Computer Science"],
            "year": "3rd year",
            "illness_experience": "yes",
            "comfort_score": 7,
            "trust_ai": "Somewhat trust",
            "scenario_decision": "Yes, but only with safeguards",
            "role_of_ai": "AI should assist doctors...",
            "safeguards_open": "I would want human doctors...",
            "submitted_at": "2024-01-15T10:30:00Z",
            "duration_seconds": 420,
            "completed": true
        }
    ],
    "pagination": {
        "page": 1,
        "limit": 50,
        "total": 456,
        "total_pages": 10
    }
}
```

#### Get Single Response
```
GET /admin/participants/:id

Response (200 OK):
{
    "success": true,
    "data": {
        "id": 123,
        "university": "utoronto",
        "university_other": "",
        "field_of_study": ["Computer Science", "Biology"],
        "field_other": "",
        "year": "3rd year",
        "year_other": "",
        "illness_experience": "yes",
        "ai_familiarity": 4,
        "age_group": "18-24",
        "gender": "Female",
        "gender_other": "",
        "ancestry": ["East Asian", "South Asian"],
        "aware_ai": "yes",
        "comfort_score": 7,
        "trust_ai": "Somewhat trust",
        "doctor_verify": "yes",
        "bias_belief": "yes",
        "bias_importance": 8,
        "concerns": ["Bias in algorithms", "Lack of transparency"],
        "safeguards": ["Human oversight", "Regular audits"],
        "scenario_decision": "Yes, but only with safeguards",
        "role_of_ai": "AI should assist doctors but not replace them...",
        "safeguards_open": "I would want human doctors to always have final say...",
        "submitted_at": "2024-01-15T10:30:00Z",
        "duration_seconds": 420,
        "completed": true,
        "themes": [
            {"response_type": "role_of_ai", "theme": "human_oversight"},
            {"response_type": "safeguards_open", "theme": "regulation"}
        ]
    }
}
```

#### Update Theme Tags
```
POST /admin/participants/:id/themes

Body:
{
    "themes": [
        {"response_type": "role_of_ai", "theme": "human_oversight"},
        {"response_type": "role_of_ai", "theme": "trust"},
        {"response_type": "safeguards_open", "theme": "regulation"}
    ]
}

Response (200 OK):
{
    "success": true,
    "themes_added": 3
}
```

#### Delete Response
```
DELETE /admin/participants/:id

Response (200 OK):
{
    "success": true,
    "message": "Participant deleted successfully"
}
```

#### Export Data
```
GET /admin/export?format=csv&include_themes=true

Headers:
Authorization: Bearer <token>

Query Parameters:
- format: csv | excel | json
- include_themes: true | false
- start_date: ISO date
- end_date: ISO date

Response: Binary file download
```

#### Get Analytics Summary
```
GET /admin/analytics/summary

Response (200 OK):
{
    "total_responses": 456,
    "completion_rate": 0.92,
    "avg_completion_time": 380,
    "responses_today": 12,
    "responses_this_week": 87,
    "responses_this_month": 234
}
```

#### Get Distribution Data
```
GET /admin/analytics/distribution?field=university

Response (200 OK):
{
    "field": "university",
    "data": [
        {"label": "University of Toronto", "count": 145},
        {"label": "McMaster University", "count": 89},
        {"label": "York University", "count": 67}
    ]
}
```

#### Get Cross-Tabulation
```
GET /admin/analytics/crosstab?group=illness_experience&outcome=trust_ai

Response (200 OK):
{
    "group": "illness_experience",
    "outcome": "trust_ai",
    "data": [
        {
            "group_value": "yes",
            "outcomes": {
                "Strongly distrust": 5,
                "Somewhat distrust": 12,
                "Neutral": 28,
                "Somewhat trust": 45,
                "Strongly trust": 20
            }
        },
        {
            "group_value": "no",
            "outcomes": {...}
        }
    ]
}
```

#### Get Open Responses
```
GET /admin/analytics/open-responses?search=AI&theme=human_oversight

Response (200 OK):
{
    "data": [
        {
            "id": 123,
            "role_of_ai": "AI should assist doctors but not replace them...",
            "safeguards_open": "I would want human doctors to always have final say...",
            "themes": ["human_oversight", "trust"],
            "university": "utoronto"
        }
    ],
    "theme_frequency": {
        "human_oversight": 45,
        "fairness": 32,
        "transparency": 28,
        "privacy": 22,
        "regulation": 18,
        "trust": 15
    }
}
```

---

## 3. Authentication Flow

### 3.1 JWT Token Structure
```json
{
    "sub": "admin_user_id",
    "email": "admin@example.com",
    "role": "admin",
    "iat": 1705312800,
    "exp": 1705316400
}
```

### 3.2 Token Validation
- Tokens expire after 1 hour (configurable)
- Refresh tokens should be implemented for long sessions
- All admin endpoints require valid JWT in Authorization header

---

## 4. Security Requirements

### 4.1 Rate Limiting
- Public endpoints: 10 requests per minute per IP
- Admin endpoints: 60 requests per minute per token
- Submission endpoint: 1 request per minute per browser fingerprint

### 4.2 Input Validation
All inputs must be sanitized:
- No SQL injection (use parameterized queries)
- No XSS (sanitize HTML output)
- Length limits on all text fields

### 4.3 Duplicate Detection
- Hash browser fingerprint + submission date
- Check for duplicates before saving
- Return 409 Conflict if duplicate detected

### 4.4 CORS Configuration
```javascript
// Allowed origins
const ALLOWED_ORIGINS = [
    'https://yourdomain.com',
    'https://www.yourdomain.com'
];
```

---

## 5. Frontend Integration

### 5.1 Survey Submission
```javascript
async function submitSurvey(data) {
    const response = await fetch('/api/v1/participants', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json'
        },
        body: JSON.stringify(data)
    });
    
    if (!response.ok) {
        const error = await response.json();
        throw new Error(error.message);
    }
    
    return response.json();
}
```

### 5.2 Admin API Client
```javascript
class AdminAPI {
    constructor(baseUrl, token) {
        this.baseUrl = baseUrl;
        this.token = token;
    }
    
    async getHeaders() {
        return {
            'Content-Type': 'application/json',
            'Authorization': `Bearer ${this.token}`
        };
    }
    
    async getParticipants(filters = {}) {
        const params = new URLSearchParams(filters);
        const response = await fetch(`${this.baseUrl}/admin/participants?${params}`, {
            headers: await this.getHeaders()
        });
        return response.json();
    }
    
    async exportData(format = 'csv') {
        const response = await fetch(`${this.baseUrl}/admin/export?format=${format}`, {
            headers: await this.getHeaders()
        });
        return response.blob();
    }
}
```

---

## 6. Migration Tool

### 6.1 IndexedDB to Backend Migration
The migration tool should:
1. Connect to IndexedDB
2. Read all participant records
3. Transform data to new schema
4. Upload to backend API
5. Mark records as migrated

### 6.2 Migration Endpoint
```
POST /admin/migrate

Body:
{
    "participants": [
        {
            "source_id": 1,
            "university": "utoronto",
            "field_of_study": "Computer Science",
            // ... other fields
        }
    ]
}

Response:
{
    "success": true,
    "migrated": 50,
    "skipped": 2,
    "errors": []
}
```

---

## 7. Error Codes

| Code | Description |
|------|-------------|
| 400 | Bad Request - Validation failed |
| 401 | Unauthorized - Invalid or missing token |
| 403 | Forbidden - Insufficient permissions |
| 404 | Not Found - Resource doesn't exist |
| 409 | Conflict - Duplicate submission |
| 429 | Too Many Requests - Rate limit exceeded |
| 500 | Internal Server Error |

---

## 8. Response Format

All responses follow this structure:

### Success Response
```json
{
    "success": true,
    "data": { ... },
    "pagination": { ... }  // when applicable
}
```

### Error Response
```json
{
    "success": false,
    "error": "Error type",
    "message": "Human readable message",
    "details": { ... }  // validation errors
}
```
