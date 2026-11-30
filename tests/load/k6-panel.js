import http from 'k6/http'
import { check, sleep } from 'k6'

const BASE = __ENV.PANEL_URL || 'https://panel.example.com'
const EMAIL = __ENV.PANEL_EMAIL
const PASSWORD = __ENV.PANEL_PASSWORD

export const options = {
  stages: [
    { duration: '30s', target: 20 },
    { duration: '2m', target: 50 },
    { duration: '30s', target: 0 },
  ],
  thresholds: {
    http_req_failed: ['rate<0.01'],
    http_req_duration: ['p(95)<300', 'p(99)<800'],
  },
}

export default function () {
  const login = http.post(`${BASE}/api/v1/auth/login`, JSON.stringify({ email: EMAIL, password: PASSWORD }), {
    headers: { 'Content-Type': 'application/json' },
  })
  check(login, { 'login 200': (r) => r.status === 200 })

  const body = login.json()
  if (!body || !body.access_token) return

  const headers = { Authorization: `Bearer ${body.access_token}` }
  const [lines, streams, me] = http.batch([
    ['GET', `${BASE}/api/v1/lines?per_page=100`, null, { headers }],
    ['GET', `${BASE}/api/v1/streams?per_page=100`, null, { headers }],
    ['GET', `${BASE}/api/v1/auth/me`, null, { headers }],
  ])

  check(lines, { 'lines 200': (r) => r.status === 200 })
  check(streams, { 'streams 200': (r) => r.status === 200 })
  check(me, { 'me 200': (r) => r.status === 200 })
  sleep(1)
}
