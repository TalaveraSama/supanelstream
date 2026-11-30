const API_BASE = import.meta.env.VITE_API_BASE ?? ''

export interface User {
  id: string
  email: string
  role: string
  tenant: string
}

export interface Line {
  id: string
  username: string
  max_connections: number
  connection_policy: 'reject' | 'rotate' | string
  allowed_ips: string[]
  allowed_user_agents: string[]
  expires_at: string | null
  status: 'active' | 'expired' | 'disabled'
  owner_id: string | null
  owner_email: string | null
  created_at: string
}

export interface Stream {
  id: string
  name: string
  kind: 'live' | 'movie' | 'series'
  source_url: string
  description: string | null
  cover_url: string | null
  year: number | null
  duration: number | null
  transcode_profile: string | null
  category_id?: string | null
  category?: string | null
  position?: number
  timeshift_enabled?: boolean
  timeshift_hours?: number
  subtitle_url?: string | null
  subtitle_language?: string
  server_ids?: string[]
  servers?: Array<{ id: string; name: string; role: 'main' | 'lb'; healthy: boolean }>
  notes?: string | null
  user_agent?: string | null
  http_proxy?: string | null
  cookie?: string | null
  headers?: string | null
  custom_map?: string | null
  auto_restart_at?: string | null
  rtmp_push_url?: string | null
  epg_offset_minutes?: number
  epg_channel_id?: string | null
  options?: Record<string, unknown>
  enabled: boolean
  created_at: string
}

export interface StreamMapRow {
  index: number
  type: string
  codec_name: string
  profile: string | null
  width: number | null
  height: number | null
  pix_fmt: string | null
  r_frame_rate: string | null
  channels: number | null
  sample_rate: string | null
  sample_fmt: string | null
  bit_rate: number | null
}

export interface SearchResult {
  type: 'line' | 'stream' | 'user' | 'ticket' | string
  id: string
  label: string
  subtitle: string
}

export interface Ticket {
  id: string
  subject: string
  status: 'open' | 'pending' | 'closed' | string
  priority: string
  author: string
  assignee_id: string | null
  assignee: string | null
  created_at: string
  updated_at: string
}

export interface TicketMessage {
  id: string
  author: string
  body: string
  created_at: string
}

export interface Category {
  id: string
  name: string
  kind: string
  position: number
  enabled: boolean
  created_at: string
}

export interface UserGroup {
  id: string
  name: string
  permissions: string[]
  members: string[]
  created_at: string
}

export interface Provider {
  id: string
  name: string
  kind: string
  url: string
  enabled: boolean
  last_status: string
  last_error: string | null
  last_check_at: string | null
  created_at: string
}

export interface Recording {
  id: string
  stream_id: string
  stream: string
  starts_at: string
  duration_seconds: number
  status: string
  output_path: string | null
  error: string | null
  created_at: string
}

export interface BackupFile {
  name: string
  size: number
  created_at: string
}

export interface Notification {
  id: string
  type: string
  title: string
  body: string | null
  read: boolean
  created_at: string
}

export interface TicketAttachment {
  id: string
  file_name: string
  mime: string
  size: number
  uploader: string
  created_at: string
}

export interface TicketDetail extends Ticket {
  messages: TicketMessage[]
}

export interface AuditEntry {
  id: string
  actor: string | null
  method: string
  path: string
  status: number
  ip: string | null
  detail?: string | null
  created_at: string
}

export interface BlockRule {
  id: string
  type: 'ip' | 'ua' | string
  value: string
  reason: string | null
  enabled: boolean
  created_at: string
}

export interface Server {
  id: string
  name: string
  host: string
  port: number
  role: 'main' | 'lb'
  enabled: boolean
  healthy: boolean
  last_seen_at: string | null
  ssh_port: number
  ssh_user: string
  install_status: 'pending' | 'installed' | 'failed' | null
  install_detail: string | null
  installed_at: string | null
  stats: Record<string, number> | null
  stats_at: string | null
  streams_assigned: number
  created_at: string
}

export interface Episode {
  id: string
  stream_id: string
  season_num: number
  episode_num: number
  title: string
  source_url: string
  duration: number
  enabled: boolean
  created_at: string
}

export interface EpgChannel {
  id: string
  epg_id: string
  name: string
  icon: string | null
  stream_id: string | null
}

export interface EpgProgramme {
  id: string
  channel_id: string
  channel_epg_id: string
  title: string
  description: string | null
  start_at: string
  end_at: string
}

export interface Bouquet {
  id: string
  name: string
  description: string | null
  enabled: boolean
  created_at: string
  streams: Array<{ id: string; name: string; kind: string }>
}

export interface Reseller {
  id: string
  email: string
  credit_cents: number
  enabled: boolean
}

export interface ResellerWallet {
  balance_cents: number
  currency: string
  transactions: Array<{
    id: string
    amount_cents: number
    type: 'credit' | 'debit'
    balance_after: number
    description: string | null
    created_at: string
  }>
}

export interface Plan {
  id: string
  name: string
  price_cents: number
  duration_days: number
  max_connections: number
  enabled: boolean
}

export interface Invoice {
  id: string
  reseller_id: string
  reseller_email: string
  plan_id: string | null
  plan_name: string | null
  amount_cents: number
  tax_cents: number
  total_cents: number
  status: 'draft' | 'paid' | string
  due_at: string
  paid_at: string | null
  created_at: string
}

export interface PanelSettings {
  panel_name: string
  media_base_url: string
  library_roots: string
  scanner_extensions: string
  tmdb_configured: boolean
  tmdb_key_hint: string
}

export interface LibraryScanResult {
  scanned: number
  movies: number
  series: number
  episodes: number
  skipped: number
  errors: string[]
  samples: Array<{ type: string; name: string; source: string }>
  dry_run: boolean
}

export interface TranscodeProfile {
  id: string
  name: string
  video_codec: string
  video_preset: string | null
  video_crf: number | null
  video_bitrate: string | null
  audio_codec: string
  audio_bitrate: string | null
  audio_channels: number
  extra_args: string | null
  enabled: boolean
  created_at: string
}

export interface FfmpegSettings {
  binary: string
  probe: string
  hwaccel: string
  threads: number
  tmp_dir: string
}

export interface EngineState {
  pid: number | null
  recoveredAt: number | null
  offlineSince: number | null
  restartFailures: number
  running: boolean
  status: 'idle' | 'running' | 'offline' | 'stopped' | string
  prolonged: boolean
  backoff_seconds: number | null
}

export interface EngineProgress {
  stream_id?: number
  updated_at?: number
  frame?: number
  fps?: number | string
  bitrate?: string
  total_size?: number
  out_time?: string
  speed?: string
  [key: string]: number | string | undefined
}

export interface VodJob {
  id: string
  stream_id: number
  type: string
  source: string
  target: string
  binary: string
  status: 'queued' | 'running' | 'done' | 'failed' | string
  pid: number | null
  created_at: number
  started_at: number | null
  finished_at: number | null
}

export interface EngineStreamRow {
  id: string
  name: string
  kind: 'live' | 'movie' | 'series' | string
  enabled: boolean
  state: EngineState
  progress: EngineProgress | null
  vod: VodJob | null
  servers?: Array<{ id: string; name: string; role: 'main' | 'lb'; healthy: boolean; status: 'online' | 'offline' }>
}

export interface EngineServerRow {
  id: string
  name: string
  role: 'main' | 'lb'
  host: string
  port: number
  enabled: boolean
  healthy: boolean
  last_seen_at: string | null
  install_status: 'pending' | 'installed' | 'failed' | null
  install_detail: string | null
  stats: Record<string, number> | null
  stats_at: string | null
  streams_assigned: number
  streams_running: number
}

export interface EngineOverview {
  data: EngineStreamRow[]
  servers: EngineServerRow[]
  summary: {
    streams: number
    running: number
    offline: number
    vod_queued: number
    vod_running: number
    vod_active: { stream_id: number; target: string } | null
    backoff_cap_seconds: number
    offline_escalation_seconds: number
  }
  gateway_url: string
}

export interface GatewayStats {
  service: string
  requests: number
  cache_hits: number
  cache_misses: number
  bytes: number
  errors: number
  offline_fallbacks: number
  uptime_seconds: number
}

export class ApiError extends Error {
  constructor(
    message: string,
    public readonly status: number,
    public readonly payload: unknown = null,
  ) {
    super(message)
  }
}

function token(): string | null {
  return localStorage.getItem('fpc_token')
}

export async function request<T>(path: string, options: RequestInit = {}): Promise<T> {
  const headers = new Headers(options.headers)
  headers.set('Accept', 'application/json')
  if (options.body && !headers.has('Content-Type')) headers.set('Content-Type', 'application/json')
  const bearer = token()
  if (bearer) headers.set('Authorization', `Bearer ${bearer}`)

  const response = await fetch(`${API_BASE}${path}`, { ...options, headers })
  const text = await response.text()
  const payload = text ? JSON.parse(text) : null

  if (!response.ok) {
    if (response.status === 401) localStorage.removeItem('fpc_token')
    throw new ApiError(payload?.detail ?? 'Request failed', response.status, payload)
  }

  return payload as T
}

export const api = {
  login: (email: string, password: string, code = '') =>
    request<{ access_token: string; expires_in: number; token_type: string }>('/api/v1/auth/login', {
      method: 'POST',
      body: JSON.stringify(code ? { email, password, code } : { email, password }),
    }),
  me: () => request<User>('/api/v1/auth/me'),
  twoFactorStatus: () => request<{ enabled: boolean }>('/api/v1/auth/2fa'),
  twoFactorSetup: (password: string) =>
    request<{ secret: string; otpauth_uri: string }>('/api/v1/auth/2fa/setup', { method: 'POST', body: JSON.stringify({ password }) }),
  twoFactorConfirm: (code: string, password: string) =>
    request<{ enabled: boolean; recovery_codes: string[] }>('/api/v1/auth/2fa/confirm', { method: 'POST', body: JSON.stringify({ code, password }) }),
  twoFactorDisable: (code: string, password: string) =>
    request<{ enabled: boolean }>('/api/v1/auth/2fa/disable', { method: 'POST', body: JSON.stringify({ code, password }) }),
  lines: (page = 1, perPage = 100) =>
    request<{ data: Line[]; meta: { page: number; per_page: number; total: number } }>(
      `/api/v1/lines?page=${page}&per_page=${perPage}`,
    ),
  createLine: (body: Record<string, unknown>) =>
    request<Line & { secret: string }>('/api/v1/lines', { method: 'POST', body: JSON.stringify(body) }),
  updateLine: (id: string, body: Record<string, unknown>) =>
    request<Line>(`/api/v1/lines/${id}`, { method: 'PATCH', body: JSON.stringify(body) }),
  deleteLine: (id: string) => request<void>(`/api/v1/lines/${id}`, { method: 'DELETE' }),
  bulkLines: (ids: string[], action: 'enable' | 'disable') =>
    request<{ updated: number; action: string }>('/api/v1/lines/bulk', {
      method: 'POST',
      body: JSON.stringify({ ids, action }),
    }),
  streams: (page = 1, perPage = 100) =>
    request<{ data: Stream[]; meta: { page: number; per_page: number; total: number } }>(
      `/api/v1/streams?page=${page}&per_page=${perPage}`,
    ),
  createStream: (body: Record<string, unknown>) =>
    request<Stream>('/api/v1/streams', { method: 'POST', body: JSON.stringify(body) }),
  updateStream: (id: string, body: Record<string, unknown>) =>
    request<Stream>(`/api/v1/streams/${id}`, { method: 'PATCH', body: JSON.stringify(body) }),
  deleteStream: (id: string) => request<void>(`/api/v1/streams/${id}`, { method: 'DELETE' }),
  probeStreamMap: (id: string) =>
    request<{ streams: StreamMapRow[]; default_map: string }>(`/api/v1/streams/${id}/map/probe`, {
      method: 'POST',
    }),
  bulkStreams: (ids: string[], action: 'enable' | 'disable') =>
    request<{ updated: number; action: string }>('/api/v1/streams/bulk', {
      method: 'POST',
      body: JSON.stringify({ ids, action }),
    }),
  generateThumbnail: (id: string) =>
    request<{ size: number; url: string }>(`/api/v1/streams/${id}/thumbnail`, { method: 'POST' }),
  timeshiftGrant: (id: string) =>
    request<{ url: string; hours: number; expires_at: string }>(`/api/v1/streams/${id}/timeshift-grant`, { method: 'POST' }),
  ingestInfo: (id: string) =>
    request<{ key: string; rtmp_url: string; hls_url: string }>(`/api/v1/streams/${id}/ingest`),
  subtitleBlob: async (id: string): Promise<Blob> => {
    const token = localStorage.getItem('fpc_token')
    const response = await fetch(`${API_BASE}/api/v1/streams/${id}/subtitles.vtt`, {
      headers: token ? { Authorization: `Bearer ${token}` } : {},
    })
    if (!response.ok) throw new Error('Subtitles not available')
    return response.blob()
  },
  thumbnailBlob: async (id: string): Promise<Blob> => {
    const token = localStorage.getItem('fpc_token')
    const response = await fetch(`${API_BASE}/api/v1/streams/${id}/thumbnail`, {
      headers: token ? { Authorization: `Bearer ${token}` } : {},
    })
    if (!response.ok) throw new Error('Thumbnail not available')
    return response.blob()
  },
  grant: (streamId: string, lineId: string) =>
    request<{ url: string; expires_at: string; session_id: string }>(`/api/v1/streams/${streamId}/grants`, {
      method: 'POST',
      body: JSON.stringify({ line_id: lineId }),
    }),
  testGrant: (streamId: string) =>
    request<{ url: string; expires_at: string; session_id: string }>(`/api/v1/streams/${streamId}/test-grant`, {
      method: 'POST',
    }),
  testEpisodeGrant: (episodeId: string) =>
    request<{ url: string; expires_at: string; session_id: string }>(`/api/v1/episodes/${episodeId}/test-grant`, {
      method: 'POST',
    }),
  episodes: (streamId: string) =>
    request<{ data: Episode[] }>(`/api/v1/streams/${streamId}/episodes`),
  createEpisode: (streamId: string, body: Record<string, unknown>) =>
    request<Episode>(`/api/v1/streams/${streamId}/episodes`, { method: 'POST', body: JSON.stringify(body) }),
  deleteEpisode: (id: string) => request<void>(`/api/v1/episodes/${id}`, { method: 'DELETE' }),
  episodeGrant: (episodeId: string, lineId: string) =>
    request<{ url: string; expires_at: string }>(`/api/v1/episodes/${episodeId}/grants`, {
      method: 'POST',
      body: JSON.stringify({ line_id: lineId }),
    }),
  presignUpload: (filename: string, contentType: string) =>
    request<{ url: string; headers: Record<string, string>; key: string }>('/api/v1/storage/uploads', {
      method: 'POST',
      body: JSON.stringify({ filename, content_type: contentType }),
    }),
  epgChannels: () => request<{ data: EpgChannel[] }>('/api/v1/epg/channels'),
  epgProgrammes: (channelId?: string) =>
    request<{ data: EpgProgramme[] }>(`/api/v1/epg/programmes${channelId ? `?channel_id=${channelId}` : ''}`),
  importEpg: (xml: string) =>
    request<{ data: { channels: number; programmes: number } }>('/api/v1/epg/import', {
      method: 'POST',
      headers: { 'Content-Type': 'application/xml' },
      body: xml,
    }),
  bouquets: () => request<{ data: Bouquet[] }>('/api/v1/bouquets'),
  createBouquet: (name: string, description = '') =>
    request<Bouquet>('/api/v1/bouquets', { method: 'POST', body: JSON.stringify({ name, description }) }),
  addBouquetStream: (id: string, streamId: string) =>
    request<Bouquet>(`/api/v1/bouquets/${id}/streams`, {
      method: 'POST',
      body: JSON.stringify({ stream_id: streamId }),
    }),
  removeBouquetStream: (id: string, streamId: string) =>
    request<Bouquet>(`/api/v1/bouquets/${id}/streams/${streamId}`, { method: 'DELETE' }),
  deleteBouquet: (id: string) => request<void>(`/api/v1/bouquets/${id}`, { method: 'DELETE' }),
  resellers: () => request<{ data: Reseller[] }>('/api/v1/resellers'),
  createReseller: (email: string, password: string) =>
    request<Reseller>('/api/v1/resellers', { method: 'POST', body: JSON.stringify({ email, password }) }),
  creditReseller: (id: string, amountCents: number, description = '') =>
    request<Reseller>(`/api/v1/resellers/${id}/credit`, {
      method: 'POST',
      body: JSON.stringify({ amount_cents: amountCents, description }),
    }),
  debitReseller: (id: string, amountCents: number, description = '') =>
    request<Reseller>(`/api/v1/resellers/${id}/debit`, {
      method: 'POST',
      body: JSON.stringify({ amount_cents: amountCents, description }),
    }),
  resellerWallet: (id: string) => request<ResellerWallet>(`/api/v1/resellers/${id}/wallet`),
  lineBouquets: (lineId: string) =>
    request<{ data: Array<{ id: string; name: string }> }>(`/api/v1/lines/${lineId}/bouquets`),
  addLineBouquet: (lineId: string, bouquetId: string) =>
    request<{ data: Array<{ id: string; name: string }> }>(`/api/v1/lines/${lineId}/bouquets`, {
      method: 'POST',
      body: JSON.stringify({ bouquet_id: bouquetId }),
    }),
  removeLineBouquet: (lineId: string, bouquetId: string) =>
    request<{ data: Array<{ id: string; name: string }> }>(`/api/v1/lines/${lineId}/bouquets/${bouquetId}`, {
      method: 'DELETE',
    }),
  plans: () => request<{ data: Plan[] }>('/api/v1/plans'),
  createPlan: (body: Record<string, unknown>) =>
    request<Plan>('/api/v1/plans', { method: 'POST', body: JSON.stringify(body) }),
  invoices: () => request<{ data: Invoice[] }>('/api/v1/invoices'),
  createInvoice: (resellerId: string, planId: string) =>
    request<Invoice>('/api/v1/invoices', {
      method: 'POST',
      body: JSON.stringify({ reseller_id: resellerId, plan_id: planId }),
    }),
  payInvoice: (id: string) => request<Invoice>(`/api/v1/invoices/${id}/pay`, { method: 'POST' }),
  renewInvoice: (id: string) => request<Invoice>(`/api/v1/invoices/${id}/renew`, { method: 'POST' }),
  refundInvoice: (id: string) => request<Invoice>(`/api/v1/invoices/${id}/refund`, { method: 'POST' }),
  invoicePdf: async (id: string): Promise<Blob> => {
    const token = localStorage.getItem('fpc_token')
    const response = await fetch(`${API_BASE}/api/v1/invoices/${id}/pdf`, {
      headers: token ? { Authorization: `Bearer ${token}` } : {},
    })
    if (!response.ok) throw new Error('PDF failed')
    return response.blob()
  },
  settings: () => request<PanelSettings>('/api/v1/settings'),
  saveSettings: (body: Record<string, unknown>) =>
    request<PanelSettings>('/api/v1/settings', { method: 'PUT', body: JSON.stringify(body) }),
  tmdbTest: (query: string, type: 'movie' | 'tv' = 'movie') =>
    request<{ configured: boolean; results: Array<{ title: string; year: number | null; poster: string }> }>(
      `/api/v1/settings/tmdb-test?query=${encodeURIComponent(query)}&type=${type}`,
    ),
  scanLibrary: (body: Record<string, unknown>) =>
    request<{ data: LibraryScanResult }>('/api/v1/library/scan', { method: 'POST', body: JSON.stringify(body) }),
  transcodeProfiles: () => request<{ data: TranscodeProfile[] }>('/api/v1/transcode-profiles'),
  createTranscodeProfile: (body: Record<string, unknown>) =>
    request<TranscodeProfile>('/api/v1/transcode-profiles', { method: 'POST', body: JSON.stringify(body) }),
  updateTranscodeProfile: (id: string, body: Record<string, unknown>) =>
    request<TranscodeProfile>(`/api/v1/transcode-profiles/${id}`, { method: 'PATCH', body: JSON.stringify(body) }),
  deleteTranscodeProfile: (id: string) => request<void>(`/api/v1/transcode-profiles/${id}`, { method: 'DELETE' }),
  ffmpegSettings: () => request<FfmpegSettings>('/api/v1/settings/ffmpeg'),
  saveFfmpegSettings: (body: Record<string, unknown>) =>
    request<FfmpegSettings>('/api/v1/settings/ffmpeg', { method: 'PUT', body: JSON.stringify(body) }),
  modules: () => request<{ data: Array<{ id: string; key: string; name: string; version: string; enabled: boolean; config: unknown; installed_at: string }> }>('/api/v1/modules'),
  createModule: (body: Record<string, unknown>) =>
    request<Record<string, unknown>>('/api/v1/modules', { method: 'POST', body: JSON.stringify(body) }),
  updateModule: (id: string, body: Record<string, unknown>) =>
    request<Record<string, unknown>>(`/api/v1/modules/${id}`, { method: 'PATCH', body: JSON.stringify(body) }),
  deleteModule: (id: string) => request<void>(`/api/v1/modules/${id}`, { method: 'DELETE' }),
  modulesCatalog: () =>
    request<{
      data: Array<{ key: string; name: string; version: string; description: string; installed: boolean; enabled: boolean }>
    }>('/api/v1/modules/catalog'),
  astraServers: () =>
    request<{ servers: Array<{ idx: number; name: string; url: string; user: string; pass_set: boolean }> }>(
      '/api/v1/modules/astra/servers',
    ),
  astraAddServer: (body: { name: string; url: string; user: string; pass: string }) =>
    request<Record<string, unknown>>('/api/v1/modules/astra/servers', { method: 'POST', body: JSON.stringify(body) }),
  astraDeleteServer: (idx: number) => request<void>(`/api/v1/modules/astra/servers/${idx}`, { method: 'DELETE' }),
  astraProbe: (idx: number) =>
    request<{ ok: boolean; error: string | null; version: unknown; system: unknown }>(
      `/api/v1/modules/astra/servers/${idx}/probe`,
      { method: 'POST' },
    ),
  astraStreams: (idx: number) =>
    request<{ streams: Array<Record<string, unknown>> }>(`/api/v1/modules/astra/servers/${idx}/streams`),
  astraRestartStream: (idx: number, streamId: string) =>
    request<{ status: string }>(`/api/v1/modules/astra/servers/${idx}/streams/${encodeURIComponent(streamId)}/restart`, {
      method: 'POST',
    }),
  astraToggleStream: (idx: number, streamId: string) =>
    request<{ status: string }>(`/api/v1/modules/astra/servers/${idx}/streams/${encodeURIComponent(streamId)}/toggle`, {
      method: 'POST',
    }),
  astraRestartServer: (idx: number) =>
    request<{ status: string }>(`/api/v1/modules/astra/servers/${idx}/restart`, { method: 'POST' }),
  flussonicServers: () =>
    request<{ servers: Array<{ idx: number; name: string; url: string; user: string; pass_set: boolean }> }>(
      '/api/v1/modules/flussonic/servers',
    ),
  flussonicAddServer: (body: { name: string; url: string; user: string; pass: string }) =>
    request<Record<string, unknown>>('/api/v1/modules/flussonic/servers', { method: 'POST', body: JSON.stringify(body) }),
  flussonicDeleteServer: (idx: number) => request<void>(`/api/v1/modules/flussonic/servers/${idx}`, { method: 'DELETE' }),
  flussonicProbe: (idx: number) =>
    request<{ ok: boolean; error: string | null; status_code: number; reply: unknown }>(
      `/api/v1/modules/flussonic/servers/${idx}/probe`,
      { method: 'POST' },
    ),
  flussonicStreams: (idx: number) =>
    request<{ streams: Array<Record<string, unknown>> }>(`/api/v1/modules/flussonic/servers/${idx}/streams`),
  flussonicRestartStream: (idx: number, name: string) =>
    request<{ status: string }>(`/api/v1/modules/flussonic/servers/${idx}/streams/${encodeURIComponent(name)}/restart`, {
      method: 'POST',
    }),
  flussonicReload: (idx: number) =>
    request<{ status: string }>(`/api/v1/modules/flussonic/servers/${idx}/reload`, { method: 'POST' }),
  flussonicSessions: (idx: number, name: string) =>
    request<{ sessions: Array<Record<string, unknown>> }>(
      `/api/v1/modules/flussonic/servers/${idx}/sessions?name=${encodeURIComponent(name)}`,
    ),
  xuiConfig: () =>
    request<{ host: string; port: number; database: string; user: string; password_set: boolean }>(
      '/api/v1/modules/xui-migration/config',
    ),
  xuiSaveConfig: (body: { host: string; port: number; database: string; user: string; password?: string }) =>
    request<{ host: string; port: number; database: string; user: string; password_set: boolean }>(
      '/api/v1/modules/xui-migration/config',
      { method: 'POST', body: JSON.stringify(body) },
    ),
  xuiTest: () =>
    request<{ ok: boolean; version: string | null; error: string | null; tables: string[] }>(
      '/api/v1/modules/xui-migration/test',
      { method: 'POST' },
    ),
  xuiPreview: () => request<Record<string, unknown>>('/api/v1/modules/xui-migration/preview', { method: 'POST' }),
  xuiImport: (dryRun: boolean) =>
    request<Record<string, unknown>>('/api/v1/modules/xui-migration/import', {
      method: 'POST',
      body: JSON.stringify({ dry_run: dryRun }),
    }),
  drmKeys: () =>
    request<{
      keys: Array<{
        id: string
        name: string
        kid: string
        algo: string
        enabled: boolean
        stream_id: string | null
        stream_name: string | null
        created_at: string
        hls_key_url: string
      }>
    }>('/api/v1/modules/drm/keys'),
  drmCreateKey: (body: { name: string; algo: string; stream_id?: string }) =>
    request<Record<string, unknown>>('/api/v1/modules/drm/keys', { method: 'POST', body: JSON.stringify(body) }),
  drmDeleteKey: (id: string) => request<void>(`/api/v1/modules/drm/keys/${id}`, { method: 'DELETE' }),
  drmConfig: () =>
    request<{ mp4encrypt_path: string; output_dir: string; license_url: string; license_headers: Record<string, string> }>(
      '/api/v1/modules/drm/config',
    ),
  drmSaveConfig: (body: Record<string, unknown>) =>
    request<{ mp4encrypt_path: string; output_dir: string; license_url: string; license_headers: Record<string, string> }>(
      '/api/v1/modules/drm/config',
      { method: 'POST', body: JSON.stringify(body) },
    ),
  drmProtect: (body: { source_url: string; key_id: string; output_name?: string }) =>
    request<{ file: string; url: string }>('/api/v1/modules/drm/protect', { method: 'POST', body: JSON.stringify(body) }),
  drmLicense: (payloadB64: string) =>
    request<{ status: number; body_b64: string }>('/api/v1/modules/drm/license', {
      method: 'POST',
      body: JSON.stringify({ payload_b64: payloadB64 }),
    }),
  users: (page = 1, perPage = 100, q = '') =>
    request<{ data: Array<{ id: string; email: string; role: string; enabled: boolean; credit_cents: number; created_at: string }>; meta: { page: number; per_page: number; total: number } }>(
      `/api/v1/users?page=${page}&per_page=${perPage}${q ? `&q=${encodeURIComponent(q)}` : ''}`,
    ),
  groups: () => request<{ data: UserGroup[] }>('/api/v1/groups'),
  createGroup: (name: string, permissions: string[]) =>
    request<UserGroup>('/api/v1/groups', { method: 'POST', body: JSON.stringify({ name, permissions }) }),
  deleteGroup: (id: string) => request<void>(`/api/v1/groups/${id}`, { method: 'DELETE' }),
  assignGroup: (id: string, userId: string) =>
    request<{ assigned: boolean }>(`/api/v1/groups/${id}/users/${userId}`, { method: 'POST' }),
  unassignGroup: (id: string, userId: string) =>
    request<{ assigned: boolean }>(`/api/v1/groups/${id}/users/${userId}`, { method: 'DELETE' }),
  bulkUsers: (ids: string[], action: 'enable' | 'disable') =>
    request<{ updated: number; skipped: number; action: string }>('/api/v1/users/bulk', {
      method: 'POST',
      body: JSON.stringify({ ids, action }),
    }),
  engineOverview: () => request<EngineOverview>('/api/v1/engine/overview'),
  engineStream: (id: string) => request<EngineStreamRow>(`/api/v1/engine/streams/${id}`),
  engineStart: (id: string) =>
    request<{ stream_id: string; decision: string; state: EngineState }>(`/api/v1/engine/streams/${id}/start`, {
      method: 'POST',
    }),
  engineStop: (id: string) =>
    request<{ stream_id: string; decision: string; state: EngineState }>(`/api/v1/engine/streams/${id}/stop`, {
      method: 'POST',
    }),
  engineVodStart: (id: string) =>
    request<{ stream_id: string; job: VodJob }>(`/api/v1/engine/streams/${id}/vod/start`, { method: 'POST' }),
  engineVodStatus: (id: string) => request<{ stream_id: string; job: VodJob | null }>(`/api/v1/engine/streams/${id}/vod`),
  gatewayStats: (gatewayUrl: string) => fetch(`${gatewayUrl}/v1/stats`).then((r) => r.json() as Promise<GatewayStats>),
  servers: () => request<{ data: Server[] }>('/api/v1/servers'),
  createServer: (body: Record<string, unknown>) =>
    request<Server & { heartbeat_token: string }>('/api/v1/servers', { method: 'POST', body: JSON.stringify(body) }),
  updateServer: (id: string, body: Record<string, unknown>) =>
    request<Server>(`/api/v1/servers/${id}`, { method: 'PATCH', body: JSON.stringify(body) }),
  deleteServer: (id: string) => request<void>(`/api/v1/servers/${id}`, { method: 'DELETE' }),
  drainServer: (id: string) => request<Server>(`/api/v1/servers/${id}/drain`, { method: 'POST' }),
  installServer: (id: string) =>
    request<Server>(`/api/v1/servers/${id}/install`, { method: 'POST' }),
  tickets: () => request<{ data: Ticket[] }>('/api/v1/tickets'),
  ticket: (id: string) => request<TicketDetail>(`/api/v1/tickets/${id}`),
  createTicket: (body: Record<string, unknown>) =>
    request<TicketDetail>('/api/v1/tickets', { method: 'POST', body: JSON.stringify(body) }),
  addTicketMessage: (id: string, body: string) =>
    request<TicketMessage>(`/api/v1/tickets/${id}/messages`, { method: 'POST', body: JSON.stringify({ body }) }),
  updateTicket: (id: string, body: Record<string, unknown>) =>
    request<Ticket>(`/api/v1/tickets/${id}`, { method: 'PATCH', body: JSON.stringify(body) }),
  ticketAttachments: (id: string) =>
    request<{ data: TicketAttachment[] }>(`/api/v1/tickets/${id}/attachments`),
  uploadTicketAttachment: async (id: string, file: File): Promise<TicketAttachment> => {
    const token = localStorage.getItem('fpc_token')
    const body = new FormData()
    body.append('file', file)
    const response = await fetch(`${API_BASE}/api/v1/tickets/${id}/attachments`, {
      method: 'POST',
      headers: token ? { Authorization: `Bearer ${token}` } : {},
      body,
    })
    if (!response.ok) throw new Error('Upload failed')
    return response.json() as Promise<TicketAttachment>
  },
  downloadTicketAttachment: async (ticketId: string, attachmentId: string): Promise<Blob> => {
    const token = localStorage.getItem('fpc_token')
    const response = await fetch(`${API_BASE}/api/v1/tickets/${ticketId}/attachments/${attachmentId}`, {
      headers: token ? { Authorization: `Bearer ${token}` } : {},
    })
    if (!response.ok) throw new Error('Download failed')
    return response.blob()
  },
  notifications: () => request<{ unread: number; data: Notification[] }>('/api/v1/notifications'),
  readNotification: (id: string) => request<{ read: boolean }>(`/api/v1/notifications/${id}/read`, { method: 'POST' }),
  readAllNotifications: () => request<{ updated: number }>('/api/v1/notifications/read-all', { method: 'POST' }),
  systemVersion: () => request<{ version: string; php: string; time: string }>('/api/v1/system/version'),
  releaseManifest: () =>
    request<{ manifest: Record<string, unknown>; signature: string }>('/api/v1/system/release'),
  maintenanceStatus: () => request<{ enabled: boolean }>('/api/v1/system/maintenance'),
  setMaintenance: (enabled: boolean) =>
    request<{ enabled: boolean }>('/api/v1/system/maintenance', { method: 'POST', body: JSON.stringify({ enabled }) }),
  recordings: () => request<{ data: Recording[] }>('/api/v1/recordings'),
  createRecording: (body: Record<string, unknown>) =>
    request<Recording>('/api/v1/recordings', { method: 'POST', body: JSON.stringify(body) }),
  cancelRecording: (id: string) =>
    request<Recording>(`/api/v1/recordings/${id}/cancel`, { method: 'POST' }),
  providers: () => request<{ data: Provider[] }>('/api/v1/providers'),
  categories: () => request<{ data: Category[] }>('/api/v1/categories'),
  createCategory: (body: Record<string, unknown>) =>
    request<Category>('/api/v1/categories', { method: 'POST', body: JSON.stringify(body) }),
  updateCategory: (id: string, body: Record<string, unknown>) =>
    request<Category>(`/api/v1/categories/${id}`, { method: 'PATCH', body: JSON.stringify(body) }),
  deleteCategory: (id: string) => request<void>(`/api/v1/categories/${id}`, { method: 'DELETE' }),
  reorderCategories: (ids: string[]) =>
    request<{ updated: number }>('/api/v1/categories/reorder', { method: 'POST', body: JSON.stringify({ ids }) }),
  createProvider: (body: Record<string, unknown>) =>
    request<Provider>('/api/v1/providers', { method: 'POST', body: JSON.stringify(body) }),
  deleteProvider: (id: string) => request<void>(`/api/v1/providers/${id}`, { method: 'DELETE' }),
  checkProvider: (id: string) => request<Provider>(`/api/v1/providers/${id}/check`, { method: 'POST' }),
  importProvider: (id: string) =>
    request<{ imported: number; skipped: number; error: string | null }>(`/api/v1/providers/${id}/import`, { method: 'POST' }),
  deleteRecording: (id: string) => request<void>(`/api/v1/recordings/${id}`, { method: 'DELETE' }),
  downloadRecording: async (id: string): Promise<Blob> => {
    const token = localStorage.getItem('fpc_token')
    const response = await fetch(`${API_BASE}/api/v1/recordings/${id}/download`, {
      headers: token ? { Authorization: `Bearer ${token}` } : {},
    })
    if (!response.ok) throw new Error('Download failed')
    return response.blob()
  },
  backups: () => request<{ data: BackupFile[] }>('/api/v1/system/backups'),
  createBackup: () => request<BackupFile>('/api/v1/system/backups', { method: 'POST' }),
  verifyBackup: (name: string) =>
    request<{ ok: boolean; entries: number; error: string | null }>(`/api/v1/system/backups/${encodeURIComponent(name)}/verify`, { method: 'POST' }),
  downloadBackup: async (name: string): Promise<Blob> => {
    const token = localStorage.getItem('fpc_token')
    const response = await fetch(`${API_BASE}/api/v1/system/backups/${encodeURIComponent(name)}`, {
      headers: token ? { Authorization: `Bearer ${token}` } : {},
    })
    if (!response.ok) throw new Error('Download failed')
    return response.blob()
  },
  audit: (limit = 100) => request<{ data: AuditEntry[] }>(`/api/v1/audit?limit=${limit}`),
  auditExport: async (): Promise<Blob> => {
    const token = localStorage.getItem('fpc_token')
    const response = await fetch(`${API_BASE}/api/v1/audit/export`, {
      headers: token ? { Authorization: `Bearer ${token}` } : {},
    })
    if (!response.ok) throw new Error('Export failed')
    return response.blob()
  },
  purgeAudit: (days = 90) =>
    request<{ deleted: number; older_than_days: number }>(`/api/v1/audit/purge?days=${days}`, { method: 'POST' }),
  blockRules: () => request<{ data: BlockRule[] }>('/api/v1/block-rules'),
  createBlockRule: (body: Record<string, unknown>) =>
    request<BlockRule>('/api/v1/block-rules', { method: 'POST', body: JSON.stringify(body) }),
  updateBlockRule: (id: string, body: Record<string, unknown>) =>
    request<BlockRule>(`/api/v1/block-rules/${id}`, { method: 'PATCH', body: JSON.stringify(body) }),
  deleteBlockRule: (id: string) => request<void>(`/api/v1/block-rules/${id}`, { method: 'DELETE' }),
  search: (q: string) => request<{ data: SearchResult[] }>(`/api/v1/search?q=${encodeURIComponent(q)}`),
}
