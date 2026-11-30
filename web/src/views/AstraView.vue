<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { api } from '../services/api'

interface Server {
  idx: number
  name: string
  url: string
  user: string
  pass_set: boolean
}

const servers = ref<Server[]>([])
const selected = ref<number | null>(null)
const streams = ref<Array<Record<string, unknown>>>([])
const probe = ref<{ version: unknown; system: unknown } | null>(null)
const loading = ref(false)
const error = ref('')
const notice = ref('')
const form = reactive({ name: '', url: '', user: '', pass: '' })

async function load(): Promise<void> {
  error.value = ''
  try {
    servers.value = (await api.astraServers()).servers
    if (selected.value !== null && !servers.value.some((s) => s.idx === selected.value)) {
      selected.value = null
      streams.value = []
      probe.value = null
    }
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Failed to load servers'
  }
}

async function addServer(): Promise<void> {
  error.value = ''
  try {
    await api.astraAddServer({ ...form })
    Object.assign(form, { name: '', url: '', user: '', pass: '' })
    await load()
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Failed to add server'
  }
}

async function removeServer(server: Server): Promise<void> {
  if (!window.confirm(`Remove Astra server ${server.name}?`)) return
  await api.astraDeleteServer(server.idx)
  await load()
}

async function select(server: Server): Promise<void> {
  selected.value = server.idx
  error.value = ''
  notice.value = ''
  loading.value = true
  try {
    const result = await api.astraProbe(server.idx)
    probe.value = { version: result.version, system: result.system }
    streams.value = (await api.astraStreams(server.idx)).streams
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Failed to reach Astra'
  } finally {
    loading.value = false
  }
}

async function restartStream(streamId: string): Promise<void> {
  if (selected.value === null) return
  try {
    await api.astraRestartStream(selected.value, streamId)
    notice.value = `Restarted ${streamId}`
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Restart failed'
  }
}

async function toggleStream(streamId: string): Promise<void> {
  if (selected.value === null) return
  try {
    await api.astraToggleStream(selected.value, streamId)
    notice.value = `Toggled ${streamId}`
    await refreshStreams()
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Toggle failed'
  }
}

async function restartServer(): Promise<void> {
  if (selected.value === null) return
  if (!window.confirm('Restart the whole Astra instance?')) return
  try {
    await api.astraRestartServer(selected.value)
    notice.value = 'Astra restart requested.'
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Restart failed'
  }
}

async function refreshStreams(): Promise<void> {
  if (selected.value === null) return
  streams.value = (await api.astraStreams(selected.value)).streams
}

function streamId(stream: Record<string, unknown>): string {
  return String(stream.id ?? '')
}

function streamName(stream: Record<string, unknown>): string {
  return String(stream.name ?? stream.title ?? stream.id ?? '')
}

function streamDetails(stream: Record<string, unknown>): string {
  const rest = Object.fromEntries(Object.entries(stream).filter(([key]) => !['id', 'name', 'title'].includes(key)))
  const text = JSON.stringify(rest)
  return text.length > 160 ? text.slice(0, 160) + '…' : text
}

function versionLabel(): string {
  if (!probe.value) return '—'
  const reply = probe.value.version
  if (typeof reply === 'string') return reply
  if (reply && typeof reply === 'object') {
    const record = reply as Record<string, unknown>
    if (typeof record.version === 'string') return record.version
    return JSON.stringify(reply)
  }
  return '—'
}

onMounted(load)
</script>

<template>
  <section class="stack">
    <div v-if="error" class="error">{{ error }}</div>
    <div v-if="notice" class="alert alert-success">{{ notice }}</div>

    <div class="card">
      <div class="card-head">
        <div>
          <h2>Astra (Cesbo) servers</h2>
          <p class="muted">HTTP API of each Astra instance (usually http://host:8000).</p>
        </div>
      </div>

      <form class="form-grid" @submit.prevent="addServer">
        <label>
          Name
          <input v-model="form.name" required placeholder="edge-1" />
        </label>
        <label>
          URL
          <input v-model="form.url" required placeholder="http://astra-host:8000" />
        </label>
        <label>
          API user
          <input v-model="form.user" required placeholder="admin" />
        </label>
        <label>
          API password
          <input v-model="form.pass" type="password" autocomplete="off" />
        </label>
        <button class="primary" type="submit">Add server</button>
      </form>

      <table class="table">
        <thead>
          <tr><th>Name</th><th>URL</th><th>User</th><th>Credentials</th><th></th></tr>
        </thead>
        <tbody>
          <tr v-for="server in servers" :key="server.idx">
            <td><strong>{{ server.name }}</strong></td>
            <td><code>{{ server.url }}</code></td>
            <td>{{ server.user }}</td>
            <td>
              <span :class="['badge', server.pass_set ? 'badge-success' : 'badge-secondary']">
                {{ server.pass_set ? 'password set' : 'no password' }}
              </span>
            </td>
            <td class="actions">
              <button class="link-button" @click="select(server)">Connect</button>
              <button class="link-button danger" @click="removeServer(server)">Remove</button>
            </td>
          </tr>
          <tr v-if="servers.length === 0">
            <td colspan="5" class="text-center text-muted">No Astra servers configured.</td>
          </tr>
        </tbody>
      </table>
    </div>

    <div v-if="selected !== null" class="card">
      <div class="card-head">
        <div>
          <h2>Instance</h2>
          <p class="muted">
            Version: <strong>{{ versionLabel() }}</strong>
            <span v-if="probe?.system" class="muted"> · system status OK</span>
          </p>
        </div>
        <div class="actions" style="display: flex; gap: 0.5rem">
          <button class="secondary" :disabled="loading" @click="refreshStreams">Refresh streams</button>
          <button class="secondary" @click="restartServer">Restart Astra</button>
        </div>
      </div>

      <table class="table">
        <thead>
          <tr><th>ID</th><th>Channel</th><th>Details</th><th></th></tr>
        </thead>
        <tbody>
          <tr v-for="stream in streams" :key="streamId(stream)">
            <td><code>{{ streamId(stream) }}</code></td>
            <td><strong>{{ streamName(stream) }}</strong></td>
            <td class="muted"><code style="font-size: 0.75rem">{{ streamDetails(stream) }}</code></td>
            <td class="actions">
              <button class="link-button" @click="restartStream(streamId(stream))">Restart</button>
              <button class="link-button" @click="toggleStream(streamId(stream))">Toggle</button>
            </td>
          </tr>
          <tr v-if="!loading && streams.length === 0">
            <td colspan="4" class="text-center text-muted">No streams reported by Astra.</td>
          </tr>
        </tbody>
      </table>
    </div>
  </section>
</template>
