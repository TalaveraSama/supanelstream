<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { api, type Stream } from '../services/api'

const movies = ref<Stream[]>([])
const loading = ref(true)
const error = ref('')
const showForm = ref(false)
const form = reactive({
  name: '',
  source_url: '',
  description: '',
  cover_url: '',
  year: '',
})

async function load(): Promise<void> {
  loading.value = true
  try {
    movies.value = (await api.streams()).data.filter((stream) => stream.kind === 'movie')
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Failed to load movies'
  } finally {
    loading.value = false
  }
}

async function create(): Promise<void> {
  try {
    await api.createStream({ ...form, kind: 'movie' })
    Object.assign(form, { name: '', source_url: '', description: '', cover_url: '', year: '' })
    showForm.value = false
    await load()
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Failed to create movie'
  }
}

async function remove(movie: Stream): Promise<void> {
  if (!window.confirm(`Delete ${movie.name}?`)) return
  await api.deleteStream(movie.id)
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
          <h2>Movies</h2>
          <p class="muted">VOD catalog. Sources can be HTTP(S) or S3.</p>
        </div>
        <button class="primary" @click="showForm = !showForm">{{ showForm ? 'Cancel' : 'New movie' }}</button>
      </div>

      <form v-if="showForm" class="form-grid" @submit.prevent="create">
        <label>
          Title
          <input v-model="form.name" required />
        </label>
        <label>
          Year
          <input v-model="form.year" type="number" min="1900" max="2100" />
        </label>
        <label class="span-2">
          Source URL
          <input v-model="form.source_url" type="url" required placeholder="https://… o s3://vod/movie.mp4" />
        </label>
        <label class="span-2">
          Overview
          <textarea v-model="form.description" rows="3" />
        </label>
        <label class="span-2">
          Cover URL
          <input v-model="form.cover_url" type="url" />
        </label>
        <button class="primary" type="submit">Create movie</button>
      </form>

      <div class="poster-grid">
        <article v-for="movie in movies" :key="movie.id" class="poster-card">
          <div class="poster">
            <img v-if="movie.cover_url" :src="movie.cover_url" alt="" />
            <span v-else>{{ movie.name.slice(0, 1) }}</span>
          </div>
          <div class="poster-meta">
            <strong>{{ movie.name }}</strong>
            <small>{{ movie.year ?? '—' }} · {{ movie.enabled ? 'Enabled' : 'Disabled' }}</small>
            <p>{{ movie.description || 'No overview.' }}</p>
            <div class="actions">
              <router-link :to="`/streams/${movie.id}/player`" class="link-button">Play</router-link>
              <button class="link-button danger" @click="remove(movie)">Delete</button>
            </div>
          </div>
        </article>
        <p v-if="!loading && movies.length === 0" class="muted">No movies yet.</p>
      </div>
    </div>
  </section>
</template>
