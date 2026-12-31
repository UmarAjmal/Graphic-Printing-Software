import { router, usePage } from '@inertiajs/vue3'

const handlers = new Map()

export function registerHotkey(id, fn) {
  handlers.set(id, fn)
  return () => {
    if (handlers.get(id) === fn) {
      handlers.delete(id)
    }
  }
}

export function chordFromEvent(event) {
  const parts = []
  if (event.ctrlKey || event.metaKey) parts.push('Ctrl')
  if (event.altKey) parts.push('Alt')
  if (event.shiftKey) parts.push('Shift')

  let key = event.key
  if (key === ' ') key = 'Space'
  if (key === 'Esc') key = 'Escape'
  if (key.length === 1) key = key.toUpperCase()
  if (key.startsWith('Arrow') || key.startsWith('F') || ['Escape', 'Enter', 'Insert', 'Delete', 'Tab', 'Home', 'End', 'Backspace', 'Space'].includes(key)) {
    // keep
  } else if (key === '/') {
    key = '/'
  }

  if (['Control', 'Shift', 'Alt', 'Meta'].includes(event.key)) {
    return parts.join('+')
  }

  parts.push(key)
  return parts.join('+')
}

export function isTypingTarget(el) {
  if (!el || !(el instanceof Element)) return false
  const tag = el.tagName
  if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT') return true
  if (el.isContentEditable) return true
  return Boolean(el.closest('[contenteditable="true"]'))
}

export function catalog() {
  return usePage().props.keyboard?.actions || []
}

export function actionByChord(chord) {
  return usePage().props.keyboard?.by_chord?.[chord] || null
}

export function chordFor(id) {
  const row = catalog().find((item) => item.id === id)
  return row?.chord || ''
}

export function runAction(id) {
  const custom = handlers.get(id)
  if (typeof custom === 'function') {
    custom()
    return true
  }

  const clickEl = document.querySelector(`[data-kbd-action="${id}"]`)
  if (clickEl && !clickEl.disabled) {
    clickEl.click()
    return true
  }

  const focusEl = document.querySelector(`[data-kbd="${id}"]`)
  if (focusEl) {
    focusEl.focus()
    if (typeof focusEl.select === 'function') {
      try { focusEl.select() } catch (_) {}
    }
    return true
  }

  return runBuiltin(id)
}

function runBuiltin(id) {
  if (id === 'global.search') {
    const input = document.querySelector(
      '[data-kbd="global.search"], input[type="search"], input[placeholder*="Search" i], input[placeholder*="search" i]'
    )
    if (input) {
      input.focus()
      if (typeof input.select === 'function') input.select()
      return true
    }
    return false
  }

  if (id === 'global.save') {
    const submit = document.querySelector('[data-kbd-action="global.save"], [data-kbd-action="purchase.save"], form button[type="submit"]')
    if (submit && !submit.disabled) {
      submit.click()
      return true
    }
    const form = document.querySelector('.app-shell-desktop__stage-scroll form, .app-layout-mobile__main form')
    if (form) {
      form.requestSubmit?.()
      return true
    }
    return false
  }

  if (id === 'global.create') {
    const named = document.querySelector('[data-kbd-action="global.create"]')
    if (named) {
      named.click()
      return true
    }
    const createLink = document.querySelector('a[href*="/create"]')
    if (createLink) {
      createLink.click()
      return true
    }
    return false
  }

  if (id === 'global.print') {
    window.print()
    return true
  }

  if (id === 'list.next_row') return moveRow(1)
  if (id === 'list.prev_row') return moveRow(-1)
  if (id === 'list.open_row') return openRow()

  return false
}

function tableRows() {
  const root = document.querySelector('.app-shell-desktop__stage-scroll') || document.querySelector('.app-layout-mobile__main')
  if (!root) return []
  return [...root.querySelectorAll('table tbody tr')].filter((row) => row.querySelector('td') && !row.querySelector('td[colspan]'))
}

function moveRow(delta) {
  const rows = tableRows()
  if (!rows.length) return false
  const current = rows.findIndex((row) => row.classList.contains('is-kbd-row'))
  const next = current < 0 ? (delta > 0 ? 0 : rows.length - 1) : Math.min(rows.length - 1, Math.max(0, current + delta))
  rows.forEach((row) => row.classList.remove('is-kbd-row'))
  rows[next].classList.add('is-kbd-row')
  rows[next].scrollIntoView({ block: 'nearest' })
  return true
}

function openRow() {
  const row = document.querySelector('tr.is-kbd-row')
  if (!row) return false
  const link = row.querySelector('a[href]')
  if (link) {
    const href = link.getAttribute('href')
    if (href && href.startsWith('/') && !href.startsWith('//')) {
      router.visit(href)
      return true
    }
    link.click()
    return true
  }
  const button = row.querySelector('button')
  if (button) {
    button.click()
    return true
  }
  return false
}

export function closeTopOverlay() {
  const help = document.querySelector('[data-kbd-overlay="help"]')
  const palette = document.querySelector('[data-kbd-overlay="palette"]')
  if (help || palette) return 'overlay'

  const closeBtn = document.querySelector('[data-kbd-action="global.close"]')
  if (closeBtn) {
    closeBtn.click()
    return 'button'
  }

  const dialog = document.querySelector('[role="dialog"] button, .fixed.inset-0 button')
  if (dialog) {
    const labeled = [...document.querySelectorAll('.fixed.inset-0 button')].find((btn) =>
      /close|cancel|×|x/i.test((btn.getAttribute('aria-label') || '') + (btn.textContent || ''))
    )
    if (labeled) {
      labeled.click()
      return 'modal'
    }
  }
  return null
}
