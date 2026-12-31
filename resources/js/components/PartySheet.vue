<template>
  <Teleport to="body">
    <div v-if="open" class="party-sheet" @keydown.esc="close">
      <div class="party-sheet__mask" @click="close" />
      <aside ref="panelRef" class="party-sheet__panel" role="dialog" aria-modal="true" tabindex="-1">
        <header class="party-sheet__head">
          <div>
            <div class="party-sheet__title-row">
              <h2>{{ sheet?.party?.name || 'Party' }}</h2>
              <span class="party-sheet__badge" :class="type">{{ type === 'supplier' ? 'Supplier' : 'Customer' }}</span>
            </div>
            <p>{{ sheet?.party?.phone || 'No phone' }}</p>
          </div>
          <div class="party-sheet__actions">
            <Link
              v-if="type === 'customer' && sheet?.party?.id"
              class="primary-soft-btn"
              :href="route('sales.create', { customer_id: sheet.party.id })"
            >Create Sale</Link>
            <Link
              v-if="type === 'customer' && sheet?.party?.id"
              class="party-sheet__pay-in"
              :href="route('payments.customers', { customer_id: sheet.party.id })"
            >Payment IN</Link>
            <Link
              v-if="type === 'supplier' && sheet?.party?.id"
              class="primary-soft-btn"
              :href="route('purchases.create', { supplier_id: sheet.party.id })"
            >Create Purchase</Link>
            <Link
              v-if="type === 'supplier' && sheet?.party?.id"
              class="party-sheet__pay-out"
              :href="route('payments.suppliers', { supplier_id: sheet.party.id })"
            >Payment OUT</Link>
            <button type="button" class="party-sheet__x" aria-label="Close" @click="close">×</button>
          </div>
        </header>

        <nav class="party-sheet__tabs">
          <button type="button" :class="{ 'is-on': tab === 'docs' }" @click="tab = 'docs'">
            {{ type === 'supplier' ? 'Purchases' : 'Sales' }}
          </button>
          <button type="button" :class="{ 'is-on': tab === 'ledger' }" @click="tab = 'ledger'">Party Ledger</button>
          <button type="button" :class="{ 'is-on': tab === 'items' }" @click="tab = 'items'">Item Wise Report</button>
          <button type="button" :class="{ 'is-on': tab === 'details' }" @click="tab = 'details'">Party Details</button>
        </nav>

        <div v-if="loading" class="party-sheet__empty">Loading…</div>
        <div v-else-if="error" class="party-sheet__empty">{{ error }}</div>
        <div v-else-if="sheet" class="party-sheet__body">
          <div v-if="tab === 'docs'">
            <div class="party-sheet__stats">
              <div v-for="stat in sheet.stats" :key="stat.label" class="party-sheet__stat">
                <span>{{ stat.label }}</span>
                <strong v-if="stat.count !== null && stat.count !== undefined">{{ stat.count }}</strong>
                <em>{{ formatCurrency(stat.value || 0) }}</em>
              </div>
            </div>
            <div class="party-sheet__meta">
              {{ sheet.period?.from }} – {{ sheet.period?.to }}
            </div>
            <table>
              <thead>
                <tr>
                  <th>Date</th>
                  <th>{{ type === 'supplier' ? 'Purchase ID' : 'Sale ID' }}</th>
                  <th class="text-right">Amount</th>
                  <th>Status</th>
                  <th>Payment Status</th>
                </tr>
              </thead>
              <tbody>
                <tr v-if="!pagedDocs.length">
                  <td colspan="5" class="party-sheet__empty">No records found.</td>
                </tr>
                <tr
                  v-for="row in pagedDocs"
                  :key="row.id"
                  class="party-sheet__row"
                  @click="row.url && visit(row.url)"
                >
                  <td>{{ row.date }}</td>
                  <td>{{ row.number }}</td>
                  <td class="text-right">{{ formatCurrency(row.amount) }}</td>
                  <td>{{ row.status }}</td>
                  <td>{{ row.payment_status }}</td>
                </tr>
              </tbody>
            </table>
            <div v-if="sheet.documents?.length" class="party-sheet__pager">
              <label>
                Rows per page
                <select v-model.number="perPage">
                  <option :value="10">10</option>
                  <option :value="25">25</option>
                  <option :value="50">50</option>
                </select>
              </label>
              <div>
                <button type="button" :disabled="page <= 1" @click="page -= 1">‹</button>
                <span>Page {{ page }} of {{ totalPages }}</span>
                <button type="button" :disabled="page >= totalPages" @click="page += 1">›</button>
              </div>
            </div>
          </div>

          <div v-else-if="tab === 'ledger'">
            <table>
              <thead>
                <tr>
                  <th>Date</th>
                  <th>Particulars</th>
                  <th class="text-right">Debit</th>
                  <th class="text-right">Credit</th>
                  <th class="text-right">Balance</th>
                </tr>
              </thead>
              <tbody>
                <tr v-if="!sheet.ledger?.length">
                  <td colspan="5" class="party-sheet__empty">No ledger rows.</td>
                </tr>
                <tr v-for="(row, index) in sheet.ledger" :key="index">
                  <td>{{ row.date }}</td>
                  <td>{{ row.description }}</td>
                  <td class="text-right">{{ formatCurrency(row.debit) }}</td>
                  <td class="text-right">{{ formatCurrency(row.credit) }}</td>
                  <td class="text-right">{{ formatCurrency(row.balance) }}</td>
                </tr>
              </tbody>
            </table>
          </div>

          <div v-else-if="tab === 'items'">
            <table>
              <thead>
                <tr>
                  <th>Item</th>
                  <th class="text-right">Qty</th>
                  <th class="text-right">Amount</th>
                </tr>
              </thead>
              <tbody>
                <tr v-if="!sheet.items?.length">
                  <td colspan="3" class="party-sheet__empty">No items in this period.</td>
                </tr>
                <tr v-for="(item, index) in sheet.items" :key="index">
                  <td>{{ item.name }}</td>
                  <td class="text-right">{{ Number(item.qty || 0).toFixed(2) }}</td>
                  <td class="text-right">{{ formatCurrency(item.amount) }}</td>
                </tr>
              </tbody>
            </table>
          </div>

          <dl v-else class="party-sheet__details">
            <div><dt>Name</dt><dd>{{ sheet.party.name }}</dd></div>
            <div><dt>Phone</dt><dd>{{ sheet.party.phone || '—' }}</dd></div>
            <div><dt>Email</dt><dd>{{ sheet.party.email || '—' }}</dd></div>
            <div><dt>Address</dt><dd>{{ sheet.party.address || '—' }}</dd></div>
            <div v-if="type === 'customer'"><dt>Credit limit</dt><dd>{{ formatCurrency(sheet.party.credit_limit) }}</dd></div>
            <div><dt>Opening balance</dt><dd>{{ formatCurrency(sheet.party.opening_balance) }}</dd></div>
            <div><dt>Current balance</dt><dd>{{ formatCurrency(sheet.party.balance) }}</dd></div>
          </dl>
        </div>
      </aside>
    </div>
  </Teleport>
</template>

<script setup>
import { computed, nextTick, onUnmounted, ref, watch } from 'vue'
import { Link, router } from '@inertiajs/vue3'
import axios from 'axios'
import { formatCurrency } from '@/utils/currency'

const props = defineProps({
  open: Boolean,
  type: { type: String, default: 'customer' },
  partyId: { type: [Number, String], default: null },
  period: { type: Object, default: () => ({}) },
})
const emit = defineEmits(['close'])

const tab = ref('docs')
const loading = ref(false)
const error = ref('')
const sheet = ref(null)
const panelRef = ref(null)
const page = ref(1)
const perPage = ref(10)

const close = () => emit('close')
const visit = (url) => router.visit(url)

const totalPages = computed(() => Math.max(1, Math.ceil((sheet.value?.documents?.length || 0) / perPage.value)))
const pagedDocs = computed(() => {
  const rows = sheet.value?.documents || []
  const start = (page.value - 1) * perPage.value
  return rows.slice(start, start + perPage.value)
})

watch(perPage, () => { page.value = 1 })
watch(totalPages, (n) => {
  if (page.value > n) page.value = n
})

const load = async () => {
  if (!props.open || !props.partyId) return
  loading.value = true
  error.value = ''
  tab.value = 'docs'
  page.value = 1
  try {
    const { data } = await axios.get(route('api.dashboard.party', { type: props.type, id: props.partyId }), {
      params: {
        period: props.period.key,
        from: props.period.from,
        to: props.period.to,
      },
    })
    sheet.value = data
    await nextTick()
    panelRef.value?.focus()
  } catch (e) {
    error.value = e.response?.data?.message || 'Could not load party'
    sheet.value = null
  } finally {
    loading.value = false
  }
}

watch(() => [props.open, props.partyId, props.type, props.period?.key, props.period?.from, props.period?.to], load)

watch(() => props.open, (open) => {
  document.body.style.overflow = open ? 'hidden' : ''
})

onUnmounted(() => {
  document.body.style.overflow = ''
})
</script>
