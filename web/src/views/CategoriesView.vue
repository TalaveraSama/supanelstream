<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { api, type Category } from '../services/api'

const categories = ref<Category[]>([])
const error = ref('')
const form = reactive({ name: '', kind: 'live' })

const grouped = computed(() => {
  const map: Record<string, Category[]> = { live: [], movie: [], series: [] }
  for (const category of categories.value) map[category.kind]?.push(category)
  return map
})

async function load(): Promise<void> {
  try {
    categories.value = (await api.categories()).data
    error.value = ''
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Failed to load categories'
  }
}

async function create(): Promise<void> {
  if (!form.name.trim()) return
  await api.createCategory({ ...form })
  form.name = ''
  await load()
}

async function move(category: Category, direction: -1 | 1): Promise<void> {
  const list = grouped.value[category.kind] ?? []
  const index = list.findIndex((item) => item.id === category.id)
  const target = index + direction
  if (target < 0 || target >= list.length) return
  const ids = list.map((item) => item.id)
  ;[ids[index], ids[target]] = [ids[target], ids[index]]
  await api.reorderCategories(ids)
  await load()
}

async function destroy(category: Category): Promise<void> {
  if (!window.confirm(`Delete category ${category.name}? Streams keep existing but lose the category.`)) return
  await api.deleteCategory(category.id)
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
          <h2>Categories</h2>
          <p class="muted">Stable ordering per catalog kind.</p>
        </div>
        <button class="secondary" @click="load">Refresh</button>
      </div>
      <form class="form-grid" @submit.prevent="create">
        <label>Name <input v-model="form.name" required maxlength="120" /></label>
        <label>
          Kind
          <select v-model="form.kind">
            <option value="live">Live</option>
            <option value="movie">Movies</option>
            <option value="series">Series</option>
          </select>
        </label>
        <button class="primary" type="submit">Add category</button>
      </form>
    </div>

    <div v-for="(items, kind) in grouped" :key="kind" class="card">
      <h3>{{ kind }}</h3>
      <table class="table">
        <thead><tr><th>Position</th><th>Name</th><th class="right">Actions</th></tr></thead>
        <tbody>
          <tr v-for="category in items" :key="category.id">
            <td>{{ category.position }}</td>
            <td>{{ category.name }}</td>
            <td class="right">
              <button class="small" @click="move(category, -1)">↑</button>
              <button class="small" @click="move(category, 1)">↓</button>
              <button class="small danger" @click="destroy(category)">Delete</button>
            </td>
          </tr>
          <tr v-if="items.length === 0"><td colspan="3" class="muted">No categories.</td></tr>
        </tbody>
      </table>
    </div>
  </section>
</template>
