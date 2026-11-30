<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import { api } from '../services/api'
import { useModulesStore } from '../stores/modules'

interface Module {
  id: string
  key: string
  name: string
  version: string
  enabled: boolean
  config: unknown
  installed_at: string
}

interface CatalogEntry {
  key: string
  name: string
  version: string
  description: string
  installed: boolean
  enabled: boolean
}

const router = useRouter()
const moduleStore = useModulesStore()
const modules = ref<Module[]>([])
const catalog = ref<CatalogEntry[]>([])
const loading = ref(true)
const error = ref('')
const notice = ref('')
const showForm = ref(false)
const form = reactive({ key: '', name: '', version: '1.0.0', config: '' })

async function load(): Promise<void> {
  loading.value = true
  try {
    modules.value = (await api.modules()).data
    catalog.value = (await api.modulesCatalog()).data
    await moduleStore.load()
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Failed to load modules'
  } finally {
    loading.value = false
  }
}

async function create(): Promise<void> {
  error.value = ''
  try {
    const config = form.config.trim() ? JSON.parse(form.config) : null
    await api.createModule({ key: form.key, name: form.name, version: form.version, config })
    Object.assign(form, { key: '', name: '', version: '1.0.0', config: '' })
    showForm.value = false
    await load()
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Failed to add module'
  }
}

async function install(entry: CatalogEntry): Promise<void> {
  error.value = ''
  notice.value = ''
  try {
    await api.createModule({ key: entry.key, name: entry.name, version: entry.version })
    notice.value = `${entry.name} installed.`
    await load()
    router.push({ name: routeNameFor(entry.key) })
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Failed to install module'
  }
}

function routeNameFor(key: string): string {
  switch (key) {
    case 'astra':
      return 'module-astra'
    case 'flussonic':
      return 'module-flussonic'
    case 'xui-migration':
      return 'module-xui'
    case 'drm':
      return 'module-drm'
    default:
      return 'modules'
  }
}

function open(entry: CatalogEntry): void {
  router.push({ name: routeNameFor(entry.key) })
}

async function toggle(entry: CatalogEntry): Promise<void> {
  const module = modules.value.find((item) => item.key === entry.key)
  if (!module) return
  await api.updateModule(module.id, { enabled: !module.enabled })
  await load()
}

async function toggleModule(module: Module): Promise<void> {
  await api.updateModule(module.id, { enabled: !module.enabled })
  await load()
}

async function remove(module: Module): Promise<void> {
  if (!window.confirm(`Remove module ${module.name}?`)) return
  await api.deleteModule(module.id)
  await load()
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
          <h2>Available modules</h2>
          <p class="muted">Install a module to unlock its admin page in the sidebar.</p>
        </div>
      </div>

      <div class="form-grid">
        <div v-for="entry in catalog" :key="entry.key" class="card" style="padding: 1rem">
          <div class="card-head">
            <div>
              <strong>{{ entry.name }}</strong>
              <span :class="['badge', entry.enabled ? 'badge-success' : entry.installed ? 'badge-secondary' : 'badge-secondary']" style="margin-left: 0.5rem">
                {{ entry.enabled ? 'enabled' : entry.installed ? 'installed' : 'available' }}
              </span>
              <p class="muted">{{ entry.description }}</p>
            </div>
            <div class="actions" style="display: flex; gap: 0.5rem">
              <button v-if="!entry.installed" class="primary" @click="install(entry)">Install</button>
              <template v-else>
                <button class="secondary" @click="open(entry)">Open</button>
                <button class="link-button" @click="toggle(entry)">{{ entry.enabled ? 'Disable' : 'Enable' }}</button>
              </template>
            </div>
          </div>
        </div>
      </div>
    </div>

    <div class="card">
      <div class="card-head">
        <div>
          <h2>Installed modules</h2>
          <p class="muted">Enable optional capabilities for this tenant.</p>
        </div>
        <button class="primary" @click="showForm = !showForm">{{ showForm ? 'Cancel' : 'Add custom module' }}</button>
      </div>

      <form v-if="showForm" class="form-grid" @submit.prevent="create">
        <label>
          Module key
          <input v-model="form.key" required placeholder="my-module" />
        </label>
        <label>
          Name
          <input v-model="form.name" required placeholder="My Module" />
        </label>
        <label>
          Version
          <input v-model="form.version" required />
        </label>
        <label class="span-2">
          Config (JSON, optional)
          <textarea v-model="form.config" rows="3" placeholder='{"option": true}' />
        </label>
        <button class="primary" type="submit">Install module</button>
      </form>

      <table class="table">
        <thead>
          <tr><th>Key</th><th>Name</th><th>Version</th><th>Status</th><th>Installed</th><th></th></tr>
        </thead>
        <tbody>
          <tr v-for="module in modules" :key="module.id">
            <td><code>{{ module.key }}</code></td>
            <td><strong>{{ module.name }}</strong></td>
            <td>{{ module.version }}</td>
            <td>
              <span :class="['badge', module.enabled ? 'badge-success' : 'badge-secondary']">
                {{ module.enabled ? 'enabled' : 'disabled' }}
              </span>
            </td>
            <td>{{ new Date(module.installed_at).toLocaleDateString() }}</td>
            <td class="actions">
              <button class="link-button" @click="toggleModule(module)">
                {{ module.enabled ? 'Disable' : 'Enable' }}
              </button>
              <button class="link-button danger" @click="remove(module)">Remove</button>
            </td>
          </tr>
          <tr v-if="!loading && modules.length === 0">
            <td colspan="6" class="text-center text-muted">No modules installed.</td>
          </tr>
        </tbody>
      </table>
    </div>
  </section>
</template>
