<template>
  <Teleport v-if="open && teleportTarget" :to="teleportTarget">
    <div class="party-sheet" @keydown.esc="close">
      <div class="party-sheet__mask" @click="close" />
      <aside ref="panelRef" class="party-sheet__panel" role="dialog" aria-modal="true" tabindex="-1">
        <header class="party-sheet__head">
          <div class="party-sheet__who">
            <div class="party-sheet__avatar">{{ initials }}</div>
            <div>
              <div class="party-sheet__title-row">
                <h2>{{ sheet?.party?.name || 'Party' }}</h2>
                <span class="party-sheet__badge" :class="type">{{ type === 'supplier' ? 'Supplier' : 'Customer' }}</span>
              </div>
              <p>{{ sheet?.party?.phone || sheet?.party?.whatsapp || 'No phone' }}</p>
            </div>
          </div>
          <div class="party-sheet__actions">
            <Link
              v-if="type === 'customer' && sheet?.party?.id"
              class="party-sheet__cta"
              :href="route('sales.create', { customer_id: sheet.party.id })"
            >Create Sale</Link>
            <Link
              v-if="type === 'supplier' && sheet?.party?.id"
              class="party-sheet__cta"
              :href="route('purchases.create', { supplier_id: sheet.party.id })"
            >Create Purchase</Link>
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

        <div class="party-sheet__toolbar">
          <span class="party-sheet__period">{{ sheet?.period?.from }} – {{ sheet?.period?.to }}</span>
          <div class="party-sheet__share">
            <button type="button" class="party-sheet__pdf" :disabled="!sheet || sharing" @click="downloadPdf">
              <ModernIcon name="print" size="sm" />
              PDF
            </button>
            <button type="button" class="party-sheet__wa" :disabled="!sheet || sharing" @click="sendWhatsApp">
              <ModernIcon name="whatsapp" size="sm" />
              WhatsApp
            </button>
          </div>
        </div>
        <p v-if="shareHint" class="party-sheet__hint">{{ shareHint }}</p>

        <div v-if="loading" class="party-sheet__empty">Loading…</div>
        <div v-else-if="error" class="party-sheet__empty">{{ error }}</div>
        <div v-else-if="sheet" class="party-sheet__body">
          <div v-if="tab === 'docs'">
            <div class="party-sheet__stats">
              <div v-for="stat in activeStats" :key="stat.label" class="party-sheet__stat">
                <span>{{ stat.label }}</span>
                <strong v-if="stat.count !== null && stat.count !== undefined">{{ stat.count }}</strong>
                <em>{{ formatStat(stat) }}</em>
              </div>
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
            <div class="party-sheet__stats">
              <div v-for="stat in activeStats" :key="stat.label" class="party-sheet__stat">
                <span>{{ stat.label }}</span>
                <em>{{ formatStat(stat) }}</em>
              </div>
            </div>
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
            <div class="party-sheet__stats">
              <div v-for="stat in activeStats" :key="stat.label" class="party-sheet__stat">
                <span>{{ stat.label }}</span>
                <strong v-if="stat.count !== null && stat.count !== undefined">{{ stat.count }}</strong>
                <em>{{ formatStat(stat) }}</em>
              </div>
            </div>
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

          <div v-else>
            <div class="party-sheet__stats">
              <div v-for="stat in activeStats" :key="stat.label" class="party-sheet__stat">
                <span>{{ stat.label }}</span>
                <em>{{ formatStat(stat) }}</em>
              </div>
            </div>
            <dl class="party-sheet__details">
              <div><dt>Name</dt><dd>{{ sheet.party.name }}</dd></div>
              <div><dt>Phone</dt><dd>{{ sheet.party.phone || '—' }}</dd></div>
              <div><dt>WhatsApp</dt><dd>{{ sheet.party.whatsapp || '—' }}</dd></div>
              <div><dt>Email</dt><dd>{{ sheet.party.email || '—' }}</dd></div>
              <div><dt>Address</dt><dd>{{ sheet.party.address || '—' }}</dd></div>
              <div v-if="type === 'customer'"><dt>Credit limit</dt><dd>{{ formatCurrency(sheet.party.credit_limit) }}</dd></div>
              <div><dt>Opening balance</dt><dd>{{ formatCurrency(sheet.party.opening_balance) }}</dd></div>
              <div><dt>Current balance</dt><dd>{{ formatCurrency(sheet.party.balance) }}</dd></div>
            </dl>
          </div>
        </div>
      </aside>
    </div>
  </Teleport>
</template>

<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue'
import { Link, router } from '@inertiajs/vue3'
import axios from 'axios'
import { formatCurrency } from '@/utils/currency'
import ModernIcon from './ModernIcon.vue'

const props = defineProps({
  open: Boolean,
  type: { type: String, default: 'customer' },
  partyId: { type: [Number, String], default: null },
  period: { type: Object, default: () => ({}) },
})
const emit = defineEmits(['close'])

const tab = ref('docs')
const loading = ref(false)
const sharing = ref(false)
const shareHint = ref('')
const error = ref('')
const sheet = ref(null)
const panelRef = ref(null)
const teleportTarget = ref(null)
const page = ref(1)
const perPage = ref(10)

const resolveTarget = () => {
  if (typeof document === 'undefined') return
  teleportTarget.value = document.getElementById('app-stage-overlay') || document.body
}

const close = () => emit('close')
const visit = (url) => router.visit(url)

const tabLabel = computed(() => {
  if (tab.value === 'ledger') return 'Party Ledger'
  if (tab.value === 'items') return 'Item Wise Report'
  if (tab.value === 'details') return 'Party Details'
  return props.type === 'supplier' ? 'Purchases' : 'Sales'
})

const initials = computed(() => {
  const name = sheet.value?.party?.name || 'P'
  return name.split(/\s+/).slice(0, 2).map((p) => p[0]).join('').toUpperCase()
})

const totalPages = computed(() => Math.max(1, Math.ceil((sheet.value?.documents?.length || 0) / perPage.value)))
const pagedDocs = computed(() => {
  const rows = sheet.value?.documents || []
  const start = (page.value - 1) * perPage.value
  return rows.slice(start, start + perPage.value)
})

const activeStats = computed(() => {
  const data = sheet.value
  if (!data) return []
  if (tab.value === 'docs') return data.stats || []

  if (tab.value === 'ledger') {
    const rows = data.ledger || []
    const debit = rows.reduce((sum, row) => sum + Number(row.debit || 0), 0)
    const credit = rows.reduce((sum, row) => sum + Number(row.credit || 0), 0)
    const opening = rows[0]?.balance ?? 0
    const closing = rows.length ? rows[rows.length - 1].balance : 0
    return [
      { label: 'Opening', value: opening },
      { label: 'Total Debit', value: debit },
      { label: 'Total Credit', value: credit },
      { label: 'Closing', value: closing },
    ]
  }

  if (tab.value === 'items') {
    const items = data.items || []
    const qty = items.reduce((sum, row) => sum + Number(row.qty || 0), 0)
    const amount = items.reduce((sum, row) => sum + Number(row.amount || 0), 0)
    return [
      { label: 'Items', count: items.length, value: null, kind: 'count' },
      { label: 'Quantity', value: qty, kind: 'qty' },
      { label: 'Amount', value: amount },
    ]
  }

  const party = data.party || {}
  const cards = [
    { label: 'Opening balance', value: party.opening_balance || 0 },
    { label: 'Current balance', value: party.balance || 0 },
  ]
  if (props.type === 'customer') {
    cards.unshift({ label: 'Credit limit', value: party.credit_limit || 0 })
  }
  return cards
})

const formatStat = (stat) => {
  if (stat.kind === 'count' || stat.value === null || stat.value === undefined) return ''
  if (stat.kind === 'qty') return Number(stat.value || 0).toFixed(2)
  return formatCurrency(stat.value || 0)
}

watch(perPage, () => { page.value = 1 })
watch(totalPages, (n) => {
  if (page.value > n) page.value = n
})

const pdfParams = () => ({
  period: props.period.key,
  from: props.period.from,
  to: props.period.to,
  tab: tab.value,
})

const pdfFilename = () => {
  const name = (sheet.value?.party?.name || 'party').replace(/[^\w\-]+/g, '_')
  const from = sheet.value?.period?.from || ''
  const to = sheet.value?.period?.to || ''
  return `${name}_${tabLabel.value.replace(/\s+/g, '_')}_${from}_${to}.pdf`
}

const fetchPdfBlob = async () => {
  const { data } = await axios.get(
    route('api.dashboard.party.pdf', { type: props.type, id: props.partyId }),
    { params: pdfParams(), responseType: 'blob' }
  )
  return new Blob([data], { type: 'application/pdf' })
}

const saveBlob = (blob, filename) => {
  const url = URL.createObjectURL(blob)
  const link = document.createElement('a')
  link.href = url
  link.download = filename
  document.body.appendChild(link)
  link.click()
  link.remove()
  setTimeout(() => URL.revokeObjectURL(url), 4000)
}

const downloadPdf = async () => {
  if (!sheet.value || sharing.value) return
  sharing.value = true
  shareHint.value = ''
  try {
    saveBlob(await fetchPdfBlob(), pdfFilename())
  } catch (e) {
    shareHint.value = e.response?.data?.message || 'Could not generate PDF.'
  } finally {
    sharing.value = false
  }
}

const waDigits = (raw) => {
  let digits = String(raw || '').replace(/\D/g, '')
  if (digits.startsWith('00')) digits = digits.slice(2)
  if (digits.startsWith('0')) digits = '92' + digits.slice(1)
  if (digits.length === 10 && digits.startsWith('3')) digits = '92' + digits
  return digits
}

const openWhatsAppChat = (phone, text) => {
  const encoded = encodeURIComponent(text)
  const appUrl = phone
    ? `whatsapp://send?phone=${phone}&text=${encoded}`
    : `whatsapp://send?text=${encoded}`
  const webUrl = phone
    ? `https://wa.me/${phone}?text=${encoded}`
    : `https://web.whatsapp.com/send?text=${encoded}`

  let openedApp = false
  const onHide = () => { openedApp = true }
  document.addEventListener('visibilitychange', onHide, { once: true })
  const popup = window.open(appUrl, '_blank', 'noopener')
  window.setTimeout(() => {
    document.removeEventListener('visibilitychange', onHide)
    if (!openedApp) {
      if (popup && !popup.closed) popup.close()
      window.open(webUrl, '_blank', 'noopener')
    }
  }, 800)
}

const sendWhatsApp = async () => {
  if (!sheet.value || sharing.value) return
  sharing.value = true
  shareHint.value = ''
  const filename = pdfFilename()
  const party = sheet.value.party || {}
  const message = `${tabLabel.value} for ${party.name || 'party'} (${sheet.value.period?.from} to ${sheet.value.period?.to}).`
  try {
    const blob = await fetchPdfBlob()
    const file = new File([blob], filename, { type: 'application/pdf' })
    if (navigator.canShare && navigator.canShare({ files: [file] })) {
      await navigator.share({ files: [file], title: filename, text: message })
      return
    }
    saveBlob(blob, filename)
    const phone = waDigits(party.whatsapp || party.phone)
    openWhatsAppChat(phone, message)
    shareHint.value = phone
      ? 'PDF downloaded. WhatsApp opened — attach the PDF in the chat.'
      : 'PDF downloaded. WhatsApp opened — pick the contact and attach the PDF.'
  } catch (e) {
    if (e?.name === 'AbortError') return
    shareHint.value = e.response?.data?.message || 'Could not send via WhatsApp.'
  } finally {
    sharing.value = false
  }
}

const load = async () => {
  if (!props.open || !props.partyId) return
  await nextTick()
  resolveTarget()
  loading.value = true
  error.value = ''
  shareHint.value = ''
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

watch(() => props.open, async (isOpen) => {
  if (isOpen) {
    await nextTick()
    resolveTarget()
  }
})

watch(() => [props.open, props.partyId, props.type, props.period?.key, props.period?.from, props.period?.to], load)

const onResize = () => nextTick(resolveTarget)

onMounted(() => {
  nextTick(resolveTarget)
  window.addEventListener('resize', onResize)
})

onUnmounted(() => {
  window.removeEventListener('resize', onResize)
  shareHint.value = ''
})
</script>
