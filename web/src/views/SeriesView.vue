<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { api, type Stream } from '../services/api'

const series = ref<Stream[]>([])
const loading = ref(true)
const error = ref('')
const showForm = ref(false)
const form = reactive({ name: '', source_url: '', description: '', cover_url: '' })

async function load(): Promise<void> {
  loading.value = true
  try {
    series.value = (await api.streams()).data.filter((stream) => stream.kind === 'series')
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Failed to load series'
  } finally {
    loading.value = false
  }
}

async function create(): Promise<void> {
  try {
    await api.createStream({ ...form, kind: 'series' })
    Object.assign(form, { name: '', source_url: '', description: '', cover_url: '' })
    showForm.value = false
    await load()
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Failed to create series'
  }
}

async function remove(item: Stream): Promise<void> {
  if (!window.confirm(`Delete ${item.name}?`)) return
  await api.deleteStream(item.id)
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
          <h2>Series</h2>
          <p class="muted">Series metadata and episodes.</p>
        </div>
        <button class="primary" @click="showForm = !showForm">{{ showForm ? 'Cancel' : 'New series' }}</button>
      </div>

      <form v-if="showForm" class="form-grid" @submit.prevent="create">
        <label>
          Title
          <input v-model="form.name" required />
        </label>
        <label>
          Cover URL
          <input v-model="form.cover_url" type="url" />
        </label>
        <label class="span-2">
          Source / folder URL
          <input v-model="form.source_url" type="url" required placeholder="https://… o s3://vod/series/" />
        </label>
        <label class="span-2">
          Overview
          <textarea v-model="form.description" rows="3" />
        </label>
        <button class="primary" type="submit">Create series</button>
      </form>

      <table class="table">
        <thead>
          <tr><th>Title</th><th>Overview</th><th>Status</th><th></th></tr>
        </thead>
        <tbody>
          <tr v-for="item in series" :key="item.id">
            <td><router-link :to="`/series/${item.id}`"><strong>{{ item.name }}</strong></router-link></td>
            <td class="truncate">{{ item.description || '—' }}</td>
            <td><span :class="['badge', item.enabled ? 'active' : 'disabled']">{{ item.enabled ? 'active' : 'disabled' }}</span></td>
            <td class="actions">
              <router-link :to="`/series/${item.id}`" class="link-button">Episodes</router-link>
              <button class="link-button danger" @click="remove(item)">Delete</button>
            </td>
          </tr>
          <tr v-if="!loading && series.length === 0"><td colspan="4" class="muted">No series yet.</td></tr>
        </tbody>
      </table>
    </div>
  </section>
</template>
