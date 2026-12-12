// One place for all calls to your PHP API.
// Always use relative paths so the same code works locally (Vite proxy),
// on staging and in production. Never hard-code http://localhost/... here.

async function request(path, options = {}) {
  // Accept 'login.php', '/login.php', 'api/login.php' or '/api/login.php'
  const clean = String(path).replace(/^\/?(api\/)?/, '')

  // Accept body as an object or as an already-stringified JSON
  const body =
    options.body && typeof options.body !== 'string'
      ? JSON.stringify(options.body)
      : options.body

  const res = await fetch(`/api/${clean}`, {
    credentials: 'include',
    ...options,
    headers: { 'Content-Type': 'application/json', ...(options.headers || {}) },
    body,
  })

  const data = await res.json().catch(() => ({}))
  if (!res.ok) throw new Error(data.error || `Request failed (${res.status})`)
  return data
}

export const api = {
  get: (path) => request(path),
  post: (path, body) => request(path, { method: 'POST', body: JSON.stringify(body) }),
  put: (path, body) => request(path, { method: 'PUT', body: JSON.stringify(body) }),
  patch: (path, body) => request(path, { method: 'PATCH', body: JSON.stringify(body) }),
  del: (path) => request(path, { method: 'DELETE' }),
}

// Used by AuthContext.jsx and other files
export const apiRequest = request
export default api