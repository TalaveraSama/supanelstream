<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { api, type PanelSettings } from '../services/api'

const settings = ref<PanelSettings | null>(null)
const error = ref('')
const saved = ref('')
const loading = ref(true)
const testing = ref(false)
const testQuery = ref('Inception')
const testResults = ref<Array<{ title: string; year: number | null; poster: string }>>([])
const form = reactive({
  panel_name: '',
  media_base_url: '',
  library_roots: '',
  scanner_extensions: '',
  tmdb_api_key: '',
})

async function load(): Promise<void> {
  loading.value = true
  try {
    settings.value = await api.settings()
    form.panel_name = settings.value.panel_name
    form.media_base_url = settings.value.media_base_url
    form.library_roots = settings.value.library_roots
    form.scanner_extensions = settings.value.scanner_extensions
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Failed to load settings'
  } finally {
    loading.value = false
  }
}

async function save(): Promise<void> {
  error.value = ''
  saved.value = ''
  try {
    settings.value = await api.saveSettings({ ...form })
    form.tmdb_api_key = ''
    saved.value = 'Settings saved.'
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Failed to save settings'
  }
}

async function testTmdb(): Promise<void> {
  testing.value = true
  error.value = ''
  try {
    const response = await api.tmdbTest(testQuery.value, 'movie')
    testResults.value = response.results
    if (!response.configured) error.value = 'TMDB key is not configured.'
    else if (response.results.length === 0) error.value = 'No results (check the key or query).'
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'TMDB test failed'
  } finally {
    testing.value = false
  }
}

onMounted(load)
</script>

<template>
  <section class="stack">
    <div v-if="error" class="error">{{ error }}</div>
    <div v-if="saved" class="notice">{{ saved }}</div>

    <div class="card">
      <div class="card-head">
        <div>
          <h2>Settings</h2>
          <p class="muted">Panel, media library and TMDB configuration.</p>
        </div>
      </div>

      <form v-if="!loading" class="form-grid" @submit.prevent="save">
        <label>
          Panel name
          <input v-model="form.panel_name" />
        </label>
        <label>
          Media base URL
          <input v-model="form.media_base_url" placeholder="https://panel.example.com/media" />
        </label>
        <label class="span-2">
          Library roots (one path per line)
          <textarea v-model="form.library_roots" rows="4" placeholder="/srv/media/movies&#10;/srv/media/series" />
        </label>
        <label>
          Scanner extensions
          <input v-model="form.scanner_extensions" placeholder="strm,mp4,mkv,avi,mov,ts,m3u8" />
        </label>
        <label>
          TMDB API key
          <input v-model="form.tmdb_api_key" type="password" :placeholder="settings?.tmdb_configured ? `Configured: ${settings.tmdb_key_hint}` : 'Not configured'" />
        </label>
        <p class="muted span-2">Leave the TMDB key empty to keep the current one. It is stored encrypted at rest.</p>
        <button class="primary" type="submit">Save settings</button>
      </form>
    </div>

    <div class="card">
      <div class="card-head">
        <div>
          <h2>TMDB test</h2>
          <p class="muted">Verify the configured key against api.themoviedb.org.</p>
        </div>
      </div>
      <form class="form-grid" @submit.prevent="testTmdb">
        <label>
          Query
          <input v-model="testQuery" />
        </label>
        <button class="secondary" type="submit" :disabled="testing">{{ testing ? 'Testing…' : 'Test TMDB' }}</button>
      </form>
      <div class="poster-grid">
        <article v-for="result in testResults" :key="result.title" class="poster-card">
          <div class="poster"><img v-if="result.poster" :src="result.poster" alt="" /><span v-else>?</span></div>
          <div class="poster-meta"><strong>{{ result.title }}</strong><small>{{ result.year ?? '—' }}</small></div>
        </article>
      </div>
    </div>
  </section>
</template>
