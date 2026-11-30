<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { api } from '../services/api'

interface Module {
  id: string
  key: string
  name: string
  version: string
  enabled: boolean
  config: unknown
  installed_at: string
}

const modules = ref<Module[]>([])
const loading = ref(true)
const error = ref('')
const showForm = ref(false)
const form = reactive({ key: '', name: '', version: '1.0.0', config: '' })

async function load(): Promise<void> {
  loading.value = true
  try {
    modules.value = (await api.modules()).data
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

async function toggle(module: Module): Promise<void> {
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

    <div class="card">
      <div class="card-head">
        <div>
          <h2>Modules</h2>
          <p class="muted">Enable optional capabilities for this tenant.</p>
        </div>
        <button class="primary" @click="showForm = !showForm">{{ showForm ? 'Cancel' : 'Add module' }}</button>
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
            <td><span :class="['badge', module.enabled ? 'badge-success' : 'badge-secondary']">{{ module.enabled ? 'enabled' : 'disabled' }}</span></td>
            <td>{{ new Date(module.installed_at).toLocaleDateString() }}</td>
            <td class="actions">
              <button class="link-button" @click="toggle(module)">{{ module.enabled ? 'Disable' : 'Enable' }}</button>
              <button class="link-button danger" @click="remove(module)">Remove</button>
            </td>
          </tr>
          <tr v-if="!loading && modules.length === 0"><td colspan="6" class="text-center text-muted">No modules installed.</td></tr>
        </tbody>
      </table>
    </div>
  </section>
</template>
