import axios from 'axios';

// Сессионная авторизация: axios сам подставляет X-XSRF-TOKEN из cookie.
const api = axios.create({
    baseURL: '/api',
    withCredentials: true,
    withXSRFToken: true,
    headers: {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
    },
});

export default api;
