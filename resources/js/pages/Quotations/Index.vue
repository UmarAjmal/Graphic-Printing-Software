<template>
  <div class="bg-gray-50 dark:bg-gray-900">
    <div class="py-6">
      <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="md:flex md:items-center md:justify-between">
          <div class="flex-1 min-w-0">
            <h2 class="text-2xl font-bold leading-7 text-gray-900 dark:text-white sm:text-3xl sm:truncate">
              Quotation List
            </h2>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
              Quotes do not affect stock until they are converted with Make Sale
            </p>
          </div>
          <div class="mt-4 flex gap-3 md:mt-0 md:ml-4">
            <Link
              v-if="can('quotations.write')"
              :href="route('quotations.create')"
              class="inline-flex items-center px-4 py-2 bg-[#1c404a] text-white rounded-lg hover:bg-[#16353d] transition-colors"
            >
              Add Quotation
            </Link>
          </div>
        </div>

        <div class="mt-6 bg-white dark:bg-gray-800 shadow rounded-lg p-6">
          <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
            <div>
              <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Search</label>
              <input
                v-model="filters.search"
                type="text"
                placeholder="Quotation number or customer..."
                class="mt-1 block w-full border-gray-300 dark:border-gray-600 rounded-md shadow-sm focus:ring-indigo-500 focus:border-indigo-500 dark:bg-gray-700 dark:text-white"
                @input="searchRows"
              />
            </div>
            <div>
              <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">From Date</label>
              <input
                v-model="filters.date_from"
                type="date"
                class="mt-1 block w-full border-gray-300 dark:border-gray-600 rounded-md shadow-sm focus:ring-indigo-500 focus:border-indigo-500 dark:bg-gray-700 dark:text-white"
                @change="searchRows"
              />
            </div>
            <div>
              <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">To Date</label>
              <input
                v-model="filters.date_to"
                type="date"
                class="mt-1 block w-full border-gray-300 dark:border-gray-600 rounded-md shadow-sm focus:ring-indigo-500 focus:border-indigo-500 dark:bg-gray-700 dark:text-white"
                @change="searchRows"
              />
            </div>
            <div class="flex items-end">
              <button
                @click="clearFilters"
                class="w-full bg-gray-200 dark:bg-gray-600 text-gray-800 dark:text-gray-200 py-2 px-4 rounded-md hover:bg-gray-300 dark:hover:bg-gray-500 transition-colors"
              >
                Clear Filters
              </button>
            </div>
          </div>
        </div>

        <div class="mt-6 bg-white dark:bg-gray-800 shadow rounded-lg overflow-hidden">
          <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
              <thead class="bg-gray-50 dark:bg-gray-700">
                <tr>
                  <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">Quotation</th>
                  <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">Customer</th>
                  <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">Items</th>
                  <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">Total</th>
                  <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">Date</th>
                  <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">Status</th>
                  <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">Actions</th>
                </tr>
              </thead>
              <tbody class="bg-white dark:bg-gray-800 divide-y divide-gray-200 dark:divide-gray-700">
                <tr v-if="!rows.length">
                  <td colspan="7" class="px-6 py-8 text-center text-sm text-gray-500">No quotations found.</td>
                </tr>
                <tr v-for="row in rows" :key="row.id" class="hover:bg-gray-50 dark:hover:bg-gray-700">
                  <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900 dark:text-white">
                    {{ row.quotation_no }}
                  </td>
                  <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 dark:text-gray-300">
                    {{ row.customer?.name || 'Walk-in Customer' }}
                  </td>
                  <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 dark:text-gray-300">
                    {{ row.quotation_items?.length || 0 }} items
                  </td>
                  <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900 dark:text-white">
                    PKR {{ formatCurrency(row.grand_total) }}
                  </td>
                  <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 dark:text-gray-300">
                    {{ formatDate(row.quoted_at || row.created_at) }}
                  </td>
                  <td class="px-6 py-4 whitespace-nowrap text-sm">
                    <span v-if="row.status === 'converted'" class="text-green-700">
                      Converted{{ row.sale_invoice_no ? ' · ' + row.sale_invoice_no : '' }}
                    </span>
                    <span v-else class="text-amber-700">Open</span>
                  </td>
                  <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                    <Link
                      v-if="row.status === 'open' && can('quotations.write')"
                      :href="route('quotations.create', { edit_quotation_id: row.id })"
                      class="text-blue-600 hover:text-blue-900 dark:text-blue-400 mr-3"
                    >
                      Edit
                    </Link>
                    <a
                      :href="route('quotations.print.a4', row.id)"
                      target="_blank"
                      class="text-indigo-600 hover:text-indigo-900 dark:text-indigo-400 mr-3"
                    >
                      PDF
                    </a>
                    <Link
                      v-if="row.status === 'open' && can('pos.write')"
                      :href="route('sales.create', { quotation_id: row.id })"
                      class="inline-flex items-center px-2.5 py-1 rounded-md bg-[#f97316] text-white hover:bg-[#ea580c] mr-3"
                    >
                      Make Sale
                    </Link>
                    <Link
                      v-else-if="row.sale_id"
                      :href="route('sales.show', row.sale_id)"
                      class="text-green-700 hover:text-green-900 mr-3"
                    >
                      View Sale
                    </Link>
                    <button
                      v-if="row.status === 'open' && can('quotations.write')"
                      @click="deleteRow(row)"
                      class="text-red-600 hover:text-red-900 dark:text-red-400"
                    >
                      Delete
                    </button>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>

          <div v-if="pagination.last_page > 1" class="bg-white dark:bg-gray-800 px-4 py-3 flex items-center justify-between border-t border-gray-200 dark:border-gray-700 sm:px-6">
            <div class="hidden sm:flex-1 sm:flex sm:items-center sm:justify-between">
              <p class="text-sm text-gray-700 dark:text-gray-300">
                Showing {{ (pagination.current_page - 1) * pagination.per_page + 1 }} to {{ Math.min(pagination.current_page * pagination.per_page, pagination.total) }} of {{ pagination.total }} results
              </p>
              <nav class="relative z-0 inline-flex rounded-md shadow-sm -space-x-px">
                <button
                  @click="loadRows(pagination.current_page - 1)"
                  :disabled="pagination.current_page <= 1"
                  class="relative inline-flex items-center px-2 py-2 rounded-l-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-sm font-medium text-gray-500 disabled:opacity-50"
                >
                  Previous
                </button>
                <button
                  @click="loadRows(pagination.current_page + 1)"
                  :disabled="pagination.current_page >= pagination.last_page"
                  class="relative inline-flex items-center px-2 py-2 rounded-r-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-sm font-medium text-gray-500 disabled:opacity-50"
                >
                  Next
                </button>
              </nav>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, onMounted } from 'vue'
import { router, Link } from '@inertiajs/vue3'
import { useCan } from '@/composables/useCan'

const { can } = useCan()

const rows = ref([])
const pagination = ref({
  current_page: 1,
  last_page: 1,
  per_page: 15,
  total: 0,
})

const filters = ref({
  search: '',
  date_from: '',
  date_to: '',
})

const loadRows = async (page = 1) => {
  try {
    const params = new URLSearchParams({
      page,
      ...filters.value,
    })
    const response = await fetch(`/api/quotations/table?${params}`)
    const data = await response.json()
    rows.value = data.data
    pagination.value = data.pagination
  } catch (error) {
    console.error('Error loading quotations:', error)
  }
}

const searchRows = () => loadRows(1)

const clearFilters = () => {
  filters.value = { search: '', date_from: '', date_to: '' }
  loadRows(1)
}

const deleteRow = (row) => {
  if (!confirm('Delete this quotation?')) return
  router.delete(route('quotations.destroy', row.id), {
    onSuccess: () => loadRows(pagination.value.current_page),
  })
}

const formatCurrency = (amount) => {
  return new Intl.NumberFormat('en-PK', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  }).format(amount || 0)
}

const formatDate = (date) => {
  if (!date) return '—'
  return new Date(date).toLocaleDateString('en-PK', {
    year: 'numeric',
    month: 'short',
    day: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  })
}

onMounted(() => loadRows())
</script>
