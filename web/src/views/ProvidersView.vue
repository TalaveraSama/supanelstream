<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { api, type Provider } from '../services/api'

const providers = ref<Provider[]>([])
const loading = ref(true)
const error = ref('')
const form = reactive({ name: '', kind: 'm3u', url: '' })

async function load(): Promise<void> {
  loading.value = true
  try {
    providers.value = (await api.providers()).data
    error.value = ''
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Failed to load providers'
  } finally {
    loading.value = false
  }
}

async function create(): Promise<void> {
  if (!form.name.trim() || !form.url.trim()) return
  try {
    await api.createProvider({ ...form })
    form.name = ''
    form.url = ''
    await load()
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Failed to create provider'
  }
}

async function check(provider: Provider): Promise<void> {
  await api.checkProvider(provider.id)
  await load()
}

async function importProvider(provider: Provider): Promise<void> {
  if (!window.confirm(`Import channels from ${provider.name}?`)) return
  try {
    const result = await api.importProvider(provider.id)
    window.alert(`Imported ${result.imported}, skipped ${result.skipped}.`)
    await load()
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Import failed'
  }
}

async function destroy(provider: Provider): Promise<void> {
  if (!window.confirm(`Delete provider ${provider.name}?`)) return
  await api.deleteProvider(provider.id)
  await load()
}

onMounted(load)
</script>

<template>
  <section class="stack">
    <div v-if="error" class="error">{{ error }}</div>

    <div class="card">
      <div class="card-head">
        <div>
          <h2>Providers</h2>
          <p class="muted">M3U, Xtream and XMLTV origins with health checks.</p>
        </div>
        <button class="secondary" @click="load">Refresh</button>
      </div>
      <form class="form-grid" @submit.prevent="create">
        <label>Name <input v-model="form.name" required maxlength="120" /></label>
        <label>
          Kind
          <select v-model="form.kind">
            <option value="m3u">M3U</option>
            <option value="xtream">Xtream</option>
            <option value="xmltv">XMLTV</option>
          </select>
        </label>
        <label class="span-2">URL <input v-model="form.url" type="url" required placeholder="https://origin.example.com/list.m3u" /></label>
        <button class="primary" type="submit">Add provider</button>
      </form>
    </div>

    <div class="card">
      <table class="table">
        <thead><tr><th>Name</th><th>Kind</th><th>Status</th><th>Last check</th><th class="right">Actions</th></tr></thead>
        <tbody>
          <tr v-for="provider in providers" :key="provider.id">
            <td><strong>{{ provider.name }}</strong><br /><small class="muted">{{ provider.url }}</small></td>
            <td><span class="pill">{{ provider.kind }}</span></td>
            <td><span :class="['pill', provider.last_status === 'ok' ? 'ok' : provider.last_status === 'error' ? 'danger' : 'warn']">{{ provider.last_status }}</span></td>
            <td>{{ provider.last_check_at ? new Date(provider.last_check_at).toLocaleString() : 'never' }}</td>
            <td class="right">
              <button class="small" @click="check(provider)">Check</button>
              <button class="small" @click="importProvider(provider)">Import</button>
              <button class="small danger" @click="destroy(provider)">Delete</button>
            </td>
          </tr>
          <tr v-if="!loading && providers.length === 0"><td colspan="5" class="muted">No providers yet.</td></tr>
        </tbody>
      </table>
    </div>
  </section>
</template>
