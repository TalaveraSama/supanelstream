<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { api, type Server } from '../services/api'

const servers = ref<Server[]>([])
const loading = ref(true)
const error = ref('')
const notice = ref('')
const installingId = ref('')
const form = reactive({
  name: '',
  host: '',
  port: 8090,
  role: 'lb' as 'main' | 'lb',
  ssh_port: 22,
  ssh_user: 'root',
})

async function load(): Promise<void> {
  loading.value = true
  try {
    const response = await api.servers()
    servers.value = response.data
    error.value = ''
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Failed to load servers'
  } finally {
    loading.value = false
  }
}

async function create(): Promise<void> {
  if (!form.name.trim() || !form.host.trim()) return
  try {
    const created = await api.createServer({
      ...form,
      port: Number(form.port),
      ssh_port: Number(form.ssh_port),
    })
    notice.value = `Server ${created.name} (${created.role}) created. Heartbeat token (save it now): ${created.heartbeat_token}`
    form.name = ''
    form.host = ''
    await load()
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Failed to create server'
  }
}

async function toggle(server: Server): Promise<void> {
  await api.updateServer(server.id, { enabled: !server.enabled })
  await load()
}

async function install(server: Server): Promise<void> {
  installingId.value = server.id
  notice.value = ''
  try {
    const result = await api.installServer(server.id)
    notice.value = `Install check ${result.install_status}: ${result.install_detail ?? ''}`
    await load()
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Install check failed'
  } finally {
    installingId.value = ''
  }
}

async function drain(server: Server): Promise<void> {
  if (!window.confirm(`Drain ${server.name}? The LB stops sending traffic to it.`)) return
  await api.drainServer(server.id)
  await load()
}

async function destroy(server: Server): Promise<void> {
  if (!window.confirm(`Delete server ${server.name}?`)) return
  await api.deleteServer(server.id)
  await load()
}

function heartbeat(server: Server): string {
  if (!server.last_seen_at) return 'never'
  const seconds = Math.max(0, Math.floor(Date.now() / 1000 - Date.parse(server.last_seen_at) / 1000))
  return `${seconds}s ago`
}

function installLabel(server: Server): string {
  if (server.install_status === 'installed') return 'installed'
  if (server.install_status === 'failed') return 'failed'
  if (server.install_status === 'pending') return 'pending'
  return '—'
}

function statsLine(server: Server): string {
  if (!server.stats) return '—'
  const parts: string[] = []
  const stats = server.stats
  if (typeof stats.cpu_percent === 'number') parts.push(`cpu ${Math.round(stats.cpu_percent)}%`)
  if (typeof stats.memory_percent === 'number') parts.push(`mem ${Math.round(stats.memory_percent)}%`)
  if (typeof stats.disk_percent === 'number') parts.push(`disk ${Math.round(stats.disk_percent)}%`)
  if (typeof stats.connections === 'number') parts.push(`${Math.round(stats.connections)} conn`)
  if (typeof stats.bandwidth_mbps === 'number') parts.push(`${stats.bandwidth_mbps.toFixed(1)} Mbps`)
  return parts.length > 0 ? parts.join(' · ') : '—'
}

onMounted(load)
</script>

<template>
  <section class="stack">
    <div v-if="error" class="error">{{ error }}</div>
    <div v-if="notice" class="notice">{{ notice }}</div>

    <div class="card">
      <div class="card-head">
        <div>
          <h2>Servers</h2>
          <p class="muted">
            Main (panel host) and load balancers (lb). Register a node, run the
            install check, then assign streams to it — XUI One style.
          </p>
        </div>
        <button class="secondary" @click="load">Refresh</button>
      </div>

      <form class="form-grid" @submit.prevent="create">
        <label>
          Name
          <input v-model="form.name" required placeholder="lb-1" />
        </label>
        <label>
          Host
          <input v-model="form.host" required placeholder="10.0.0.12" />
        </label>
        <label>
          Stream port
          <input v-model.number="form.port" type="number" min="1" max="65535" required />
        </label>
        <label>
          Role
          <select v-model="form.role">
            <option value="lb">LB (load balancer)</option>
            <option value="main">Main</option>
          </select>
        </label>
        <label>
          SSH port
          <input v-model.number="form.ssh_port" type="number" min="1" max="65535" required />
        </label>
        <label>
          SSH user
          <input v-model="form.ssh_user" required placeholder="root" />
        </label>
        <button class="primary" type="submit">Add server</button>
      </form>
    </div>

    <div class="card">
      <table class="table">
        <thead>
          <tr>
            <th>Name</th>
            <th>Endpoint</th>
            <th>Role</th>
            <th>Install</th>
            <th>State</th>
            <th>Heartbeat</th>
            <th>Stats</th>
            <th class="right">Actions</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="server in servers" :key="server.id">
            <td>
              {{ server.name }}
              <small class="muted"> · {{ server.streams_assigned }} streams</small>
            </td>
            <td><code>{{ server.host }}:{{ server.port }}</code></td>
            <td>
              <span :class="['pill', server.role === 'main' ? 'ok' : '']">{{ server.role }}</span>
            </td>
            <td>
              <span
                :class="[
                  'pill',
                  server.install_status === 'installed' ? 'ok' : server.install_status === 'failed' ? 'warn' : '',
                ]"
                :title="server.install_detail ?? ''"
              >
                {{ installLabel(server) }}
              </span>
            </td>
            <td>
              <span :class="['pill', server.healthy ? 'ok' : 'warn']">
                {{ server.healthy ? 'healthy' : server.enabled ? 'stale' : 'disabled' }}
              </span>
            </td>
            <td>{{ heartbeat(server) }}</td>
            <td><small>{{ statsLine(server) }}</small></td>
            <td class="right">
              <button
                class="small"
                :disabled="installingId === server.id"
                @click="install(server)"
              >
                {{ installingId === server.id ? 'Checking…' : 'Install' }}
              </button>
              <button class="small" @click="toggle(server)">{{ server.enabled ? 'Disable' : 'Enable' }}</button>
              <button class="small" @click="drain(server)">Drain</button>
              <button class="small danger" @click="destroy(server)">Delete</button>
            </td>
          </tr>
          <tr v-if="!loading && servers.length === 0">
            <td colspan="8" class="muted">No servers registered.</td>
          </tr>
          <tr v-if="loading">
            <td colspan="8" class="muted">Loading servers…</td>
          </tr>
        </tbody>
      </table>
    </div>
  </section>
</template>
