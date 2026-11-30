<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { api, type Ticket, type TicketAttachment, type TicketDetail } from '../services/api'

const tickets = ref<Ticket[]>([])
const selected = ref<TicketDetail | null>(null)
const loading = ref(true)
const error = ref('')
const form = reactive({ subject: '', body: '' })
const reply = ref('')
const attachments = ref<TicketAttachment[]>([])
const pendingFile = ref<File | null>(null)
const uploading = ref(false)
const users = ref<Array<{ id: string; email: string }>>([])
const assigning = ref('')

async function load(): Promise<void> {
  loading.value = true
  try {
    const response = await api.tickets()
    tickets.value = response.data
    error.value = ''
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Failed to load tickets'
  } finally {
    loading.value = false
  }
}

async function open(ticket: Ticket): Promise<void> {
  try {
    selected.value = await api.ticket(ticket.id)
    assigning.value = selected.value.assignee_id ?? ''
    attachments.value = (await api.ticketAttachments(ticket.id)).data
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Failed to open ticket'
  }
}

function chooseFile(event: Event): void {
  const input = event.target as HTMLInputElement
  pendingFile.value = input.files?.[0] ?? null
}

async function upload(): Promise<void> {
  if (!selected.value || !pendingFile.value) return
  uploading.value = true
  try {
    await api.uploadTicketAttachment(selected.value.id, pendingFile.value)
    pendingFile.value = null
    attachments.value = (await api.ticketAttachments(selected.value.id)).data
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Upload failed'
  } finally {
    uploading.value = false
  }
}

async function download(file: TicketAttachment): Promise<void> {
  if (!selected.value) return
  const blob = await api.downloadTicketAttachment(selected.value.id, file.id)
  const link = document.createElement('a')
  link.href = URL.createObjectURL(blob)
  link.download = file.file_name
  link.click()
  URL.revokeObjectURL(link.href)
}

async function create(): Promise<void> {
  if (!form.subject.trim() || !form.body.trim()) return
  try {
    const created = await api.createTicket({ ...form })
    form.subject = ''
    form.body = ''
    selected.value = created
    await load()
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Failed to create ticket'
  }
}

async function send(): Promise<void> {
  if (!selected.value || !reply.value.trim()) return
  await api.addTicketMessage(selected.value.id, reply.value)
  reply.value = ''
  await open(selected.value)
  await load()
}

async function setStatus(status: string): Promise<void> {
  if (!selected.value) return
  await api.updateTicket(selected.value.id, { status })
  await open(selected.value)
  await load()
}

async function assign(): Promise<void> {
  if (!selected.value) return
  await api.updateTicket(selected.value.id, { assignee_id: assigning.value || null })
  await open(selected.value)
  await load()
}

onMounted(async () => {
  await load()
  try {
    users.value = (await api.users(1, 100)).data
  } catch {
    users.value = []
  }
})
</script>

<template>
  <section class="stack">
    <div v-if="error" class="error">{{ error }}</div>

    <div class="card">
      <div class="card-head">
        <div>
          <h2>Tickets</h2>
          <p class="muted">Support conversations for this tenant.</p>
        </div>
      </div>
      <form class="form-grid" @submit.prevent="create">
        <label>
          Subject
          <input v-model="form.subject" required maxlength="160" />
        </label>
        <label>
          Message
          <textarea v-model="form.body" required rows="3" />
        </label>
        <button class="primary" type="submit">Open ticket</button>
      </form>
    </div>

    <div class="two-col">
      <div class="card">
        <table class="table">
          <thead>
            <tr><th>Subject</th><th>Status</th><th>Updated</th></tr>
          </thead>
          <tbody>
            <tr v-for="ticket in tickets" :key="ticket.id" class="row-click" @click="open(ticket)">
              <td>{{ ticket.subject }}</td>
              <td><span :class="['pill', ticket.status]">{{ ticket.status }}</span></td>
              <td>{{ new Date(ticket.updated_at).toLocaleString() }}</td>
            </tr>
            <tr v-if="!loading && tickets.length === 0">
              <td colspan="3" class="muted">No tickets yet.</td>
            </tr>
          </tbody>
        </table>
      </div>

      <div v-if="selected" class="card">
        <div class="card-head">
          <div>
            <h3>{{ selected.subject }}</h3>
            <p class="muted">{{ selected.author }} · {{ selected.priority }} · {{ selected.status }} · {{ selected.assignee || 'unassigned' }}</p>
            <div class="assign-row">
              <select v-model="assigning">
                <option value="">Unassigned</option>
                <option v-for="user in users" :key="user.id" :value="user.id">{{ user.email }}</option>
              </select>
              <button class="small" @click="assign">Assign</button>
            </div>
          </div>
          <div>
            <button v-if="selected.status !== 'closed'" class="small" @click="setStatus('closed')">Close</button>
            <button v-else class="small" @click="setStatus('open')">Reopen</button>
          </div>
        </div>

        <div class="ticket-thread">
          <article v-for="message in selected.messages" :key="message.id" class="ticket-message">
            <header><strong>{{ message.author }}</strong> <small>{{ new Date(message.created_at).toLocaleString() }}</small></header>
            <p>{{ message.body }}</p>
          </article>
        </div>

        <form class="form-grid" @submit.prevent="upload">
          <label>
            Attachment <small class="muted">(max 10 MB)</small>
            <input type="file" @change="chooseFile" />
          </label>
          <button class="secondary" type="submit" :disabled="!pendingFile || uploading">
            {{ uploading ? 'Uploading…' : 'Upload attachment' }}
          </button>
        </form>

        <div v-if="attachments.length" class="attachment-list">
          <strong>Attachments</strong>
          <button v-for="file in attachments" :key="file.id" class="link-button attachment" @click="download(file)">
            {{ file.file_name }} <small class="muted">({{ Math.ceil(file.size / 1024) }} KB)</small>
          </button>
        </div>

        <form class="form-grid" @submit.prevent="send">
          <label>
            Reply
            <textarea v-model="reply" rows="3" required />
          </label>
          <button class="primary" type="submit">Send reply</button>
        </form>
      </div>
      <div v-else class="card muted">Select a ticket to read it.</div>
    </div>
  </section>
</template>

<style scoped>
.two-col { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
@media (max-width: 900px) { .two-col { grid-template-columns: 1fr; } }
.row-click { cursor: pointer; }
.ticket-thread { display: grid; gap: 10px; margin: 12px 0 18px; }
.ticket-message { border-left: 3px solid #0d5f6b; padding: 8px 12px; background: #f7f9fc; border-radius: 0 8px 8px 0; }
.ticket-message p { margin: 6px 0 0; white-space: pre-wrap; }
.attachment-list { display: grid; gap: 4px; margin: 10px 0 16px; }
.attachment { text-align: left; }
.assign-row { display: flex; gap: 6px; margin-top: 6px; }
</style>
