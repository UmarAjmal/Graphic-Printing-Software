<template>
  <!-- Desktop ≥992px: teal chrome + embedded glass stage -->
  <div
    v-if="isDesktopShell"
    class="app-shell-desktop print:hidden"
    :dir="direction"
  >
    <header class="app-shell-desktop__topbar">
      <div class="app-shell-desktop__brand">
        <img
          v-if="company?.logo_url"
          :src="company.logo_url"
          :alt="company.company_name || 'Logo'"
        />
        <div v-else class="brand-mark">
          {{ (company?.company_name || 'P').charAt(0) }}
        </div>
        <h1>{{ company?.company_name || 'POS System' }}</h1>
      </div>
      <div class="app-shell-desktop__header-actions">
        <button
          type="button"
          class="app-shell-desktop__icon-btn"
          title="Refresh all data"
          aria-label="Refresh all data"
          :disabled="refreshing"
          @click="refreshApp"
        >
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" :class="{ 'premium-icon-spin': refreshing }" aria-hidden="true">
            <path d="M21 12a9 9 0 1 1-2.6-6.3" stroke-linecap="round" />
            <path d="M21 3v6h-6" stroke-linecap="round" stroke-linejoin="round" />
          </svg>
        </button>
        <button
          type="button"
          class="app-shell-desktop__icon-btn"
          title="Notifications"
          aria-label="Notifications"
        >
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
            <path d="M15 17h5l-1.4-1.4A2 2 0 0 1 18 14.2V11a6 6 0 1 0-12 0v3.2c0 .5-.2 1-.6 1.4L4 17h5" stroke-linecap="round" stroke-linejoin="round" />
            <path d="M10 20a2 2 0 0 0 4 0" stroke-linecap="round" />
          </svg>
        </button>
        <button
          type="button"
          class="app-shell-desktop__icon-btn"
          title="Toggle theme"
          @click="toggleTheme"
        >
          <ModernIcon :name="isDark ? 'moon' : 'sun'" size="sm" variant="simple" />
        </button>
        <div class="relative">
          <button
            type="button"
            class="app-shell-desktop__icon-btn !w-9 !h-9 !p-0 overflow-hidden"
            @click="userMenuOpen = !userMenuOpen"
          >
            <img
              class="h-9 w-9 rounded-squircle-btn object-cover"
              src="https://ui-avatars.com/api/?name=User&background=f97316&color=fff"
              alt=""
            />
          </button>
          <div
            v-if="userMenuOpen"
            class="app-shell-desktop__user-menu"
            @mouseleave="userMenuOpen = false"
          >
            <div class="px-3 py-2 text-sm mb-1 opacity-90">
              <div class="font-medium">{{ $page.props.auth?.user?.name || 'User' }}</div>
              <div class="text-xs opacity-70">{{ $page.props.auth?.user?.role || 'Role' }}</div>
            </div>
            <Link v-if="can('settings.read') || can('users.read') || can('roles.read')" :href="route('settings')">Settings</Link>
            <button type="button" @click="logout">Sign out</button>
          </div>
        </div>
      </div>
    </header>

    <div class="app-shell-desktop__body">
      <aside
        class="app-shell-desktop__sidebar"
        :class="{
          'app-shell-desktop__sidebar--collapsed': sidebarCollapsed,
          'app-shell-desktop__sidebar--pinned': sidebarPinned
        }"
        @mouseenter="onSidebarEnter"
        @mouseleave="onSidebarLeave"
      >
        <nav class="app-shell-desktop__nav">
          <SidebarItem
            v-for="item in navigation"
            :key="item.name"
            :item="item"
            :current-route="currentRoute"
            :collapsed="sidebarCollapsed"
            @navigate="handleNavigation"
          />
        </nav>

        <div class="app-shell-desktop__sidebar-footer">
          <button
            type="button"
            class="app-shell-desktop__collapse-btn"
            :class="{ 'is-pinned': sidebarPinned }"
            :title="sidebarPinned ? 'Unpin — auto collapse' : 'Pin sidebar open'"
            @click.stop="toggleSidebarPinned"
          >
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
              <path d="M12 17v5" stroke-linecap="round" />
              <path
                d="M9 4h6l-.7 6.2H18L12 16.5 6 10.2h3.7L9 4z"
                :fill="sidebarPinned ? 'currentColor' : 'none'"
                stroke-linejoin="round"
              />
            </svg>
          </button>
        </div>
      </aside>

      <div class="app-shell-desktop__stage-wrap">
        <div class="app-shell-desktop__stage">
          <div v-if="pageLoading" class="app-shell-desktop__loader" aria-live="polite" aria-busy="true">
            <span class="premium-spinner"></span>
          </div>
          <main class="app-shell-desktop__stage-scroll" :class="{ 'is-loading': pageLoading }">
            <slot />
          </main>
          <div id="app-stage-overlay" class="app-stage-overlay" />
        </div>
      </div>
    </div>

    <SessionWarning
      :show="showSessionWarning"
      :time-remaining="sessionTimeRemaining"
      :message="sessionWarningMessage"
      @dismiss="dismissSessionWarning"
      @extend="handleSessionExtended"
    />
  </div>

  <!-- Mobile & tablet <992px: original drawer + header (unchanged behaviour) -->
  <div
    v-else
    class="app-layout-mobile transition-colors duration-200"
    :dir="direction"
  >
    <div
      class="app-layout-mobile__drawer fixed inset-y-0 left-0 z-50 w-64 shadow-lg transform transition-transform duration-300 ease-in-out flex flex-col print:hidden"
      :class="{
        '-translate-x-full': !sidebarOpen,
        'translate-x-0': sidebarOpen
      }"
    >
      <div class="flex items-center justify-end h-14 px-3 shrink-0">
        <button
          @click="closeSidebar"
          class="mobile-icon-btn"
          aria-label="Close sidebar"
        >
          <ModernIcon name="x" size="md" />
        </button>
      </div>

      <nav class="px-2 space-y-1 flex-1 overflow-y-auto pb-4">
        <SidebarItem
          v-for="item in navigation"
          :key="`m-${item.name}`"
          :item="item"
          :current-route="currentRoute"
          @navigate="handleNavigation"
        />
      </nav>
    </div>

    <div
      v-if="sidebarOpen"
      class="fixed inset-0 z-40 bg-black bg-opacity-50"
      @click="closeSidebar"
    ></div>

    <div class="flex-1 transition-all duration-300">
      <header class="app-layout-mobile__header">
        <div class="flex items-center justify-between h-14 px-3 gap-2">
          <button
            @click="sidebarOpen = !sidebarOpen"
            class="mobile-icon-btn shrink-0"
            aria-label="Open menu"
          >
            <ModernIcon
              :name="sidebarOpen ? 'x' : 'menu'"
              size="md"
              variant="simple"
            />
          </button>
          <div class="app-layout-mobile__brand">
            <img
              v-if="company?.logo_url"
              :src="company.logo_url"
              alt=""
            />
            <div v-else class="brand-mark">
              {{ (company?.company_name || 'P').charAt(0) }}
            </div>
            <span>{{ company?.company_name || 'POS' }}</span>
          </div>
          <button
            type="button"
            class="mobile-icon-btn shrink-0"
            :disabled="refreshing"
            aria-label="Refresh all data"
            @click="refreshApp"
          >
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" :class="{ 'premium-icon-spin': refreshing }" aria-hidden="true">
              <path d="M21 12a9 9 0 1 1-2.6-6.3" stroke-linecap="round" />
              <path d="M21 3v6h-6" stroke-linecap="round" stroke-linejoin="round" />
            </svg>
          </button>
          <button
            type="button"
            class="mobile-icon-btn shrink-0"
            @click="toggleTheme"
            aria-label="Toggle theme"
          >
            <ModernIcon :name="isDark ? 'moon' : 'sun'" size="md" variant="simple" />
          </button>
        </div>
      </header>

      <main class="app-layout-mobile__main py-3">
        <div v-if="pageLoading" class="app-layout-mobile__loader" aria-live="polite">
          <span class="premium-spinner"></span>
        </div>
        <div class="max-w-7xl mx-auto px-2 sm:px-4">
          <slot />
        </div>
        <div id="app-stage-overlay" class="app-stage-overlay" />
      </main>
    </div>

    <SessionWarning
      :show="showSessionWarning"
      :time-remaining="sessionTimeRemaining"
      :message="sessionWarningMessage"
      @dismiss="dismissSessionWarning"
      @extend="handleSessionExtended"
    />
  </div>

  <KeyboardHost :navigation="navigation" />
</template>

<script>
import { ref, computed, watch, onMounted, onUnmounted } from 'vue'
import { Link, router } from '@inertiajs/vue3'
import SidebarItem from '../components/SidebarItem.vue'
import SessionWarning from '../components/SessionWarning.vue'
import ModernIcon from '../components/ModernIcon.vue'
import KeyboardHost from '../components/KeyboardHost.vue'
import { useCompanyStore } from '../stores/company.js'
import { setGlobalCurrency } from '../utils/currency.js'
import { useTheme } from '../stores/theme.js'
import { useSessionManagement } from '../composables/useSessionManagement.js'
import { useCan } from '../composables/useCan.js'

const SHELL_BREAKPOINT = 992

export default {
  name: 'AppLayout',
  components: {
    SidebarItem,
    SessionWarning,
    ModernIcon,
    KeyboardHost,
    Link
  },
  setup() {
    const { can } = useCan()
    const { company, loadCompany } = useCompanyStore()
    const { isDark, toggleTheme, initializeTheme } = useTheme()
    const {
      showWarning,
      timeRemaining,
      formatTimeRemaining,
      dismissWarning,
      extendSession
    } = useSessionManagement()

    const sidebarOpen = ref(false)
    const sidebarPinned = ref(false)
    const sidebarHover = ref(false)
    const pageLoading = ref(false)
    const userMenuOpen = ref(false)
    const refreshing = ref(false)
    const isDesktopShell = ref(false)
    let sidebarLeaveTimer = null

    const sidebarCollapsed = computed(() => !sidebarPinned.value && !sidebarHover.value)

    const showSessionWarning = computed(() => showWarning.value)
    const sessionTimeRemaining = computed(() => timeRemaining.value)
    const sessionWarningMessage = computed(() =>
      `Your session will expire in ${formatTimeRemaining.value}. Click to extend.`
    )

    const currentRoute = computed(() => {
      if (typeof window !== 'undefined' && window.location) {
        const path = window.location.pathname
        if (path === '/' || path === '/dashboard') return 'dashboard'
        if (path === '/pos') return 'pos'
        if (path === '/products' || path === '/products/') return 'products.index'
        if (path === '/products/create') return 'products.create'
        if (path.startsWith('/products/')) return 'products.index'
        if (path.startsWith('/categories')) return 'categories.index'
        if (path.startsWith('/units')) return 'units.index'
        if (path === '/customers' || path === '/customers/') return 'customers.index'
        if (path === '/customers/create') return 'customers.create'
        if (path.startsWith('/customers/')) return 'customers.index'
        if (path === '/suppliers' || path === '/suppliers/') return 'suppliers.index'
        if (path === '/suppliers/create') return 'suppliers.create'
        if (path.startsWith('/suppliers/')) return 'suppliers.index'
        if (path.startsWith('/purchases')) return 'purchases.index'
        if (path.startsWith('/inventory')) return 'inventory.index'
        if (path === '/quotations/create') return 'quotations.create'
        if (path.startsWith('/quotations')) return 'quotations.index'
        if (path === '/sales/create') return 'sales.create'
        if (path.startsWith('/sales')) return 'sales.index'
        if (path.startsWith('/registers')) return 'registers.index'
        if (path.startsWith('/reports/register')) return 'reports.register.index'
        if (path.startsWith('/reports/sales')) return 'reports.sales'
        if (path.startsWith('/reports/purchases')) return 'reports.purchases'
        if (path.startsWith('/reports/profit')) return 'reports.profit'
        if (path.startsWith('/reports/stock')) return 'reports.stock'
        if (path.startsWith('/reports/inventory')) return 'reports.inventory'
        if (path.startsWith('/reports/low-stock')) return 'reports.low-stock'
        if (path.startsWith('/reports/expenses')) return 'reports.expenses'
        if (path.startsWith('/reports/customers')) return 'reports.customers'
        if (path.startsWith('/reports/receivables')) return 'reports.receivables'
        if (path.startsWith('/reports/payables')) return 'reports.payables'
        if (path.startsWith('/reports/day-book')) return 'reports.day-book'
        if (path.startsWith('/reports/tax')) return 'reports.tax'
        if (path.startsWith('/reports/suppliers')) return 'reports.suppliers'
        if (path.startsWith('/reports/all-parties-ledger')) return 'reports.all-parties-ledger'
        if (path.startsWith('/reports')) return 'reports.index'
        if (path.startsWith('/expenses')) return 'expenses.index'
        if (path.startsWith('/expense-categories')) return 'expense-categories.index'
        if (path === '/settings') return 'settings'
        if (path === '/payments') return 'payments.index'
      }
      return 'dashboard'
    })

    const direction = ref('ltr')

    const allNavigation = [
      { name: 'Dashboard', route: 'dashboard', icon: 'home', can: 'dashboard.read' },
      { name: 'Add Sale', route: 'sales.create', icon: 'plus-circle', can: 'pos.read' },
      {
        name: 'Quotations',
        icon: 'document',
        children: [
          { name: 'Quotation List', route: 'quotations.index', icon: 'list', can: 'quotations.read' },
          { name: 'Add Quotation', route: 'quotations.create', icon: 'plus', can: 'quotations.write' },
        ],
      },
      {
        name: 'Products',
        icon: 'cube',
        children: [
          { name: 'Product List', route: 'products.index', icon: 'list', can: 'products.read' },
          { name: 'Add New Product', route: 'products.create', icon: 'plus', can: 'products.write' },
          { name: 'Categories', route: 'categories.index', icon: 'tag', can: 'categories.read' },
          { name: 'Units', route: 'units.index', icon: 'scale', can: 'units.read' }
        ]
      },
      {
        name: 'People',
        icon: 'users',
        children: [
          { name: 'Add Customer', route: 'customers.create', icon: 'user-plus', can: 'customers.write' },
          { name: 'Customer List', route: 'customers.index', icon: 'users', can: 'customers.read' },
          { name: 'Add Supplier', route: 'suppliers.create', icon: 'truck-plus', can: 'suppliers.write' },
          { name: 'Supplier List', route: 'suppliers.index', icon: 'truck', can: 'suppliers.read' }
        ]
      },
      {
        name: 'Expenses',
        icon: 'cash',
        children: [
          { name: 'Expense List', route: 'expenses.index', icon: 'list', can: 'expenses.read' },
          { name: 'Categories', route: 'expense-categories.index', icon: 'tag', can: 'expenses.read' }
        ]
      },
      { name: 'Purchases', route: 'purchases.index', icon: 'shopping-cart', can: 'purchases.read' },
      { name: 'Inventory', route: 'inventory.index', icon: 'archive', can: 'inventory.read' },
      { name: 'Sale History', route: 'sales.index', icon: 'arrow-uturn-left', can: 'sales.read' },
      { name: 'Payments', route: 'payments.index', icon: 'credit-card', can: 'payments.read' },
      { name: 'Registers', route: 'registers.index', icon: 'cash', can: 'registers.read' },
      {
        name: 'Reports',
        icon: 'chart-bar',
        can: 'reports.read',
        children: [
          { name: 'All Reports', route: 'reports.index', icon: 'chart-bar', can: 'reports.read' },
          { name: 'Sales Report', route: 'reports.sales', icon: 'trending-up', can: 'reports.read' },
          { name: 'Purchase Report', route: 'reports.purchases', icon: 'shopping-cart', can: 'reports.read' },
          { name: 'Profit & Loss', route: 'reports.profit', icon: 'currency-rupee', can: 'reports.read' },
          { name: 'Day Book', route: 'reports.day-book', icon: 'book-open', can: 'reports.read' },
          { name: 'Tax Report', route: 'reports.tax', icon: 'chart-bar', can: 'reports.read' },
          { name: 'Stock Report', route: 'reports.stock', icon: 'archive', can: 'reports.read' },
          { name: 'Inventory Valuation', route: 'reports.inventory', icon: 'archive', can: 'reports.read' },
          { name: 'Low Stock', route: 'reports.low-stock', icon: 'help-circle', can: 'reports.read' },
          { name: 'Register Report', route: 'reports.register.index', icon: 'clipboard-document-list', can: 'reports.read' },
          { name: 'Expense Report', route: 'reports.expenses', icon: 'cash', can: 'reports.read' },
          { name: 'Customer Ledger', route: 'reports.customers', icon: 'users', can: 'reports.read' },
          { name: 'Receivables Aging', route: 'reports.receivables', icon: 'dollar', can: 'reports.read' },
          { name: 'Payables Aging', route: 'reports.payables', icon: 'credit-card', can: 'reports.read' },
          { name: 'Supplier Ledger', route: 'reports.suppliers', icon: 'truck', can: 'reports.read' },
          { name: 'All Parties Ledger', route: 'reports.all-parties-ledger', icon: 'book-open', can: 'reports.read' }
        ]
      },
      { name: 'Users', route: 'users.index', icon: 'users', can: 'users.read' },
      { name: 'Roles & Access', route: 'roles.index', icon: 'cog', can: 'roles.read' },
      { name: 'Settings', route: 'settings', icon: 'cog', can: 'settings.read' }
    ]

    const navigation = computed(() => {
      return allNavigation
        .map((item) => {
          if (item.children) {
            const children = item.children.filter((child) => can(child.can))
            if (!children.length) return null
            return { ...item, children }
          }
          return can(item.can) ? item : null
        })
        .filter(Boolean)
    })

    const toggleDirection = () => {
      direction.value = direction.value === 'ltr' ? 'rtl' : 'ltr'
      document.documentElement.setAttribute('dir', direction.value)
      localStorage.setItem('direction', direction.value)
    }

    const toggleSidebarPinned = () => {
      sidebarPinned.value = !sidebarPinned.value
      localStorage.setItem('sidebarPinned', sidebarPinned.value ? '1' : '0')
    }

    const onSidebarEnter = () => {
      clearTimeout(sidebarLeaveTimer)
      sidebarHover.value = true
    }

    const onSidebarLeave = () => {
      clearTimeout(sidebarLeaveTimer)
      sidebarLeaveTimer = setTimeout(() => {
        sidebarHover.value = false
      }, 160)
    }

    const onInertiaStart = (event) => {
      if (event.detail?.visit?.prefetch) return
      pageLoading.value = true
    }

    const onInertiaFinish = () => {
      pageLoading.value = false
    }

    const syncShellScrollLock = () => {
      if (typeof document === 'undefined') return
      document.documentElement.classList.toggle('lg-shell-locked', isDesktopShell.value)
    }

    const handleResize = () => {
      const wasDesktop = isDesktopShell.value
      isDesktopShell.value = window.innerWidth >= SHELL_BREAKPOINT
      syncShellScrollLock()
      if (!isDesktopShell.value && wasDesktop) {
        sidebarOpen.value = false
      }
    }

    watch(isDesktopShell, syncShellScrollLock)

    onMounted(async () => {
      isDesktopShell.value = window.innerWidth >= SHELL_BREAKPOINT
      syncShellScrollLock()
      sidebarOpen.value = false
      const savedPinned = localStorage.getItem('sidebarPinned')
      const savedCollapsed = localStorage.getItem('sidebarCollapsed')
      if (savedPinned === '1' || savedCollapsed === '0') {
        sidebarPinned.value = true
      }

      initializeTheme()

      document.addEventListener('inertia:start', onInertiaStart)
      document.addEventListener('inertia:finish', onInertiaFinish)
      document.addEventListener('inertia:error', onInertiaFinish)

      ;['dashboard', 'products.index', 'sales.index', 'customers.index', 'sales.create'].forEach((name) => {
        try {
          router.prefetch(route(name))
        } catch (_) {}
      })

      const savedDirection = localStorage.getItem('direction')
      if (savedDirection) {
        direction.value = savedDirection
        document.documentElement.setAttribute('dir', direction.value)
      }

      await loadCompany()

      if (company.value?.currency) {
        setGlobalCurrency(company.value.currency)
      } else {
        setGlobalCurrency('PKR')
      }

      window.addEventListener('resize', handleResize)
    })

    onUnmounted(() => {
      window.removeEventListener('resize', handleResize)
      document.removeEventListener('inertia:start', onInertiaStart)
      document.removeEventListener('inertia:finish', onInertiaFinish)
      document.removeEventListener('inertia:error', onInertiaFinish)
      clearTimeout(sidebarLeaveTimer)
      document.documentElement.classList.remove('lg-shell-locked')
    })

    const refreshApp = () => {
      if (refreshing.value) return
      refreshing.value = true
      window.dispatchEvent(new CustomEvent('app:refresh'))
      router.reload({
        preserveScroll: true,
        preserveState: false,
        onFinish: () => {
          refreshing.value = false
        },
      })
    }

    const logout = () => {
      router.post(route('logout'))
    }

    const closeSidebar = () => {
      sidebarOpen.value = false
    }

    const handleNavigation = () => {
      if (!isDesktopShell.value) {
        closeSidebar()
      }
    }

    const dismissSessionWarning = () => {
      dismissWarning()
    }

    const handleSessionExtended = () => {}

    return {
      can,
      sidebarOpen,
      sidebarCollapsed,
      sidebarPinned,
      pageLoading,
      userMenuOpen,
      refreshing,
      refreshApp,
      isDesktopShell,
      currentRoute,
      isDark,
      direction,
      navigation,
      company,
      toggleTheme,
      toggleDirection,
      toggleSidebarPinned,
      onSidebarEnter,
      onSidebarLeave,
      logout,
      closeSidebar,
      handleNavigation,
      showSessionWarning,
      sessionTimeRemaining,
      sessionWarningMessage,
      dismissSessionWarning,
      handleSessionExtended
    }
  }
}
</script>