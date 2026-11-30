import http from 'k6/http'
import crypto from 'k6/crypto'
import encoding from 'k6/encoding'
import { check } from 'k6'

const BASE = __ENV.GATEWAY_URL || 'https://panel.example.com'
const SECRET = __ENV.GATEWAY_HMAC_SECRET
const SEGMENT_URL = __ENV.SEGMENT_URL
const STREAM_ID = __ENV.STREAM_ID || 'load-stream'
const LINE_ID = __ENV.LINE_ID || 'load-line'

export const options = {
  scenarios: {
    segments: {
      executor: 'constant-arrival-rate',
      rate: Number(__ENV.RATE || 50),
      timeUnit: '1s',
      duration: __ENV.DURATION || '2m',
      preAllocatedVUs: Number(__ENV.VUS || 50),
      maxVUs: Number(__ENV.MAX_VUS || 200),
    },
  },
  thresholds: {
    http_req_failed: ['rate<0.01'],
    http_req_duration: ['p(95)<300'],
  },
}

function base64url(value) {
  return encoding
    .b64encode(value)
    .replace(/\+/g, '-')
    .replace(/\//g, '_')
    .replace(/=+$/, '')
}

function grant() {
  const payload = {
    stream_id: STREAM_ID,
    line_id: LINE_ID,
    session_id: `k6-${__VU}-${Date.now()}`,
    url: SEGMENT_URL,
    scope: 'segment',
    exp: Math.floor(Date.now() / 1000) + 300,
  }
  const body = base64url(JSON.stringify(payload))
  const signature = base64url(crypto.hmac('sha256', body, SECRET, 'base64'))
  return `${body}.${signature}`
}

export default function () {
  const response = http.get(`${BASE}/v1/segments/${grant()}`, {
    headers: { Range: 'bytes=0-65535' },
    tags: { plane: 'data' },
  })
  check(response, {
    'segment status 200/206': (r) => r.status === 200 || r.status === 206,
    'segment non-empty': (r) => r.body && r.body.length > 0,
  })
}
