<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { api, type Reseller, type ResellerWallet } from '../services/api'

const resellers = ref<Reseller[]>([])
const wallet = ref<ResellerWallet | null>(null)
const selected = ref<Reseller | null>(null)
const loading = ref(true)
const error = ref('')
const showForm = ref(false)
const form = reactive({ email: '', password: '' })

function money(cents: number): string {
  return `$${(cents / 100).toFixed(2)}`
}

async function load(): Promise<void> {
  loading.value = true
  try {
    resellers.value = (await api.resellers()).data
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Failed to load resellers'
  } finally {
    loading.value = false
  }
}

async function create(): Promise<void> {
  try {
    await api.createReseller(form.email, form.password)
    form.email = ''
    form.password = ''
    showForm.value = false
    await load()
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Failed to create reseller'
  }
}

async function adjust(reseller: Reseller, type: 'credit' | 'debit'): Promise<void> {
  const raw = window.prompt(`${type === 'credit' ? 'Credit' : 'Debit'} amount in cents`, '1000')
  if (raw === null) return
  const amount = Number(raw)
  if (!Number.isInteger(amount) || amount <= 0) return

  try {
    if (type === 'credit') await api.creditReseller(reseller.id, amount, 'Manual adjustment')
    else await api.debitReseller(reseller.id, amount, 'Manual adjustment')
    await load()
    if (selected.value?.id === reseller.id) await openWallet(reseller)
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Adjustment failed'
  }
}

async function openWallet(reseller: Reseller): Promise<void> {
  selected.value = reseller
  wallet.value = await api.resellerWallet(reseller.id)
}

onMounted(load)
</script>

<template>
  <section class="stack">
    <div v-if="error" class="error">{{ error }}</div>

    <div class="card">
      <div class="card-head">
        <div>
          <h2>Resellers</h2>
          <p class="muted">Tenant resellers and prepaid credit ledger.</p>
        </div>
        <button class="primary" @click="showForm = !showForm">{{ showForm ? 'Cancel' : 'New reseller' }}</button>
      </div>

      <form v-if="showForm" class="form-grid" @submit.prevent="create">
        <label>
          Email
          <input v-model="form.email" type="email" required />
        </label>
        <label>
          Password
          <input v-model="form.password" type="password" minlength="12" required />
        </label>
        <button class="primary" type="submit">Create reseller</button>
      </form>

      <table class="table">
        <thead><tr><th>Email</th><th>Credit</th><th>Status</th><th></th></tr></thead>
        <tbody>
          <tr v-for="reseller in resellers" :key="reseller.id">
            <td><strong>{{ reseller.email }}</strong></td>
            <td>{{ money(reseller.credit_cents) }}</td>
            <td><span :class="['badge', reseller.enabled ? 'active' : 'disabled']">{{ reseller.enabled ? 'active' : 'disabled' }}</span></td>
            <td class="actions">
              <button class="link-button" @click="adjust(reseller, 'credit')">Credit</button>
              <button class="link-button" @click="adjust(reseller, 'debit')">Debit</button>
              <button class="link-button" @click="openWallet(reseller)">Wallet</button>
            </td>
          </tr>
          <tr v-if="!loading && resellers.length === 0"><td colspan="4" class="muted">No resellers yet.</td></tr>
        </tbody>
      </table>
    </div>

    <div v-if="selected && wallet" class="card">
      <div class="card-head">
        <div>
          <h2>Wallet · {{ selected.email }}</h2>
          <p class="muted">Balance {{ money(wallet.balance_cents) }} {{ wallet.currency }}</p>
        </div>
        <button class="link-button" @click="selected = null; wallet = null">Close</button>
      </div>
      <table class="table">
        <thead><tr><th>Date</th><th>Type</th><th>Amount</th><th>Balance</th><th>Note</th></tr></thead>
        <tbody>
          <tr v-for="transaction in wallet.transactions" :key="transaction.id">
            <td>{{ new Date(transaction.created_at).toLocaleString() }}</td>
            <td><span :class="['badge', transaction.type === 'credit' ? 'active' : 'disabled']">{{ transaction.type }}</span></td>
            <td>{{ money(transaction.amount_cents) }}</td>
            <td>{{ money(transaction.balance_after) }}</td>
            <td class="muted">{{ transaction.description || '—' }}</td>
          </tr>
          <tr v-if="wallet.transactions.length === 0"><td colspan="5" class="muted">No transactions.</td></tr>
        </tbody>
      </table>
    </div>
  </section>
</template>
