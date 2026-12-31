<template>
  <div class="dash">
    <PageHeader
      title="Dashboard"
      :subtitle="company?.company_name ? `Welcome to ${company.company_name}` : 'Welcome to your POS system overview'"
    >
      <template #actions>
        <div class="dash__period">
          <button
            v-for="opt in periodOptions"
            :key="opt.key"
            type="button"
            :class="{ 'is-on': period.key === opt.key }"
            @click="setPeriod(opt.key)"
          >{{ opt.label }}</button>
          <div v-if="period.key === 'range'" class="dash__range">
            <input type="date" v-model="period.from" @change="fetchAll" />
            <input type="date" v-model="period.to" @change="fetchAll" />
          </div>
        </div>
      </template>
    </PageHeader>

    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-3 mb-4">
      <UiCard v-if="loading" v-for="n in 4" :key="n">
        <div class="h-16 animate-pulse bg-[rgba(28,64,74,0.06)] rounded-lg" />
      </UiCard>
      <UiCard
        v-else
        v-for="kpi in dashboardData.kpis"
        :key="kpi.title"
        class="border-t-4"
        :class="kpi.trend === 'up' ? 'border-t-green-500' : 'border-t-red-500'"
      >
        <p class="text-[0.68rem] uppercase tracking-wide text-[#5c7380]">{{ kpi.title }}</p>
        <p class="text-[1.15rem] font-semibold text-[#1c404a] dark:text-[#e8f6f7]">{{ kpi.value }}</p>
        <p class="text-[0.68rem] mt-1">
          <span class="mr-1" :class="kpi.trend === 'up' ? 'text-green-700' : 'text-red-700'">{{ kpi.change }}</span>
          <span class="text-[#5c7380]">{{ kpi.compare }}</span>
        </p>
      </UiCard>
    </div>

    <UiCard class="mb-4">
      <template #header>
        <div class="flex items-center justify-between gap-3 w-full">
          <h3 class="text-[0.92rem] font-semibold text-[#1c404a] dark:text-[#e8f6f7]">Sales Overview</h3>
        </div>
      </template>
      <div v-if="dashboardData.profit" class="dash__mix">
        <div class="dash__stat" v-for="item in profitTiles" :key="item.label">
          <span>{{ item.label }}</span>
          <strong>{{ formatCurrency(item.value) }}</strong>
        </div>
      </div>
      <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 mt-3">
        <div class="lg:col-span-2 h-64">
          <div v-if="loading" class="h-full flex items-center justify-center text-[#5c7380]">Loading chart…</div>
          <Chart
            v-else-if="dashboardData.profit?.chart"
            type="bar"
            :data="dashboardData.profit.chart"
            :options="profitChartOptions"
            :height="256"
          />
        </div>
        <div class="h-64">
          <Chart
            v-if="dashboardData.profit?.mix"
            type="doughnut"
            :data="dashboardData.profit.mix"
            :options="mixChartOptions"
            :height="256"
          />
        </div>
      </div>
    </UiCard>

    <UiCard class="mb-4" padding="sm">
      <template #header>
        <div class="flex items-center justify-between gap-3 w-full">
          <h3 class="text-[0.92rem] font-semibold text-[#1c404a] dark:text-[#e8f6f7]">Recent Transactions</h3>
          <div class="dash__toggle">
            <button type="button" :class="{ 'is-on': partyType === 'customer' }" @click="setPartyType('customer')">Customer</button>
            <button type="button" :class="{ 'is-on': partyType === 'supplier' }" @click="setPartyType('supplier')">Supplier</button>
          </div>
        </div>
      </template>
      <div v-if="partiesLoading" class="py-8 text-center text-[#5c7380]">Loading…</div>
      <table v-else class="w-full">
        <thead>
          <tr>
            <th class="text-left">{{ partyType === 'supplier' ? 'Supplier' : 'Customer' }}</th>
            <th class="text-left">Phone</th>
            <th class="text-left">Last</th>
            <th class="text-right">Amount</th>
            <th class="text-right">Balance</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <tr v-if="!parties.length">
            <td colspan="6" class="text-center text-[#5c7380] py-8">No records found.</td>
          </tr>
          <tr v-for="row in parties" :key="row.id">
            <td class="font-medium">{{ row.name }}</td>
            <td>{{ row.phone || '—' }}</td>
            <td>{{ row.time }}</td>
            <td class="text-right">{{ formatCurrency(row.amount) }}</td>
            <td class="text-right">{{ formatCurrency(row.balance) }}</td>
            <td class="text-right">
              <button type="button" class="dash__arrow" :title="'Open ' + row.name" @click="openSheet(row)">
                ›
              </button>
            </td>
          </tr>
        </tbody>
      </table>
    </UiCard>

    <UiCard title="Inventory Alerts">
      <p class="text-[0.8rem] text-[#5c7380]">
        <template v-if="loading">Loading inventory data…</template>
        <template v-else-if="dashboardData.lowStockCount > 0">
          {{ dashboardData.lowStockCount }} items are running low on stock.
        </template>
        <template v-else>All items are well stocked.</template>
      </p>
      <UiButton variant="secondary" size="xs" class="mt-3" @click="router.visit('/inventory')">Review Inventory</UiButton>
    </UiCard>

    <PartySheet
      :open="sheetOpen"
      :type="partyType"
      :party-id="sheetId"
      :period="period"
      @close="sheetOpen = false"
    />
  </div>
</template>

<script>
import { computed, onMounted, onUnmounted, reactive, ref } from 'vue'
import { router } from '@inertiajs/vue3'
import PageHeader from '../components/PageHeader.vue'
import UiCard from '../components/UiCard.vue'
import UiButton from '../components/UiButton.vue'
import Chart from '../components/Chart.vue'
import PartySheet from '../components/PartySheet.vue'
import { formatCurrency } from '../utils/currency.js'
import { useCompanyStore } from '../stores/company.js'
import axios from 'axios'

export default {
  name: 'Dashboard',
  components: { PageHeader, UiCard, UiButton, Chart, PartySheet },
  setup() {
    const { company } = useCompanyStore()
    const loading = ref(true)
    const partiesLoading = ref(false)
    const partyType = ref('customer')
    const parties = ref([])
    const sheetOpen = ref(false)
    const sheetId = ref(null)
    const today = new Date().toISOString().slice(0, 10)
    const period = reactive({ key: 'today', from: today, to: today })

    const periodOptions = [
      { key: 'today', label: 'This day' },
      { key: 'month', label: 'This Month' },
      { key: 'last_month', label: 'Last Month' },
      { key: 'range', label: 'Date Range' },
    ]

    const dashboardData = reactive({
      kpis: [],
      profit: null,
      lowStockCount: 0,
    })

    const profitTiles = computed(() => {
      const p = dashboardData.profit
      if (!p) return []
      return [
        { label: 'Gross sales', value: p.gross_sales },
        { label: 'Net sales', value: p.net_sales },
        { label: 'Gross profit', value: p.gross_profit },
        { label: 'Net profit', value: p.net_profit },
        { label: 'Cash', value: p.cash },
        { label: 'Credit', value: p.credit },
        { label: 'Bank', value: p.bank },
      ]
    })

    const moneyTick = (value) => 'Rs. ' + new Intl.NumberFormat().format(value)

    const profitChartOptions = {
      responsive: true,
      maintainAspectRatio: false,
      interaction: { mode: 'index', intersect: false },
      plugins: { legend: { position: 'bottom', labels: { boxWidth: 10, font: { size: 10 } } } },
      scales: {
        x: { stacked: true, grid: { display: false } },
        y: { stacked: true, beginAtZero: true, ticks: { callback: moneyTick } },
        y1: {
          position: 'right',
          beginAtZero: true,
          grid: { drawOnChartArea: false },
          ticks: { callback: moneyTick },
        },
      },
    }

    const mixChartOptions = {
      responsive: true,
      maintainAspectRatio: false,
      plugins: {
        legend: { position: 'bottom', labels: { boxWidth: 10, font: { size: 10 } } },
      },
      cutout: '62%',
    }

    const params = () => ({
      period: period.key,
      from: period.from,
      to: period.to,
    })

    const fetchDashboardData = async () => {
      loading.value = true
      try {
        const { data } = await axios.get(route('api.dashboard.data'), { params: params() })
        dashboardData.kpis = data.kpis || []
        dashboardData.profit = data.profit
        dashboardData.lowStockCount = data.lowStockCount || 0
      } catch (e) {
        dashboardData.kpis = []
        dashboardData.profit = null
      } finally {
        loading.value = false
      }
    }

    const fetchParties = async () => {
      partiesLoading.value = true
      try {
        const { data } = await axios.get(route('api.dashboard.parties'), {
          params: { ...params(), type: partyType.value },
        })
        parties.value = data.rows || []
      } catch (e) {
        parties.value = []
      } finally {
        partiesLoading.value = false
      }
    }

    const fetchAll = () => {
      fetchDashboardData()
      fetchParties()
    }

    const setPeriod = (key) => {
      period.key = key
      fetchAll()
    }

    const setPartyType = (type) => {
      partyType.value = type
      sheetOpen.value = false
      fetchParties()
    }

    const openSheet = (row) => {
      sheetId.value = row.id
      sheetOpen.value = true
    }

    const onAppRefresh = () => fetchAll()

    onMounted(() => {
      fetchAll()
      window.addEventListener('app:refresh', onAppRefresh)
    })
    onUnmounted(() => window.removeEventListener('app:refresh', onAppRefresh))

    return {
      company,
      loading,
      partiesLoading,
      period,
      periodOptions,
      dashboardData,
      profitTiles,
      profitChartOptions,
      mixChartOptions,
      partyType,
      parties,
      sheetOpen,
      sheetId,
      setPeriod,
      setPartyType,
      openSheet,
      fetchAll,
      fetchDashboardData,
      router,
      formatCurrency,
    }
  },
}
</script>
