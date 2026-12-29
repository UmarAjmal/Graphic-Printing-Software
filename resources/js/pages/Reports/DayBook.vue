<template>
    <PageHeader title="Day Book" subtitle="Cash and bank movements (sales till, receipts, payments, expenses)" />

    <ReportFilters :filters="filters" :loading="loading" @apply="applyFilters" />

    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
      <div class="bg-white dark:bg-gray-800 p-4 rounded-lg shadow-sm">
        <div class="text-xs text-gray-500">Cash In</div>
        <div class="text-xl font-bold text-green-600">{{ money(summary.cash_in) }}</div>
      </div>
      <div class="bg-white dark:bg-gray-800 p-4 rounded-lg shadow-sm">
        <div class="text-xs text-gray-500">Cash Out</div>
        <div class="text-xl font-bold text-red-600">{{ money(summary.cash_out) }}</div>
      </div>
      <div class="bg-white dark:bg-gray-800 p-4 rounded-lg shadow-sm">
        <div class="text-xs text-gray-500">Bank In</div>
        <div class="text-xl font-bold text-green-600">{{ money(summary.bank_in) }}</div>
      </div>
      <div class="bg-white dark:bg-gray-800 p-4 rounded-lg shadow-sm">
        <div class="text-xs text-gray-500">Bank Out</div>
        <div class="text-xl font-bold text-red-600">{{ money(summary.bank_out) }}</div>
      </div>
    </div>

    <div class="bg-white dark:bg-gray-800 rounded-lg shadow-sm overflow-x-auto">
      <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
        <thead class="bg-gray-50 dark:bg-gray-700">
          <tr>
            <th class="px-4 py-3 text-left text-xs uppercase">Date</th>
            <th class="px-4 py-3 text-left text-xs uppercase">Voucher</th>
            <th class="px-4 py-3 text-left text-xs uppercase">Particulars</th>
            <th class="px-4 py-3 text-right text-xs uppercase">Cash In</th>
            <th class="px-4 py-3 text-right text-xs uppercase">Cash Out</th>
            <th class="px-4 py-3 text-right text-xs uppercase">Bank In</th>
            <th class="px-4 py-3 text-right text-xs uppercase">Bank Out</th>
          </tr>
        </thead>
        <tbody>
          <tr v-if="!entries.length">
            <td colspan="7" class="px-4 py-8 text-center text-gray-500">No cash/bank movements in this period.</td>
          </tr>
          <tr v-for="(row, i) in entries" :key="i" class="border-t">
            <td class="px-4 py-2 text-sm">{{ row.date }}</td>
            <td class="px-4 py-2 text-sm font-mono">{{ row.voucher_no }}</td>
            <td class="px-4 py-2 text-sm">{{ row.particulars }}</td>
            <td class="px-4 py-2 text-sm text-right text-green-700">{{ row.cash_in ? money(row.cash_in) : '-' }}</td>
            <td class="px-4 py-2 text-sm text-right text-red-700">{{ row.cash_out ? money(row.cash_out) : '-' }}</td>
            <td class="px-4 py-2 text-sm text-right text-green-700">{{ row.bank_in ? money(row.bank_in) : '-' }}</td>
            <td class="px-4 py-2 text-sm text-right text-red-700">{{ row.bank_out ? money(row.bank_out) : '-' }}</td>
          </tr>
        </tbody>
        <tfoot>
          <tr class="bg-gray-50 dark:bg-gray-700 font-semibold">
            <td colspan="3" class="px-4 py-3 text-right">Net movement</td>
            <td class="px-4 py-3 text-right" colspan="2">Cash {{ money(summary.net_cash) }}</td>
            <td class="px-4 py-3 text-right" colspan="2">Bank {{ money(summary.net_bank) }}</td>
          </tr>
        </tfoot>
      </table>
    </div>
</template>

<script setup>
import { ref } from 'vue'
import { router } from '@inertiajs/vue3'
import AppLayout from '@/layouts/AppLayout.vue'
import PageHeader from '@/components/PageHeader.vue'
import ReportFilters from '@/components/Reports/ReportFilters.vue'

const props = defineProps({
  entries: { type: Array, default: () => [] },
  summary: { type: Object, default: () => ({}) },
  filters: { type: Object, default: () => ({}) },
})

const loading = ref(false)
const money = (v) => 'Rs ' + Number(v || 0).toLocaleString('en-PK', { maximumFractionDigits: 0 })
const applyFilters = (newFilters) => {
  loading.value = true
  router.get(route('reports.day-book'), newFilters, {
    preserveState: true,
    onFinish: () => { loading.value = false },
  })
}
</script>
