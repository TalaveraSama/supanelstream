<script setup lang="ts">
import { ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { api, type SearchResult } from '../services/api'

const router = useRouter()
const query = ref('')
const results = ref<SearchResult[]>([])
const open = ref(false)
let timer: number | undefined

watch(query, (value) => {
  window.clearTimeout(timer)
  if (value.trim().length < 2) {
    results.value = []
    open.value = false
    return
  }
  timer = window.setTimeout(async () => {
    try {
      results.value = (await api.search(value.trim())).data
      open.value = true
    } catch {
      results.value = []
    }
  }, 250)
})

async function go(result: SearchResult): Promise<void> {
  open.value = false
  query.value = ''
  const routes: Record<string, string> = { line: '/lines', stream: '/streams', user: '/users', ticket: '/tickets' }
  await router.push(routes[result.type] ?? '/')
}
</script>

<template>
  <div class="global-search">
    <input v-model="query" placeholder="Search lines, streams, users…" @focus="open = results.length > 0" />
    <div v-if="open && results.length" class="search-results">
      <button v-for="result in results" :key="result.type + result.id" class="search-result" @click="go(result)">
        <span class="pill">{{ result.type }}</span>
        <strong>{{ result.label }}</strong>
        <small class="muted">{{ result.subtitle }}</small>
      </button>
    </div>
    <div v-else-if="open" class="search-results muted">No matches.</div>
  </div>
</template>

<style scoped>
.global-search { position: relative; width: min(360px, 40vw); margin-left: 12px; }
.global-search input { width: 100%; padding: 6px 10px; border: 1px solid #cbd5e1; border-radius: 8px; }
.search-results { position: absolute; z-index: 50; top: 36px; left: 0; right: 0; background: #fff; border: 1px solid #cbd5e1; border-radius: 8px; box-shadow: 0 8px 24px rgba(15, 23, 42, 0.16); padding: 4px; }
.search-result { display: grid; grid-template-columns: auto 1fr; gap: 4px 8px; width: 100%; text-align: left; background: none; border: 0; padding: 8px; border-radius: 6px; cursor: pointer; }
.search-result:hover { background: #f1f5f9; }
.search-result small { grid-column: 2; }
</style>
