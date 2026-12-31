<template>
  <div>
  <div class="sale-page sale-page--pos">
    <div v-if="quotation" class="sale-page__banner sale-page__banner--info">
      <div>
        <p class="font-semibold">Make Sale from {{ quotation.quotation_no }}</p>
        <p class="opacity-90">
          <template v-if="quotation.status === 'converted'">
            Already converted{{ quotation.sale?.invoice_no ? ' to ' + quotation.sale.invoice_no : '' }}.
          </template>
          <template v-else>
            Paying this bill creates a sale invoice, deducts stock, and records payment. The quotation number stays attached.
          </template>
        </p>
      </div>
    </div>
    <div v-if="!hasOpenRegister" class="sale-page__banner">
      <div>
        <p class="font-semibold">Cash register is not open</p>
        <p class="opacity-90">Open the register before making a sale.</p>
      </div>
      <a href="/registers">Open Register</a>
    </div>

    <div class="sale-page__desk">
    <div class="sale-page__toolbar">
      <div class="sale-page__field relative">
        <label>Customer</label>
        <div class="flex gap-1">
          <div class="relative w-full">
            <input
              type="text"
              v-model="customerSearchQuery"
              data-kbd="sale.focus_customer"
              @focus="showCustomerDropdown = true"
              @input="showCustomerDropdown = true"
              @blur="setTimeout(() => showCustomerDropdown = false, 200)"
              placeholder="Search customer..."
            />
            <div
              v-if="showCustomerDropdown"
              class="absolute z-50 w-full mt-1 max-h-56 overflow-y-auto rounded-lg border border-[rgba(28,64,74,0.12)] bg-white dark:bg-[#111c26] shadow-lg"
            >
              <div
                v-for="customer in filteredCustomers"
                :key="customer.id"
                @click="selectCustomer(customer)"
                class="px-2.5 py-1.5 cursor-pointer border-b border-[rgba(28,64,74,0.06)] last:border-0 hover:bg-[rgba(28,64,74,0.06)]"
              >
                <div class="font-medium">{{ customer.name }}</div>
                <div class="text-[0.65rem] text-[#5c7380]">{{ customer.phone }}</div>
              </div>
              <div v-if="filteredCustomers.length === 0" class="px-2.5 py-1.5 text-[#5c7380]">
                No customers found
              </div>
            </div>
          </div>
          <button
            type="button"
            @click="showCustomerForm = true"
            class="sale-page__icon-btn"
            title="Add New Customer"
          >
            <ModernIcon name="plus" size="sm" />
          </button>
        </div>
        <input
          v-if="isWalkInCustomer"
          v-model="walkInName"
          type="text"
          class="mt-1.5"
          placeholder="Walk-in name for bill (optional)..."
        />
      </div>

      <div class="sale-page__field sale-page__field--date">
        <label>Invoice Date</label>
        <input type="date" v-model="invoiceDate" />
      </div>

      <div class="sale-page__chips">
        <div class="sale-page__chip sale-page__chip--balance">
          Bal {{ formatCurrency(selectedCustomerInfo?.credit_used || 0) }}
        </div>
        <div class="sale-page__chip sale-page__chip--limit">
          Limit {{ formatCurrency(selectedCustomerInfo?.credit_limit || 0) }}
        </div>
        <div class="sale-page__chip sale-page__chip--advance">
          Adv {{ formatCurrency(selectedCustomerInfo?.advance || 0) }}
        </div>
      </div>
    </div>

      <div class="sale-page__composer">
            <div class="sale-page__composer-head">
              <h2>Line item</h2>
              <div class="sale-page__keys" aria-label="Sale shortcuts">
                <span><kbd>F2</kbd> Product</span>
                <span><kbd>F3</kbd> Customer</span>
                <span><kbd>F4</kbd> Qty</span>
                <span><kbd>F6</kbd> Add</span>
                <span><kbd>F8</kbd> Pay</span>
              </div>
            </div>

            <div v-if="!selectedProductForCart" class="mb-2.5 flex gap-1">
              <div class="relative w-full">
                  <input
                    ref="searchInput"
                    v-model="searchQuery"
                    data-kbd="sale.focus_product"
                    @input="searchProducts"
                    type="text"
                    placeholder="Product name or barcode..."
                    class="pl-2"
                  />
                  <div v-if="searchQuery.length > 1 && showSearchResults" class="absolute z-50 w-full mt-1 max-h-56 overflow-y-auto rounded-lg border border-[rgba(28,64,74,0.12)] bg-white dark:bg-[#111c26] shadow-lg">
                    <div
                      v-for="product in products"
                      :key="product.id"
                      @click="selectProductForEdit(product)"
                      class="px-2.5 py-1.5 cursor-pointer border-b border-[rgba(28,64,74,0.06)] last:border-0 hover:bg-[rgba(28,64,74,0.06)]"
                    >
                      <div class="flex justify-between gap-3">
                        <span class="font-medium">{{ product.name }}</span>
                        <span class="text-[#c2410c]">{{ formatCurrency(product.sale_rate) }}</span>
                      </div>
                      <div class="text-[0.65rem] text-[#5c7380]">Stock: {{ product.current_stock }} · {{ product.sku }}</div>
                    </div>
                  </div>
              </div>

              <button
                type="button"
                data-kbd-action="sale.custom_item"
                @click="showCustomItemModal = true"
                class="sale-page__icon-btn"
                title="Add Custom Item"
              >
                <ModernIcon name="plus" size="sm" />
              </button>
            </div>

            <div v-else class="mb-2.5 flex justify-between items-center gap-2 rounded-lg border border-[rgba(28,64,74,0.12)] bg-[rgba(28,64,74,0.05)] px-2.5 py-1.5">
                <div>
                    <h3 class="text-[0.78rem] font-semibold text-[#1c404a] dark:text-[#7dd3d8]">{{ selectedProductForCart.name }}</h3>
                    <p class="text-[0.65rem] text-[#5c7380]">
                        Stock:
                        <span class="font-semibold">
                            {{ selectedProductForCart.type === 'panaflex_roll' ? selectedProductForCart.current_stock + ' sq.ft' : selectedProductForCart.current_stock + ' units' }}
                        </span>
                    </p>
                </div>
                <button
                    type="button"
                    @click="clearSelectedProduct"
                    class="px-2 py-1 text-[0.68rem] font-medium text-[#b91c1c] border border-[rgba(185,28,28,0.25)] rounded-md hover:bg-[rgba(185,28,28,0.06)]"
                >
                    Change
                </button>
            </div>

            <div class="sale-page__grid mb-2.5">
              <!-- Panaflex Fields -->
              <div v-if="selectedProductForCart?.type === 'panaflex_roll'">
                <label>Width (ft)</label>
                <input v-model.number="panaflexForm.width" type="number" step="0.1" placeholder="Width" />
              </div>
              <div v-if="selectedProductForCart?.type === 'panaflex_roll'">
                <label>Length (ft)</label>
                <input v-model.number="panaflexForm.length" type="number" step="0.1" placeholder="Length" />
              </div>

              <div>
                <label>Rate ({{ selectedProductForCart?.type === 'panaflex_roll' ? 'Per Sq.Ft' : 'Per Unit' }})</label>
                <input v-model.number="cartItemForm.rate" type="number" />
              </div>
              <div>
                <label>Qty</label>
                <input data-kbd="sale.focus_qty" v-model.number="cartItemForm.qty" type="number" min="1" />
              </div>
              <div>
                <label>Total</label>
                <div class="px-2 py-1.5 rounded-lg border border-[rgba(28,64,74,0.12)] bg-[rgba(28,64,74,0.04)] font-semibold text-[#1c404a] dark:text-[#7dd3d8]">
                  {{ formatCurrency(calculatedItemTotal) }}
                </div>
              </div>
              <div>
                <label>Disc %</label>
                <input v-model.number="cartItemForm.discountPercent" type="number" min="0" max="100" />
              </div>

              <div v-if="selectedProductForCart" class="flex flex-col justify-end pb-0.5">
                <label>Stock</label>
                <div class="text-[0.75rem] text-[#5c7380]">
                   {{ selectedProductForCart.current_stock }} → {{ calculatedRemainingStock }}
                   {{ selectedProductForCart.type === 'panaflex_roll' ? 'sq.ft' : 'units' }}
                </div>
              </div>
              <div>
                <label>Note</label>
                <input
                  v-model="cartItemForm.description"
                  type="text"
                  placeholder="Optional line note"
                />
              </div>
              <div class="flex flex-col justify-end">
                <button
                  type="button"
                  data-kbd-action="sale.add_to_cart"
                  @click="addItemToCart"
                  :disabled="!selectedProductForCart"
                  class="sale-page__add disabled:opacity-40 disabled:cursor-not-allowed"
                  :class="selectedProductForCart ? 'bg-[#1c404a] hover:bg-[#16353d] text-white' : 'bg-[rgba(28,64,74,0.08)] text-[#5c7380]'"
                >
                  Add line
                </button>
              </div>
            </div>
          </div>

          <div class="sale-page__cart">
            <table>
              <thead>
                <tr>
                  <th>Product</th>
                  <th>Description</th>
                  <th class="text-right">Price</th>
                  <th class="text-center">Qty</th>
                  <th class="text-center">Disc</th>
                  <th class="text-right">Total</th>
                  <th class="text-center"></th>
                </tr>
              </thead>
              <tbody>
                <tr v-if="cart.length === 0">
                  <td colspan="7" class="text-center text-[#5c7380] py-10">
                    Search a product or scan a barcode to add the first line.
                  </td>
                </tr>
                <tr
                  v-for="(item, index) in cart"
                  :key="index"
                >
                  <td class="font-medium">
                    {{ item.name }}
                    <div v-if="item.type === 'panaflex_roll'" class="text-[0.65rem] text-[#5c7380]">
                      {{ item.length }}x{{ item.width }} ({{ item.units_sqft }} sq.ft)
                    </div>
                  </td>
                  <td class="text-[#5c7380]">
                    <span v-if="editingIndex !== index">{{ item.description || '-' }}</span>
                    <input
                      v-else
                      v-model="editingItem.description"
                      type="text"
                      placeholder="Description..."
                    />
                  </td>
                  <td class="text-right">
                    <span v-if="editingIndex !== index">{{ formatCurrency(item.rate) }}</span>
                    <input
                      v-else
                      v-model.number="editingItem.rate"
                      type="number"
                      step="0.01"
                      min="0"
                      class="w-20 text-right"
                    />
                  </td>
                  <td class="text-center">
                    <span v-if="editingIndex !== index">{{ item.qty }}</span>
                    <input
                      v-else
                      v-model.number="editingItem.qty"
                      type="number"
                      min="1"
                      step="1"
                      class="w-14 text-center"
                    />
                  </td>
                  <td class="text-center">
                    <span v-if="editingIndex !== index">{{ item.discountPercent || 0 }}%</span>
                    <div v-else class="flex items-center justify-center gap-1">
                      <template v-if="item.type === 'custom'">
                        <span class="text-[0.65rem] text-[#5c7380]">Rs</span>
                        <input
                          v-model.number="editingItem.discount"
                          type="number"
                          min="0"
                          step="0.01"
                          class="w-16 text-center"
                        />
                      </template>
                      <template v-else>
                        <input
                          v-model.number="editingItem.discountPercent"
                          type="number"
                          min="0"
                          max="100"
                          step="1"
                          class="w-14 text-center"
                        />
                        <span>%</span>
                      </template>
                    </div>
                  </td>
                  <td class="text-right font-semibold">
                    <span v-if="editingIndex !== index">{{ formatCurrency(item.line_total) }}</span>
                    <span v-else class="text-[#c2410c]">{{ formatCurrency(calculatedEditingItemTotal) }}</span>
                  </td>
                  <td class="text-center">
                    <div v-if="editingIndex === index" class="flex justify-center gap-1">
                      <button type="button" @click="saveCartItem(index)" class="text-[#1a6569]" title="Save">
                        <ModernIcon name="check" size="sm" />
                      </button>
                      <button type="button" @click="cancelEditCartItem" class="text-[#5c7380]" title="Cancel">
                        <ModernIcon name="x" size="sm" />
                      </button>
                    </div>
                    <div v-else class="flex justify-center gap-1">
                      <button type="button" @click="startEditCartItem(index, item)" class="text-[#1c404a]" title="Edit">
                        <ModernIcon name="edit" size="sm" />
                      </button>
                      <button type="button" @click="removeCartItem(index)" class="text-[#b91c1c]" title="Delete">
                        <ModernIcon name="trash" size="sm" />
                      </button>
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
            <div class="sale-page__note">
             <label>Internal note</label>
             <input
               v-model="systemDescription"
               type="text"
               placeholder="Not printed on the invoice"
             />
            </div>
          </div>

      <div class="sale-page__pay">
          <div class="sale-page__totals">
            <div>
              <span>Items</span>
              <strong>{{ cart.length }}</strong>
            </div>
            <div>
              <span>Total</span>
              <strong>{{ formatCurrency(billTotal) }}</strong>
            </div>
          </div>

          <div class="flex flex-1 gap-2 min-w-[16rem]">
            <div class="flex-1">
              <label>Discount</label>
              <input data-kbd="sale.focus_discount" v-model.number="discountAmount" type="number" />
            </div>
            <div class="flex-1">
              <label>Received</label>
              <input
                data-kbd="sale.focus_received"
                v-model.number="paidAmount"
                type="number"
                :disabled="paymentMethod === 'credit'"
              />
            </div>
            <div class="flex-1">
              <label>Method</label>
              <select v-model="paymentMethod">
                <option value="cash">Cash</option>
                <option value="credit">Credit</option>
                <option value="bank">Bank Transfer</option>
              </select>
            </div>
          </div>

          <button
            v-if="can('pos.write')"
            type="button"
            data-kbd-action="sale.pay"
            @click="processPayment"
            :disabled="!hasOpenRegister || quotation?.status === 'converted'"
            :title="quotation?.status === 'converted' ? 'This quotation is already a sale' : (!hasOpenRegister ? 'Please open a cash register first' : '')"
            class="sale-page__pay-btn disabled:opacity-50 disabled:cursor-not-allowed"
          >
            Pay & print
          </button>
      </div>
    </div>
  </div>

    <!-- Custom Item Modal -->
    <div v-if="showCustomItemModal" class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center p-4 z-[60]">
      <div class="bg-white dark:bg-gray-800 rounded-lg p-6 max-w-2xl w-full shadow-xl">
        <h3 class="text-lg font-semibold text-gray-900 dark:text-white mb-4">Add Custom Item</h3>
        <div class="space-y-4">
          <div>
            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Name</label>
            <input v-model="customItemForm.name" type="text" placeholder="Item name..." class="mt-1 w-full px-3 py-2 border rounded-lg dark:bg-gray-700 dark:border-gray-600 dark:text-white" />
          </div>
          <div>
            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Description (Optional)</label>
            <textarea 
              v-model="customItemForm.description" 
              rows="4" 
              maxlength="500"
              placeholder="Additional details (Max 500 chars)..." 
              class="mt-1 w-full px-3 py-2 border rounded-lg dark:bg-gray-700 dark:border-gray-600 dark:text-white resize-y"
            ></textarea>
            <div class="text-xs text-gray-500 text-right mt-1">{{ customItemForm.description?.length || 0 }}/500</div>
          </div>
          <div class="grid grid-cols-2 gap-4">
             <div>
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Width (Optional)</label>
                <input v-model.number="customItemForm.width" type="number" step="0.01" min="0" placeholder="0" class="mt-1 w-full px-3 py-2 border rounded-lg dark:bg-gray-700 dark:border-gray-600 dark:text-white" />
             </div>
             <div>
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Height (Optional)</label>
                <input v-model.number="customItemForm.height" type="number" step="0.01" min="0" placeholder="0" class="mt-1 w-full px-3 py-2 border rounded-lg dark:bg-gray-700 dark:border-gray-600 dark:text-white" />
             </div>
          </div>
          <div class="grid grid-cols-2 gap-4">
             <div>
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Price/Rate</label>
                <div class="relative">
                  <span class="absolute left-3 top-2 text-gray-500">PKR</span>
                  <input v-model.number="customItemForm.rate" type="number" step="0.01" min="0" class="mt-1 w-full pl-12 pr-3 py-2 border rounded-lg dark:bg-gray-700 dark:border-gray-600 dark:text-white" />
                </div>
             </div>
             <div>
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Quantity</label>
                <input v-model.number="customItemForm.qty" type="number" step="1" min="1" class="mt-1 w-full px-3 py-2 border rounded-lg dark:bg-gray-700 dark:border-gray-600 dark:text-white" />
             </div>
          </div>
          <div>
            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Discount (Amount)</label>
            <div class="relative">
               <span class="absolute left-3 top-2 text-gray-500">PKR</span>
               <input v-model.number="customItemForm.discount" type="number" step="0.01" min="0" class="mt-1 w-full pl-12 pr-3 py-2 border rounded-lg dark:bg-gray-700 dark:border-gray-600 dark:text-white" />
            </div>
          </div>
          
          <div class="p-3 bg-gray-50 dark:bg-gray-700/50 rounded-lg flex justify-between items-center text-sm">
             <span class="text-gray-600 dark:text-gray-400">Total:</span>
             <span class="font-bold text-lg text-indigo-600 dark:text-indigo-400">{{ formatCurrency(calculateCustomItemTotal()) }}</span>
          </div>

          <div class="flex gap-2 mt-6">
            <button @click="addCustomItemToCart" class="flex-1 bg-[#1c404a] text-white py-2 rounded-lg hover:bg-[#16353d]">Add to Cart</button>
            <button @click="showCustomItemModal = false" class="flex-1 bg-gray-200 text-gray-800 py-2 rounded-lg hover:bg-gray-300">Cancel</button>
          </div>
        </div>
      </div>
    </div>

    <!-- Customer Form Modal (Reused) -->
    <div v-if="showCustomerForm" class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center p-4 z-50">
      <div class="bg-white dark:bg-gray-800 rounded-lg p-6 max-w-md w-full shadow-xl">
        <h3 class="text-lg font-semibold text-gray-900 dark:text-white mb-4">Add New Customer</h3>
        <div class="space-y-4">
          <input v-model="newCustomer.name" placeholder="Name" class="w-full px-3 py-2 border rounded-lg" />
          <input v-model="newCustomer.phone" placeholder="Phone" class="w-full px-3 py-2 border rounded-lg" />
          <textarea v-model="newCustomer.address" placeholder="Address" class="w-full px-3 py-2 border rounded-lg"></textarea>
          <div class="flex gap-2">
            <button @click="saveNewCustomer" class="flex-1 bg-[#1c404a] text-white py-2 rounded-lg">Save</button>
            <button @click="showCustomerForm = false" class="flex-1 bg-gray-200 text-gray-800 py-2 rounded-lg">Cancel</button>
          </div>
        </div>
      </div>
    </div>

    <!-- Sale Success Modal -->
    <div v-if="showSuccessModal" class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center p-4 z-[9999]">
      <div class="bg-white dark:bg-gray-800 rounded-lg p-6 max-w-lg w-full shadow-2xl transform transition-all">
        <div class="text-center mb-6">
          <div class="mx-auto flex items-center justify-center h-12 w-12 rounded-full bg-green-100 mb-4">
            <svg class="h-6 w-6 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
            </svg>
          </div>
          <h3 class="text-lg font-semibold text-gray-900 dark:text-white">Sale Completed Successfully!</h3>
          <p class="text-gray-600 dark:text-gray-400 mt-2">
            Invoice: {{ lastSaleResponse?.invoice_no }}
          </p>
        </div>
        
        <div class="grid grid-cols-2 gap-3">
          <button
            @click="previewA4Invoice"
            class="bg-blue-600 text-white py-2 px-4 rounded-lg hover:bg-blue-700 transition-colors text-sm"
          >
            Preview A4
          </button>
          <button
            @click="printA4Invoice"
            class="bg-blue-600 text-white py-2 px-4 rounded-lg hover:bg-blue-700 transition-colors text-sm"
          >
            Print A4
          </button>
          <button
            @click="preview80mmReceipt"
            class="bg-green-600 text-white py-2 px-4 rounded-lg hover:bg-green-700 transition-colors text-sm"
          >
            Preview 80mm
          </button>
          <button
            @click="print80mmReceipt"
            class="bg-green-600 text-white py-2 px-4 rounded-lg hover:bg-green-700 transition-colors text-sm"
          >
            Print 80mm
          </button>
        </div>
        
        <button
          @click="closeSuccessModal"
          class="w-full mt-4 bg-gray-200 dark:bg-gray-700 text-gray-800 dark:text-gray-200 py-2 px-4 rounded-lg hover:bg-gray-300 dark:hover:bg-gray-600 transition-colors"
        >
          Close
        </button>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, watch, onMounted, onUnmounted } from 'vue'
import axios from 'axios'
import { useCan } from '@/composables/useCan'

const { can } = useCan()
import AppLayout from '@/layouts/AppLayout.vue'
import { formatCurrency } from '@/utils/currency'
import ModernIcon from '@/components/ModernIcon.vue'
import { registerHotkey } from '@/composables/useHotkeys'

const props = defineProps({
  activeRegisterSession: Object,
  hasOpenRegister: Boolean,
  editSale: Object,
  quotation: Object,
  walkInCustomer: Object,
})

// State
const customers = ref(props.walkInCustomer ? [props.walkInCustomer] : [])
const products = ref([])
const cart = ref([])
const selectedCustomer = ref((props.editSale || props.quotation) ? null : (props.walkInCustomer?.id ?? null))
const selectedCustomerInfo = ref(null)
const searchQuery = ref('')
const showSearchResults = ref(false)
const selectedCategory = ref('all')
const selectedProductForCart = ref(null)
const showCustomerForm = ref(false)

const editingIndex = ref(null)
const editingItem = ref(null)

// Forms
const cartItemForm = ref({
  qty: 1,
  rate: 0,
  discountPercent: 0,
  description: ''
})

const showCustomItemModal = ref(false)
const customItemForm = ref({
  name: '',
  description: '',
  width: 0,
  height: 0,
  rate: 0,
  qty: 1,
  discount: 0
})

const calculateCustomItemTotal = () => {
  const width = parseFloat(customItemForm.value.width) || 0
  const height = parseFloat(customItemForm.value.height) || 0
  const rate = parseFloat(customItemForm.value.rate) || 0
  const qty = parseFloat(customItemForm.value.qty) || 1
  const discount = parseFloat(customItemForm.value.discount) || 0

  let subtotal = 0
  
  // If both width and height are provided, multiply: Width * Height * Rate * Quantity
  if (width > 0 && height > 0) {
    subtotal = width * height * rate * qty
  } else {
    // Otherwise, standard calculation: Rate * Quantity
    subtotal = rate * qty
  }
  
  // Apply discount
  const total = subtotal - discount
  return total > 0 ? total : 0
}

const addCustomItemToCart = () => {
    if(!customItemForm.value.name || customItemForm.value.rate <= 0 || customItemForm.value.qty <= 0) {
        alert('Please enter valid item name, rate and quantity.')
        return
    }

    const width = parseFloat(customItemForm.value.width) || 0
    const height = parseFloat(customItemForm.value.height) || 0
    const rate = parseFloat(customItemForm.value.rate)
    const qty = parseFloat(customItemForm.value.qty)
    const discount = parseFloat(customItemForm.value.discount || 0)
    
    // Calculate subtotal based on dimensions
    let subtotal = 0
    if (width > 0 && height > 0) {
      subtotal = width * height * rate * qty
    } else {
      subtotal = rate * qty
    }
    
    const total = subtotal - discount

    cart.value.push({
        product_id: null,
        name: customItemForm.value.name,
        type: 'custom',
        rate: rate,
        qty: qty,
        discount: discount,
        discountPercent: subtotal > 0 ? ((discount / subtotal) * 100).toFixed(1) : 0,
        line_total: total,
        width: width > 0 ? width : null,
        height: height > 0 ? height : null,
        length: null,
        units_sqft: (width > 0 && height > 0) ? (width * height) : 0,
        length_unit: null,
        width_unit: null,
        description: customItemForm.value.description || null
    })

    showCustomItemModal.value = false
    customItemForm.value = { name: '', description: '', width: 0, height: 0, rate: 0, qty: 1, discount: 0 }
}

const panaflexForm = ref({
  width: '',
  length: '',
  qty: 1,
  rate: 0
})

const newCustomer = ref({ name: '', phone: '', address: '' })
const walkInName = ref('')
const systemDescription = ref('')
const invoiceDate = ref('')

// Payment State
const discountAmount = ref(0)
const paidAmount = ref(0)
const paymentMethod = ref('cash')

// Success Modal State
const showSuccessModal = ref(false)
const lastSaleResponse = ref(null)

// Customer Search State
const customerSearchQuery = ref((props.editSale || props.quotation) ? '' : (props.walkInCustomer?.name ?? ''))
const showCustomerDropdown = ref(false)

const mergeCustomer = (customer) => {
  if (!customer) return
  if (!customers.value.some(c => c.id === customer.id)) {
    customers.value = [customer, ...customers.value]
  }
}

const applyDefaultCustomer = (list = customers.value) => {
  if (props.editSale || props.quotation) return

  const walkIn = props.walkInCustomer || list.find(c => c.name === 'Walk-in Customer')
  if (walkIn) {
    mergeCustomer(walkIn)
    selectedCustomer.value = walkIn.id
    customerSearchQuery.value = walkIn.name
    return
  }

  if (!selectedCustomer.value && list.length > 0) {
    selectedCustomer.value = list[0].id
    customerSearchQuery.value = list[0].name
    updateCustomerInfo()
  }
}

// Computed
const filteredCustomers = computed(() => customers.value)

const isWalkInCustomer = computed(() => {
  if (!selectedCustomer.value) return false
  if (props.walkInCustomer && props.walkInCustomer.id === selectedCustomer.value) return true
  const customer = customers.value.find(c => c.id === selectedCustomer.value)
  return customer && customer.name === 'Walk-in Customer'
})

const billTotal = computed(() => {
  const subtotal = cart.value.reduce((sum, item) => sum + item.line_total, 0)
  return subtotal - discountAmount.value
})

const calculatedRemainingStock = computed(() => {
  if (!selectedProductForCart.value) return 0
  const current = parseFloat(selectedProductForCart.value.current_stock) || 0
  let deduction = 0
  
  if (selectedProductForCart.value.type === 'panaflex_roll') {
     deduction = panaflexCalculation.value?.area_sqft || 0
  } else {
     deduction = cartItemForm.value.qty || 0
  }
  
  return (current - deduction).toFixed(2)
})

const calculatedItemTotal = computed(() => {
  const rate = parseFloat(cartItemForm.value.rate) || 0
  const qty = parseFloat(cartItemForm.value.qty) || 0
  
  if (selectedProductForCart.value?.type === 'panaflex_roll') {
    const area = panaflexCalculation.value?.area_sqft || 0
    return rate * area * qty
  }
  
  return rate * qty
})

const panaflexCalculation = ref(null)

// Methods
const selectCustomer = (customer) => {
  selectedCustomer.value = customer.id
  customerSearchQuery.value = customer.name
  showCustomerDropdown.value = false
  updateCustomerInfo()
}

const searchProducts = async () => {
  if (searchQuery.value.length < 2) {
    showSearchResults.value = false
    return
  }
  try {
    const response = await axios.get('/api/products/search', { params: { q: searchQuery.value } })
    products.value = response.data
    showSearchResults.value = true
  } catch (e) {
    console.error(e)
  }
}

const selectProductForEdit = (product) => {
  selectedProductForCart.value = product
  cartItemForm.value.rate = product.sale_rate
  cartItemForm.value.qty = 1
  cartItemForm.value.discountPercent = 0
  cartItemForm.value.description = ''
  showSearchResults.value = false
  searchQuery.value = product.name

  if (product.type === 'panaflex_roll') {
    panaflexForm.value.rate = product.sale_rate
    panaflexForm.value.qty = 1
    // Initialize width/length if needed, or clear them
    panaflexForm.value.width = ''
    panaflexForm.value.length = ''
  }
}

const addItemToCart = () => {
  if (!selectedProductForCart.value) return

  const product = selectedProductForCart.value
  const form = cartItemForm.value
  
  // Stock Validation
  const currentStock = parseFloat(product.current_stock) || 0
  let requiredQty = 0

  if (product.type === 'panaflex_roll') {
    const area = panaflexCalculation.value?.area_sqft || 0
    requiredQty = area * form.qty
  } else {
    requiredQty = parseFloat(form.qty) || 0
  }

  if (requiredQty > currentStock) {
    alert(`Insufficient Stock!\nAvailable: ${currentStock}\nRequired: ${requiredQty}`)
    return
  }

  // Calculate line total
  let gross = 0
  if (product.type === 'panaflex_roll') {
    const area = panaflexCalculation.value?.area_sqft || 0
    gross = form.rate * area * form.qty
  } else {
    gross = form.rate * form.qty
  }

  const discount = (gross * form.discountPercent) / 100
  const total = gross - discount

  cart.value.push({
    product_id: product.id,
    name: product.name,
    description: form.description || null,
    type: product.type,
    rate: form.rate,
    qty: form.qty,
    discountPercent: form.discountPercent,
    discount: discount,
    line_total: total,
    // Panaflex specific
    ...(product.type === 'panaflex_roll' ? {
      width: panaflexForm.value.width,
      length: panaflexForm.value.length,
      units_sqft: panaflexCalculation.value?.area_sqft || 0,
      length_unit: 'ft',
      width_unit: 'ft'
    } : {})
  })

  // Reset Form Fields BUT KEEP PRODUCT SELECTED AND RATE PRESERVED
  // We keep the rate the user just used, so they don't have to re-type it for the next item of the same product.
  cartItemForm.value = { 
    qty: 1, 
    rate: form.rate, 
    discountPercent: 0, 
    description: '' 
  }
  
  // Only reset dimensions if it's a panaflex
  if (product.type === 'panaflex_roll') {
    panaflexForm.value.width = ''
    panaflexForm.value.length = ''
    panaflexCalculation.value = null
    // Sync the rate for panaflex form too, just in case
    panaflexForm.value.rate = form.rate;
  }
  
  // Play Sound (Optional - can add later)
}

const clearSelectedProduct = () => {
  selectedProductForCart.value = null
  searchQuery.value = ''
  cartItemForm.value = { qty: 1, rate: 0, discountPercent: 0, description: '' }
  panaflexForm.value = { width: '', length: '', qty: 1, rate: 0 }
  panaflexCalculation.value = null
  
  // Focus back on search input (next tick)
  setTimeout(() => {
    const searchInput = document.querySelector('input[placeholder="Type product name or scan barcode..."]')
    if (searchInput) searchInput.focus()
  }, 100)
}

const removeCartItem = (index) => {
  cart.value.splice(index, 1)
  if (editingIndex.value === index) {
    cancelEditCartItem()
  }
}

const startEditCartItem = (index, item) => {
  editingIndex.value = index
  editingItem.value = JSON.parse(JSON.stringify(item))
}

const cancelEditCartItem = () => {
  editingIndex.value = null
  editingItem.value = null
}

const saveCartItem = (index) => {
  if (!editingItem.value) return
  
  const item = editingItem.value
  let gross = 0
  let discount = 0
  
  if (item.type === 'panaflex_roll') {
    const rate = parseFloat(item.rate) || 0
    const qty = parseFloat(item.qty) || 0
    const area = parseFloat(item.units_sqft) || 0
    gross = rate * area * qty
    const discountPercent = parseFloat(item.discountPercent) || 0
    discount = (gross * discountPercent) / 100
    item.discount = discount
    item.line_total = parseFloat((gross - discount).toFixed(2))
  } else if (item.type === 'simple') {
    const rate = parseFloat(item.rate) || 0
    const qty = parseFloat(item.qty) || 0
    gross = rate * qty
    const discountPercent = parseFloat(item.discountPercent) || 0
    discount = (gross * discountPercent) / 100
    item.discount = discount
    item.line_total = parseFloat((gross - discount).toFixed(2))
  } else if (item.type === 'custom') {
    const rate = parseFloat(item.rate) || 0
    const qty = parseFloat(item.qty) || 0
    const width = parseFloat(item.width) || 0
    const height = parseFloat(item.height) || 0
    if (width > 0 && height > 0) {
      gross = width * height * rate * qty
    } else {
      gross = rate * qty
    }
    discount = parseFloat(item.discount) || 0
    item.discountPercent = gross > 0 ? parseFloat(((discount / gross) * 100).toFixed(1)) : 0
    item.line_total = parseFloat((gross - discount).toFixed(2))
  }
  
  // Stock Validation
  if (item.product_id) {
    const product = products.value.find(p => p.id === item.product_id)
    if (product) {
      const currentStock = parseFloat(product.current_stock) || 0
      let requiredQty = 0
      if (item.type === 'panaflex_roll') {
        requiredQty = (item.units_sqft || 0) * (item.qty || 1)
      } else {
        requiredQty = parseFloat(item.qty) || 0
      }
      if (requiredQty > currentStock) {
        alert(`Insufficient Stock!\nAvailable: ${currentStock}\nRequired: ${requiredQty}`)
        return
      }
    }
  }

  cart.value[index] = item
  cancelEditCartItem()
}

const calculatedEditingItemTotal = computed(() => {
  if (!editingItem.value) return 0
  const item = editingItem.value
  let gross = 0
  
  if (item.type === 'panaflex_roll') {
    const rate = parseFloat(item.rate) || 0
    const qty = parseFloat(item.qty) || 0
    const area = parseFloat(item.units_sqft) || 0
    gross = rate * area * qty
    const discountPercent = parseFloat(item.discountPercent) || 0
    return gross - (gross * discountPercent) / 100
  } else if (item.type === 'simple') {
    const rate = parseFloat(item.rate) || 0
    const qty = parseFloat(item.qty) || 0
    gross = rate * qty
    const discountPercent = parseFloat(item.discountPercent) || 0
    return gross - (gross * discountPercent) / 100
  } else if (item.type === 'custom') {
    const rate = parseFloat(item.rate) || 0
    const qty = parseFloat(item.qty) || 0
    const width = parseFloat(item.width) || 0
    const height = parseFloat(item.height) || 0
    if (width > 0 && height > 0) {
      gross = width * height * rate * qty
    } else {
      gross = rate * qty
    }
    const discount = parseFloat(item.discount) || 0
    return gross - discount
  }
  return 0
})

const updateCustomerInfo = async () => {
  if (!selectedCustomer.value) {
    selectedCustomerInfo.value = null
    return
  }
  try {
    const response = await axios.get(`/api/customers/${selectedCustomer.value}/pos-info`)
    selectedCustomerInfo.value = response.data
  } catch (e) {
    console.error(e)
  }
}

const loadCustomers = async (query = '', isInitialLoad = false) => {
  try {
    const response = await axios.get('/api/customers/search', { params: { q: query } })
    customers.value = response.data

    if (props.walkInCustomer && !customers.value.some(c => c.id === props.walkInCustomer.id)) {
      const q = (query || '').toLowerCase()
      if (!q || props.walkInCustomer.name.toLowerCase().includes(q)) {
        mergeCustomer(props.walkInCustomer)
      }
    }

    if (isInitialLoad && !props.editSale && !props.quotation) {
      applyDefaultCustomer(customers.value)
    }
  } catch (e) {
    console.error('Failed to load customers', e)
  }
}

let searchTimeout = null
watch(customerSearchQuery, (newQuery) => {
  // Avoid searching if the query matches the selected customer's name (prevent loop on selection)
  const selected = customers.value.find(c => c.id === selectedCustomer.value)
  if (selected && selected.name === newQuery) return

  if (searchTimeout) clearTimeout(searchTimeout)
  searchTimeout = setTimeout(() => {
    loadCustomers(newQuery)
  }, 300)
})

// Success Modal Methods
const closeSuccessModal = () => {
  showSuccessModal.value = false
  lastSaleResponse.value = null
  
  // Clear cart and reset form after closing modal
  cart.value = []
  paidAmount.value = 0
  discountAmount.value = 0
  systemDescription.value = ''
  
  applyDefaultCustomer()
  walkInName.value = ''
  selectedCustomerInfo.value = null
}

const previewA4Invoice = () => {
  if (lastSaleResponse.value?.preview_urls?.a4) {
    window.open(lastSaleResponse.value.preview_urls.a4, '_blank')
  }
}

const printA4Invoice = () => {
  if (lastSaleResponse.value?.printable_urls?.a4) {
    window.open(lastSaleResponse.value.printable_urls.a4, '_blank')
  }
}

const preview80mmReceipt = () => {
  if (lastSaleResponse.value?.preview_urls?.['80mm']) {
    window.open(lastSaleResponse.value.preview_urls['80mm'], '_blank')
  }
}

const print80mmReceipt = () => {
  if (lastSaleResponse.value?.printable_urls?.['80mm']) {
    window.open(lastSaleResponse.value.printable_urls['80mm'], '_blank')
  }
}

const processPayment = async () => {
  if (cart.value.length === 0) return alert('Cart is empty')
  if (props.quotation?.status === 'converted') {
    return alert('This quotation is already converted to a sale.')
  }
  
  try {
    let response;
    const payload = {
      items: cart.value,
      discount_total: discountAmount.value,
      payment_type: paymentMethod.value,
      customer_id: selectedCustomer.value === 'walk-in' ? null : selectedCustomer.value,
      custom_customer_name: isWalkInCustomer.value ? walkInName.value : null,
      advance_used: 0, // Simplified for now
      paid_amount: paidAmount.value, // Send the actual amount user entered
      system_description: systemDescription.value,
      invoice_date: invoiceDate.value || null,
      quotation_id: props.quotation?.id || null,
    };

    if (props.editSale) {
        response = await axios.put(route('pos.update', props.editSale.id), payload);
    } else {
        response = await axios.post('/api/pos/checkout', payload);
    }
    
    if (response.data.success) {
      lastSaleResponse.value = response.data
      showSuccessModal.value = true
    }
  } catch (e) {
    alert('Payment Failed: ' + (e.response?.data?.message || e.message))
  }
}

// Watchers for Panaflex Calculation
watch([() => panaflexForm.value.width, () => panaflexForm.value.length], async () => {
  if (selectedProductForCart.value?.type === 'panaflex_roll' && panaflexForm.value.width && panaflexForm.value.length) {
     try {
        const response = await axios.post('/api/pos/calc', {
          product_id: selectedProductForCart.value.id,
          type: 'panaflex_roll',
          length: panaflexForm.value.length,
          length_unit: 'ft',
          width: panaflexForm.value.width,
          width_unit: 'ft',
          qty: panaflexForm.value.qty,
          rate: panaflexForm.value.rate
        })
        panaflexCalculation.value = {
          area_sqft: response.data.units_sqft,
          line_total: response.data.units_sqft * panaflexForm.value.rate
        }
        // Update the main form rate/qty to reflect area
        cartItemForm.value.qty = 1 // Treat as 1 item with calculated price? Or update rate?
        // Actually for panaflex, the "qty" in cart table usually refers to pieces, but price is by area.
        // Let's keep it simple:
        // cartItemForm.value.rate = response.data.units_sqft * panaflexForm.value.rate
     } catch (e) {
       console.error(e)
     }
  }
})

// Watch payment method to reset paid amount if credit
watch(paymentMethod, (newMethod) => {
  if (newMethod === 'credit') {
    paidAmount.value = 0
  }
})

const mapDocumentItems = (sourceItems = []) => sourceItems.map((item) => {
  const rate = parseFloat(item.rate) || 0
  const qty = parseFloat(item.quantity) || 0
  const type = item.product ? item.product.type : 'custom'
  const discount = parseFloat(item.discount || 0)
  let gross = 0
  if (type === 'panaflex_roll') {
    const unitsSqFt = parseFloat(item.units_sqft) || 0
    gross = rate * unitsSqFt * qty
  } else {
    gross = rate * qty
  }
  const discountPercent = gross > 0 ? Math.round((discount / gross) * 100) : 0
  return {
    product_id: item.product_id,
    name: item.product ? item.product.name : (item.description || 'Custom Item'),
    description: item.description,
    type,
    rate,
    qty,
    discountPercent,
    discount,
    line_total: parseFloat(item.line_total),
    width: item.width_input,
    length: item.length_input,
    units_sqft: item.units_sqft,
    length_unit: item.length_unit || 'ft',
    width_unit: item.width_unit || 'ft',
  }
})

const hydrateParty = (doc) => {
  if (doc.customer_id) {
    selectedCustomer.value = doc.customer_id
    if (doc.customer) {
      customerSearchQuery.value = doc.customer.name
    }
    updateCustomerInfo()
    return
  }
  const walkIn = customers.value.find(c => c.name === 'Walk-in Customer') || props.walkInCustomer
  if (walkIn) {
    mergeCustomer(walkIn)
    selectedCustomer.value = walkIn.id
    customerSearchQuery.value = walkIn.name
  }
  walkInName.value = doc.custom_customer_name || doc.customer_name || ''
}

const initializeQuotationMode = () => {
  const quote = props.quotation
  if (!quote) return
  hydrateParty(quote)
  cart.value = mapDocumentItems(quote.items || quote.quotation_items || [])
  discountAmount.value = parseFloat(quote.discount_total || 0)
  systemDescription.value = quote.system_description || ''
  if (quote.quoted_at) {
    invoiceDate.value = quote.quoted_at.toString().split('T')[0]
  }
}

const initializeEditMode = () => {
  const sale = props.editSale
  
  hydrateParty(sale)
  cart.value = mapDocumentItems(sale.sale_items || sale.saleItems || [])
  
  // Set Financials
  discountAmount.value = parseFloat(sale.discount_total)
  paidAmount.value = sale.payments.reduce((sum, p) => sum + parseFloat(p.amount), 0)
  systemDescription.value = sale.system_description || ''
  
  if (sale.invoice_date) {
      // Ensure date format is YYYY-MM-DD for input type="date"
      invoiceDate.value = sale.invoice_date.toString().split('T')[0]
  }

  // Payment Method
  if (sale.payment_type) {
      paymentMethod.value = sale.payment_type
  } else if (sale.payments && sale.payments.length > 0) {
      paymentMethod.value = sale.payments[0].payment_method
  } else {
      paymentMethod.value = 'credit'
  }
}

onMounted(async () => {
  await loadCustomers('', true)
  // Load initial products for catalog
  searchProducts() 
  
  if (props.editSale) {
    initializeEditMode()
  } else if (props.quotation) {
    initializeQuotationMode()
  } else {
    const cid = Number(new URLSearchParams(window.location.search).get('customer_id') || 0)
    if (cid) {
      try {
        const { data } = await axios.get(`/api/customers/${cid}/pos-info`)
        if (data?.id) {
          mergeCustomer(data)
          selectCustomer(data)
        }
      } catch (e) {
        console.error(e)
      }
    }
  }

  const stopHotkeys = [
    registerHotkey('sale.pay_cash', () => { paymentMethod.value = 'cash' }),
    registerHotkey('sale.pay_credit', () => { paymentMethod.value = 'credit' }),
    registerHotkey('sale.pay_bank', () => { paymentMethod.value = 'bank' }),
  ]
  onUnmounted(() => stopHotkeys.forEach((stop) => stop()))
})

const resetCustomerForm = () => {
  newCustomer.value = {
    name: '',
    phone: '',
    address: ''
  }
}

const saveNewCustomer = async () => {
  if (!newCustomer.value.name) {
    alert('Please fill in required fields (Name is mandatory)')
    return
  }

  try {
    const response = await axios.post('/api/customers', {
      name: newCustomer.value.name,
      phone: newCustomer.value.phone,
      address: newCustomer.value.address
    })

    if (response.data.success) {
      customers.value.push(response.data.data)
      selectedCustomer.value = response.data.data.id
      customerSearchQuery.value = response.data.data.name
      showCustomerForm.value = false
      resetCustomerForm()
      alert('Customer added successfully!')
    }
  } catch (error) {
    console.error('Failed to save customer:', error)
    alert(error.response?.data?.message || 'Failed to save customer')
  }
}

</script>
