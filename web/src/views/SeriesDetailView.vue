<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { api, type Episode, type Stream } from '../services/api'

const route = useRoute()
const router = useRouter()
const series = ref<Stream | null>(null)
const episodes = ref<Episode[]>([])
const error = ref('')
const loading = ref(true)
const showForm = ref(false)
const form = reactive({ season_num: 1, episode_num: 1, title: '', source_url: '' })

async function load(): Promise<void> {
  loading.value = true
  try {
    const streams = (await api.streams()).data
    series.value = streams.find((item) => item.id === route.params.id) ?? null
    if (!series.value) {
      error.value = 'Series not found'
      return
    }
    episodes.value = (await api.episodes(series.value.id)).data
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Failed to load series'
  } finally {
    loading.value = false
  }
}

async function create(): Promise<void> {
  if (!series.value) return
  try {
    await api.createEpisode(series.value.id, { ...form })
    Object.assign(form, { season_num: 1, episode_num: 1, title: '', source_url: '' })
    showForm.value = false
    episodes.value = (await api.episodes(series.value.id)).data
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Failed to add episode'
  }
}

async function remove(episode: Episode): Promise<void> {
  if (!window.confirm(`Delete S${episode.season_num}E${episode.episode_num}?`)) return
  await api.deleteEpisode(episode.id)
  if (series.value) episodes.value = (await api.episodes(series.value.id)).data
}

onMounted(load)
</script>

<template>
  <section class="stack">
    <div v-if="error" class="error">{{ error }}</div>

    <div class="card">
      <div class="card-head">
        <div>
          <h2>{{ series?.name ?? 'Series' }}</h2>
          <p class="muted">{{ series?.description || 'Series detail and episodes' }}</p>
        </div>
        <div class="actions">
          <button class="primary" @click="showForm = !showForm">{{ showForm ? 'Cancel' : 'Add episode' }}</button>
          <router-link to="/series" class="link-button">Back</router-link>
        </div>
      </div>

      <form v-if="showForm" class="form-grid" @submit.prevent="create">
        <label>
          Season
          <input v-model.number="form.season_num" type="number" min="1" />
        </label>
        <label>
          Episode
          <input v-model.number="form.episode_num" type="number" min="1" />
        </label>
        <label>
          Title
          <input v-model="form.title" required />
        </label>
        <label>
          Source URL
          <input v-model="form.source_url" required placeholder="https://… o s3://vod/episode.mp4" />
        </label>
        <button class="primary" type="submit">Add episode</button>
      </form>

      <table class="table">
        <thead>
          <tr><th>Season</th><th>Episode</th><th>Title</th><th>Duration</th><th></th></tr>
        </thead>
        <tbody>
          <tr v-for="episode in episodes" :key="episode.id">
            <td>{{ episode.season_num }}</td>
            <td>{{ episode.episode_num }}</td>
            <td><strong>{{ episode.title }}</strong></td>
            <td>{{ episode.duration ? `${episode.duration} min` : '—' }}</td>
            <td class="actions">
              <router-link :to="`/streams/${series?.id}/player?episode=${episode.id}`" class="link-button">Play</router-link>
              <button class="link-button danger" @click="remove(episode)">Delete</button>
            </td>
          </tr>
          <tr v-if="!loading && episodes.length === 0"><td colspan="5" class="muted">No episodes yet.</td></tr>
        </tbody>
      </table>
    </div>
  </section>
</template>
