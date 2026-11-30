<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { api, type TranscodeProfile } from '../services/api'

const profiles = ref<TranscodeProfile[]>([])
const loading = ref(true)
const error = ref('')
const showForm = ref(false)
const form = reactive({
  name: '',
  video_codec: 'libx264',
  video_preset: 'veryfast',
  video_crf: 23,
  video_bitrate: '',
  audio_codec: 'aac',
  audio_bitrate: '128k',
  audio_channels: 2,
  extra_args: '',
  enabled: true,
})

async function load(): Promise<void> {
  loading.value = true
  try {
    profiles.value = (await api.transcodeProfiles()).data
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Failed to load profiles'
  } finally {
    loading.value = false
  }
}

async function create(): Promise<void> {
  try {
    await api.createTranscodeProfile({ ...form })
    Object.assign(form, { name: '', video_codec: 'libx264', video_preset: 'veryfast', video_crf: 23, video_bitrate: '', audio_codec: 'aac', audio_bitrate: '128k', audio_channels: 2, extra_args: '', enabled: true })
    showForm.value = false
    await load()
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Failed to create profile'
  }
}

async function update(profile: TranscodeProfile): Promise<void> {
  try {
    await api.updateTranscodeProfile(profile.id, { ...profile })
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Failed to update profile'
  }
}

async function destroy(profile: TranscodeProfile): Promise<void> {
  if (!window.confirm(`Delete ${profile.name}?`)) return
  await api.deleteTranscodeProfile(profile.id)
  await load()
}

onMounted(load)
</script>

<template>
  <section class="stack">
    <div v-if="error" class="error">{{ error }}</div>

    <div class="card">
      <div class="card-header">
        <h3 class="card-title">Transcode Profiles</h3>
        <div class="card-tools">
          <button class="btn btn-primary btn-sm" @click="showForm = !showForm">{{ showForm ? 'Cancel' : 'New Profile' }}</button>
        </div>
      </div>

      <form v-if="showForm" class="form-grid" @submit.prevent="create">
        <label>
          Name
          <input v-model="form.name" required />
        </label>
        <label class="span-2">
          Video codec
          <select v-model="form.video_codec">
            <option value="libx264">libx264 (H.264)</option>
            <option value="libx265">libx265 (HEVC)</option>
            <option value="libvpx-vp9">libvpx-vp9 (VP9)</option>
            <option value="copy">copy (passthrough)</option>
          </select>
        </label>
        <label>
          Video preset
          <select v-model="form.video_preset">
            <option value="ultrafast">ultrafast</option>
            <option value="superfast">superfast</option>
            <option value="veryfast">veryfast</option>
            <option value="faster">faster</option>
            <option value="fast">fast</option>
            <option value="medium">medium</option>
            <option value="slow">slow</option>
            <option value="slower">slower</option>
            <option value="veryslow">veryslow</option>
          </select>
        </label>
        <label>
          Video CRF
          <input v-model.number="form.video_crf" type="number" min="0" max="51" />
        </label>
        <label class="span-2">
          Video bitrate (optional)
          <input v-model="form.video_bitrate" placeholder="e.g., 2000k" />
        </label>
        <label class="span-2">
          Audio codec
          <select v-model="form.audio_codec">
            <option value="aac">aac</option>
            <option value="libmp3lame">libmp3lame (MP3)</option>
            <option value="copy">copy</option>
          </select>
        </label>
        <label>
          Audio bitrate
          <input v-model="form.audio_bitrate" placeholder="e.g., 128k" />
        </label>
        <label>
          Audio channels
          <input v-model.number="form.audio_channels" type="number" min="1" max="8" />
        </label>
        <label class="span-2">
          Extra ffmpeg args
          <input v-model="form.extra_args" placeholder="-tune zerolatency -profile:v baseline" />
        </label>
        <label class="checkbox-label">
          <input v-model="form.enabled" type="checkbox" />
          Enabled
        </label>
        <button class="primary" type="submit">Create profile</button>
      </form>

      <table class="table">
        <thead>
          <tr><th>Name</th><th>Video</th><th>Audio</th><th>Status</th><th></th></tr>
        </thead>
        <tbody>
          <tr v-for="profile in profiles" :key="profile.id">
            <td><strong>{{ profile.name }}</strong></td>
            <td>{{ profile.video_codec }} {{ profile.video_preset ? `(${profile.video_preset})` : '' }}{{ profile.video_crf ? ` CRF ${profile.video_crf}` : '' }}{{ profile.video_bitrate ? ` ${profile.video_bitrate}` : '' }}</td>
            <td>{{ profile.audio_codec }} {{ profile.audio_bitrate ? ` ${profile.audio_bitrate}` : '' }} {{ profile.audio_channels }}ch</td>
            <td><span :class="['badge', profile.enabled ? 'badge-success' : 'badge-secondary']">{{ profile.enabled ? 'enabled' : 'disabled' }}</span></td>
            <td class="actions">
              <button class="link-button" @click="update(profile)">Save</button>
              <button class="link-button danger" @click="destroy(profile)">Delete</button>
            </td>
          </tr>
          <tr v-if="!loading && profiles.length === 0"><td colspan="5" class="text-center text-muted">No profiles yet.</td></tr>
        </tbody>
      </table>
    </div>
  </section>
</template>