<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import {
  api,
  type Category,
  type EpgChannel,
  type Server,
  type Stream,
  type StreamMapRow,
  type TranscodeProfile,
} from '../services/api'
import Pagination from '../components/Pagination.vue'

const streams = ref<Stream[]>([])
const profiles = ref<TranscodeProfile[]>([])
const servers = ref<Server[]>([])
const categories = ref<Category[]>([])
const epgChannels = ref<EpgChannel[]>([])
const loading = ref(true)
const error = ref('')
const showForm = ref(false)
const page = ref(1)
const total = ref(0)
const perPage = 15
const editing = ref<Stream | null>(null)
const selected = ref<string[]>([])
const thumbs = ref<Record<string, string>>({})
const thumbBusy = ref<string[]>([])
const allSelected = computed(() => streams.value.length > 0 && streams.value.every((stream) => selected.value.includes(stream.id)))

// XUI-style tabbed editor
type TabId = 'details' | 'sources' | 'advanced' | 'map' | 'epg' | 'rtmp' | 'servers'
const tabs: Array<{ id: TabId; label: string }> = [
  { id: 'details', label: 'Details' },
  { id: 'sources', label: 'Sources' },
  { id: 'advanced', label: 'Advanced' },
  { id: 'map', label: 'Map' },
  { id: 'epg', label: 'EPG' },
  { id: 'rtmp', label: 'RTMP Push' },
  { id: 'servers', label: 'Servers' },
]
const editTab = ref<TabId>('details')
const mapRows = ref<StreamMapRow[]>([])
const mapSelected = ref<number[]>([])
const mapBusy = ref(false)
const mapNotice = ref('')

function defaultOptions(): Record<string, boolean | number | string> {
  return {
    generate_pts: false,
    native_frames: true,
    stream_all_codecs: false,
    allow_recording: true,
    direct_source: false,
    direct_stream: true,
    restart_on_fps_drop: false,
    fps_threshold: 90,
    custom_channel_sid: '',
    probesize: '',
    minute_delay: 0,
    epg_language: '',
  }
}

const editForm = reactive({
  name: '',
  kind: 'live',
  source_url: '',
  transcode_profile: 'copy',
  enabled: true,
  timeshift_enabled: false,
  timeshift_hours: 2,
  subtitle_url: '',
  subtitle_language: 'es',
  server_ids: [] as string[],
  category_id: '',
  cover_url: '',
  notes: '',
  user_agent: '',
  http_proxy: '',
  cookie: '',
  headers: '',
  auto_restart_at: '',
  custom_map: '',
  epg_channel_id: '',
  epg_offset_minutes: 0,
  rtmp_push_url: '',
  rtmp_enabled: false,
  options: {} as Record<string, boolean | number | string>,
})
const form = reactive({
  name: '',
  kind: 'live',
  source_url: '',
  transcode_profile: 'copy',
  server_ids: [] as string[],
})

async function load(): Promise<void> {
  loading.value = true
  try {
    const response = await api.streams(page.value, perPage)
    streams.value = response.data
    total.value = response.meta.total
    profiles.value = (await api.transcodeProfiles()).data
    try {
      // Non-admin roles cannot list servers; the assignment box is optional.
      servers.value = (await api.servers()).data
    } catch {
      servers.value = []
    }
    try {
      categories.value = (await api.categories()).data
    } catch {
      categories.value = []
    }
    try {
      epgChannels.value = (await api.epgChannels()).data
    } catch {
      epgChannels.value = []
    }
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Failed to load streams'
  } finally {
    loading.value = false
  }
}

function changePage(next: number): void {
  page.value = next
  void load()
}

async function create(): Promise<void> {
  error.value = ''
  try {
    await api.createStream({ ...form })
    form.name = ''
    form.source_url = ''
    form.transcode_profile = 'copy'
    form.server_ids = []
    showForm.value = false
    await load()
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Failed to create stream'
  }
}

async function toggle(stream: Stream): Promise<void> {
  await api.updateStream(stream.id, { enabled: !stream.enabled })
  await load()
}

function toggleSelect(id: string): void {
  selected.value = selected.value.includes(id)
    ? selected.value.filter((item) => item !== id)
    : [...selected.value, id]
}

function toggleAll(): void {
  selected.value = allSelected.value ? [] : streams.value.map((stream) => stream.id)
}

async function bulk(action: 'enable' | 'disable'): Promise<void> {
  if (selected.value.length === 0) return
  await api.bulkStreams(selected.value, action)
  selected.value = []
  await load()
}

async function generateThumb(stream: Stream): Promise<void> {
  thumbBusy.value = [...thumbBusy.value, stream.id]
  error.value = ''
  try {
    await api.generateThumbnail(stream.id)
    const blob = await api.thumbnailBlob(stream.id)
    if (thumbs.value[stream.id]) URL.revokeObjectURL(thumbs.value[stream.id])
    thumbs.value = { ...thumbs.value, [stream.id]: URL.createObjectURL(blob) }
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Thumbnail failed'
  } finally {
    thumbBusy.value = thumbBusy.value.filter((id) => id !== stream.id)
  }
}

async function remove(stream: Stream): Promise<void> {
  if (!window.confirm(`Delete stream ${stream.name}?`)) return
  await api.deleteStream(stream.id)
  await load()
}

function openEdit(stream: Stream): void {
  editing.value = stream
  editTab.value = 'details'
  mapRows.value = []
  mapSelected.value = []
  mapNotice.value = ''
  editForm.name = stream.name
  editForm.kind = stream.kind
  editForm.source_url = stream.source_url
  editForm.transcode_profile = stream.transcode_profile || 'copy'
  editForm.enabled = stream.enabled
  editForm.timeshift_enabled = stream.timeshift_enabled ?? false
  editForm.timeshift_hours = stream.timeshift_hours ?? 2
  editForm.subtitle_url = stream.subtitle_url ?? ''
  editForm.subtitle_language = stream.subtitle_language ?? 'es'
  editForm.server_ids = [...(stream.server_ids ?? [])]
  editForm.category_id = stream.category_id ?? ''
  editForm.cover_url = stream.cover_url ?? ''
  editForm.notes = stream.notes ?? ''
  editForm.user_agent = stream.user_agent ?? ''
  editForm.http_proxy = stream.http_proxy ?? ''
  editForm.cookie = stream.cookie ?? ''
  editForm.headers = stream.headers ?? ''
  editForm.auto_restart_at = stream.auto_restart_at ?? ''
  editForm.custom_map = stream.custom_map ?? ''
  editForm.epg_channel_id = stream.epg_channel_id ?? ''
  editForm.epg_offset_minutes = stream.epg_offset_minutes ?? 0
  editForm.rtmp_push_url = stream.rtmp_push_url ?? ''
  editForm.rtmp_enabled = !!stream.rtmp_push_url
  editForm.options = {
    ...defaultOptions(),
    ...((stream.options ?? {}) as Record<string, string | number | boolean>),
  }
}

function closeEdit(): void {
  editing.value = null
  mapRows.value = []
  mapSelected.value = []
  mapNotice.value = ''
}

async function probeMap(): Promise<void> {
  if (!editing.value) return
  mapBusy.value = true
  mapNotice.value = ''
  error.value = ''
  try {
    const result = await api.probeStreamMap(editing.value.id)
    mapRows.value = result.streams
    mapSelected.value = [...result.default_map.matchAll(/-map 0:(\d+)/g)].map((match) => Number(match[1]))
    editForm.custom_map = result.default_map
    mapNotice.value = `Stream map complete: ${result.streams.length} stream(s) found. Select the rows to keep.`
  } catch (exception) {
    mapRows.value = []
    error.value = exception instanceof Error ? exception.message : 'Probe failed'
  } finally {
    mapBusy.value = false
  }
}

function toggleMapRow(index: number): void {
  mapSelected.value = mapSelected.value.includes(index)
    ? mapSelected.value.filter((item) => item !== index)
    : [...mapSelected.value, index]
  editForm.custom_map = [...mapSelected.value]
    .sort((a, b) => a - b)
    .map((item) => `-map 0:${item}`)
    .join(' ')
}

function mapInfo(row: StreamMapRow): string {
  if (row.type === 'video') {
    const parts: string[] = []
    let codec = row.codec_name ? row.codec_name.toUpperCase() : ''
    if (row.profile) codec += ` (${row.profile})`
    if (codec) parts.push(codec)
    if (row.pix_fmt) parts.push(row.pix_fmt)
    if (row.width && row.height) parts.push(`${row.width} x ${row.height}`)
    return parts.join(' - ')
  }
  if (row.type === 'audio') {
    const parts: string[] = []
    if (row.codec_name) parts.push(row.codec_name.toUpperCase())
    if (row.sample_rate) parts.push(`${row.sample_rate} Hz`)
    if (row.channels === 1) parts.push('mono')
    else if (row.channels === 2) parts.push('stereo')
    else if (row.channels) parts.push(`${row.channels} ch`)
    if (row.sample_fmt) parts.push(row.sample_fmt)
    if (row.bit_rate) parts.push(`${Math.round(row.bit_rate / 1000)} kbps`)
    return parts.join(' - ')
  }
  return row.codec_name
}

async function timeshift(stream: Stream): Promise<void> {
  try {
    const grant = await api.timeshiftGrant(stream.id)
    await navigator.clipboard?.writeText(grant.url)
    window.alert(`Timeshift URL (${grant.hours} h):\n${grant.url}`)
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Timeshift unavailable'
  }
}

async function ingest(stream: Stream): Promise<void> {
  try {
    const info = await api.ingestInfo(stream.id)
    await navigator.clipboard?.writeText(info.rtmp_url)
    window.alert(`RTMP ingest:\n${info.rtmp_url}\nHLS: ${info.hls_url}`)
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Ingest unavailable'
  }
}

async function saveEdit(): Promise<void> {
  if (!editing.value) return
  error.value = ''
  try {
    await api.updateStream(editing.value.id, {
      ...editForm,
      epg_offset_minutes: Number(editForm.epg_offset_minutes) || 0,
      rtmp_push_url: editForm.rtmp_enabled ? editForm.rtmp_push_url : '',
      options: { ...editForm.options },
    })
    closeEdit()
    await load()
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Failed to update stream'
  }
}

function profileName(stream: Stream): string {
  return stream.transcode_profile || 'copy'
}

onMounted(load)
</script>

<template>
  <section class="stack">
    <div v-if="error" class="error">{{ error }}</div>

    <div class="card">
      <div class="card-head">
        <div>
          <h2>Streams</h2>
          <p class="muted">HLS and VOD origins. Signed grants are issued per playback.</p>
        </div>
        <button class="primary" @click="showForm = !showForm">{{ showForm ? 'Cancel' : 'New stream' }}</button>
      </div>

      <form v-if="showForm" class="form-grid" @submit.prevent="create">
        <label>
          Name
          <input v-model="form.name" required maxlength="255" />
        </label>
        <label>
          Kind
          <select v-model="form.kind">
            <option value="live">Live</option>
            <option value="movie">Movie</option>
            <option value="series">Series</option>
          </select>
        </label>
        <label class="span-2">
          Source URL
          <input v-model="form.source_url" type="url" required placeholder="https://origin.example.com/live.m3u8" />
        </label>
        <label class="span-2">
          Transcoding profile
          <select v-model="form.transcode_profile">
            <option value="copy">copy (passthrough / no transcode)</option>
            <option v-for="profile in profiles" :key="profile.id" :value="profile.id">{{ profile.name }} ({{ profile.video_codec }}/{{ profile.audio_codec }})</option>
          </select>
        </label>
        <div class="span-2">
          <span class="muted">Streaming servers — XUI style (empty = main / local)</span>
          <div style="display: flex; flex-wrap: wrap; gap: 10px; margin-top: 4px">
            <label
              v-for="server in servers"
              :key="server.id"
              style="display: inline-flex; gap: 4px; align-items: center; font-weight: 400"
            >
              <input v-model="form.server_ids" type="checkbox" :value="server.id" />
              {{ server.name }}
              <span class="pill">{{ server.role }}</span>
            </label>
            <small v-if="servers.length === 0" class="muted">No servers registered yet</small>
          </div>
        </div>
        <button class="primary" type="submit">Create stream</button>
      </form>

      <div v-if="selected.length" class="chips bulk-bar">
        <span class="chip">{{ selected.length }} selected</span>
        <button class="small" @click="bulk('enable')">Enable</button>
        <button class="small" @click="bulk('disable')">Disable</button>
        <button class="small" @click="selected = []">Clear</button>
      </div>

      <table class="table">
        <thead>
          <tr>
            <th><input type="checkbox" :checked="allSelected" @change="toggleAll" /></th>
            <th>Name</th>
            <th>Kind</th>
            <th>Servers</th>
            <th>Transcode</th>
            <th>Status</th>
            <th>Source</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="stream in streams" :key="stream.id">
            <td><input type="checkbox" :checked="selected.includes(stream.id)" @change="toggleSelect(stream.id)" /></td>
            <td>
              <img v-if="thumbs[stream.id]" :src="thumbs[stream.id]" alt="" style="max-width: 96px; border-radius: 6px; display: block" />
              <strong>{{ stream.name }}</strong>
            </td>
            <td><span class="pill">{{ stream.kind }}</span></td>
            <td>
              <span
                v-for="node in stream.servers ?? []"
                :key="node.id"
                :class="['pill', node.healthy ? 'ok' : 'warn']"
                :title="node.role"
              >{{ node.name }}</span>
              <span v-if="!stream.servers || stream.servers.length === 0" class="muted">main</span>
            </td>
            <td><span class="badge">{{ profileName(stream) }}</span></td>
            <td>
              <span :class="['dot', stream.enabled ? 'on' : 'off']"></span>
              {{ stream.enabled ? 'Enabled' : 'Disabled' }}
            </td>
            <td class="truncate">{{ stream.source_url }}</td>
            <td class="actions">
              <router-link :to="`/streams/${stream.id}/player`" class="link-button">Play</router-link>
              <button class="link-button" @click="openEdit(stream)">Edit</button>
              <button class="link-button" @click="generateThumb(stream)">
                {{ thumbBusy.includes(stream.id) ? 'Generating…' : 'Thumb' }}
              </button>
              <button class="link-button" @click="timeshift(stream)">Timeshift</button>
              <button class="link-button" @click="ingest(stream)">RTMP</button>
              <button class="link-button" @click="toggle(stream)">{{ stream.enabled ? 'Disable' : 'Enable' }}</button>
              <button class="link-button danger" @click="remove(stream)">Delete</button>
            </td>
          </tr>
          <tr v-if="!loading && streams.length === 0">
            <td colspan="8" class="muted">No streams yet.</td>
          </tr>
        </tbody>
      </table>
      <Pagination :page="page" :total="total" :per-page="perPage" @update:page="changePage" />
    </div>

    <div v-if="editing" class="fpc-modal-mask" @click.self="closeEdit">
      <div class="fpc-modal-box" style="max-height: 92vh; overflow-y: auto">
        <div class="card-head">
          <div>
            <h2>{{ editing.name }}</h2>
            <p class="muted">Stream editor</p>
          </div>
          <button class="link-button" @click="closeEdit">Close</button>
        </div>

        <div class="xui-tabs">
          <button
            v-for="tab in tabs"
            :key="tab.id"
            type="button"
            :class="{ active: editTab === tab.id }"
            @click="editTab = tab.id"
          >
            {{ tab.label }}
          </button>
        </div>

        <form class="form-grid" @submit.prevent="saveEdit">
          <!-- Details -->
          <template v-if="editTab === 'details'">
            <label class="span-2">
              Stream name
              <input v-model="editForm.name" required maxlength="255" />
            </label>
            <label class="span-2">
              Stream logo (URL)
              <input v-model="editForm.cover_url" type="url" placeholder="https://…/logo.png" />
            </label>
            <img
              v-if="editForm.cover_url"
              :src="editForm.cover_url"
              alt=""
              style="max-height: 48px; border-radius: 6px"
            />
            <label>
              Category
              <select v-model="editForm.category_id">
                <option value="">— none —</option>
                <option v-for="category in categories" :key="category.id" :value="category.id">{{ category.name }}</option>
              </select>
            </label>
            <label class="span-2">
              Notes
              <textarea v-model="editForm.notes" rows="4" maxlength="4000" placeholder="Operator notes…"></textarea>
            </label>
          </template>

          <!-- Sources -->
          <template v-else-if="editTab === 'sources'">
            <label>
              Kind
              <select v-model="editForm.kind">
                <option value="live">Live</option>
                <option value="movie">Movie</option>
                <option value="series">Series</option>
              </select>
            </label>
            <label>
              Status
              <select v-model="editForm.enabled">
                <option :value="true">Enabled</option>
                <option :value="false">Disabled</option>
              </select>
            </label>
            <label class="span-2">
              Source URL
              <input v-model="editForm.source_url" type="url" required />
            </label>
            <label class="span-2">
              Transcoding profile
              <select v-model="editForm.transcode_profile">
                <option value="copy">copy (passthrough / no transcode)</option>
                <option v-for="profile in profiles" :key="profile.id" :value="profile.id">{{ profile.name }} ({{ profile.video_codec }}/{{ profile.audio_codec }})</option>
              </select>
            </label>
            <label class="span-2">
              Subtitle URL
              <input v-model="editForm.subtitle_url" type="url" placeholder="https://origin.example.com/subs.vtt" />
            </label>
            <label>
              Subtitle language
              <input v-model="editForm.subtitle_language" maxlength="8" />
            </label>
            <label>
              Timeshift
              <select v-model="editForm.timeshift_enabled">
                <option :value="false">Disabled</option>
                <option :value="true">Enabled</option>
              </select>
            </label>
            <label>
              Timeshift hours
              <input v-model.number="editForm.timeshift_hours" type="number" min="1" max="24" />
            </label>
          </template>

          <!-- Advanced -->
          <template v-else-if="editTab === 'advanced'">
            <div class="adv-grid span-2">
              <label class="adv-toggle"><input v-model="editForm.options.generate_pts" type="checkbox" /> Generate PTS</label>
              <label class="adv-toggle"><input v-model="editForm.options.native_frames" type="checkbox" /> Native Frames</label>
              <label class="adv-toggle"><input v-model="editForm.options.stream_all_codecs" type="checkbox" /> Stream All Codecs</label>
              <label class="adv-toggle"><input v-model="editForm.options.allow_recording" type="checkbox" /> Allow Recording</label>
              <label class="adv-toggle"><input v-model="editForm.options.direct_source" type="checkbox" /> Direct Source</label>
              <label class="adv-toggle"><input v-model="editForm.options.direct_stream" type="checkbox" /> Direct Stream</label>
              <label class="adv-toggle"><input v-model="editForm.options.restart_on_fps_drop" type="checkbox" /> Restart on FPS Drop</label>
              <label>
                FPS Threshold %
                <input v-model.number="editForm.options.fps_threshold" type="number" min="1" max="100" />
              </label>
              <label>
                Custom Channel SID
                <input v-model="editForm.options.custom_channel_sid" maxlength="32" />
              </label>
              <label>
                On Demand Probesize
                <input v-model.number="editForm.options.probesize" type="number" min="0" placeholder="engine default" />
              </label>
              <label>
                Minute Delay
                <input v-model.number="editForm.options.minute_delay" type="number" min="0" max="600" />
              </label>
              <label>
                Auto-Restart (HH:MM)
                <input v-model="editForm.auto_restart_at" type="time" />
              </label>
              <label class="span-2">
                User Agent
                <input v-model="editForm.user_agent" maxlength="255" placeholder="VLC/3.0" />
              </label>
              <label class="span-2">
                HTTP Proxy
                <input v-model="editForm.http_proxy" type="url" placeholder="http://proxy.example.com:3128" />
              </label>
              <label class="span-2">
                Cookie
                <input v-model="editForm.cookie" maxlength="2000" placeholder="session=…" />
              </label>
              <label class="span-2">
                Headers (one per line)
                <textarea v-model="editForm.headers" rows="3" maxlength="4000" placeholder="Referer: https://origin.example.com/"></textarea>
              </label>
            </div>
          </template>

          <!-- Map -->
          <template v-else-if="editTab === 'map'">
            <div class="span-2 map-banner">
              Custom maps can only be applied to single source streams. If the active source changes,
              a custom map could prevent that source from working.
            </div>
            <label class="span-2">
              Custom map
              <div style="display: flex; gap: 8px">
                <input v-model="editForm.custom_map" placeholder="-map 0:0 -map 0:1" style="flex: 1" />
                <button class="secondary" type="button" :disabled="mapBusy" @click="probeMap">
                  {{ mapBusy ? 'Probing…' : 'Probe source' }}
                </button>
              </div>
            </label>
            <p v-if="mapNotice" class="notice span-2">{{ mapNotice }}</p>
            <div v-if="mapRows.length > 0" class="span-2">
              <table class="table">
                <thead>
                  <tr>
                    <th>#</th>
                    <th>Type</th>
                    <th>Information</th>
                  </tr>
                </thead>
                <tbody>
                  <tr
                    v-for="row in mapRows"
                    :key="row.index"
                    :class="['xui-map-row', { selected: mapSelected.includes(row.index) }]"
                    @click="toggleMapRow(row.index)"
                  >
                    <td>{{ row.index }}</td>
                    <td style="text-transform: capitalize">{{ row.type }}</td>
                    <td>{{ mapInfo(row) }}</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </template>

          <!-- EPG -->
          <template v-else-if="editTab === 'epg'">
            <label class="span-2">
              EPG channel
              <select v-model="editForm.epg_channel_id">
                <option value="">No EPG</option>
                <option v-for="channel in epgChannels" :key="channel.id" :value="channel.id">
                  {{ channel.epg_id }} — {{ channel.name }}
                </option>
              </select>
            </label>
            <label>
              EPG language
              <select v-model="editForm.options.epg_language">
                <option value="">Default</option>
                <option value="es">Español</option>
                <option value="en">English</option>
                <option value="pt">Português</option>
                <option value="fr">Français</option>
              </select>
            </label>
            <label>
              Minute offset
              <input v-model.number="editForm.epg_offset_minutes" type="number" min="-1440" max="1440" />
            </label>
          </template>

          <!-- RTMP Push -->
          <template v-else-if="editTab === 'rtmp'">
            <label class="span-2 adv-toggle" style="display: flex; justify-content: space-between">
              Output RTMP
              <input v-model="editForm.rtmp_enabled" type="checkbox" />
            </label>
            <div class="span-2 map-banner">
              RTMP Push sends this stream to an RTMP server (e.g. the one that runs with XUI).
              The push uses the stream's current rendition (copy).
            </div>
            <label v-if="editForm.rtmp_enabled" class="span-2">
              RTMP URL
              <input v-model="editForm.rtmp_push_url" type="url" placeholder="rtmp://live.example.com/app/streamkey" />
            </label>
          </template>

          <!-- Servers -->
          <template v-else>
            <div class="span-2">
              <span class="muted">Streaming servers — XUI style (empty = main / local)</span>
              <div style="display: flex; flex-wrap: wrap; gap: 10px; margin-top: 4px">
                <label
                  v-for="server in servers"
                  :key="server.id"
                  style="display: inline-flex; gap: 4px; align-items: center; font-weight: 400"
                >
                  <input v-model="editForm.server_ids" type="checkbox" :value="server.id" />
                  {{ server.name }}
                  <span class="pill">{{ server.role }}</span>
                </label>
                <small v-if="servers.length === 0" class="muted">No servers registered yet</small>
              </div>
            </div>
          </template>

          <div class="span-2" style="display: flex; justify-content: flex-end; gap: 8px">
            <button class="secondary" type="button" @click="closeEdit">Cancel</button>
            <button class="primary" type="submit">Save changes</button>
          </div>
        </form>
      </div>
    </div>
  </section>
</template>

<style scoped>
.xui-tabs {
  display: flex;
  flex-wrap: wrap;
  gap: 4px;
  border-bottom: 1px solid var(--border, #e3e7ea);
  padding-bottom: 8px;
  margin-bottom: 14px;
}
.xui-tabs button {
  border: 1px solid transparent;
  background: transparent;
  padding: 6px 12px;
  border-radius: 6px;
  cursor: pointer;
  color: inherit;
  font-size: 0.85rem;
}
.xui-tabs button.active {
  background: #2563eb;
  color: #fff;
}
.adv-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
  gap: 12px 24px;
}
.adv-toggle {
  display: flex;
  align-items: center;
  gap: 8px;
  font-weight: 500;
}
.map-banner {
  background: #e8f6fb;
  border: 1px solid #bfe3ef;
  color: #14607a;
  border-radius: 8px;
  padding: 10px 12px;
  font-size: 0.85rem;
}
.xui-map-row {
  cursor: pointer;
}
.xui-map-row.selected {
  background: #dbeafe;
}
body.dark-mode .xui-tabs button.active {
  background: #3b82f6;
}
body.dark-mode .map-banner {
  background: #123a49;
  border-color: #1d5a72;
  color: #bfe9f7;
}
body.dark-mode .xui-map-row.selected {
  background: #1d4ed8;
  color: #fff;
}
</style>
