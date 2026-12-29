<template>
    <PageHeader title="Tax Report" subtitle="Output tax collected on sales vs input tax on purchases" />

    <ReportFilters :filters="filters" :loading="loading" @apply="applyFilters" />

    <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-6">
      <div class="bg-white dark:bg-gray-800 p-6 rounded-lg shadow-sm">
        <h3 class="font-semibold mb-4">Sales (Output tax)</h3>
        <p class="text-sm text-gray-500">Invoices: {{ report.sales?.invoices || 0 }}</p>
        <p class="mt-2">Taxable: {{ money(report.sales?.taxable) }}</p>
        <p>Tax: <span class="font-bold">{{ money(report.sales?.tax) }}</span></p>
        <p>Gross: {{ money(report.sales?.gross) }}</p>
      </div>
      <div class="bg-white dark:bg-gray-800 p-6 rounded-lg shadow-sm">
        <h3 class="font-semibold mb-4">Purchases (Input tax)</h3>
        <p class="text-sm text-gray-500">Bills: {{ report.purchases?.invoices || 0 }}</p>
        <p class="mt-2">Taxable: {{ money(report.purchases?.taxable) }}</p>
        <p>Tax: <span class="font-bold">{{ money(report.purchases?.tax) }}</span></p>
        <p>Gross: {{ money(report.purchases?.gross) }}</p>
      </div>
      <div class="bg-white dark:bg-gray-800 p-6 rounded-lg shadow-sm border-l-4" :class="(report.net_tax_payable || 0) >= 0 ? 'border-red-500' : 'border-green-500'">
        <h3 class="font-semibold mb-4">Net tax payable</h3>
        <p class="text-3xl font-bold" :class="(report.net_tax_payable || 0) >= 0 ? 'text-red-600' : 'text-green-600'">
          {{ money(Math.abs(report.net_tax_payable || 0)) }}
        </p>
        <p class="text-sm text-gray-500 mt-2">
          {{ (report.net_tax_payable || 0) >= 0 ? 'Payable to FBR / authority' : 'Input tax credit (refundable / carry forward)' }}
        </p>
      </div>
    </div>
</template>

<script setup>
import { ref } from 'vue'
import { router } from '@inertiajs/vue3'
import AppLayout from '@/layouts/AppLayout.vue'
import PageHeader from '@/components/PageHeader.vue'
import ReportFilters from '@/components/Reports/ReportFilters.vue'

const props = defineProps({
  report: { type: Object, default: () => ({}) },
  filters: { type: Object, default: () => ({}) },
})

const loading = ref(false)
const money = (v) => 'Rs ' + Number(v || 0).toLocaleString('en-PK', { maximumFractionDigits: 2 })
const applyFilters = (newFilters) => {
  loading.value = true
  router.get(route('reports.tax'), newFilters, {
    preserveState: true,
    onFinish: () => { loading.value = false },
  })
}
</script>
