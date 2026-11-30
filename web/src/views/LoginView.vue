<script setup lang="ts">
import { ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '../stores/auth'

const auth = useAuthStore()
const route = useRoute()
const router = useRouter()

const email = ref('')
const password = ref('')
const code = ref('')
const error = ref('')
const showPassword = ref(false)

async function submit(): Promise<void> {
  error.value = ''
  try {
    await auth.login(email.value, password.value, code.value)
    const redirect = typeof route.query.redirect === 'string' ? route.query.redirect : '/'
    await router.push(redirect)
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Login failed'
  }
}
</script>

<template>
  <div class="scene">
    <div class="backdrop"></div>

    <div class="glass">
      <div class="login-brand">
        <span class="brand-mark">S</span>
        <div class="brand-copy">
          <strong>Su Stream</strong>
          <small>PANEL</small>
        </div>
      </div>

      <h1>Sign in</h1>
      <p class="subtitle">Streaming control plane. Tenant-scoped access.</p>

      <form @submit.prevent="submit">
        <label class="field">
          <span class="field-label">Email</span>
          <span class="field-box">
            <svg class="field-icon" viewBox="0 0 24 24" aria-hidden="true">
              <rect x="3.5" y="5.5" width="17" height="13" rx="2" fill="none" stroke="currentColor" stroke-width="1.8" />
              <path d="m4.5 7 7.5 5.5L19.5 7" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
            </svg>
            <input
              v-model="email"
              type="email"
              autocomplete="username"
              placeholder="you@example.com"
              required
            />
          </span>
        </label>

        <label class="field">
          <span class="field-label">Password</span>
          <span class="field-box">
            <svg class="field-icon" viewBox="0 0 24 24" aria-hidden="true">
              <rect x="5" y="10.5" width="14" height="9.5" rx="2" fill="none" stroke="currentColor" stroke-width="1.8" />
              <path d="M8.2 10.5V7.8a3.8 3.8 0 0 1 7.6 0v2.7" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" />
            </svg>
            <input
              v-model="password"
              :type="showPassword ? 'text' : 'password'"
              autocomplete="current-password"
              placeholder="••••••••"
              required
            />
            <button
              type="button"
              class="reveal"
              :aria-label="showPassword ? 'Hide password' : 'Show password'"
              @click="showPassword = !showPassword"
            >
              <svg v-if="!showPassword" viewBox="0 0 24 24" aria-hidden="true">
                <path d="M2.5 12S6 5.8 12 5.8 21.5 12 21.5 12 18 18.2 12 18.2 2.5 12 2.5 12Z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" />
                <circle cx="12" cy="12" r="3" fill="none" stroke="currentColor" stroke-width="1.8" />
              </svg>
              <svg v-else viewBox="0 0 24 24" aria-hidden="true">
                <path d="M3 3.5 20.5 21" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" />
                <path d="M10.4 6.1A9.7 9.7 0 0 1 12 5.9c6 0 9.5 6.1 9.5 6.1a17.4 17.4 0 0 1-3.3 4M6.4 7A16.7 16.7 0 0 0 2.5 12S6 18.1 12 18.1c1.4 0 2.7-.3 3.9-.8" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
                <path d="M9.9 10a3 3 0 0 0 4.2 4.2" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" />
              </svg>
            </button>
          </span>
        </label>

        <label class="field">
          <span class="field-label">2FA code <small class="hint">(if enabled)</small></span>
          <span class="field-box">
            <svg class="field-icon" viewBox="0 0 24 24" aria-hidden="true">
              <path d="M12 3.2 19 6v5.9c0 4.3-2.9 7.9-7 8.9-4.1-1-7-4.6-7-8.9V6l7-2.8Z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" />
              <path d="m9 12 2.2 2.2L15.2 10" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
            </svg>
            <input
              v-model="code"
              inputmode="numeric"
              autocomplete="one-time-code"
              placeholder="123456"
            />
          </span>
        </label>

        <p v-if="error" class="error" role="alert">{{ error }}</p>

        <button type="submit" class="submit" :disabled="auth.loading">
          <span v-if="auth.loading" class="spinner" aria-hidden="true"></span>
          {{ auth.loading ? 'Signing in…' : 'Sign in' }}
        </button>
      </form>
    </div>
  </div>
</template>

<style scoped>
.scene {
  position: relative;
  min-height: 100vh;
  display: grid;
  place-items: center;
  padding: 24px;
  overflow: hidden;
}

.backdrop {
  position: absolute;
  inset: 0;
  background: #05080f url('/login-bg.jpg') center / cover no-repeat;
  animation: drift 26s ease-in-out infinite alternate;
}

.backdrop::after {
  content: '';
  position: absolute;
  inset: 0;
  background:
    radial-gradient(120% 90% at 12% 12%, rgba(20, 184, 166, 0.18), transparent 55%),
    radial-gradient(100% 80% at 88% 92%, rgba(249, 115, 22, 0.16), transparent 55%),
    linear-gradient(180deg, rgba(4, 7, 14, 0.5), rgba(4, 7, 14, 0.78));
}

@keyframes drift {
  from { transform: scale(1.02); }
  to { transform: scale(1.1) translateY(-1.5%); }
}

.glass {
  position: relative;
  z-index: 1;
  width: min(420px, 100%);
  padding: 34px 30px 30px;
  border-radius: 18px;
  color: #e8eef7;
  background: linear-gradient(160deg, rgba(17, 25, 40, 0.66), rgba(9, 13, 24, 0.55));
  border: 1px solid rgba(255, 255, 255, 0.16);
  box-shadow:
    0 30px 80px rgba(0, 0, 0, 0.55),
    inset 0 1px 0 rgba(255, 255, 255, 0.12);
  backdrop-filter: blur(18px) saturate(150%);
  -webkit-backdrop-filter: blur(18px) saturate(150%);
  animation: rise 0.6s cubic-bezier(0.2, 0.7, 0.3, 1) both;
}

@keyframes rise {
  from { opacity: 0; transform: translateY(22px) scale(0.98); }
  to { opacity: 1; transform: none; }
}

.login-brand {
  display: flex;
  align-items: center;
  gap: 12px;
  margin-bottom: 20px;
}

.login-brand .brand-mark {
  width: 2.7rem;
  height: 2.7rem;
  font-size: 1.25rem;
  border-radius: 10px;
}

.brand-copy strong {
  display: block;
  font-size: 1.12rem;
  color: #fff;
  letter-spacing: 0.01em;
}

.brand-copy small {
  display: block;
  font-size: 0.68rem;
  font-weight: 700;
  letter-spacing: 0.34em;
  color: #ffb27d;
}

.glass h1 {
  margin: 0 0 4px;
  font-size: 1.5rem;
  color: #fff;
}

.subtitle {
  margin: 0;
  font-size: 0.9rem;
  color: rgba(226, 232, 240, 0.66);
}

form {
  display: grid;
  gap: 15px;
  margin-top: 24px;
}

.field {
  display: grid;
  gap: 7px;
}

.field-label {
  font-size: 0.78rem;
  font-weight: 600;
  letter-spacing: 0.08em;
  text-transform: uppercase;
  color: rgba(226, 232, 240, 0.72);
}

.hint {
  font-weight: 500;
  letter-spacing: normal;
  text-transform: none;
  color: rgba(226, 232, 240, 0.5);
}

.field-box {
  display: flex;
  align-items: center;
  gap: 10px;
  min-height: 46px;
  padding: 0 12px;
  border-radius: 11px;
  background: rgba(255, 255, 255, 0.07);
  border: 1px solid rgba(255, 255, 255, 0.14);
  transition: border-color 0.2s, box-shadow 0.2s, background 0.2s;
}

.field-box:focus-within {
  background: rgba(255, 255, 255, 0.1);
  border-color: rgba(249, 115, 22, 0.65);
  box-shadow: 0 0 0 4px rgba(249, 115, 22, 0.18);
}

.field-icon {
  width: 18px;
  height: 18px;
  flex: 0 0 auto;
  color: rgba(226, 232, 240, 0.55);
  transition: color 0.2s;
}

.field-box:focus-within .field-icon {
  color: #ffb27d;
}

.field-box input {
  flex: 1;
  min-width: 0;
  padding: 12px 0;
  border: 0;
  outline: 0;
  background: transparent;
  color: #fff;
  font-size: 0.96rem;
}

.field-box input::placeholder {
  color: rgba(226, 232, 240, 0.38);
}

.reveal {
  display: inline-flex;
  padding: 6px;
  border: 0;
  border-radius: 8px;
  background: transparent;
  color: rgba(226, 232, 240, 0.55);
  cursor: pointer;
  transition: color 0.2s, background 0.2s;
}

.reveal:hover {
  color: #fff;
  background: rgba(255, 255, 255, 0.08);
}

.reveal svg {
  width: 18px;
  height: 18px;
}

.error {
  margin: 0;
  padding: 10px 12px;
  border-radius: 10px;
  background: rgba(220, 38, 38, 0.18);
  border: 1px solid rgba(248, 113, 113, 0.4);
  color: #fecaca;
  font-size: 0.88rem;
  animation: shake 0.35s ease;
}

@keyframes shake {
  0%, 100% { transform: translateX(0); }
  25% { transform: translateX(-5px); }
  50% { transform: translateX(5px); }
  75% { transform: translateX(-3px); }
}

.submit {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 10px;
  width: 100%;
  min-height: 47px;
  margin-top: 6px;
  border: 0;
  border-radius: 11px;
  cursor: pointer;
  font-weight: 700;
  font-size: 0.97rem;
  letter-spacing: 0.02em;
  color: #fff;
  background: linear-gradient(135deg, #f97316, #dc2626);
  box-shadow: 0 12px 30px rgba(220, 38, 38, 0.35);
  transition: transform 0.15s, box-shadow 0.2s, filter 0.2s;
}

.submit:hover:not(:disabled) {
  transform: translateY(-1px);
  filter: brightness(1.06);
  box-shadow: 0 16px 34px rgba(220, 38, 38, 0.42);
}

.submit:active:not(:disabled) {
  transform: translateY(0);
}

.submit:disabled {
  opacity: 0.7;
  cursor: not-allowed;
}

.spinner {
  width: 15px;
  height: 15px;
  border-radius: 50%;
  border: 2px solid rgba(255, 255, 255, 0.35);
  border-top-color: #fff;
  animation: spin 0.7s linear infinite;
}

@keyframes spin {
  to { transform: rotate(360deg); }
}

@media (max-width: 420px) {
  .glass {
    padding: 26px 20px 22px;
  }
}
</style>
