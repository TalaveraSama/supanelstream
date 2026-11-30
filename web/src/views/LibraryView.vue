<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { api, type LibraryScanResult, type PanelSettings } from '../services/api'

const settings = ref<PanelSettings | null>(null)
const result = ref<LibraryScanResult | null>(null)
const error = ref('')
const scanning = ref(false)
const form = reactive({ path: '', enrich: true })

async function load(): Promise<void> {
  try {
    settings.value = await api.settings()
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Failed to load settings'
  }
}

async function scan(dryRun: boolean): Promise<void> {
  scanning.value = true
  error.value = ''
  try {
    result.value = (await api.scanLibrary({ path: form.path || null, dry_run: dryRun, enrich: form.enrich })).data
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Scan failed'
  } finally {
    scanning.value = false
  }
}

onMounted(load)
</script>

<template>
  <section class="stack">
    <div v-if="error" class="error">{{ error }}</div>

    <div class="card">
      <div class="card-head">
        <div>
          <h2>Library scanner</h2>
          <p class="muted">Catalog movies and series from the folders configured in Settings.</p>
        </div>
        <router-link to="/settings" class="link-button">Settings</router-link>
      </div>

      <div class="notice" v-if="settings">
        <strong>Roots:</strong>
        <span v-if="settings.library_roots">{{ settings.library_roots }}</span>
        <span v-else>No roots configured. Add them in Settings first.</span>
        <br />
        <strong>Media base URL:</strong> {{ settings.media_base_url || 'not configured' }}
      </div>

      <form class="form-grid" @submit.prevent="scan(true)">
        <label class="span-2">
          Path (optional; must be inside a root)
          <input v-model="form.path" placeholder="/srv/media/movies" />
        </label>
        <label class="checkbox-label">
          <input v-model="form.enrich" type="checkbox" />
          Enrich with TMDB metadata
        </label>
        <button class="secondary" type="submit" :disabled="scanning">{{ scanning ? 'Scanning…' : 'Preview scan' }}</button>
        <button class="primary" type="button" :disabled="scanning" @click="scan(false)">Import matching files</button>
      </form>
    </div>

    <div v-if="result" class="card">
      <div class="card-head">
        <div>
          <h2>{{ result.dry_run ? 'Preview' : 'Import result' }}</h2>
          <p class="muted">
            {{ result.scanned }} files · {{ result.movies }} movies · {{ result.series }} series ·
            {{ result.episodes }} episodes · {{ result.skipped }} skipped
          </p>
        </div>
      </div>

      <div v-if="result.errors.length" class="error">
        <div v-for="item in result.errors" :key="item">{{ item }}</div>
      </div>

      <table class="table">
        <thead><tr><th>Type</th><th>Name</th><th>Source</th></tr></thead>
        <tbody>
          <tr v-for="sample in result.samples" :key="sample.source + sample.name">
            <td><span class="badge">{{ sample.type }}</span></td>
            <td><strong>{{ sample.name }}</strong></td>
            <td class="truncate">{{ sample.source }}</td>
          </tr>
          <tr v-if="result.samples.length === 0"><td colspan="3" class="muted">Nothing matched.</td></tr>
        </tbody>
      </table>
    </div>
  </section>
</template>
