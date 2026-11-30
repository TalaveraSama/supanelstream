<script setup lang="ts">
import { computed } from 'vue'

const props = defineProps<{ page: number; total: number; perPage: number }>()
const emit = defineEmits<{ (event: 'update:page', page: number): void }>()

const lastPage = computed(() => Math.max(1, Math.ceil(props.total / props.perPage)))
const pages = computed(() => {
  const current = props.page
  const last = lastPage.value
  const values: Array<number | '…'> = []
  const start = Math.max(1, current - 2)
  const end = Math.min(last, current + 2)
  if (start > 1) values.push(1)
  if (start > 2) values.push('…')
  for (let page = start; page <= end; page++) values.push(page)
  if (end < last - 1) values.push('…')
  if (end < last) values.push(last)
  return values
})

function go(page: number): void {
  if (page < 1 || page > lastPage.value || page === props.page) return
  emit('update:page', page)
}
</script>

<template>
  <div v-if="total > perPage" class="d-flex justify-content-between align-items-center mt-3 flex-wrap gap-2">
    <small class="text-muted">
      {{ total }} records · page {{ page }} of {{ lastPage }}
    </small>
    <nav aria-label="Pagination">
      <ul class="pagination pagination-sm m-0">
        <li class="page-item" :class="{ disabled: page <= 1 }">
          <button class="page-link" @click="go(page - 1)">«</button>
        </li>
        <li v-for="(value, index) in pages" :key="`${value}-${index}`" class="page-item" :class="{ active: value === page, disabled: value === '…' }">
          <button class="page-link" @click="typeof value === 'number' && go(value)">{{ value }}</button>
        </li>
        <li class="page-item" :class="{ disabled: page >= lastPage }">
          <button class="page-link" @click="go(page + 1)">»</button>
        </li>
      </ul>
    </nav>
  </div>
</template>
