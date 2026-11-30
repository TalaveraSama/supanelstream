<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { api } from '../services/api'

interface Preview {
  ok: boolean
  error?: string
  tables?: string[]
  detected?: Record<string, string | null>
  counts?: {
    categories: number
    streams_total: number
    streams_supported: number
    streams_unsupported_source: number
    streams_by_kind: { live: number; movie: number; series: number }
    bouquets: number
    users: number
  }
  warnings?: string[]
  dry_run?: boolean
}

interface ImportResult extends Preview {
  categories_created?: number
  streams_created?: number
  streams_skipped?: number
  bouquets_created?: number
  bouquet_items?: number
  lines_created?: number
  lines_skipped?: number
  line_bouquets?: number
  passwords_generated?: Array<{ username: string; password: string }>
}

const config = reactive({ host: '', port: 3306, database: '', user: '', password: '' })
const passwordSet = ref(false)
const testing = ref(false)
const testResult = ref<{ ok: boolean; version: string | null; error: string | null; tables: string[] } | null>(null)
const preview = ref<Preview | null>(null)
const importResult = ref<ImportResult | null>(null)
const busy = ref(false)
const error = ref('')
const notice = ref('')

async function load(): Promise<void> {
  error.value = ''
  try {
    const saved = await api.xuiConfig()
    config.host = saved.host
    config.port = saved.port
    config.database = saved.database
    config.user = saved.user
    passwordSet.value = saved.password_set
    config.password = ''
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Failed to load config'
  }
}

async function save(): Promise<void> {
  error.value = ''
  notice.value = ''
  try {
    const body: Record<string, unknown> = {
      host: config.host,
      port: config.port,
      database: config.database,
      user: config.user,
    }
    if (config.password) body.password = config.password
    const saved = await api.xuiSaveConfig(body as { host: string; port: number; database: string; user: string; password?: string })
    passwordSet.value = saved.password_set
    config.password = ''
    notice.value = 'Connection saved.'
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Failed to save config'
  }
}

async function test(): Promise<void> {
  error.value = ''
  testing.value = true
  testResult.value = null
  try {
    testResult.value = await api.xuiTest()
    if (testResult.value.ok) notice.value = `Connected (MySQL ${testResult.value.version ?? '?'}, ${testResult.value.tables.length} tables).`
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Connection test failed'
  } finally {
    testing.value = false
  }
}

async function runPreview(): Promise<void> {
  error.value = ''
  notice.value = ''
  busy.value = true
  preview.value = null
  try {
    preview.value = (await api.xuiPreview()) as Preview
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Preview failed'
  } finally {
    busy.value = false
  }
}

async function runImport(dryRun: boolean): Promise<void> {
  error.value = ''
  notice.value = ''
  if (!dryRun && !window.confirm('Import into this panel? Existing rows with the same usernames/ids are skipped.')) return
  busy.value = true
  importResult.value = null
  try {
    importResult.value = (await api.xuiImport(dryRun)) as ImportResult
    if (!dryRun && importResult.value.ok) notice.value = 'Import finished.'
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Import failed'
  } finally {
    busy.value = false
  }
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
          <h2>XUI.one database connection</h2>
          <p class="muted">Read-only access to the MySQL/MariaDB database of your XUI.one panel.</p>
        </div>
        <div class="actions" style="display: flex; gap: 0.5rem">
          <button class="secondary" :disabled="testing" @click="test">Test connection</button>
          <button class="primary" @click="save">Save</button>
        </div>
      </div>

      <form class="form-grid" @submit.prevent="save">
        <label>
          Host
          <input v-model="config.host" required placeholder="127.0.0.1" />
        </label>
        <label>
          Port
          <input v-model.number="config.port" type="number" min="1" max="65535" />
        </label>
        <label>
          Database
          <input v-model="config.database" required placeholder="xui" />
        </label>
        <label>
          User
          <input v-model="config.user" required placeholder="xui_user" />
        </label>
        <label>
          Password {{ passwordSet ? '(saved — leave blank to keep)' : '' }}
          <input v-model="config.password" type="password" autocomplete="off" />
        </label>
      </form>

      <div v-if="testResult" :class="['alert', testResult.ok ? 'alert-success' : 'alert-danger']">
        <template v-if="testResult.ok">
          Connected: MySQL {{ testResult.version }} · {{ testResult.tables.length }} tables detected.
        </template>
        <template v-else>{{ testResult.error }}</template>
      </div>
    </div>

    <div class="card">
      <div class="card-head">
        <div>
          <h2>Preview &amp; import</h2>
          <p class="muted">Categories → streams → bouquets → lines. Only http(s)/s3 stream sources are imported.</p>
        </div>
        <div class="actions" style="display: flex; gap: 0.5rem">
          <button class="secondary" :disabled="busy" @click="runPreview">Preview</button>
          <button class="secondary" :disabled="busy || !preview" @click="runImport(true)">Dry run</button>
          <button class="primary" :disabled="busy || !preview" @click="runImport(false)">Import</button>
        </div>
      </div>

      <template v-if="preview">
        <table class="table">
          <thead>
            <tr><th>Entity</th><th>Source rows</th><th>Will import</th></tr>
          </thead>
          <tbody>
            <tr>
              <td>Categories</td>
              <td>{{ preview.counts?.categories ?? 0 }}</td>
              <td>{{ preview.counts?.categories ?? 0 }}</td>
            </tr>
            <tr>
              <td>Streams (live / movie / series)</td>
              <td>{{ preview.counts?.streams_total ?? 0 }}</td>
              <td>
                {{ preview.counts?.streams_supported ?? 0 }}
                <span class="muted">({{ preview.counts?.streams_by_kind?.live ?? 0 }} live / {{ preview.counts?.streams_by_kind?.movie ?? 0 }} movie / {{ preview.counts?.streams_by_kind?.series ?? 0 }} series)</span>
              </td>
            </tr>
            <tr>
              <td>Streams skipped (unsupported source)</td>
              <td>{{ preview.counts?.streams_unsupported_source ?? 0 }}</td>
              <td>0</td>
            </tr>
            <tr>
              <td>Bouquets</td>
              <td>{{ preview.counts?.bouquets ?? 0 }}</td>
              <td>{{ preview.counts?.bouquets ?? 0 }}</td>
            </tr>
            <tr>
              <td>Lines (users)</td>
              <td>{{ preview.counts?.users ?? 0 }}</td>
              <td>{{ preview.counts?.users ?? 0 }}</td>
            </tr>
          </tbody>
        </table>

        <div v-if="preview.warnings?.length" class="alert alert-warning">
          <ul style="margin: 0; padding-left: 1.2rem">
            <li v-for="(warning, index) in preview.warnings" :key="index">{{ warning }}</li>
          </ul>
        </div>
      </template>

      <template v-if="importResult && !importResult.dry_run">
        <div class="alert alert-success">
          Created: {{ importResult.categories_created }} categories · {{ importResult.streams_created }} streams ·
          {{ importResult.bouquets_created }} bouquets ({{ importResult.bouquet_items }} links) ·
          {{ importResult.lines_created }} lines ({{ importResult.line_bouquets }} bouquet links).
          Skipped: {{ importResult.streams_skipped }} streams, {{ importResult.lines_skipped }} lines.
        </div>
        <div v-if="importResult.passwords_generated?.length" class="alert alert-warning">
          <p><strong>Generated passwords (source had none):</strong></p>
          <ul style="margin: 0; padding-left: 1.2rem">
            <li v-for="item in importResult.passwords_generated" :key="item.username">
              {{ item.username }} → <code>{{ item.password }}</code>
            </li>
          </ul>
        </div>
      </template>
    </div>
  </section>
</template>
