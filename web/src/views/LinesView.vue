<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { api, type Bouquet, type Line, type Reseller } from '../services/api'
import Pagination from '../components/Pagination.vue'

const lines = ref<Line[]>([])
const resellers = ref<Reseller[]>([])
const bouquets = ref<Bouquet[]>([])
const bouquetLine = ref<Line | null>(null)
const lineBouquetIds = ref<string[]>([])
const loading = ref(true)
const error = ref('')
const showForm = ref(false)
const page = ref(1)
const total = ref(0)
const perPage = 15
const createdSecret = ref<{ username: string; secret: string } | null>(null)
const selected = ref<string[]>([])
const allSelected = computed(() => lines.value.length > 0 && lines.value.every((line) => selected.value.includes(line.id)))
const form = reactive({
  username: '',
  password: '',
  max_connections: 1,
  connection_policy: 'reject',
  allowed_ips: '',
  allowed_user_agents: '',
  expires_at: '',
  owner_id: '',
})

const activeCount = computed(() => lines.value.filter((line) => line.status === 'active').length)

async function load(): Promise<void> {
  loading.value = true
  try {
    const response = await api.lines(page.value, perPage)
    lines.value = response.data
    total.value = response.meta.total
    try {
      resellers.value = (await api.resellers()).data
    } catch {
      resellers.value = []
    }
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Failed to load lines'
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
    const line = await api.createLine({
      username: form.username,
      password: form.password,
      max_connections: form.max_connections,
      connection_policy: form.connection_policy,
      allowed_ips: splitRules(form.allowed_ips),
      allowed_user_agents: splitRules(form.allowed_user_agents),
      expires_at: form.expires_at || null,
      owner_id: form.owner_id || null,
    })
    createdSecret.value = { username: line.username, secret: line.secret }
    form.username = ''
    form.password = ''
    form.connection_policy = 'reject'
    form.allowed_ips = ''
    form.allowed_user_agents = ''
    form.expires_at = ''
    form.owner_id = ''
    showForm.value = false
    await load()
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Failed to create line'
  }
}

async function toggle(line: Line): Promise<void> {
  await api.updateLine(line.id, { status: line.status === 'active' ? 'disabled' : 'active' })
  await load()
}

function toggleSelect(id: string): void {
  selected.value = selected.value.includes(id)
    ? selected.value.filter((item) => item !== id)
    : [...selected.value, id]
}

function toggleAll(): void {
  selected.value = allSelected.value ? [] : lines.value.map((line) => line.id)
}

async function bulk(action: 'enable' | 'disable'): Promise<void> {
  if (selected.value.length === 0) return
  await api.bulkLines(selected.value, action)
  selected.value = []
  await load()
}

async function editLimit(line: Line): Promise<void> {
  const raw = window.prompt('Max connections (1–100)', String(line.max_connections))
  if (raw === null) return
  await api.updateLine(line.id, { max_connections: Number(raw) })
  await load()
}

async function editPolicy(line: Line): Promise<void> {
  const policy = window.prompt('Connection policy: reject or rotate', line.connection_policy)
  if (policy === null) return
  await api.updateLine(line.id, { connection_policy: policy.trim() })
  await load()
}

async function editRules(line: Line): Promise<void> {
  const ips = window.prompt('Allowed IP/CIDR, comma separated (empty = all)', line.allowed_ips.join(', '))
  if (ips === null) return
  const agents = window.prompt('Allowed user-agent regex, comma separated (empty = all)', line.allowed_user_agents.join(', '))
  if (agents === null) return
  await api.updateLine(line.id, { allowed_ips: splitRules(ips), allowed_user_agents: splitRules(agents) })
  await load()
}

function splitRules(value: string): string[] {
  return value.split(/[\n,]+/).map((rule) => rule.trim()).filter(Boolean)
}

async function remove(line: Line): Promise<void> {
  if (!window.confirm(`Delete line ${line.username}?`)) return
  await api.deleteLine(line.id)
  await load()
}

function formatDate(value: string | null): string {
  return value ? new Date(value).toLocaleDateString() : 'Never'
}

async function openBouquets(line: Line): Promise<void> {
  bouquetLine.value = line
  const [all, assigned] = await Promise.all([api.bouquets(), api.lineBouquets(line.id)])
  bouquets.value = all.data
  lineBouquetIds.value = assigned.data.map((bouquet) => bouquet.id)
}

async function toggleBouquet(bouquet: Bouquet): Promise<void> {
  if (!bouquetLine.value) return
  const assigned = lineBouquetIds.value.includes(bouquet.id)
  const response = assigned
    ? await api.removeLineBouquet(bouquetLine.value.id, bouquet.id)
    : await api.addLineBouquet(bouquetLine.value.id, bouquet.id)
  lineBouquetIds.value = response.data.map((item) => item.id)
}

onMounted(load)
</script>

<template>
  <section class="stack">
    <div v-if="error" class="error">{{ error }}</div>
    <div v-if="createdSecret" class="notice">
      <strong>Line created.</strong>
      Save these credentials now — the secret is not stored in clear text.
      <code>{{ createdSecret.username }} / {{ createdSecret.secret }}</code>
      <button class="link-button" @click="createdSecret = null">Dismiss</button>
    </div>

    <div class="card">
      <div class="card-head">
        <div>
          <h2>Lines</h2>
          <p class="muted">{{ activeCount }} active of {{ lines.length }}</p>
        </div>
        <button class="primary" @click="showForm = !showForm">{{ showForm ? 'Cancel' : 'New line' }}</button>
      </div>

      <form v-if="showForm" class="form-grid" @submit.prevent="create">
        <label>
          Username
          <input v-model="form.username" required minlength="3" pattern="[A-Za-z0-9_.\-]+" />
        </label>
        <label>
          Password
          <input v-model="form.password" type="text" minlength="8" required />
        </label>
        <label>
          Max connections
          <input v-model.number="form.max_connections" type="number" min="1" max="100" />
        </label>
        <label>
          Connection policy
          <select v-model="form.connection_policy">
            <option value="reject">Reject extra connections</option>
            <option value="rotate">Rotate oldest session</option>
          </select>
        </label>
        <label>
          Allowed IPs / CIDR
          <input v-model="form.allowed_ips" placeholder="203.0.113.0/24, 198.51.100.7" />
        </label>
        <label>
          Allowed user-agents
          <input v-model="form.allowed_user_agents" placeholder="#VLC#i, Mozilla/5.0" />
        </label>
        <label>
          Expires
          <input v-model="form.expires_at" type="date" />
        </label>
        <label>
          Owner
          <select v-model="form.owner_id">
            <option value="">Unassigned</option>
            <option v-for="reseller in resellers" :key="reseller.id" :value="reseller.id">{{ reseller.email }}</option>
          </select>
        </label>
        <button class="primary" type="submit">Create line</button>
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
            <th>Username</th>
            <th>Status</th>
            <th>Connections</th>
            <th>Expires</th>
            <th>Owner</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="line in lines" :key="line.id">
            <td><input type="checkbox" :checked="selected.includes(line.id)" @change="toggleSelect(line.id)" /></td>
            <td><strong>{{ line.username }}</strong></td>
            <td><span :class="['badge', line.status]">{{ line.status }}</span></td>
            <td>{{ line.max_connections }} · {{ line.connection_policy }}</td>
            <td>{{ formatDate(line.expires_at) }}</td>
            <td class="muted">{{ line.owner_email || '—' }}</td>
            <td class="actions">
              <button class="link-button" @click="openBouquets(line)">Bouquets</button>
              <button class="link-button" @click="editLimit(line)">Limit</button>
              <button class="link-button" @click="editPolicy(line)">Policy</button>
              <button class="link-button" @click="editRules(line)">Rules</button>
              <button class="link-button" @click="toggle(line)">{{ line.status === 'active' ? 'Disable' : 'Enable' }}</button>
              <button class="link-button danger" @click="remove(line)">Delete</button>
            </td>
          </tr>
          <tr v-if="!loading && lines.length === 0">
            <td colspan="6" class="muted">No lines yet.</td>
          </tr>
        </tbody>
      </table>
      <Pagination :page="page" :total="total" :per-page="perPage" @update:page="changePage" />
    </div>

    <div v-if="bouquetLine" class="card">
      <div class="card-head">
        <div>
          <h2>Bouquets · {{ bouquetLine.username }}</h2>
          <p class="muted">If no bouquet is assigned, the line sees the whole tenant catalog.</p>
        </div>
        <button class="link-button" @click="bouquetLine = null">Close</button>
      </div>
      <div class="chips">
        <label v-for="bouquet in bouquets" :key="bouquet.id" class="chip">
          <input
            type="checkbox"
            :checked="lineBouquetIds.includes(bouquet.id)"
            @change="toggleBouquet(bouquet)"
          />
          {{ bouquet.name }}
        </label>
        <span v-if="bouquets.length === 0" class="muted">No bouquets created yet.</span>
      </div>
    </div>
  </section>
</template>
