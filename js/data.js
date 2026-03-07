/**
 * Team SynergyIQ - Data Storage & Analysis System
 * Handles survey responses, storage, and analysis
 */

// Database Configuration
const DB_NAME = 'synergyiq_survey';
const DB_VERSION = 1;

// IndexedDB Database
let db = null;

// Initialize Database
async function initDatabase() {
    console.log('[DataSystem] Opening IndexedDB:', DB_NAME, 'version:', DB_VERSION);
    return new Promise((resolve, reject) => {
        const request = indexedDB.open(DB_NAME, DB_VERSION);
        
        request.onerror = () => {
            console.error('[DataSystem] IndexedDB open error:', request.error);
            reject(request.error);
        };
        
        request.onupgradeneeded = (event) => {
            console.log('[DataSystem] IndexedDB upgrade needed');
            const db = event.target.result;
            
            // Participants Store
            if (!db.objectStoreNames.contains('participants')) {
                const participantStore = db.createObjectStore('participants', { keyPath: 'id', autoIncrement: true });
                participantStore.createIndex('university', 'university', { unique: false });
                participantStore.createIndex('field_of_study', 'field_of_study', { unique: false });
                participantStore.createIndex('year', 'year', { unique: false });
                participantStore.createIndex('gender', 'gender', { unique: false });
                participantStore.createIndex('created_at', 'created_at', { unique: false });
                participantStore.createIndex('completed', 'completed', { unique: false });
            }
            
            // Responses Store
            if (!db.objectStoreNames.contains('responses')) {
                const responseStore = db.createObjectStore('responses', { keyPath: 'id', autoIncrement: true });
                responseStore.createIndex('participant_id', 'participant_id', { unique: false });
                responseStore.createIndex('question_id', 'question_id', { unique: false });
            }
            
            // Ancestry Store (multi-select)
            if (!db.objectStoreNames.contains('ancestry')) {
                const ancestryStore = db.createObjectStore('ancestry', { keyPath: 'id', autoIncrement: true });
                ancestryStore.createIndex('participant_id', 'participant_id', { unique: false });
            }
            
            // Concerns Store (multi-select)
            if (!db.objectStoreNames.contains('concerns')) {
                const concernsStore = db.createObjectStore('concerns', { keyPath: 'id', autoIncrement: true });
                concernsStore.createIndex('participant_id', 'participant_id', { unique: false });
            }
            
            // Safeguards Store (multi-select)
            if (!db.objectStoreNames.contains('safeguards')) {
                const safeguardsStore = db.createObjectStore('safeguards', { keyPath: 'id', autoIncrement: true });
                safeguardsStore.createIndex('participant_id', 'participant_id', { unique: false });
            }
        };
        
        request.onsuccess = (event) => {
            db = event.target.result;
            resolve(db);
        };
    });
}

// Save Participant Data
async function saveParticipant(data) {
    const transaction = db.transaction(['participants'], 'readwrite');
    const store = transaction.objectStore('participants');
    
    const participant = {
        ...data,
        created_at: new Date().toISOString(),
        completed: data.completed || false
    };
    
    return new Promise((resolve, reject) => {
        const request = store.add(participant);
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error);
    });
}

// Update Participant
async function updateParticipant(id, data) {
    const transaction = db.transaction(['participants'], 'readwrite');
    const store = transaction.objectStore('participants');
    
    return new Promise((resolve, reject) => {
        const getRequest = store.get(id);
        getRequest.onsuccess = () => {
            const participant = { ...getRequest.result, ...data };
            const putRequest = store.put(participant);
            putRequest.onsuccess = () => resolve(participant);
            putRequest.onerror = () => reject(putRequest.error);
        };
        getRequest.onerror = () => reject(getRequest.error);
    });
}

// Save Response
async function saveResponse(participantId, questionId, value) {
    const transaction = db.transaction(['responses'], 'readwrite');
    const store = transaction.objectStore('responses');
    
    const response = {
        participant_id: participantId,
        question_id: questionId,
        value: value,
        created_at: new Date().toISOString()
    };
    
    return new Promise((resolve, reject) => {
        const request = store.add(response);
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error);
    });
}

// Save Multiple Responses
async function saveResponses(participantId, responses) {
    for (const [questionId, value] of Object.entries(responses)) {
        await saveResponse(participantId, questionId, value);
    }
}

// Save Ancestry (multi-select)
async function saveAncestry(participantId, ancestryArray) {
    const transaction = db.transaction(['ancestry'], 'readwrite');
    const store = transaction.objectStore('ancestry');
    
    for (const ancestry of ancestryArray) {
        store.add({
            participant_id: participantId,
            ancestry: ancestry,
            created_at: new Date().toISOString()
        });
    }
}

// Save Concerns (multi-select)
async function saveConcerns(participantId, concernsArray) {
    const transaction = db.transaction(['concerns'], 'readwrite');
    const store = transaction.objectStore('concerns');
    
    for (const concern of concernsArray) {
        store.add({
            participant_id: participantId,
            concern: concern,
            created_at: new Date().toISOString()
        });
    }
}

// Save Safeguards (multi-select)
async function saveSafeguards(participantId, safeguardsArray) {
    const transaction = db.transaction(['safeguards'], 'readwrite');
    const store = transaction.objectStore('safeguards');
    
    for (const safeguard of safeguardsArray) {
        store.add({
            participant_id: participantId,
            safeguard: safeguard,
            created_at: new Date().toISOString()
        });
    }
}

// Get All Participants
async function getAllParticipants() {
    console.log('[DataSystem] Getting all participants from IndexedDB');
    const transaction = db.transaction(['participants'], 'readonly');
    const store = transaction.objectStore('participants');
    
    return new Promise((resolve, reject) => {
        const request = store.getAll();
        request.onsuccess = () => {
            console.log('[DataSystem] Found', request.result?.length || 0, 'participants');
            resolve(request.result);
        };
        request.onerror = () => reject(request.error);
    });
}

// Convenience helper for determining if a participant record is marked completed
function isRecordCompleted(record) {
    if (!record || record.completed == null) return false;
    const v = record.completed;
    if (v === true || v === 1) return true;
    if (typeof v === 'string') {
        const normalized = v.trim().toLowerCase();
        return ['true', '1', 'complete', 'completed', 'yes', 'y'].includes(normalized);
    }
    return false;
}

// Get Completed Participants (robust to boolean/string storage)
async function getCompletedParticipants() {
    const transaction = db.transaction(['participants'], 'readonly');
    const store = transaction.objectStore('participants');

    return new Promise((resolve, reject) => {
        const request = store.getAll();
        request.onsuccess = () => {
            const all = request.result || [];
            const filtered = all.filter(p => isRecordCompleted(p));
            resolve(filtered);
        };
        request.onerror = () => reject(request.error);
    });
}

// Get Responses for Participant
async function getParticipantResponses(participantId) {
    const transaction = db.transaction(['responses'], 'readonly');
    const store = transaction.objectStore('responses');
    const index = store.index('participant_id');
    
    return new Promise((resolve, reject) => {
        const request = index.getAll(IDBKeyRange.only(participantId));
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error);
    });
}

// Get Ancestry for Participant
async function getParticipantAncestry(participantId) {
    const transaction = db.transaction(['ancestry'], 'readonly');
    const store = transaction.objectStore('ancestry');
    const index = store.index('participant_id');
    
    return new Promise((resolve, reject) => {
        const request = index.getAll(IDBKeyRange.only(participantId));
        request.onsuccess = () => resolve(request.result.map(r => r.ancestry));
        request.onerror = () => reject(request.error);
    });
}

// Get Concerns for Participant
async function getParticipantConcerns(participantId) {
    const transaction = db.transaction(['concerns'], 'readonly');
    const store = transaction.objectStore('concerns');
    const index = store.index('participant_id');
    
    return new Promise((resolve, reject) => {
        const request = index.getAll(IDBKeyRange.only(participantId));
        request.onsuccess = () => resolve(request.result.map(r => r.concern));
        request.onerror = () => reject(request.error);
    });
}

// Get Safeguards for Participant
async function getParticipantSafeguards(participantId) {
    const transaction = db.transaction(['safeguards'], 'readonly');
    const store = transaction.objectStore('safeguards');
    const index = store.index('participant_id');
    
    return new Promise((resolve, reject) => {
        const request = index.getAll(IDBKeyRange.only(participantId));
        request.onsuccess = () => resolve(request.result.map(r => r.safeguard));
        request.onerror = () => reject(request.error);
    });
}

// ANALYSIS FUNCTIONS

// Get Summary Statistics
async function getSummaryStats() {
    const participants = await getCompletedParticipants();
    const totalCompleted = participants.length;

    const allParticipants = await getAllParticipants();
    const totalAll = allParticipants.length;

    // Calculate average trust score
    let trustSum = 0;
    let trustCount = 0;
    for (const p of participants) {
        const score = Number(p.comfort_score);
        if (!Number.isNaN(score)) {
            trustSum += score;
            trustCount++;
        }
    }
    const avgTrust = trustCount > 0 ? (trustSum / trustCount).toFixed(1) : 0;

    // Calculate safeguards support (based on decision wording in the survey)
    let safeguardsCount = 0;
    for (const p of participants) {
        if (p.scenario_decision === 'Yes, but only with safeguards') {
            safeguardsCount++;
        }
    }
    const safeguardPct = totalCompleted > 0 ? Math.round((safeguardsCount / totalCompleted) * 100) : 0;

    // Average duration (in seconds)
    const durations = participants
        .map(p => Number(p.duration))
        .filter(n => !Number.isNaN(n) && n > 0);
    const avgDuration = durations.length > 0
        ? Math.round(durations.reduce((a, b) => a + b, 0) / durations.length / 1000)
        : 0;

    // Count today's responses
    const today = new Date().toISOString().split('T')[0];
    const todayCount = participants.filter(p => p.created_at && p.created_at.startsWith(today)).length;

    // Count unique universities (including "other")
    const uniqueUniversities = new Set(participants.map(p => {
        if (p.university === 'other') return p.university_other || '';
        return p.university || '';
    }).filter(Boolean));

    return {
        totalCompleted,
        totalAll,
        completionRate: totalAll > 0 ? Math.round((totalCompleted / totalAll) * 100) : 0,
        avgTrust,
        safeguardSupport: safeguardPct,
        universities: uniqueUniversities.size,
        avgDurationSeconds: avgDuration,
        todayCount
    };
}

// Get Distribution for a Question
async function getQuestionDistribution(questionField) {
    const participants = await getCompletedParticipants();
    const counts = {};
    
    for (const p of participants) {
        const value = p[questionField];
        if (value) {
            counts[value] = (counts[value] || 0) + 1;
        }
    }
    
    // Convert to percentages
    const total = participants.length;
    const distribution = {};
    for (const [key, count] of Object.entries(counts)) {
        distribution[key] = {
            count: count,
            percentage: Math.round((count / total) * 100)
        };
    }
    
    return distribution;
}

// Get Cross-Tabulation
async function getCrossTabulation(groupField, responseField) {
    const participants = await getCompletedParticipants();
    const groups = {};
    
    for (const p of participants) {
        const group = p[groupField] || 'Unknown';
        const response = p[responseField] || 'Unknown';
        
        if (!groups[group]) {
            groups[group] = {};
        }
        groups[group][response] = (groups[group][response] || 0) + 1;
    }
    
    return groups;
}

// Get All Ancestry Records (for filtering)
async function getAllAncestryRecords() {
    const transaction = db.transaction(['ancestry'], 'readonly');
    const store = transaction.objectStore('ancestry');

    return new Promise((resolve, reject) => {
        const request = store.getAll();
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error);
    });
}

// Get Ancestry Distribution
async function getAncestryDistribution() {
    const records = await getAllAncestryRecords();
    const counts = {};
    for (const record of records) {
        counts[record.ancestry] = (counts[record.ancestry] || 0) + 1;
    }
    return counts;
}

// Get Concerns Distribution
async function getConcernsDistribution() {
    const transaction = db.transaction(['concerns'], 'readonly');
    const store = transaction.objectStore('concerns');
    
    return new Promise((resolve, reject) => {
        const request = store.getAll();
        request.onsuccess = () => {
            const counts = {};
            for (const record of request.result) {
                counts[record.concern] = (counts[record.concern] || 0) + 1;
            }
            resolve(counts);
        };
        request.onerror = () => reject(request.error);
    });
}

// Get Safeguards Distribution
async function getSafeguardsDistribution() {
    const transaction = db.transaction(['safeguards'], 'readonly');
    const store = transaction.objectStore('safeguards');
    
    return new Promise((resolve, reject) => {
        const request = store.getAll();
        request.onsuccess = () => {
            const counts = {};
            for (const record of request.result) {
                counts[record.safeguard] = (counts[record.safeguard] || 0) + 1;
            }
            resolve(counts);
        };
        request.onerror = () => reject(request.error);
    });
}

// EXPORT FUNCTIONS

// Export to CSV
async function exportToCSV() {
    const participants = await getCompletedParticipants();
    
    // Get all unique fields
    const fields = new Set(['id', 'university', 'university_other', 'field_of_study', 'field_other', 
        'year', 'year_other', 'illness_experience', 'ai_familiarity', 'age_group', 'gender', 'gender_other',
        'aware_ai', 'comfort_score', 'trust_ai', 'doctor_verify', 'bias_belief', 'bias_importance',
        'scenario_decision', 'role_of_ai', 'safeguards_open', 'created_at']);
    
    // Get ancestry and concerns
    const ancestryCounts = await getAncestryDistribution();
    const concernsCounts = await getConcernsDistribution();
    const safeguardsCounts = await getSafeguardsDistribution();
    
    // Build CSV
    let csv = 'ID,University,Field of Study,Year,Illness Experience,AI Familiarity,Age Group,Gender,';
    csv += 'Aware of AI,Comfort Score,Trust AI,Doctor Verify,Bias Belief,Bias Importance,';
    csv += 'Scenario Decision,Role of AI Open,Safeguards Open,Created At\n';
    
    for (const p of participants) {
        csv += `${p.id},"${p.university || ''}","${p.field_of_study || ''}","${p.year || ''}",`;
        csv += `"${p.illness_experience || ''}",${p.ai_familiarity || ''},"${p.age_group || ''}",`;
        csv += `"${p.gender || ''}","${p.aware_ai || ''}",${p.comfort_score || ''},`;
        csv += `"${p.trust_ai || ''}","${p.doctor_verify || ''}","${p.bias_belief || ''}",`;
        csv += `${p.bias_importance || ''},"${p.scenario_decision || ''}",`;
        csv += `"${(p.role_of_ai || '').replace(/"/g, '""')}","${(p.safeguards_open || '').replace(/"/g, '""')}",`;
        csv += `"${p.created_at || ''}"\n`;
    }
    
    return csv;
}

// Download CSV File
async function downloadCSV() {
    const csv = await exportToCSV();
    const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = `synergyiq_survey_data_${new Date().toISOString().split('T')[0]}.csv`;
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
}

// Export to JSON
async function exportToJSON() {
    const participants = await getCompletedParticipants();
    return JSON.stringify(participants, null, 2);
}

// Get Raw Data Table
async function getRawDataTable(limit = 100) {
    let participants = await getCompletedParticipants();

    // If completed records are missing due to storage mismatch (boolean vs string), fall back to all participants
    if (!participants || participants.length === 0) {
        participants = await getAllParticipants();
    }

    return participants.slice(0, limit).map(p => ({
        id: p.id,
        date: p.created_at ? p.created_at.split('T')[0] : '',
        university: p.university || p.university_other || '',
        field: p.field_of_study || p.field_other || '',
        year: p.year || p.year_other || '',
        illness: p.illness_experience || '',
        ai_familiar: p.ai_familiarity || '',
        comfort: p.comfort_score || '',
        trust: p.trust_ai || '',
        safeguards: p.trust_safeguards || '',
        scenario: p.scenario_decision || '',
        completed: isRecordCompleted(p) ? 'Complete' : 'Incomplete'
    }));
}

// Clear all data (for testing)
async function clearAllData() {
    const stores = ['participants', 'responses', 'ancestry', 'concerns', 'safeguards'];

    const promises = stores.map(storeName => {
        return new Promise((resolve, reject) => {
            const transaction = db.transaction([storeName], 'readwrite');
            transaction.oncomplete = () => resolve(true);
            transaction.onerror = () => reject(transaction.error);
            const store = transaction.objectStore(storeName);
            store.clear();
        });
    });

    return Promise.all(promises);
}

// Delete a single participant record
async function deleteParticipant(id) {
    const transaction = db.transaction(['participants'], 'readwrite');
    const store = transaction.objectStore('participants');

    return new Promise((resolve, reject) => {
        const request = store.delete(id);
        request.onsuccess = () => resolve(true);
        request.onerror = () => reject(request.error);
    });
}

// Delete all linked records for a participant
async function deleteParticipantData(participantId) {
    const stores = ['responses', 'ancestry', 'concerns', 'safeguards'];

    for (const storeName of stores) {
        const transaction = db.transaction([storeName], 'readwrite');
        const store = transaction.objectStore(storeName);
        const index = store.index('participant_id');
        const range = IDBKeyRange.only(participantId);

        await new Promise((resolve, reject) => {
            const request = index.openCursor(range);
            request.onsuccess = (event) => {
                const cursor = event.target.result;
                if (cursor) {
                    cursor.delete();
                    cursor.continue();
                } else {
                    resolve(true);
                }
            };
            request.onerror = () => reject(request.error);
        });
    }

    await deleteParticipant(participantId);
}

// Initialize on load
let dbInitialized = false;

async function initializeData() {
    if (!dbInitialized) {
        await initDatabase();
        dbInitialized = true;
    }
    return dbInitialized;
}

// Get Stored Responses - for results pages
async function getStoredResponses() {
    console.log('[DataSystem] Getting stored responses from IndexedDB');
    await initializeData();
    const participants = await getAllParticipants();
    console.log('[DataSystem] Found', participants.length, 'participants');
    return participants;
}

// Export functions to global scope
window.DataSystem = {
    initialize: initializeData,
    getStoredResponses,
    saveParticipant,
    updateParticipant,
    saveResponse,
    saveResponses,
    saveAncestry,
    saveConcerns,
    saveSafeguards,
    getAllParticipants,
    getCompletedParticipants,
    getSummaryStats,
    getQuestionDistribution,
    getCrossTabulation,
    getAllAncestryRecords,
    getAncestryDistribution,
    getConcernsDistribution,
    getSafeguardsDistribution,
    getParticipantAncestry,
    getParticipantConcerns,
    getParticipantSafeguards,
    exportToCSV,
    exportToJSON,
    downloadCSV,
    getRawDataTable,
    isRecordCompleted,
    clearAllData,
    deleteParticipant,
    deleteParticipantData
};
