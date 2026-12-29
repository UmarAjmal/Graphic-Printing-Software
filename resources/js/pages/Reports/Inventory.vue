<template>
    <PageHeader
      title="Inventory Valuation"
      subtitle="On-hand stock valued at cost and selling price"
    />

    <StatsCards :stats="statsCards" />

    <div class="bg-white dark:bg-gray-800 rounded-lg shadow-sm overflow-hidden">
      <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
        <thead class="bg-gray-50 dark:bg-gray-700">
          <tr>
            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Product</th>
            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Category</th>
            <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">Qty</th>
            <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">Cost</th>
            <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">Sale</th>
            <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">Value (Cost)</th>
            <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">Value (Sale)</th>
            <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">Status</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
          <tr v-for="item in products" :key="item.id">
            <td class="px-6 py-3">
              <div class="font-medium text-gray-900 dark:text-white">{{ item.name }}</div>
              <div class="text-xs text-gray-500">{{ item.sku }}</div>
            </td>
            <td class="px-6 py-3 text-sm">{{ item.category?.name || '-' }}</td>
            <td class="px-6 py-3 text-sm text-right">{{ Number(item.current_stock || 0).toFixed(2) }}</td>
            <td class="px-6 py-3 text-sm text-right">{{ money(item.purchase_rate) }}</td>
            <td class="px-6 py-3 text-sm text-right">{{ money(item.sale_rate) }}</td>
            <td class="px-6 py-3 text-sm text-right">{{ money(item.stock_value_cost) }}</td>
            <td class="px-6 py-3 text-sm text-right">{{ money(item.stock_value_sale) }}</td>
            <td class="px-6 py-3 text-right">
              <span v-if="item.is_low" class="px-2 py-1 text-xs rounded-full bg-red-100 text-red-800">Low</span>
              <span v-else class="px-2 py-1 text-xs rounded-full bg-green-100 text-green-800">OK</span>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
</template>

<script setup>
import { computed } from 'vue'
import AppLayout from '@/layouts/AppLayout.vue'
import PageHeader from '@/components/PageHeader.vue'
import StatsCards from '@/components/Reports/StatsCards.vue'

const props = defineProps({
  products: { type: Array, default: () => [] },
  totals: { type: Object, default: () => ({}) },
})

const money = (v) => 'Rs ' + Number(v || 0).toLocaleString('en-PK', { maximumFractionDigits: 0 })

const statsCards = computed(() => [
  { key: 'items', label: 'Products', value: props.totals.total_items || 0, type: 'number', icon: 'ChartIcon', borderColor: 'border-blue-500', iconBg: 'bg-blue-100', iconColor: 'text-blue-600' },
  { key: 'cost', label: 'Stock at Cost', value: props.totals.total_cost_value || 0, type: 'currency', icon: 'CurrencyIcon', borderColor: 'border-yellow-500', iconBg: 'bg-yellow-100', iconColor: 'text-yellow-600' },
  { key: 'sale', label: 'Stock at Sale', value: props.totals.total_sale_value || 0, type: 'currency', icon: 'CurrencyIcon', borderColor: 'border-green-500', iconBg: 'bg-green-100', iconColor: 'text-green-600' },
  { key: 'low', label: 'Low Stock SKUs', value: props.totals.low_stock_count || 0, type: 'number', icon: 'ChartIcon', borderColor: 'border-red-500', iconBg: 'bg-red-100', iconColor: 'text-red-600' },
])
</script>
