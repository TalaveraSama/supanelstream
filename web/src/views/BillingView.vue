<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { api, type Invoice, type Plan, type Reseller } from '../services/api'

const plans = ref<Plan[]>([])
const invoices = ref<Invoice[]>([])
const resellers = ref<Reseller[]>([])
const error = ref('')
const loading = ref(true)
const planForm = reactive({ name: '', price_cents: 500, duration_days: 30, max_connections: 1 })
const invoiceForm = reactive({ reseller_id: '', plan_id: '' })

function money(cents: number): string {
  return `$${(cents / 100).toFixed(2)}`
}

async function load(): Promise<void> {
  loading.value = true
  try {
    const [planResponse, invoiceResponse, resellerResponse] = await Promise.all([
      api.plans(),
      api.invoices(),
      api.resellers(),
    ])
    plans.value = planResponse.data
    invoices.value = invoiceResponse.data
    resellers.value = resellerResponse.data
    invoiceForm.reseller_id ||= resellers.value[0]?.id ?? ''
    invoiceForm.plan_id ||= plans.value[0]?.id ?? ''
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Failed to load billing'
  } finally {
    loading.value = false
  }
}

async function createPlan(): Promise<void> {
  await api.createPlan({ ...planForm })
  Object.assign(planForm, { name: '', price_cents: 500, duration_days: 30, max_connections: 1 })
  await load()
}

async function createInvoice(): Promise<void> {
  if (!invoiceForm.reseller_id || !invoiceForm.plan_id) return
  await api.createInvoice(invoiceForm.reseller_id, invoiceForm.plan_id)
  await load()
}

async function pay(invoice: Invoice): Promise<void> {
  if (!window.confirm(`Charge ${money(invoice.amount_cents)} from ${invoice.reseller_email}?`)) return
  try {
    await api.payInvoice(invoice.id)
    await load()
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Payment failed'
  }
}

async function renew(invoice: Invoice): Promise<void> {
  await api.renewInvoice(invoice.id)
  await load()
}

async function refund(invoice: Invoice): Promise<void> {
  if (!window.confirm(`Refund ${money(invoice.total_cents ?? invoice.amount_cents)} to ${invoice.reseller_email}?`)) return
  await api.refundInvoice(invoice.id)
  await load()
}

async function pdf(invoice: Invoice): Promise<void> {
  const blob = await api.invoicePdf(invoice.id)
  const link = document.createElement('a')
  link.href = URL.createObjectURL(blob)
  link.download = `invoice-${invoice.id}.pdf`
  link.click()
  URL.revokeObjectURL(link.href)
}

onMounted(load)
</script>

<template>
  <section class="stack">
    <div v-if="error" class="error">{{ error }}</div>

    <div class="grid two">
      <div class="card">
        <div class="card-head">
          <div><h2>Plans</h2><p class="muted">Prepaid plans charged from reseller credit.</p></div>
        </div>
        <form class="form-grid" @submit.prevent="createPlan">
          <label>Name<input v-model="planForm.name" required /></label>
          <label>Price (cents)<input v-model.number="planForm.price_cents" type="number" min="0" /></label>
          <label>Days<input v-model.number="planForm.duration_days" type="number" min="1" /></label>
          <label>Connections<input v-model.number="planForm.max_connections" type="number" min="1" /></label>
          <button class="primary" type="submit">Create plan</button>
        </form>
        <table class="table">
          <thead><tr><th>Name</th><th>Price</th><th>Days</th><th>Conns</th></tr></thead>
          <tbody>
            <tr v-for="plan in plans" :key="plan.id">
              <td><strong>{{ plan.name }}</strong></td>
              <td>{{ money(plan.price_cents) }}</td>
              <td>{{ plan.duration_days }}</td>
              <td>{{ plan.max_connections }}</td>
            </tr>
            <tr v-if="!loading && plans.length === 0"><td colspan="4" class="muted">No plans yet.</td></tr>
          </tbody>
        </table>
      </div>

      <div class="card">
        <div class="card-head">
          <div><h2>Invoice</h2><p class="muted">Create and charge a reseller invoice.</p></div>
        </div>
        <form class="form-grid" @submit.prevent="createInvoice">
          <label>
            Reseller
            <select v-model="invoiceForm.reseller_id">
              <option v-for="reseller in resellers" :key="reseller.id" :value="reseller.id">{{ reseller.email }}</option>
            </select>
          </label>
          <label>
            Plan
            <select v-model="invoiceForm.plan_id">
              <option v-for="plan in plans" :key="plan.id" :value="plan.id">{{ plan.name }} · {{ money(plan.price_cents) }}</option>
            </select>
          </label>
          <button class="primary" type="submit" :disabled="!invoiceForm.reseller_id || !invoiceForm.plan_id">Create invoice</button>
        </form>
      </div>
    </div>

    <div class="card">
      <div class="card-head"><div><h2>Invoices</h2><p class="muted">Payments debit the reseller wallet atomically.</p></div></div>
      <table class="table">
        <thead><tr><th>Reseller</th><th>Plan</th><th>Amount</th><th>Status</th><th>Due</th><th></th></tr></thead>
        <tbody>
          <tr v-for="invoice in invoices" :key="invoice.id">
            <td>{{ invoice.reseller_email }}</td>
            <td>{{ invoice.plan_name || '—' }}</td>
            <td>
              {{ money(invoice.total_cents ?? invoice.amount_cents) }}
              <small v-if="invoice.tax_cents" class="muted">(tax {{ money(invoice.tax_cents) }})</small>
            </td>
            <td><span :class="['badge', invoice.status === 'paid' ? 'active' : 'disabled']">{{ invoice.status }}</span></td>
            <td>{{ new Date(invoice.due_at).toLocaleDateString() }}</td>
            <td class="actions">
              <button v-if="invoice.status !== 'paid'" class="link-button" @click="pay(invoice)">Pay</button>
              <button v-if="invoice.status === 'paid'" class="link-button" @click="refund(invoice)">Refund</button>
              <button class="link-button" @click="renew(invoice)">Renew</button>
              <button class="link-button" @click="pdf(invoice)">PDF</button>
            </td>
          </tr>
          <tr v-if="!loading && invoices.length === 0"><td colspan="6" class="muted">No invoices yet.</td></tr>
        </tbody>
      </table>
    </div>
  </section>
</template>
