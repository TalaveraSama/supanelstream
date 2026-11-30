<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { api, type Server } from '../services/api'

const servers = ref<Server[]>([])
const loading = ref(true)
const error = ref('')
const notice = ref('')
const form = reactive({ name: '', host: '', port: 8090, role: 'edge' as 'main' | 'edge' })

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
    const created = await api.createServer({ ...form, port: Number(form.port) })
    notice.value = `Server ${created.name} created. Heartbeat token (save it now): ${created.heartbeat_token}`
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
          <p class="muted">Main and edge nodes with token-authenticated heartbeat.</p>
        </div>
        <button class="secondary" @click="load">Refresh</button>
      </div>

      <form class="form-grid" @submit.prevent="create">
        <label>
          Name
          <input v-model="form.name" required placeholder="edge-2" />
        </label>
        <label>
          Host
          <input v-model="form.host" required placeholder="10.0.0.12" />
        </label>
        <label>
          Port
          <input v-model.number="form.port" type="number" min="1" max="65535" required />
        </label>
        <label>
          Role
          <select v-model="form.role">
            <option value="edge">Edge</option>
            <option value="main">Main</option>
          </select>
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
            <th>State</th>
            <th>Last heartbeat</th>
            <th class="right">Actions</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="server in servers" :key="server.id">
            <td>{{ server.name }}</td>
            <td><code>{{ server.host }}:{{ server.port }}</code></td>
            <td><span class="pill">{{ server.role }}</span></td>
            <td>
              <span :class="['pill', server.healthy ? 'ok' : 'warn']">
                {{ server.healthy ? 'healthy' : server.enabled ? 'stale' : 'disabled' }}
              </span>
            </td>
            <td>{{ heartbeat(server) }}</td>
            <td class="right">
              <button class="small" @click="toggle(server)">{{ server.enabled ? 'Disable' : 'Enable' }}</button>
              <button class="small" @click="drain(server)">Drain</button>
              <button class="small danger" @click="destroy(server)">Delete</button>
            </td>
          </tr>
          <tr v-if="!loading && servers.length === 0">
            <td colspan="6" class="muted">No servers registered.</td>
          </tr>
          <tr v-if="loading">
            <td colspan="6" class="muted">Loading servers…</td>
          </tr>
        </tbody>
      </table>
    </div>
  </section>
</template>
