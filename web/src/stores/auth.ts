import { computed, ref } from 'vue'
import { defineStore } from 'pinia'
import { api, type User } from '../services/api'

export const useAuthStore = defineStore('auth', () => {
  const token = ref(localStorage.getItem('fpc_token') ?? '')
  const user = ref<User | null>(null)
  const loading = ref(false)

  const isAuthenticated = computed(() => token.value !== '')

  async function login(email: string, password: string, code = ''): Promise<void> {
    loading.value = true
    try {
      const response = await api.login(email, password, code)
      token.value = response.access_token
      localStorage.setItem('fpc_token', response.access_token)
      user.value = await api.me()
    } finally {
      loading.value = false
    }
  }

  async function loadUser(): Promise<void> {
    if (!token.value) return
    user.value = await api.me()
  }

  function logout(): void {
    const current = token.value
    token.value = ''
    user.value = null
    localStorage.removeItem('fpc_token')
    if (current !== '') {
      void fetch('/api/v1/auth/logout', {
        method: 'POST',
        headers: { Authorization: `Bearer ${current}` },
      }).catch(() => undefined)
    }
  }

  return { token, user, loading, isAuthenticated, login, loadUser, logout }
})
