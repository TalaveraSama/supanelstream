<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { api } from '../services/api'
import type { Stream } from '../services/api'

interface DrmKey {
  id: string
  name: string
  kid: string
  algo: string
  enabled: boolean
  stream_id: string | null
  stream_name: string | null
  created_at: string
  hls_key_url: string
}

const keys = ref<DrmKey[]>([])
const streams = ref<Stream[]>([])
const config = reactive({ mp4encrypt_path: 'mp4encrypt', output_dir: '', license_url: '', license_headers_text: '{}' })
const createForm = reactive({ name: '', algo: 'aes128', stream_id: '' })
const protectForm = reactive({ source_url: '', key_id: '', output_name: '' })
const licensePayload = ref('')
const licenseResult = ref('')
const protectResult = ref('')
const copied = ref('')
const error = ref('')
const notice = ref('')
const busy = ref(false)

async function load(): Promise<void> {
  error.value = ''
  try {
    const [keyResponse, configResponse, streamResponse] = await Promise.all([
      api.drmKeys(),
      api.drmConfig(),
      api.streams(1, 200),
    ])
    keys.value = keyResponse.keys
    config.mp4encrypt_path = configResponse.mp4encrypt_path
    config.output_dir = configResponse.output_dir
    config.license_url = configResponse.license_url
    config.license_headers_text = JSON.stringify(configResponse.license_headers ?? {}, null, 2)
    streams.value = streamResponse.data
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Failed to load DRM data'
  }
}

async function saveConfig(): Promise<void> {
  error.value = ''
  notice.value = ''
  try {
    let headers: Record<string, string> = {}
    if (config.license_headers_text.trim()) {
      headers = JSON.parse(config.license_headers_text)
    }
    await api.drmSaveConfig({
      mp4encrypt_path: config.mp4encrypt_path,
      output_dir: config.output_dir,
      license_url: config.license_url,
      license_headers: headers,
    })
    notice.value = 'Configuration saved.'
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Failed to save config'
  }
}

async function createKey(): Promise<void> {
  error.value = ''
  notice.value = ''
  try {
    await api.drmCreateKey({
      name: createForm.name,
      algo: createForm.algo,
      ...(createForm.stream_id ? { stream_id: createForm.stream_id } : {}),
    })
    Object.assign(createForm, { name: '', algo: 'aes128', stream_id: '' })
    notice.value = 'Key created.'
    await load()
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Failed to create key'
  }
}

async function deleteKey(key: DrmKey): Promise<void> {
  if (!window.confirm(`Delete DRM key “${key.name}”? Players will stop receiving it.`)) return
  await api.drmDeleteKey(key.id)
  await load()
}

async function copy(text: string, label: string): Promise<void> {
  try {
    await navigator.clipboard.writeText(new URL(text, window.location.origin).toString())
    copied.value = label
    setTimeout(() => (copied.value = ''), 1500)
  } catch {
    error.value = 'Clipboard not available'
  }
}

async function protect(): Promise<void> {
  error.value = ''
  notice.value = ''
  busy.value = true
  protectResult.value = ''
  try {
    const result = await api.drmProtect({
      source_url: protectForm.source_url,
      key_id: protectForm.key_id,
      ...(protectForm.output_name ? { output_name: protectForm.output_name } : {}),
    })
    protectResult.value = new URL(result.url, window.location.origin).toString()
    notice.value = `Encrypted file ready: ${result.file}`
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Packaging failed'
  } finally {
    busy.value = false
  }
}

async function testLicense(): Promise<void> {
  error.value = ''
  licenseResult.value = ''
  busy.value = true
  try {
    const payload = licensePayload.value.trim()
    const bytes = atob(payload)
    const result = await api.drmLicense(btoa(bytes))
    licenseResult.value = `HTTP ${result.status} · ${result.body_b64.length} base64 chars returned`
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'License proxy failed'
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
          <h2>DRM keys</h2>
          <p class="muted">
            <strong>AES-128</strong> keys are delivered to players via the signed HLS key URL.
            <strong>CENC</strong> keys are used by mp4encrypt for Widevine packaging of VOD.
          </p>
        </div>
        <button class="primary" @click="load">Refresh</button>
      </div>

      <form class="form-grid" @submit.prevent="createKey">
        <label>
          Name
          <input v-model="createForm.name" required placeholder="channel-1" />
        </label>
        <label>
          Algorithm
          <select v-model="createForm.algo">
            <option value="aes128">aes128 (HLS live)</option>
            <option value="cenc">cenc (Widevine VOD)</option>
          </select>
        </label>
        <label>
          Linked stream (optional)
          <select v-model="createForm.stream_id">
            <option value="">— none —</option>
            <option v-for="stream in streams" :key="stream.id" :value="stream.id">{{ stream.name }}</option>
          </select>
        </label>
        <button class="primary" type="submit">Generate key</button>
      </form>

      <table class="table">
        <thead>
          <tr><th>Name</th><th>KID</th><th>Algo</th><th>Stream</th><th>Created</th><th></th></tr>
        </thead>
        <tbody>
          <tr v-for="key in keys" :key="key.id">
            <td><strong>{{ key.name }}</strong></td>
            <td><code>{{ key.kid }}</code></td>
            <td><span class="badge badge-secondary">{{ key.algo }}</span></td>
            <td>{{ key.stream_name ?? '—' }}</td>
            <td>{{ new Date(key.created_at).toLocaleDateString() }}</td>
            <td class="actions">
              <button class="link-button" @click="copy(key.hls_key_url, key.kid)">
                {{ copied === key.kid ? 'Copied!' : 'Copy HLS key URL' }}
              </button>
              <button class="link-button danger" @click="deleteKey(key)">Delete</button>
            </td>
          </tr>
          <tr v-if="keys.length === 0">
            <td colspan="6" class="text-center text-muted">No DRM keys yet.</td>
          </tr>
        </tbody>
      </table>
    </div>

    <div class="card">
      <div class="card-head">
        <div>
          <h2>Widevine packaging (VOD)</h2>
          <p class="muted">Downloads the source, runs mp4encrypt with a CENC key and stores the result.</p>
        </div>
      </div>

      <form class="form-grid" @submit.prevent="protect">
        <label class="span-2">
          Source URL (http/https mp4)
          <input v-model="protectForm.source_url" required placeholder="http://origin/movie.mp4" />
        </label>
        <label>
          CENC key
          <select v-model="protectForm.key_id" required>
            <option value="" disabled>Select a key</option>
            <option v-for="key in keys.filter((k) => k.algo === 'cenc')" :key="key.id" :value="key.kid">
              {{ key.name }} ({{ key.kid.slice(0, 8) }}…)
            </option>
          </select>
        </label>
        <label>
          Output name (optional)
          <input v-model="protectForm.output_name" placeholder="movie-protected.mp4" />
        </label>
        <button class="primary" type="submit" :disabled="busy">Encrypt</button>
      </form>

      <div v-if="protectResult" class="alert alert-success">
        Ready: <a :href="protectResult" target="_blank" rel="noopener">{{ protectResult }}</a>
      </div>
    </div>

    <div class="card">
      <div class="card-head">
        <div>
          <h2>License server &amp; packaging settings</h2>
          <p class="muted">Upstream Widevine license endpoint and the mp4encrypt binary path on this host.</p>
        </div>
        <button class="primary" @click="saveConfig">Save</button>
      </div>

      <form class="form-grid" @submit.prevent="saveConfig">
        <label>
          mp4encrypt path
          <input v-model="config.mp4encrypt_path" placeholder="mp4encrypt" />
        </label>
        <label>
          Output dir (relative to var/drm)
          <input v-model="config.output_dir" placeholder="vod" />
        </label>
        <label class="span-2">
          License URL
          <input v-model="config.license_url" placeholder="https://license.example.com/wv" />
        </label>
        <label class="span-2">
          License headers (JSON)
          <textarea v-model="config.license_headers_text" rows="3" placeholder='{"X-API-Key": "..."}' />
        </label>
      </form>

      <form class="form-grid" @submit.prevent="testLicense">
        <label class="span-2">
          License request payload (base64)
          <textarea v-model="licensePayload" rows="3" placeholder="base64-encoded Widevine request" />
        </label>
        <button class="secondary" type="submit" :disabled="busy">Send via proxy</button>
      </form>
      <div v-if="licenseResult" class="alert alert-success">{{ licenseResult }}</div>
    </div>
  </section>
</template>
