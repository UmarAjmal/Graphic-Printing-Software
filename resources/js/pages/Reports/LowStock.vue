<template>
    <PageHeader
      title="Low Stock Report"
      subtitle="Products at or below reorder level"
    />

    <div class="bg-white dark:bg-gray-800 rounded-lg shadow-sm overflow-hidden">
      <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
        <thead class="bg-gray-50 dark:bg-gray-700">
          <tr>
            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Product</th>
            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Category</th>
            <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">On Hand</th>
            <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">Reorder Level</th>
            <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">Shortage</th>
            <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">Value at Cost</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
          <tr v-if="!products.length">
            <td colspan="6" class="px-6 py-8 text-center text-gray-500">All products are above reorder level.</td>
          </tr>
          <tr v-for="item in products" :key="item.id">
            <td class="px-6 py-3">
              <div class="font-medium text-gray-900 dark:text-white">{{ item.name }}</div>
              <div class="text-xs text-gray-500">{{ item.sku }}</div>
            </td>
            <td class="px-6 py-3 text-sm">{{ item.category?.name || '-' }}</td>
            <td class="px-6 py-3 text-sm text-right text-red-600 font-semibold">{{ Number(item.current_stock || 0).toFixed(2) }}</td>
            <td class="px-6 py-3 text-sm text-right">{{ Number(item.min_stock || 0).toFixed(2) }}</td>
            <td class="px-6 py-3 text-sm text-right">{{ Number(item.shortage || 0).toFixed(2) }}</td>
            <td class="px-6 py-3 text-sm text-right">Rs {{ Number(item.stock_value_cost || 0).toLocaleString('en-PK') }}</td>
          </tr>
        </tbody>
      </table>
    </div>
</template>

<script setup>
import AppLayout from '@/layouts/AppLayout.vue'
import PageHeader from '@/components/PageHeader.vue'

defineProps({
  products: { type: Array, default: () => [] },
})
</script>
