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
const probe = ref<{ ok: boolean; error: string | null; status_code: number } | null>(null)
const sessionsFor = ref<{ name: string; count: number } | null>(null)
const loading = ref(false)
const error = ref('')
const notice = ref('')
const form = reactive({ name: '', url: '', user: '', pass: '' })

async function load(): Promise<void> {
  error.value = ''
  try {
    servers.value = (await api.flussonicServers()).servers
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
    await api.flussonicAddServer({ ...form })
    Object.assign(form, { name: '', url: '', user: '', pass: '' })
    await load()
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Failed to add server'
  }
}

async function removeServer(server: Server): Promise<void> {
  if (!window.confirm(`Remove Flussonic server ${server.name}?`)) return
  await api.flussonicDeleteServer(server.idx)
  await load()
}

async function select(server: Server): Promise<void> {
  selected.value = server.idx
  error.value = ''
  notice.value = ''
  sessionsFor.value = null
  loading.value = true
  try {
    probe.value = await api.flussonicProbe(server.idx)
    streams.value = (await api.flussonicStreams(server.idx)).streams
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Failed to reach Flussonic'
  } finally {
    loading.value = false
  }
}

async function refresh(): Promise<void> {
  const server = servers.value.find((s) => s.idx === selected.value)
  if (server) await select(server)
}

async function restartStream(name: string): Promise<void> {
  if (selected.value === null) return
  try {
    await api.flussonicRestartStream(selected.value, name)
    notice.value = `Restarted ${name}`
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Restart failed'
  }
}

async function reloadConfig(): Promise<void> {
  if (selected.value === null) return
  if (!window.confirm('Reload the Flussonic configuration?')) return
  try {
    await api.flussonicReload(selected.value)
    notice.value = 'Reload requested.'
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Reload failed'
  }
}

async function showSessions(name: string): Promise<void> {
  if (selected.value === null) return
  try {
    const result = await api.flussonicSessions(selected.value, name)
    sessionsFor.value = { name, count: result.sessions.length }
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Sessions query failed'
  }
}

function streamName(stream: Record<string, unknown>): string {
  return String(stream.name ?? stream.uri ?? '')
}

function streamField(stream: Record<string, unknown>, ...keys: string[]): string {
  for (const key of keys) {
    const value = stream[key]
    if (value !== undefined && value !== null && value !== '') {
      return typeof value === 'object' ? JSON.stringify(value) : String(value)
    }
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
          <h2>Flussonic servers</h2>
          <p class="muted">HTTP API with the view_auth / edit_auth credentials of flussonic.conf.</p>
        </div>
      </div>

      <form class="form-grid" @submit.prevent="addServer">
        <label>
          Name
          <input v-model="form.name" required placeholder="flussonic-1" />
        </label>
        <label>
          URL
          <input v-model="form.url" required placeholder="http://flussonic-host:8080" />
        </label>
        <label>
          API user
          <input v-model="form.user" required placeholder="edit" />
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
            <td colspan="5" class="text-center text-muted">No Flussonic servers configured.</td>
          </tr>
        </tbody>
      </table>
    </div>

    <div v-if="selected !== null" class="card">
      <div class="card-head">
        <div>
          <h2>Streams</h2>
          <p class="muted">
            Status:
            <span :class="['badge', probe?.ok ? 'badge-success' : 'badge-danger']">
              {{ probe?.ok ? 'reachable' : probe?.error ?? 'unknown' }}
            </span>
            <span v-if="sessionsFor" class="muted">
              · {{ sessionsFor.count }} sessions on “{{ sessionsFor.name }}”
            </span>
          </p>
        </div>
        <div class="actions" style="display: flex; gap: 0.5rem">
          <button class="secondary" :disabled="loading" @click="refresh">Refresh</button>
          <button class="secondary" @click="reloadConfig">Reload config</button>
        </div>
      </div>

      <table class="table">
        <thead>
          <tr><th>Stream</th><th>State</th><th>Clients</th><th>Details</th><th></th></tr>
        </thead>
        <tbody>
          <tr v-for="stream in streams" :key="streamName(stream)">
            <td><strong>{{ streamName(stream) }}</strong></td>
            <td>
              <span
                :class="[
                  'badge',
                  String(stream.disabled ?? stream.enabled ?? '') === 'true' || stream.disabled === true
                    ? 'badge-secondary'
                    : 'badge-success',
                ]"
              >
                {{ stream.disabled === true ? 'disabled' : 'active' }}
              </span>
            </td>
            <td>{{ streamField(stream, 'clients', 'sessions', 'connections') }}</td>
            <td class="muted">
              <code style="font-size: 0.75rem">{{ streamField(stream, 'uri', 'input', 'url') }}</code>
            </td>
            <td class="actions">
              <button class="link-button" @click="restartStream(streamName(stream))">Restart</button>
              <button class="link-button" @click="showSessions(streamName(stream))">Sessions</button>
            </td>
          </tr>
          <tr v-if="!loading && streams.length === 0">
            <td colspan="5" class="text-center text-muted">No streams reported by Flussonic.</td>
          </tr>
        </tbody>
      </table>
    </div>
  </section>
</template>
