<?php

/**
 * ISO / WCAG-aligned keyboard catalog.
 *
 * Rules:
 * - Every action has a unique chord. The same key cannot be assigned to two actions (any page).
 * - Shared verbs (search, save, new) are one action whose handler is the current page.
 * - Browser / OS chords stay reserved (Tab, clipboard, refresh, new tab, DevTools).
 * - Letter chords without a modifier never fire while typing in an input (barcode-safe).
 * - F-keys and Ctrl/Alt chords work in inputs (retail POS convention).
 */
return [
    'reserved' => [
        'Tab',
        'Shift+Tab',
        'Ctrl+C',
        'Ctrl+V',
        'Ctrl+X',
        'Ctrl+A',
        'Ctrl+Z',
        'Ctrl+Y',
        'Ctrl+R',
        'Ctrl+W',
        'Ctrl+T',
        'Ctrl+N',
        'Ctrl+Shift+T',
        'Alt+F4',
        'F5',
        'F11',
        'F12',
        'Meta',
    ],

    'actions' => [
        // ---- Global (one action, current page supplies the target) ----
        [
            'id' => 'global.help',
            'page' => 'Global',
            'label' => 'Open shortcut help',
            'default' => 'F1',
            'allow_in_input' => true,
        ],
        [
            'id' => 'global.palette',
            'page' => 'Global',
            'label' => 'Command palette — jump to any page',
            'default' => 'Ctrl+K',
            'allow_in_input' => true,
        ],
        [
            'id' => 'global.close',
            'page' => 'Global',
            'label' => 'Close dialog / overlay',
            'default' => 'Escape',
            'allow_in_input' => true,
        ],
        [
            'id' => 'global.search',
            'page' => 'Global',
            'label' => 'Focus search on this page',
            'default' => '/',
            'allow_in_input' => false,
        ],
        [
            'id' => 'global.save',
            'page' => 'Global',
            'label' => 'Save current form',
            'default' => 'Ctrl+S',
            'allow_in_input' => true,
        ],
        [
            'id' => 'global.create',
            'page' => 'Global',
            'label' => 'Create new record on this page',
            'default' => 'Ctrl+Shift+N',
            'allow_in_input' => true,
        ],
        [
            'id' => 'global.print',
            'page' => 'Global',
            'label' => 'Print',
            'default' => 'Ctrl+P',
            'allow_in_input' => true,
        ],
        [
            'id' => 'list.next_row',
            'page' => 'Lists',
            'label' => 'Next table row',
            'default' => 'ArrowDown',
            'allow_in_input' => false,
        ],
        [
            'id' => 'list.prev_row',
            'page' => 'Lists',
            'label' => 'Previous table row',
            'default' => 'ArrowUp',
            'allow_in_input' => false,
        ],
        [
            'id' => 'list.open_row',
            'page' => 'Lists',
            'label' => 'Open highlighted row',
            'default' => 'Ctrl+Enter',
            'allow_in_input' => false,
        ],

        // ---- Add Sale (retail POS F-key set; none reused on Purchase) ----
        [
            'id' => 'sale.focus_product',
            'page' => 'Add Sale',
            'label' => 'Focus product / barcode',
            'default' => 'F2',
            'allow_in_input' => true,
        ],
        [
            'id' => 'sale.focus_customer',
            'page' => 'Add Sale',
            'label' => 'Focus customer',
            'default' => 'F3',
            'allow_in_input' => true,
        ],
        [
            'id' => 'sale.focus_qty',
            'page' => 'Add Sale',
            'label' => 'Focus quantity',
            'default' => 'F4',
            'allow_in_input' => true,
        ],
        [
            'id' => 'sale.add_to_cart',
            'page' => 'Add Sale',
            'label' => 'Add line to cart',
            'default' => 'F6',
            'allow_in_input' => true,
        ],
        [
            'id' => 'sale.pay',
            'page' => 'Add Sale',
            'label' => 'Pay and print',
            'default' => 'F8',
            'allow_in_input' => true,
        ],
        [
            'id' => 'sale.focus_discount',
            'page' => 'Add Sale',
            'label' => 'Focus bill discount',
            'default' => 'F9',
            'allow_in_input' => true,
        ],
        [
            'id' => 'sale.focus_received',
            'page' => 'Add Sale',
            'label' => 'Focus amount received',
            'default' => 'F10',
            'allow_in_input' => true,
        ],
        [
            'id' => 'sale.custom_item',
            'page' => 'Add Sale',
            'label' => 'Add custom item',
            'default' => 'Insert',
            'allow_in_input' => true,
        ],
        [
            'id' => 'sale.pay_cash',
            'page' => 'Add Sale',
            'label' => 'Payment method: cash',
            'default' => 'Ctrl+Alt+1',
            'allow_in_input' => true,
        ],
        [
            'id' => 'sale.pay_credit',
            'page' => 'Add Sale',
            'label' => 'Payment method: credit',
            'default' => 'Ctrl+Alt+2',
            'allow_in_input' => true,
        ],
        [
            'id' => 'sale.pay_bank',
            'page' => 'Add Sale',
            'label' => 'Payment method: bank',
            'default' => 'Ctrl+Alt+3',
            'allow_in_input' => true,
        ],

        // ---- Purchase (different F-keys than Sale) ----
        [
            'id' => 'purchase.focus_supplier',
            'page' => 'Purchase',
            'label' => 'Focus supplier',
            'default' => 'Alt+5',
            'allow_in_input' => true,
        ],
        [
            'id' => 'purchase.open_products',
            'page' => 'Purchase',
            'label' => 'Open add-product list',
            'default' => 'F7',
            'allow_in_input' => true,
        ],
        [
            'id' => 'purchase.focus_notes',
            'page' => 'Purchase',
            'label' => 'Focus notes',
            'default' => 'Alt+N',
            'allow_in_input' => true,
        ],
        [
            'id' => 'purchase.save',
            'page' => 'Purchase',
            'label' => 'Save purchase order',
            'default' => 'Ctrl+Shift+Enter',
            'allow_in_input' => true,
        ],
        [
            'id' => 'purchase.draft',
            'page' => 'Purchase',
            'label' => 'Save purchase as draft',
            'default' => 'Ctrl+Shift+D',
            'allow_in_input' => true,
        ],
    ],
];
