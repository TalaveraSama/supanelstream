<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { api, type Server, type Stream, type TranscodeProfile } from '../services/api'
import Pagination from '../components/Pagination.vue'

const streams = ref<Stream[]>([])
const profiles = ref<TranscodeProfile[]>([])
const servers = ref<Server[]>([])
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
    await api.updateStream(editing.value.id, { ...editForm })
    editing.value = null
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
            <td colspan="7" class="muted">No streams yet.</td>
          </tr>
        </tbody>
      </table>
      <Pagination :page="page" :total="total" :per-page="perPage" @update:page="changePage" />
    </div>

    <div v-if="editing" class="fpc-modal-mask" @click.self="editing = null">
      <div class="fpc-modal-box">
        <div class="card-head">
          <div>
            <h2>Edit stream</h2>
            <p class="muted">{{ editing.name }}</p>
          </div>
          <button class="link-button" @click="editing = null">Close</button>
        </div>

        <form class="form-grid" @submit.prevent="saveEdit">
          <label class="span-2">
            Name
            <input v-model="editForm.name" required maxlength="255" />
          </label>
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
          <label class="span-2">
            Subtitle URL
            <input v-model="editForm.subtitle_url" type="url" placeholder="https://origin.example.com/subs.vtt" />
          </label>
          <label>
            Subtitle language
            <input v-model="editForm.subtitle_language" maxlength="8" />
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
          <p class="muted span-2">Los cambios de source y perfil aplican en el próximo playback.</p>
          <button class="primary" type="submit">Save changes</button>
        </form>
      </div>
    </div>
  </section>
</template>
