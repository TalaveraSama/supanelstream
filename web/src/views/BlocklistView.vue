<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { api, type BlockRule } from '../services/api'

const rules = ref<BlockRule[]>([])
const loading = ref(true)
const error = ref('')
const form = reactive({ type: 'ip', value: '', reason: '' })

async function load(): Promise<void> {
  loading.value = true
  try {
    rules.value = (await api.blockRules()).data
    error.value = ''
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Failed to load blocklist'
  } finally {
    loading.value = false
  }
}

async function create(): Promise<void> {
  if (!form.value.trim()) return
  try {
    await api.createBlockRule({ ...form })
    form.value = ''
    form.reason = ''
    await load()
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Failed to create rule'
  }
}

async function toggle(rule: BlockRule): Promise<void> {
  await api.updateBlockRule(rule.id, { enabled: !rule.enabled })
  await load()
}

async function destroy(rule: BlockRule): Promise<void> {
  if (!window.confirm(`Delete block rule ${rule.value}?`)) return
  await api.deleteBlockRule(rule.id)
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
          <h2>Global blocklist</h2>
          <p class="muted">Applied to every line grant before per-line allow rules.</p>
        </div>
        <button class="secondary" @click="load">Refresh</button>
      </div>

      <form class="form-grid" @submit.prevent="create">
        <label>
          Type
          <select v-model="form.type">
            <option value="ip">IP / CIDR</option>
            <option value="ua">User-agent regex</option>
            <option value="country">Country ISO</option>
            <option value="asn">ASN</option>
            <option value="isp">ISP name</option>
          </select>
        </label>
        <label>
          Value
          <input v-model="form.value" required maxlength="255" placeholder="203.0.113.0/24, #curl#i, ES o 13335" />
        </label>
        <label>
          Reason
          <input v-model="form.reason" maxlength="255" />
        </label>
        <button class="primary" type="submit">Add block</button>
      </form>
    </div>

    <div class="card">
      <table class="table">
        <thead>
          <tr><th>Type</th><th>Value</th><th>Reason</th><th>State</th><th class="right">Actions</th></tr>
        </thead>
        <tbody>
          <tr v-for="rule in rules" :key="rule.id">
            <td><span class="pill">{{ rule.type }}</span></td>
            <td><code>{{ rule.value }}</code></td>
            <td class="muted">{{ rule.reason || '—' }}</td>
            <td><span :class="['pill', rule.enabled ? 'ok' : 'warn']">{{ rule.enabled ? 'enabled' : 'disabled' }}</span></td>
            <td class="right">
              <button class="small" @click="toggle(rule)">{{ rule.enabled ? 'Disable' : 'Enable' }}</button>
              <button class="small danger" @click="destroy(rule)">Delete</button>
            </td>
          </tr>
          <tr v-if="!loading && rules.length === 0">
            <td colspan="5" class="muted">No global blocks.</td>
          </tr>
        </tbody>
      </table>
    </div>
  </section>
</template>
