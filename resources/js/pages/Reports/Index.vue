<template>
    <PageHeader
      title="Reports & Analytics"
      subtitle="Financial, stock and party reports for Al-Raza Graphics"
    />

    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
      <ReportCard title="Sales Report" description="Invoices, cash/bank/credit split, top products and customers" color="blue" @click="navigateToReport('sales')" />
      <ReportCard title="Purchase Report" description="Supplier bills excluding cancelled orders" color="green" @click="navigateToReport('purchases')" />
      <ReportCard title="Profit & Loss" description="Net sales, COGS, expenses, gross and net profit" color="purple" @click="navigateToReport('profit')" />
      <ReportCard title="Day Book" description="Cash and bank receipts and payments for the period" color="indigo" @click="navigateToReport('day-book')" />
      <ReportCard title="Tax Report" description="Output tax on sales vs input tax on purchases" color="blue" @click="navigateToReport('tax')" />
      <ReportCard title="Expense Report" description="Operating expenses by category with PDF/Excel export" color="purple" @click="navigateToReport('expenses')" />
      <ReportCard title="Stock Report" description="On-hand qty, cost/sale value, quantity sold in period" color="green" @click="navigateToReport('stock')" />
      <ReportCard title="Inventory Valuation" description="Full stock valuation at cost and selling price" color="blue" @click="navigateToReport('inventory')" />
      <ReportCard title="Low Stock" description="Items at or below reorder level" color="purple" @click="navigateToReport('low-stock')" />
      <ReportCard title="Customer Ledger" description="Running balance: invoices, till cash, receipts, returns" color="blue" @click="navigateToReport('customers')" />
      <ReportCard title="Receivables Aging" description="Who owes us — 0-30 / 31-60 / 61-90 / 90+ days" color="indigo" @click="navigateToReport('receivables')" />
      <ReportCard title="Payables Aging" description="What we owe suppliers, aged by bill date" color="green" @click="navigateToReport('payables')" />
      <ReportCard title="Supplier Ledger" description="Purchases and payments with closing payable" color="green" @click="navigateToReport('suppliers')" />
      <ReportCard title="All Parties Ledger" description="Combined customer and supplier movements" color="indigo" @click="navigateToReport('all-parties-ledger')" />
      <ReportCard title="Register / Day End" description="Cash drawer reconciliation for closed sessions" color="blue" @click="navigateToReport('register')" />
    </div>
</template>

<script setup>
import { router } from '@inertiajs/vue3'
import AppLayout from '@/layouts/AppLayout.vue'
import PageHeader from '@/components/PageHeader.vue'

const navigateToReport = (type) => {
  router.visit(`/reports/${type}`)
}
</script>

<script>
export default {
  components: {
    ReportCard: {
      props: ['title', 'description', 'color'],
      emits: ['click'],
      template: `
        <div
          class="bg-white dark:bg-gray-800 rounded-lg shadow-lg hover:shadow-xl transition-all duration-300 cursor-pointer border-2 border-transparent hover:-translate-y-1"
          @click="$emit('click')"
        >
          <div class="p-6">
            <h3 class="text-xl font-bold mb-2 text-gray-900 dark:text-gray-100">{{ title }}</h3>
            <p class="text-gray-600 dark:text-gray-400 text-sm mb-4">{{ description }}</p>
            <span class="text-sm font-medium text-teal-700 dark:text-teal-300">Open report →</span>
          </div>
        </div>
      `
    }
  }
}
</script>
