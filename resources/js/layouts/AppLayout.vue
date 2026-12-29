<template>
  <!-- Desktop ≥992px: teal chrome + embedded glass stage -->
  <div
    v-if="isDesktopShell"
    class="app-shell-desktop print:hidden"
    :dir="direction"
  >
    <div class="app-shell-desktop__frame">
      <aside
        class="app-shell-desktop__sidebar"
        :class="{ 'app-shell-desktop__sidebar--collapsed': sidebarCollapsed }"
      >
        <div class="app-shell-desktop__sidebar-brand">
          <img
            v-if="company?.logo_url"
            :src="company.logo_url"
            :alt="company.company_name || 'Logo'"
          />
          <div v-else class="brand-mark">
            {{ (company?.company_name || 'P').charAt(0) }}
          </div>
          <span class="sidebar-brand-text">{{ company?.company_name || 'POS' }}</span>
        </div>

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
            :title="sidebarCollapsed ? 'Expand sidebar' : 'Collapse sidebar'"
            :aria-label="sidebarCollapsed ? 'Expand sidebar' : 'Collapse sidebar'"
            @click="toggleSidebarCollapsed"
          >
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
              <rect x="3" y="3" width="18" height="18" rx="5" ry="5" />
              <path d="M9 3v18" />
              <path d="M14 9l3 3-3 3" v-if="sidebarCollapsed" />
              <path d="M13 9l-3 3 3 3" v-else />
            </svg>
          </button>
        </div>
      </aside>

      <div class="app-shell-desktop__main">
        <header class="app-shell-desktop__header">
          <h1 class="app-shell-desktop__header-title">
            {{ company?.company_name || 'POS System' }}
          </h1>
          <div class="app-shell-desktop__header-actions">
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
                <div class="px-3 py-2 text-sm border-b border-gray-200/40 dark:border-gray-600/40 mb-1">
                  <div class="font-medium">{{ $page.props.auth?.user?.name || 'User' }}</div>
                  <div class="text-xs opacity-70">{{ $page.props.auth?.user?.role || 'Role' }}</div>
                </div>
                <Link :href="route('settings')">Settings</Link>
                <button type="button" @click="logout">Sign out</button>
              </div>
            </div>
          </div>
        </header>

        <div class="app-shell-desktop__stage-wrap">
          <div class="app-shell-desktop__stage">
            <main class="app-shell-desktop__stage-scroll text-gray-900 dark:text-gray-100">
              <slot />
            </main>
          </div>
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
    class="min-h-screen bg-gray-50 dark:bg-gray-900 transition-colors duration-200"
    :dir="direction"
  >
    <div
      class="fixed inset-y-0 left-0 z-50 w-64 bg-white dark:bg-gray-800 shadow-lg transform transition-transform duration-300 ease-in-out flex flex-col print:hidden"
      :class="{
        '-translate-x-full': !sidebarOpen,
        'translate-x-0': sidebarOpen
      }"
    >
      <div class="flex items-center justify-between h-16 px-4 bg-primary-600 shrink-0">
        <div class="flex items-center space-x-3">
          <img
            v-if="company?.logo_url"
            :src="company.logo_url"
            :alt="company.company_name || 'Company Logo'"
            class="w-8 h-8 object-cover rounded-lg"
          />
          <div v-else class="w-8 h-8 bg-white/20 rounded-lg flex items-center justify-center">
            <span class="text-white font-bold text-sm">{{ (company?.company_name || 'P').charAt(0) }}</span>
          </div>
          <h1 class="text-xl font-bold text-white truncate">{{ company?.company_name || 'POS System' }}</h1>
        </div>
        <button
          @click="closeSidebar"
          class="text-white hover:text-gray-200 transition-colors duration-200 p-1 z-50"
          aria-label="Close sidebar"
        >
          <ModernIcon name="x" size="md" class="text-white" />
        </button>
      </div>

      <nav class="mt-5 px-2 space-y-1 flex-1 overflow-y-auto">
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
      <header class="app-layout-mobile__header sticky top-0 z-30 border-b border-gray-200 dark:border-gray-700">
        <div class="flex items-center justify-between h-16 px-4">
          <button
            @click="sidebarOpen = !sidebarOpen"
            class="p-2 rounded-lg text-gray-600 hover:text-gray-900 hover:bg-gray-100 dark:text-gray-300 dark:hover:text-white dark:hover:bg-gray-700"
          >
            <ModernIcon
              :name="sidebarOpen ? 'x' : 'menu'"
              size="md"
              variant="simple"
            />
          </button>
          <span class="text-sm font-semibold text-gray-800 dark:text-gray-100 truncate max-w-[50%]">
            {{ company?.company_name || 'POS' }}
          </span>
          <button
            type="button"
            class="p-2 rounded-squircle-btn text-gray-600 dark:text-gray-300"
            @click="toggleTheme"
          >
            <ModernIcon :name="isDark ? 'moon' : 'sun'" size="md" variant="simple" />
          </button>
        </div>
      </header>

      <main class="py-4 pb-24">
        <div class="max-w-7xl mx-auto px-2 sm:px-4">
          <slot />
        </div>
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
</template>

<script>
import { ref, computed, onMounted, onUnmounted } from 'vue'
import { Link, router } from '@inertiajs/vue3'
import SidebarItem from '../components/SidebarItem.vue'
import SessionWarning from '../components/SessionWarning.vue'
import ModernIcon from '../components/ModernIcon.vue'
import { useCompanyStore } from '../stores/company.js'
import { setGlobalCurrency } from '../utils/currency.js'
import { useTheme } from '../stores/theme.js'
import { useSessionManagement } from '../composables/useSessionManagement.js'

const SHELL_BREAKPOINT = 992

export default {
  name: 'AppLayout',
  components: {
    SidebarItem,
    SessionWarning,
    ModernIcon,
    Link
  },
  setup() {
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
    const sidebarCollapsed = ref(false)
    const userMenuOpen = ref(false)
    const isDesktopShell = ref(false)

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
        if (path === '/sales/create') return 'sales.create'
        if (path.startsWith('/sales')) return 'sales.index'
        if (path.startsWith('/registers')) return 'registers.index'
        if (path.startsWith('/reports/register')) return 'reports.register.index'
        if (path.startsWith('/reports/sales')) return 'reports.sales'
        if (path.startsWith('/reports/purchases')) return 'reports.purchases'
        if (path.startsWith('/reports/profit')) return 'reports.profit'
        if (path.startsWith('/reports/stock')) return 'reports.stock'
        if (path.startsWith('/reports/expenses')) return 'reports.expenses'
        if (path.startsWith('/reports/customers')) return 'reports.customers'
        if (path.startsWith('/reports/receivables')) return 'reports.receivables'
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

    const navigation = [
      { name: 'Dashboard', route: 'dashboard', icon: 'home' },
      { name: 'Add Sale', route: 'sales.create', icon: 'plus-circle' },
      {
        name: 'Products',
        icon: 'cube',
        children: [
          { name: 'Product List', route: 'products.index', icon: 'list' },
          { name: 'Add New Product', route: 'products.create', icon: 'plus' },
          { name: 'Categories', route: 'categories.index', icon: 'tag' },
          { name: 'Units', route: 'units.index', icon: 'scale' }
        ]
      },
      {
        name: 'People',
        icon: 'users',
        children: [
          { name: 'Add Customer', route: 'customers.create', icon: 'user-plus' },
          { name: 'Customer List', route: 'customers.index', icon: 'users' },
          { name: 'Add Supplier', route: 'suppliers.create', icon: 'truck-plus' },
          { name: 'Supplier List', route: 'suppliers.index', icon: 'truck' }
        ]
      },
      {
        name: 'Expenses',
        icon: 'cash',
        children: [
          { name: 'Expense List', route: 'expenses.index', icon: 'list' },
          { name: 'Categories', route: 'expense-categories.index', icon: 'tag' }
        ]
      },
      { name: 'Purchases', route: 'purchases.index', icon: 'shopping-cart' },
      { name: 'Inventory', route: 'inventory.index', icon: 'archive' },
      { name: 'Sale History', route: 'sales.index', icon: 'arrow-uturn-left' },
      { name: 'Payments', route: 'payments.index', icon: 'credit-card' },
      { name: 'Registers', route: 'registers.index', icon: 'cash' },
      {
        name: 'Reports',
        icon: 'chart-bar',
        children: [
          { name: 'Sales Report', route: 'reports.sales', icon: 'trending-up' },
          { name: 'Purchase Report', route: 'reports.purchases', icon: 'shopping-cart' },
          { name: 'Profit Report', route: 'reports.profit', icon: 'currency-rupee' },
          { name: 'Stock Report', route: 'reports.stock', icon: 'archive' },
          { name: 'Register Report', route: 'reports.register.index', icon: 'clipboard-document-list' },
          { name: 'Expense Report', route: 'reports.expenses', icon: 'cash' },
          { name: 'Customer Reports', route: 'reports.customers', icon: 'users' },
          { name: 'Receivables Report', route: 'reports.receivables', icon: 'dollar' },
          { name: 'Supplier Reports', route: 'reports.suppliers', icon: 'truck' },
          { name: 'All Parties Ledger', route: 'reports.all-parties-ledger', icon: 'book-open' }
        ]
      },
      { name: 'Settings', route: 'settings', icon: 'cog' }
    ]

    const toggleDirection = () => {
      direction.value = direction.value === 'ltr' ? 'rtl' : 'ltr'
      document.documentElement.setAttribute('dir', direction.value)
      localStorage.setItem('direction', direction.value)
    }

    const toggleSidebarCollapsed = () => {
      sidebarCollapsed.value = !sidebarCollapsed.value
      localStorage.setItem('sidebarCollapsed', sidebarCollapsed.value ? '1' : '0')
    }

    const handleResize = () => {
      const wasDesktop = isDesktopShell.value
      isDesktopShell.value = window.innerWidth >= SHELL_BREAKPOINT
      if (!isDesktopShell.value && wasDesktop) {
        sidebarOpen.value = false
      }
    }

    onMounted(async () => {
      isDesktopShell.value = window.innerWidth >= SHELL_BREAKPOINT
      sidebarOpen.value = false
      const savedCollapsed = localStorage.getItem('sidebarCollapsed')
      if (savedCollapsed === '1') sidebarCollapsed.value = true

      initializeTheme()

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
    })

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
      sidebarOpen,
      sidebarCollapsed,
      userMenuOpen,
      isDesktopShell,
      currentRoute,
      isDark,
      direction,
      navigation,
      company,
      toggleTheme,
      toggleDirection,
      toggleSidebarCollapsed,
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