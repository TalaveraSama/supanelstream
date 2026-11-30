<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { api, type BackupFile } from '../services/api'

const version = ref('')
const php = ref('')
const backups = ref<BackupFile[]>([])
const error = ref('')
const busy = ref(false)
const maintenance = ref(false)

async function load(): Promise<void> {
  try {
    const info = await api.systemVersion()
    version.value = info.version
    php.value = info.php
    backups.value = (await api.backups()).data
    maintenance.value = (await api.maintenanceStatus()).enabled
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Failed to load system info'
  }
}

async function toggleMaintenance(): Promise<void> {
  const next = !maintenance.value
  if (next && !window.confirm('Enable maintenance mode? API calls will return 503 until disabled.')) return
  maintenance.value = (await api.setMaintenance(next)).enabled
}

async function create(): Promise<void> {
  busy.value = true
  try {
    await api.createBackup()
    await load()
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Backup failed'
  } finally {
    busy.value = false
  }
}

async function download(file: BackupFile): Promise<void> {
  const blob = await api.downloadBackup(file.name)
  const link = document.createElement('a')
  link.href = URL.createObjectURL(blob)
  link.download = file.name
  link.click()
  URL.revokeObjectURL(link.href)
}

async function verify(file: BackupFile): Promise<void> {
  const result = await api.verifyBackup(file.name)
  window.alert(result.ok ? `Backup OK: ${result.entries} entries.` : `Backup invalid: ${result.error ?? 'unknown error'}`)
}

function size(bytes: number): string {
  return `${(bytes / 1024 / 1024).toFixed(2)} MB`
}

onMounted(load)
</script>

<template>
  <section class="stack">
    <div v-if="error" class="error">{{ error }}</div>

    <div class="card">
      <div class="card-head">
        <div>
          <h2>System</h2>
          <p class="muted">Version {{ version }} · PHP {{ php }}</p>
        </div>
        <button class="primary" :disabled="busy" @click="create">{{ busy ? 'Creating…' : 'Create backup' }}</button>
        <button :class="maintenance ? 'danger' : 'secondary'" @click="toggleMaintenance">
          {{ maintenance ? 'Disable maintenance' : 'Enable maintenance' }}
        </button>
      </div>
      <p class="muted">Backups are PostgreSQL custom dumps stored locally. Download them before a release.</p>
      <p v-if="maintenance" class="notice">Maintenance mode is active: API calls return 503 until disabled.</p>
    </div>

    <div class="card">
      <table class="table">
        <thead><tr><th>Name</th><th>Size</th><th>Created</th><th class="right">Actions</th></tr></thead>
        <tbody>
          <tr v-for="file in backups" :key="file.name">
            <td><code>{{ file.name }}</code></td>
            <td>{{ size(file.size) }}</td>
            <td>{{ new Date(file.created_at).toLocaleString() }}</td>
            <td class="right">
              <button class="small" @click="verify(file)">Verify</button>
              <button class="small" @click="download(file)">Download</button>
            </td>
          </tr>
          <tr v-if="backups.length === 0"><td colspan="4" class="muted">No backups yet.</td></tr>
        </tbody>
      </table>
    </div>
  </section>
</template>
