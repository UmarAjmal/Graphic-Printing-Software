<template>
    <PageHeader title="Payables Aging" subtitle="Amounts owed to suppliers as of the selected date">
      <template #actions>
        <a
          :href="route('reports.payables.export-pdf', { type: filters.type, end_date: filters.end_date })"
          class="primary-soft-btn"
          target="_blank"
        >Export PDF</a>
      </template>
    </PageHeader>

    <div class="bg-white dark:bg-gray-800 rounded-lg shadow-sm p-6 mb-6">
      <div class="flex flex-wrap items-end gap-4">
        <div>
          <label class="block text-sm font-medium mb-2">Balance type</label>
          <select v-model="filters.type" @change="applyFilters" class="px-4 py-2 border rounded-lg dark:bg-gray-700">
            <option value="all">All non-zero</option>
            <option value="payable">Payables only</option>
            <option value="advance">Prepayments only</option>
          </select>
        </div>
        <div>
          <label class="block text-sm font-medium mb-2">As of date</label>
          <input type="date" v-model="filters.end_date" class="px-4 py-2 border rounded-lg dark:bg-gray-700">
        </div>
        <button @click="applyFilters" class="px-4 py-2 bg-teal-700 text-white rounded-lg">Apply</button>
        <input v-model="search" type="text" placeholder="Search supplier..." class="flex-1 px-4 py-2 border rounded-lg dark:bg-gray-700">
      </div>
    </div>

    <div class="grid grid-cols-2 md:grid-cols-5 gap-4 mb-6">
      <div class="bg-white dark:bg-gray-800 p-4 rounded-lg shadow-sm">
        <div class="text-xs text-gray-500">Total Payables</div>
        <div class="text-xl font-bold text-red-600">Rs {{ fmt(totalPayables) }}</div>
      </div>
      <div class="bg-white dark:bg-gray-800 p-4 rounded-lg shadow-sm">
        <div class="text-xs text-gray-500">0–30 days</div>
        <div class="text-xl font-bold">Rs {{ fmt(aging.current) }}</div>
      </div>
      <div class="bg-white dark:bg-gray-800 p-4 rounded-lg shadow-sm">
        <div class="text-xs text-gray-500">31–60</div>
        <div class="text-xl font-bold">Rs {{ fmt(aging.days_31_60) }}</div>
      </div>
      <div class="bg-white dark:bg-gray-800 p-4 rounded-lg shadow-sm">
        <div class="text-xs text-gray-500">61–90</div>
        <div class="text-xl font-bold">Rs {{ fmt(aging.days_61_90) }}</div>
      </div>
      <div class="bg-white dark:bg-gray-800 p-4 rounded-lg shadow-sm">
        <div class="text-xs text-gray-500">90+ days</div>
        <div class="text-xl font-bold text-red-700">Rs {{ fmt(aging.days_90_plus) }}</div>
      </div>
    </div>

    <div class="bg-white dark:bg-gray-800 rounded-lg shadow-sm overflow-x-auto">
      <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
        <thead class="bg-gray-50 dark:bg-gray-700">
          <tr>
            <th class="px-4 py-3 text-left text-xs uppercase">Supplier</th>
            <th class="px-4 py-3 text-right text-xs uppercase">0–30</th>
            <th class="px-4 py-3 text-right text-xs uppercase">31–60</th>
            <th class="px-4 py-3 text-right text-xs uppercase">61–90</th>
            <th class="px-4 py-3 text-right text-xs uppercase">90+</th>
            <th class="px-4 py-3 text-right text-xs uppercase">Balance</th>
          </tr>
        </thead>
        <tbody>
          <tr v-if="filtered.length === 0">
            <td colspan="6" class="px-4 py-6 text-center text-gray-500">No balances</td>
          </tr>
          <tr v-for="row in filtered" :key="row.id" class="border-t">
            <td class="px-4 py-3">
              <div class="font-medium">{{ row.name }}</div>
              <div class="text-xs text-gray-500">{{ row.phone || '-' }}</div>
            </td>
            <td class="px-4 py-3 text-right">{{ fmt(row.current) }}</td>
            <td class="px-4 py-3 text-right">{{ fmt(row.days_31_60) }}</td>
            <td class="px-4 py-3 text-right">{{ fmt(row.days_61_90) }}</td>
            <td class="px-4 py-3 text-right">{{ fmt(row.days_90_plus) }}</td>
            <td class="px-4 py-3 text-right font-bold" :class="row.balance >= 0 ? 'text-red-600' : 'text-green-600'">
              {{ fmt(Math.abs(row.balance)) }} {{ row.balance >= 0 ? 'Cr' : 'Dr' }}
            </td>
          </tr>
        </tbody>
      </table>
    </div>
</template>

<script setup>
import { computed, ref } from 'vue'
import { router } from '@inertiajs/vue3'
import AppLayout from '@/layouts/AppLayout.vue'
import PageHeader from '@/components/PageHeader.vue'

const props = defineProps({
  suppliers: { type: Array, default: () => [] },
  filters: { type: Object, default: () => ({}) },
  aging_totals: { type: Object, default: () => ({}) },
})

const filters = ref({
  type: props.filters.type || 'all',
  end_date: props.filters.end_date || new Date().toISOString().slice(0, 10),
})
const search = ref('')
const aging = computed(() => props.aging_totals || {})
const filtered = computed(() => {
  const q = search.value.toLowerCase()
  if (!q) return props.suppliers
  return props.suppliers.filter((s) => s.name.toLowerCase().includes(q) || (s.phone && s.phone.includes(q)))
})
const totalPayables = computed(() => filtered.value.filter((s) => s.balance > 0).reduce((n, s) => n + Number(s.balance), 0))
const fmt = (n) => Number(n || 0).toLocaleString('en-PK', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
const applyFilters = () => {
  router.get(route('reports.payables'), filters.value, { preserveState: true, replace: true })
}
</script>
