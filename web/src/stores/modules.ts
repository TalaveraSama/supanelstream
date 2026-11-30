import { ref } from 'vue'
import { defineStore } from 'pinia'
import { api } from '../services/api'

export const useModulesStore = defineStore('modules', () => {
  const keys = ref<Record<string, boolean>>({})
  const loaded = ref(false)

  async function load(): Promise<void> {
    try {
      const list = (await api.modules()).data
      const map: Record<string, boolean> = {}
      for (const module of list) {
        map[module.key] = module.enabled
      }
      keys.value = map
      loaded.value = true
    } catch {
      // Keep whatever we had; views gate on enabled keys only.
    }
  }

  function has(key: string): boolean {
    return keys.value[key] === true
  }

  function reset(): void {
    keys.value = {}
    loaded.value = false
  }

  return { keys, loaded, load, has, reset }
})
