<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { api, type FfmpegSettings } from '../services/api'

const settings = ref<FfmpegSettings | null>(null)
const loading = ref(true)
const error = ref('')
const saved = ref('')
const form = reactive({
  binary: '/usr/bin/ffmpeg',
  probe: '/usr/bin/ffprobe',
  hwaccel: 'none',
  threads: 0,
  tmp_dir: '/tmp',
})

async function load(): Promise<void> {
  loading.value = true
  try {
    settings.value = await api.ffmpegSettings()
    Object.assign(form, settings.value)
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
    settings.value = await api.saveFfmpegSettings({ ...form })
    saved.value = 'FFmpeg settings saved.'
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Failed to save settings'
  }
}

onMounted(load)
</script>

<template>
  <section class="stack">
    <div v-if="error" class="error">{{ error }}</div>
    <div v-if="saved" class="notice">{{ saved }}</div>

    <div class="card">
      <div class="card-header">
        <h3 class="card-title">FFmpeg Settings</h3>
        <p class="text-muted small">Global FFmpeg configuration for this tenant.</p>
      </div>

      <form v-if="!loading" class="form-grid" @submit.prevent="save">
        <label class="span-2">
          FFmpeg binary
          <input v-model="form.binary" required />
        </label>
        <label class="span-2">
          FFprobe binary
          <input v-model="form.probe" required />
        </label>
        <label>
          Hardware acceleration
          <select v-model="form.hwaccel">
            <option value="none">None</option>
            <option value="vaapi">VAAPI</option>
            <option value="nvenc">NVENC (NVIDIA)</option>
            <option value="qsv">QuickSync (Intel)</option>
          </select>
        </label>
        <label>
          Threads (0 = auto)
          <input v-model.number="form.threads" type="number" min="0" max="64" />
        </label>
        <label class="span-2">
          Temporary directory
          <input v-model="form.tmp_dir" />
        </label>
        <button class="primary" type="submit">Save FFmpeg settings</button>
      </form>
    </div>
  </section>
</template>