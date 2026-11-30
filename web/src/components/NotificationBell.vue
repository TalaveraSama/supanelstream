<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { api, type Notification } from '../services/api'

const items = ref<Notification[]>([])
const unread = ref(0)
const open = ref(false)
let timer: number | undefined

async function load(): Promise<void> {
  try {
    const response = await api.notifications()
    items.value = response.data
    unread.value = response.unread
  } catch {
    // keep the bell quiet when the session is still loading
  }
}

async function markRead(item: Notification): Promise<void> {
  if (item.read) return
  await api.readNotification(item.id)
  await load()
}

async function markAll(): Promise<void> {
  await api.readAllNotifications()
  await load()
}

onMounted(() => {
  void load()
  timer = window.setInterval(load, 30000)
})
onBeforeUnmount(() => window.clearInterval(timer))
</script>

<template>
  <div class="bell">
    <button class="bell-button" :title="`${unread} unread`" @click="open = !open">
      <i class="fas fa-bell"></i>
      <span v-if="unread" class="bell-badge">{{ unread }}</span>
    </button>
    <div v-if="open" class="bell-panel">
      <div class="bell-head">
        <strong>Notifications</strong>
        <button v-if="unread" class="link-button" @click="markAll">Mark all read</button>
      </div>
      <button v-for="item in items" :key="item.id" class="bell-item" :class="{ unread: !item.read }" @click="markRead(item)">
        <strong>{{ item.title }}</strong>
        <small>{{ item.body }}</small>
        <small class="muted">{{ new Date(item.created_at).toLocaleString() }}</small>
      </button>
      <p v-if="items.length === 0" class="muted bell-empty">No notifications.</p>
    </div>
  </div>
</template>

<style scoped>
.bell { position: relative; }
.bell-button { position: relative; background: none; border: 0; font-size: 1rem; cursor: pointer; color: inherit; padding: 6px 10px; }
.bell-badge { position: absolute; top: 0; right: 2px; background: #dc2626; color: #fff; border-radius: 999px; font-size: 0.65rem; padding: 1px 5px; }
.bell-panel { position: absolute; right: 0; top: 36px; width: 320px; max-height: 420px; overflow-y: auto; background: #fff; border: 1px solid #cbd5e1; border-radius: 8px; box-shadow: 0 8px 24px rgba(15, 23, 42, 0.18); z-index: 60; }
.bell-head { display: flex; justify-content: space-between; align-items: center; padding: 8px 10px; border-bottom: 1px solid #e2e8f0; }
.bell-item { display: grid; gap: 2px; width: 100%; text-align: left; background: none; border: 0; border-bottom: 1px solid #f1f5f9; padding: 8px 10px; cursor: pointer; }
.bell-item.unread { background: #eff6ff; }
.bell-empty { padding: 12px; }
</style>
