<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import {
  api,
  type EngineOverview,
  type EngineStreamRow,
  type GatewayStats,
} from '../services/api'

const overview = ref<EngineOverview | null>(null)
const gateway = ref<GatewayStats | null>(null)
const loading = ref(true)
const error = ref('')
const busyId = ref('')
const notice = ref('')

let timer: number | undefined

const summary = computed(() => overview.value?.summary ?? null)
const rows = computed(() => overview.value?.data ?? [])
const serverRows = computed(() => overview.value?.servers ?? [])

function serverStats(server: (typeof serverRows.value)[number]): string {
  if (!server.stats) return 'no stats yet'
  const parts: string[] = []
  const stats = server.stats
  if (typeof stats.cpu_percent === 'number') parts.push(`cpu ${Math.round(stats.cpu_percent)}%`)
  if (typeof stats.memory_percent === 'number') parts.push(`mem ${Math.round(stats.memory_percent)}%`)
  if (typeof stats.connections === 'number') parts.push(`${Math.round(stats.connections)} conn`)
  if (typeof stats.bandwidth_mbps === 'number') parts.push(`${stats.bandwidth_mbps.toFixed(1)} Mbps`)
  return parts.length > 0 ? parts.join(' · ') : 'no stats yet'
}

async function load(): Promise<void> {
  try {
    overview.value = await api.engineOverview()
    error.value = ''
    if (overview.value?.gateway_url) {
      try {
        gateway.value = await api.gatewayStats(overview.value.gateway_url)
      } catch {
        gateway.value = null
      }
    }
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Failed to load engine overview'
  } finally {
    loading.value = false
  }
}

async function act(row: EngineStreamRow, action: 'start' | 'stop'): Promise<void> {
  busyId.value = row.id
  notice.value = ''
  try {
    const result = action === 'start' ? await api.engineStart(row.id) : await api.engineStop(row.id)
    notice.value = `${row.name}: ${result.decision}`
    await load()
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Engine action failed'
  } finally {
    busyId.value = ''
  }
}

async function startVod(row: EngineStreamRow): Promise<void> {
  busyId.value = row.id
  notice.value = ''
  try {
    const result = await api.engineVodStart(row.id)
    notice.value = `${row.name}: VOD job ${result.job.status}`
    await load()
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'VOD start failed'
  } finally {
    busyId.value = ''
  }
}

function statusClass(status: string): string {
  return `engine-pill engine-${status}`
}

function fps(progress: EngineStreamRow['progress']): string {
  if (!progress?.fps) return '—'
  return `${Number(progress.fps).toFixed(1)} fps`
}

function bitrate(progress: EngineStreamRow['progress']): string {
  return progress?.bitrate ? String(progress.bitrate).replace('kbits/s', ' kbps') : '—'
}

function speed(progress: EngineStreamRow['progress']): string {
  return progress?.speed ? String(progress.speed) : '—'
}

function offlineSeconds(row: EngineStreamRow): number | null {
  if (!row.state.offlineSince) return null
  return Math.max(0, Math.floor(Date.now() / 1000 - row.state.offlineSince))
}

function formatBytes(bytes: number | undefined): string {
  if (!bytes) return '0 B'
  const units = ['B', 'KB', 'MB', 'GB', 'TB']
  let value = bytes
  let unit = 0
  while (value >= 1024 && unit < units.length - 1) {
    value /= 1024
    unit++
  }
  return `${value.toFixed(value >= 100 || unit === 0 ? 0 : 1)} ${units[unit]}`
}

onMounted(() => {
  load()
  timer = window.setInterval(load, 15000)
})

onBeforeUnmount(() => {
  if (timer) window.clearInterval(timer)
})
</script>

<template>
  <section class="stack">
    <div v-if="error" class="error">{{ error }}</div>
    <div v-if="notice" class="notice">{{ notice }}</div>

    <div class="grid cards">
      <article class="card">
        <p class="muted">Running</p>
        <strong class="metric">{{ summary ? summary.running : '—' }}</strong>
        <small>{{ summary ? `${summary.streams} streams` : 'engine' }}</small>
      </article>
      <article class="card">
        <p class="muted">Offline</p>
        <strong class="metric">{{ summary ? summary.offline : '—' }}</strong>
        <small>dead process, placeholder served</small>
      </article>
      <article class="card">
        <p class="muted">VOD queue</p>
        <strong class="metric">{{ summary ? summary.vod_queued : '—' }}</strong>
        <small>
          <template v-if="summary?.vod_active">copying → {{ summary.vod_active.target.split('/').pop() }}</template>
          <template v-else>idle worker</template>
        </small>
      </article>
      <article class="card">
        <p class="muted">Served</p>
        <strong class="metric">{{ gateway ? formatBytes(gateway.bytes) : '—' }}</strong>
        <small>{{ gateway ? `${gateway.requests} requests · ${gateway.cache_hits} cache hits` : 'gateway totals' }}</small>
      </article>
    </div>

    <div class="card" v-if="serverRows.length > 0">
      <div class="card-head">
        <div>
          <h2>Streaming servers</h2>
          <p class="muted">
            Main + LB nodes with heartbeat, install state and per-server stream counts.
          </p>
        </div>
        <router-link to="/servers" class="link-button">Manage servers</router-link>
      </div>
      <div class="grid cards engine-gw">
        <div class="card" v-for="server in serverRows" :key="server.id">
          <p class="muted">
            {{ server.name }}
            <span :class="['pill', server.role === 'main' ? 'ok' : '']">{{ server.role }}</span>
          </p>
          <strong class="metric">
            {{ server.streams_running }}<small style="font-size: 0.5em"> / {{ server.streams_assigned }}</small>
          </strong>
          <small>
            streams running
            <span :class="['pill', server.healthy ? 'ok' : 'warn']">
              {{ server.healthy ? 'healthy' : 'stale' }}
            </span>
          </small>
          <small class="muted">{{ serverStats(server) }}</small>
        </div>
      </div>
    </div>

    <div class="card">
      <div class="card-head">
        <div>
          <h2>Stream engine</h2>
          <p class="muted">
            Restart after recovery in 60 s · offline window escalates at
            {{ summary?.offline_escalation_seconds ?? 150 }} s · back-off cap
            {{ summary?.backoff_cap_seconds ?? 900 }} s
          </p>
        </div>
        <button class="primary" @click="load">Refresh</button>
      </div>

      <table class="table">
        <thead>
          <tr>
            <th>Stream</th>
            <th>Kind</th>
            <th>State</th>
            <th>Process</th>
            <th>Progress</th>
            <th>VOD</th>
            <th class="right">Actions</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="row in rows" :key="row.id">
            <td>
              <router-link :to="`/streams/${row.id}/player`" class="link-button">{{ row.name }}</router-link>
              <small v-if="row.servers && row.servers.length > 0" class="muted">
                ·
                <span
                  v-for="node in row.servers"
                  :key="node.id"
                  :class="['pill', node.status === 'online' ? 'ok' : 'warn']"
                  :title="`${node.name} (${node.role})`"
                >{{ node.name }}</span>
              </small>
              <small v-if="row.state.prolonged" class="engine-prolonged">
                offline {{ offlineSeconds(row) }} s (≥150 s, escalation active)
              </small>
            </td>
            <td><span class="pill">{{ row.kind }}</span></td>
            <td>
              <span :class="statusClass(row.state.status)">{{ row.state.status }}</span>
              <small v-if="row.state.backoff_seconds" class="muted">
                back-off {{ row.state.backoff_seconds }} s · {{ row.state.restartFailures }} failures
              </small>
            </td>
            <td>
              <span v-if="row.state.running">pid {{ row.state.pid }}</span>
              <span v-else class="muted">no process</span>
            </td>
            <td>
              <template v-if="row.progress">
                <span class="engine-progress-values">{{ fps(row.progress) }} · {{ bitrate(row.progress) }} · {{ speed(row.progress) }}</span>
                <span class="engine-progress">{{ row.progress.frame ?? 0 }} frames</span>
              </template>
              <span v-else class="muted">no report</span>
            </td>
            <td>
              <template v-if="row.vod">
                <span :class="['pill', `vod-${row.vod.status}`]">{{ row.vod.status }}</span>
                <small class="muted">{{ row.vod.target.split('/').pop() }}</small>
              </template>
              <span v-else class="muted">—</span>
            </td>
            <td class="right">
              <button
                class="primary small"
                :disabled="busyId === row.id"
                @click="act(row, 'start')"
              >Start</button>
              <button
                class="small"
                :disabled="busyId === row.id || !row.state.pid"
                @click="act(row, 'stop')"
              >Stop</button>
              <button
                v-if="row.kind === 'movie'"
                class="small"
                :disabled="busyId === row.id"
                @click="startVod(row)"
              >VOD start</button>
            </td>
          </tr>
          <tr v-if="!loading && rows.length === 0">
            <td colspan="7" class="muted">No streams to reconcile. Create a stream first.</td>
          </tr>
          <tr v-if="loading">
            <td colspan="7" class="muted">Loading engine state…</td>
          </tr>
        </tbody>
      </table>
    </div>

    <div class="card" v-if="gateway">
      <div class="card-head">
        <div>
          <h2>Data plane totals</h2>
          <p class="muted">uptime {{ Math.floor(gateway.uptime_seconds / 60) }} min · {{ gateway.errors }} errors ·
            {{ gateway.offline_fallbacks }} offline fallbacks served</p>
        </div>
        <span class="pill">/v1/stats</span>
      </div>
      <div class="grid cards engine-gw">
        <div class="card"><p class="muted">Requests</p><strong class="metric">{{ gateway.requests }}</strong></div>
        <div class="card"><p class="muted">Cache hits</p><strong class="metric">{{ gateway.cache_hits }}</strong></div>
        <div class="card"><p class="muted">Cache misses</p><strong class="metric">{{ gateway.cache_misses }}</strong></div>
        <div class="card"><p class="muted">Bytes out</p><strong class="metric">{{ formatBytes(gateway.bytes) }}</strong></div>
      </div>
    </div>
  </section>
</template>
