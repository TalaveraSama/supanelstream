<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { api, type UserGroup } from '../services/api'

type PanelUser = { id: string; email: string; role: string }
const groups = ref<UserGroup[]>([])
const users = ref<PanelUser[]>([])
const error = ref('')
const form = reactive({ name: '', permissions: 'tickets.read,tickets.write' })
const selectedUser = reactive<Record<string, string>>({})

async function load(): Promise<void> {
  try {
    groups.value = (await api.groups()).data
    users.value = (await api.users(1, 100)).data
    error.value = ''
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Failed to load groups'
  }
}

async function create(): Promise<void> {
  if (!form.name.trim()) return
  await api.createGroup(form.name, form.permissions.split(',').map((item) => item.trim()).filter(Boolean))
  form.name = ''
  await load()
}

async function assign(group: UserGroup): Promise<void> {
  const userId = selectedUser[group.id]
  if (!userId) return
  await api.assignGroup(group.id, userId)
  selectedUser[group.id] = ''
  await load()
}

async function unassign(group: UserGroup, email: string): Promise<void> {
  const user = users.value.find((item) => item.email === email)
  if (!user) return
  await api.unassignGroup(group.id, user.id)
  await load()
}

async function destroy(group: UserGroup): Promise<void> {
  if (!window.confirm(`Delete group ${group.name}?`)) return
  await api.deleteGroup(group.id)
  await load()
}

onMounted(load)
</script>

<template>
  <section class="stack">
    <div v-if="error" class="error">{{ error }}</div>
    <div class="card">
      <div class="card-head">
        <div><h2>Permission groups</h2><p class="muted">Extra permissions merged with the user role.</p></div>
        <button class="secondary" @click="load">Refresh</button>
      </div>
      <form class="form-grid" @submit.prevent="create">
        <label>Name <input v-model="form.name" required maxlength="80" /></label>
        <label class="span-2">Permissions <input v-model="form.permissions" placeholder="tickets.read,tickets.write" /></label>
        <button class="primary" type="submit">Create group</button>
      </form>
    </div>

    <div v-for="group in groups" :key="group.id" class="card">
      <div class="card-head">
        <div><h3>{{ group.name }}</h3><p class="muted">{{ group.permissions.join(', ') || 'No extra permissions' }}</p></div>
        <button class="small danger" @click="destroy(group)">Delete</button>
      </div>
      <div class="chips">
        <span v-for="email in group.members" :key="email" class="chip">
          {{ email }} <button class="chip-remove" @click="unassign(group, email)">×</button>
        </span>
        <span v-if="group.members.length === 0" class="muted">No members.</span>
      </div>
      <div class="inline-add">
        <select v-model="selectedUser[group.id]">
          <option value="">Add user…</option>
          <option v-for="user in users" :key="user.id" :value="user.id">{{ user.email }}</option>
        </select>
        <button class="secondary" :disabled="!selectedUser[group.id]" @click="assign(group)">Add</button>
      </div>
    </div>
  </section>
</template>
