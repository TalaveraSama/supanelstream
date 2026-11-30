<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { api } from '../services/api'

const enabled = ref(false)
const secret = ref('')
const uri = ref('')
const code = ref('')
const recoveryCodes = ref<string[]>([])
const password = ref('')
const error = ref('')
const notice = ref('')
const loading = ref(true)

async function load(): Promise<void> {
  loading.value = true
  try {
    enabled.value = (await api.twoFactorStatus()).enabled
    error.value = ''
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Failed to load 2FA status'
  } finally {
    loading.value = false
  }
}

async function setup(): Promise<void> {
  error.value = ''
  notice.value = ''
  try {
    const response = await api.twoFactorSetup(password.value)
    secret.value = response.secret
    uri.value = response.otpauth_uri
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Setup failed'
  }
}

async function confirm(): Promise<void> {
  try {
    const response = await api.twoFactorConfirm(code.value, password.value)
    enabled.value = response.enabled
    recoveryCodes.value = response.recovery_codes
    secret.value = ''
    uri.value = ''
    code.value = ''
    password.value = ''
    notice.value = 'Two-factor authentication enabled. Save the recovery codes now.'
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Invalid code'
  }
}

async function disable(): Promise<void> {
  if (!window.confirm('Disable two-factor authentication?')) return
  try {
    enabled.value = (await api.twoFactorDisable(code.value, password.value)).enabled
    code.value = ''
    password.value = ''
    notice.value = 'Two-factor authentication disabled.'
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Invalid code'
  }
}

onMounted(load)
</script>

<template>
  <section class="stack">
    <div v-if="error" class="error">{{ error }}</div>
    <div v-if="notice" class="notice">{{ notice }}</div>

    <div class="card">
      <div class="card-head">
        <div>
          <h2>Two-factor authentication</h2>
          <p class="muted">TOTP compatible with any authenticator app.</p>
        </div>
        <span :class="['pill', enabled ? 'ok' : 'warn']">{{ enabled ? 'enabled' : 'disabled' }}</span>
      </div>

      <div v-if="recoveryCodes.length" class="notice">
        <strong>Recovery codes (shown once):</strong>
        <div class="recovery-grid">
          <code v-for="item in recoveryCodes" :key="item">{{ item }}</code>
        </div>
        <button class="link-button" @click="recoveryCodes = []">Dismiss</button>
      </div>

      <template v-if="loading">
        <p class="muted">Checking status…</p>
      </template>

      <template v-else-if="!enabled">
        <label>
          Current password
          <input v-model="password" type="password" autocomplete="current-password" placeholder="Your account password" />
        </label>
        <button v-if="!secret" class="primary" @click="setup">Start setup</button>
        <template v-else>
          <p>Add this secret to your authenticator, then confirm with a generated code.</p>
          <p><code class="secret">{{ secret }}</code></p>
          <p class="muted">URI: <code>{{ uri }}</code></p>
          <label>
            Code
            <input v-model="code" inputmode="numeric" placeholder="123456" />
          </label>
          <button class="primary" @click="confirm">Enable 2FA</button>
        </template>
      </template>

      <template v-else>
        <p>Enter your password and a current code to disable 2FA.</p>
        <label>
          Current password
          <input v-model="password" type="password" autocomplete="current-password" />
        </label>
        <label>
          Code
          <input v-model="code" inputmode="numeric" placeholder="123456" />
        </label>
        <button class="secondary" @click="disable">Disable 2FA</button>
      </template>
    </div>
  </section>
</template>

<style scoped>
.secret { font-size: 1.1rem; letter-spacing: 0.06em; user-select: all; }
.recovery-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 6px; margin: 10px 0; }
</style>
