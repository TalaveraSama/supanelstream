<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { api, type EpgChannel, type EpgProgramme } from '../services/api'

const channels = ref<EpgChannel[]>([])
const programmes = ref<EpgProgramme[]>([])
const selected = ref('')
const loading = ref(true)
const importing = ref(false)
const error = ref('')
const message = ref('')

async function loadChannels(): Promise<void> {
  try {
    channels.value = (await api.epgChannels()).data
    if (!selected.value && channels.value.length) selected.value = channels.value[0].id
    await loadProgrammes()
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Failed to load EPG'
  } finally {
    loading.value = false
  }
}

async function loadProgrammes(): Promise<void> {
  programmes.value = (await api.epgProgrammes(selected.value || undefined)).data
}

async function onFile(event: Event): Promise<void> {
  const input = event.target as HTMLInputElement
  const file = input.files?.[0]
  if (!file) return
  importing.value = true
  error.value = ''
  message.value = ''
  try {
    const xml = await file.text()
    const result = await api.importEpg(xml)
    message.value = `EPG: ${result.data.channels_created ?? result.data.channels} created, ${result.data.channels_updated ?? 0} updated channels; ${result.data.programmes_created ?? result.data.programmes} created, ${result.data.programmes_updated ?? 0} updated programmes.`
    await loadChannels()
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Import failed'
  } finally {
    importing.value = false
    input.value = ''
  }
}

function formatDate(value: string): string {
  return new Date(value).toLocaleString()
}

onMounted(loadChannels)
</script>

<template>
  <section class="stack">
    <div v-if="error" class="error">{{ error }}</div>
    <div v-if="message" class="notice">{{ message }}</div>

    <div class="card">
      <div class="card-head">
        <div>
          <h2>EPG</h2>
          <p class="muted">XMLTV import and channel guide. Players use `/xmltv.php`.</p>
        </div>
        <label class="file-button">
          {{ importing ? 'Importing…' : 'Import XMLTV' }}
          <input type="file" accept=".xml,application/xml,text/xml" :disabled="importing" @change="onFile" />
        </label>
      </div>

      <div class="grid two">
        <div>
          <h3 class="section-title">Channels</h3>
          <table class="table">
            <thead><tr><th>Name</th><th>EPG ID</th></tr></thead>
            <tbody>
              <tr v-for="channel in channels" :key="channel.id" :class="{ selected: selected === channel.id }" @click="selected = channel.id; loadProgrammes()">
                <td><strong>{{ channel.name }}</strong></td>
                <td><code>{{ channel.epg_id }}</code></td>
              </tr>
              <tr v-if="!loading && channels.length === 0"><td colspan="2" class="muted">No channels imported.</td></tr>
            </tbody>
          </table>
        </div>

        <div>
          <h3 class="section-title">Programmes</h3>
          <table class="table">
            <thead><tr><th>Start</th><th>Title</th></tr></thead>
            <tbody>
              <tr v-for="programme in programmes" :key="programme.id">
                <td class="nowrap">{{ formatDate(programme.start_at) }}</td>
                <td>{{ programme.title }}</td>
              </tr>
              <tr v-if="programmes.length === 0"><td colspan="2" class="muted">No programmes for this channel.</td></tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </section>
</template>
