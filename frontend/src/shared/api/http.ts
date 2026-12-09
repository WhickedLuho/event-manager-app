import axios from 'axios'

// Single HTTP client for the whole app. Same origin as the SPA (nginx routes /api to Laravel).
// Auth interceptors (access token, silent refresh) are added in step 3.
export const http = axios.create({
  baseURL: '/api',
  headers: {
    Accept: 'application/json',
    'Content-Type': 'application/json',
  },
})
