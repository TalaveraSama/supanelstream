<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { api, type Bouquet, type Stream } from '../services/api'

const bouquets = ref<Bouquet[]>([])
const streams = ref<Stream[]>([])
const loading = ref(true)
const error = ref('')
const form = reactive({ name: '', description: '' })
const pending = reactive<Record<string, string>>({})

async function load(): Promise<void> {
  loading.value = true
  try {
    const [bouquetResponse, streamResponse] = await Promise.all([api.bouquets(), api.streams()])
    bouquets.value = bouquetResponse.data
    streams.value = streamResponse.data
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Failed to load bouquets'
  } finally {
    loading.value = false
  }
}

async function create(): Promise<void> {
  if (!form.name.trim()) return
  await api.createBouquet(form.name, form.description)
  form.name = ''
  form.description = ''
  await load()
}

async function add(bouquet: Bouquet): Promise<void> {
  const streamId = pending[bouquet.id]
  if (!streamId) return
  await api.addBouquetStream(bouquet.id, streamId)
  pending[bouquet.id] = ''
  await load()
}

async function remove(bouquet: Bouquet, streamId: string): Promise<void> {
  await api.removeBouquetStream(bouquet.id, streamId)
  await load()
}

async function destroy(bouquet: Bouquet): Promise<void> {
  if (!window.confirm(`Delete bouquet ${bouquet.name}?`)) return
  await api.deleteBouquet(bouquet.id)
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
          <h2>Bouquets</h2>
          <p class="muted">Curated stream groups per tenant.</p>
        </div>
      </div>
      <form class="form-grid" @submit.prevent="create">
        <label>
          Name
          <input v-model="form.name" required />
        </label>
        <label>
          Description
          <input v-model="form.description" />
        </label>
        <button class="primary" type="submit">Create bouquet</button>
      </form>
    </div>

    <div class="bouquet-grid">
      <article v-for="bouquet in bouquets" :key="bouquet.id" class="card bouquet-card">
        <div class="card-head">
          <div>
            <h3>{{ bouquet.name }}</h3>
            <p class="muted">{{ bouquet.description || 'No description' }}</p>
          </div>
          <button class="link-button danger" @click="destroy(bouquet)">Delete</button>
        </div>

        <div class="chips">
          <span v-for="stream in bouquet.streams" :key="stream.id" class="chip">
            {{ stream.name }}
            <button class="chip-remove" @click="remove(bouquet, stream.id)">×</button>
          </span>
          <span v-if="bouquet.streams.length === 0" class="muted">No streams in this bouquet.</span>
        </div>

        <div class="inline-add">
          <select v-model="pending[bouquet.id]">
            <option value="">Add stream…</option>
            <option v-for="stream in streams" :key="stream.id" :value="stream.id">{{ stream.name }} ({{ stream.kind }})</option>
          </select>
          <button class="secondary" :disabled="!pending[bouquet.id]" @click="add(bouquet)">Add</button>
        </div>
      </article>
      <p v-if="!loading && bouquets.length === 0" class="muted">No bouquets yet.</p>
    </div>
  </section>
</template>
