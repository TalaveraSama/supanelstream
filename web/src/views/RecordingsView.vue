<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { api, type Recording, type Stream } from '../services/api'

const recordings = ref<Recording[]>([])
const streams = ref<Stream[]>([])
const loading = ref(true)
const error = ref('')
const form = reactive({ stream_id: '', duration_seconds: 60 })

async function load(): Promise<void> {
  loading.value = true
  try {
    recordings.value = (await api.recordings()).data
    streams.value = (await api.streams()).data
    error.value = ''
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Failed to load recordings'
  } finally {
    loading.value = false
  }
}

async function create(): Promise<void> {
  if (!form.stream_id) return
  await api.createRecording({ ...form })
  await load()
}

async function cancel(recording: Recording): Promise<void> {
  if (!window.confirm(`Cancel recording of ${recording.stream}?`)) return
  await api.cancelRecording(recording.id)
  await load()
}

async function download(recording: Recording): Promise<void> {
  const blob = await api.downloadRecording(recording.id)
  const link = document.createElement('a')
  link.href = URL.createObjectURL(blob)
  link.download = `recording-${recording.id}.ts`
  link.click()
  URL.revokeObjectURL(link.href)
}

async function destroy(recording: Recording): Promise<void> {
  if (!window.confirm(`Delete recording of ${recording.stream} and its file?`)) return
  await api.deleteRecording(recording.id)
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
          <h2>Recordings</h2>
          <p class="muted">Scheduled ffmpeg recordings; the runner executes every minute.</p>
        </div>
        <button class="secondary" @click="load">Refresh</button>
      </div>
      <form class="form-grid" @submit.prevent="create">
        <label>
          Stream
          <select v-model="form.stream_id" required>
            <option value="">Select stream…</option>
            <option v-for="stream in streams" :key="stream.id" :value="stream.id">{{ stream.name }}</option>
          </select>
        </label>
        <label>
          Duration (seconds)
          <input v-model.number="form.duration_seconds" type="number" min="5" max="3600" required />
        </label>
        <button class="primary" type="submit">Schedule recording</button>
      </form>
    </div>

    <div class="card">
      <table class="table">
        <thead><tr><th>Stream</th><th>Starts</th><th>Duration</th><th>Status</th><th class="right">Actions</th></tr></thead>
        <tbody>
          <tr v-for="recording in recordings" :key="recording.id">
            <td>{{ recording.stream }}</td>
            <td>{{ new Date(recording.starts_at).toLocaleString() }}</td>
            <td>{{ recording.duration_seconds }} s</td>
            <td><span :class="['pill', recording.status === 'completed' ? 'ok' : recording.status === 'failed' ? 'danger' : 'warn']">{{ recording.status }}</span></td>
            <td class="right">
              <button v-if="recording.status === 'completed'" class="small" @click="download(recording)">Download</button>
              <button v-if="recording.status === 'scheduled'" class="small danger" @click="cancel(recording)">Cancel</button>
              <button v-if="recording.status !== 'running'" class="small danger" @click="destroy(recording)">Delete</button>
              <small v-if="recording.error" class="muted">{{ recording.error }}</small>
            </td>
          </tr>
          <tr v-if="!loading && recordings.length === 0"><td colspan="5" class="muted">No recordings yet.</td></tr>
        </tbody>
      </table>
    </div>
  </section>
</template>
