<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { api, type EngineOverview, type GatewayStats, type Line, type Stream } from '../services/api'

const lines = ref<Line[]>([])
const streams = ref<Stream[]>([])
const engine = ref<EngineOverview | null>(null)
const gateway = ref<GatewayStats | null>(null)
const loading = ref(true)
const error = ref('')

onMounted(async () => {
  try {
    const [lineResponse, streamResponse] = await Promise.all([api.lines(), api.streams()])
    lines.value = lineResponse.data
    streams.value = streamResponse.data
    error.value = ''
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Failed to load dashboard'
  } finally {
    loading.value = false
  }

  // Engine and gateway totals are optional: the dashboard still works on a
  // stack without the running engine.
  try {
    engine.value = await api.engineOverview()
    if (engine.value?.gateway_url) {
      gateway.value = await api.gatewayStats(engine.value.gateway_url)
    }
  } catch {
    engine.value = null
    gateway.value = null
  }
})

function count(status: string): number {
  return lines.value.filter((line) => line.status === status).length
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
</script>

<template>
  <section class="stack">
    <div v-if="error" class="error">{{ error }}</div>
    <div class="grid cards">
      <article class="card">
        <p class="muted">Lines</p>
        <strong class="metric">{{ loading ? '—' : lines.length }}</strong>
        <small>{{ count('active') }} active · {{ count('expired') }} expired</small>
      </article>
      <article class="card">
        <p class="muted">Streams</p>
        <strong class="metric">{{ loading ? '—' : streams.length }}</strong>
        <small>{{ streams.filter((stream) => stream.enabled).length }} enabled</small>
      </article>
      <article class="card">
        <p class="muted">Engine running</p>
        <strong class="metric">{{ engine ? engine.summary.running : '—' }}</strong>
        <small>{{ engine ? `${engine.summary.offline} offline · restart ≤60 s` : 'engine overview' }}</small>
      </article>
      <article class="card">
        <p class="muted">Bandwidth</p>
        <strong class="metric">{{ gateway ? formatBytes(gateway.bytes) : '—' }}</strong>
        <small>{{ gateway ? `${gateway.requests} requests served` : 'data plane totals' }}</small>
      </article>
    </div>

    <div class="card">
      <div class="card-head">
        <div>
          <h2>Recent streams</h2>
          <p class="muted">Newest first</p>
        </div>
        <router-link to="/streams" class="link-button">Manage</router-link>
      </div>
      <table class="table">
        <thead>
          <tr>
            <th>Name</th>
            <th>Kind</th>
            <th>Status</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="stream in streams.slice(0, 6)" :key="stream.id">
            <td>{{ stream.name }}</td>
            <td><span class="pill">{{ stream.kind }}</span></td>
            <td>
              <span :class="['dot', stream.enabled ? 'on' : 'off']"></span>
              {{ stream.enabled ? 'Enabled' : 'Disabled' }}
            </td>
            <td class="right"><router-link :to="`/streams/${stream.id}/player`" class="link-button">Play</router-link></td>
          </tr>
          <tr v-if="!loading && streams.length === 0">
            <td colspan="4" class="muted">No streams yet.</td>
          </tr>
        </tbody>
      </table>
    </div>
  </section>
</template>
