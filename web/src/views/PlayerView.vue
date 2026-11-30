<script setup lang="ts">
import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import Hls from 'hls.js'
import { api, type Stream } from '../services/api'

const route = useRoute()
const stream = ref<Stream | null>(null)
const video = ref<HTMLVideoElement | null>(null)
const loading = ref(true)
const playing = ref(false)
const error = ref('')
const subtitleUrl = ref('')
const subtitleLanguage = ref('es')
let hls: Hls | null = null

async function load(): Promise<void> {
  loading.value = true
  error.value = ''
  try {
    const streamsResponse = await api.streams()
    stream.value = streamsResponse.data.find((item) => item.id === route.params.id) ?? null
    if (!stream.value) error.value = 'Stream not found'
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Failed to load'
  } finally {
    loading.value = false
  }
}

async function play(): Promise<void> {
  if (!stream.value) {
    error.value = 'Stream not found.'
    return
  }
  error.value = ''
  destroy()
  try {
    const episodeId = typeof route.query.episode === 'string' ? route.query.episode : ''
    const grant = episodeId
      ? await api.testEpisodeGrant(episodeId)
      : await api.testGrant(stream.value.id)
    await startPlayback(grant.url)
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Playback failed'
  }
}

async function playTimeshift(minutes: number): Promise<void> {
  if (!stream.value) return
  error.value = ''
  destroy()
  try {
    const grant = await api.timeshiftGrant(stream.value.id)
    const separator = grant.url.includes('?') ? '&' : '?'
    await startPlayback(`${grant.url}${separator}start=0&duration=${minutes * 60}`)
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Timeshift unavailable'
  }
}

async function startPlayback(url: string): Promise<void> {
  await nextTick()
  const element = video.value
  if (!element) return

  if (stream.value?.subtitle_url) {
    try {
      const blob = await api.subtitleBlob(stream.value.id)
      if (subtitleUrl.value) URL.revokeObjectURL(subtitleUrl.value)
      subtitleUrl.value = URL.createObjectURL(blob)
      subtitleLanguage.value = stream.value.subtitle_language ?? 'es'
    } catch {
      subtitleUrl.value = ''
    }
  }

  if (url.includes('/api/v1/timeshift/') && Hls.isSupported()) {
    hls = new Hls({ lowLatencyMode: false })
    hls.loadSource(url)
    hls.attachMedia(element)
    hls.on(Hls.Events.MANIFEST_PARSED, () => {
      element.play().catch(() => {})
      playing.value = true
    })
    hls.on(Hls.Events.ERROR, (_event, data) => {
      if (!data.fatal) return
      if (data.type === Hls.ErrorTypes.NETWORK_ERROR) {
        hls?.startLoad()
      } else if (data.type === Hls.ErrorTypes.MEDIA_ERROR) {
        hls?.recoverMediaError()
      } else {
        error.value = `HLS error: ${data.type}/${data.details}`
      }
    })
  } else if (url.includes('/v1/playlists/') && Hls.isSupported()) {
    hls = new Hls({ lowLatencyMode: false })
    hls.loadSource(url)
    hls.attachMedia(element)
    hls.on(Hls.Events.MANIFEST_PARSED, () => {
      error.value = ''
      element.play().catch(() => {})
      playing.value = true
    })
    hls.on(Hls.Events.ERROR, (_event, data) => {
      if (!data.fatal) return
      if (data.type === Hls.ErrorTypes.NETWORK_ERROR) {
        hls?.startLoad()
      } else if (data.type === Hls.ErrorTypes.MEDIA_ERROR) {
        hls?.recoverMediaError()
      } else {
        error.value = `HLS error: ${data.type}/${data.details}`
      }
    })
  } else {
    element.src = url
    element.play().catch(() => {})
    playing.value = true
  }
}

function destroy(): void {
  if (hls) {
    hls.destroy()
    hls = null
  }
  if (subtitleUrl.value) {
    URL.revokeObjectURL(subtitleUrl.value)
    subtitleUrl.value = ''
  }
  if (video.value) {
    video.value.removeAttribute('src')
    video.value.load()
  }
  playing.value = false
}

onMounted(load)
onBeforeUnmount(destroy)
</script>

<template>
  <section class="stack">
    <div v-if="error" class="error">{{ error }}</div>

    <div class="card">
      <div class="card-head">
        <div>
          <h2>{{ stream?.name ?? 'Player' }}</h2>
          <p class="muted">{{ stream?.kind }} · internal test player · panel-owned grant, no client line</p>
        </div>
        <router-link to="/streams" class="link-button">Back to streams</router-link>
      </div>

      <div class="player-controls">
        <button class="primary" :disabled="loading" @click="play">Play</button>
        <button v-if="stream?.timeshift_enabled" class="secondary" @click="playTimeshift(10)">Timeshift 10m</button>
        <button v-if="stream?.timeshift_enabled" class="secondary" @click="playTimeshift(60)">Timeshift 60m</button>
        <button class="secondary" :disabled="!playing" @click="destroy">Stop</button>
      </div>

      <div class="player">
        <video ref="video" controls playsinline @playing="error = ''">
          <track v-if="subtitleUrl" :src="subtitleUrl" kind="subtitles" :srclang="subtitleLanguage" label="Subtitles" default />
        </video>
      </div>
    </div>
  </section>
</template>
