// frontend/js/api.js

const API_BASE_URL = '../backend/api';

const defaultOptions = {
    headers: { 'Accept': 'application/json' },
    credentials: 'same-origin'
};

async function apiRequest(endpoint, method = 'GET', data = null, isFormData = false) {
    const url = `${API_BASE_URL}/${endpoint}`;
    console.log('API Request:', method, url);
    
    const options = { ...defaultOptions, method };
    
    if (data) {
        if (isFormData) {
            options.body = data;
        } else {
            options.headers['Content-Type'] = 'application/json';
            options.body = JSON.stringify(data);
        }
    }
    
    try {
        const response = await fetch(url, options);
        const text = await response.text();
        console.log('API Response:', text.substring(0, 200));
        try {
            return JSON.parse(text);
        } catch (e) {
            console.error('Invalid JSON:', text);
            return { success: false, message: 'Server error' };
        }
    } catch (error) {
        console.error('API Error:', error);
        return { success: false, message: 'Network error' };
    }
}

const API = {
    auth: {
        login: (email, password) => {
            const formData = new FormData();
            formData.append('action', 'login');
            formData.append('email', email);
            formData.append('password', password);
            return apiRequest('auth.php', 'POST', formData, true);
        },
        register: (userData) => {
            const formData = new FormData();
            formData.append('action', 'register');
            Object.keys(userData).forEach(key => formData.append(key, userData[key]));
            return apiRequest('auth.php', 'POST', formData, true);
        },
        logout: () => {
            const formData = new FormData();
            formData.append('action', 'logout');
            return apiRequest('auth.php', 'POST', formData, true);
        },
        check: () => apiRequest('auth.php?action=check', 'GET')
    },
    
    items: {
        getAll: (filters = {}) => {
            const params = new URLSearchParams({ action: 'list', ...filters });
            return apiRequest(`items.php?${params}`, 'GET');
        },
        getById: (id) => apiRequest(`items.php?action=get&id=${id}`, 'GET'),
        create: (formData) => {
            formData.append('action', 'create');
            return apiRequest('items.php', 'POST', formData, true);
        },
        getMyItems: () => apiRequest('items.php?action=my_items', 'GET'),
        getCategories: () => apiRequest('items.php?action=categories', 'GET'),
        update: (formData) => {
            formData.append('action', 'update');
            return apiRequest('items.php', 'POST', formData, true);
        },
        delete: (itemId) => {
            const formData = new FormData();
            formData.append('action', 'delete');
            formData.append('item_id', itemId);
            return apiRequest('items.php', 'POST', formData, true);
        }
    },
    
    claims: {
        create: (formData) => {
            formData.append('action', 'create');
            return apiRequest('claims.php', 'POST', formData, true);
        },
        getMyClaims: () => apiRequest('claims.php?action=my_claims', 'GET'),
        getClaimsOnMyItems: () => apiRequest('claims.php?action=claims_on_my_items', 'GET')
    },
    
    admin: {
        getPendingItems: () => apiRequest('admin.php?action=pending_items', 'GET'),
        getPendingClaims: () => apiRequest('admin.php?action=pending_claims', 'GET'),
        getStats: () => apiRequest('admin.php?action=stats', 'GET'),
        getActivityLogs: (limit = 50) => apiRequest(`admin.php?action=activity_log&limit=${limit}`, 'GET'),
        approveItem: (itemId, notes) => {
            const formData = new FormData();
            formData.append('action', 'approve_item');
            formData.append('item_id', itemId);
            formData.append('notes', notes || '');
            return apiRequest('admin.php', 'POST', formData, true);
        },
        rejectItem: (itemId, notes) => {
            const formData = new FormData();
            formData.append('action', 'reject_item');
            formData.append('item_id', itemId);
            formData.append('notes', notes || '');
            return apiRequest('admin.php', 'POST', formData, true);
        },
        approveClaim: (claimId, notes) => {
            const formData = new FormData();
            formData.append('action', 'approve_claim');
            formData.append('claim_id', claimId);
            formData.append('notes', notes || '');
            return apiRequest('admin.php', 'POST', formData, true);
        },
        rejectClaim: (claimId, notes) => {
            const formData = new FormData();
            formData.append('action', 'reject_claim');
            formData.append('claim_id', claimId);
            formData.append('notes', notes || '');
            return apiRequest('admin.php', 'POST', formData, true);
        }
    },
    
    otp: {
        verify: (claimId, otpCode) => {
            const formData = new FormData();
            formData.append('action', 'verify');
            formData.append('claim_id', claimId);
            formData.append('otp_code', otpCode);
            return apiRequest('otp.php', 'POST', formData, true);
        },
        resend: (claimId) => {
            const formData = new FormData();
            formData.append('action', 'resend');
            formData.append('claim_id', claimId);
            return apiRequest('otp.php', 'POST', formData, true);
        }
    }
};

// Make API available globally
window.API = API;

console.log('API loaded successfully');