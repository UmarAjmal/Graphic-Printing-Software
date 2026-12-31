<template>
  <div class="keyboard-host print:hidden">
    <button
      type="button"
      class="keyboard-host__hint"
      title="Keyboard shortcuts"
      aria-keyshortcuts="F1"
      @click="helpOpen = true"
    >
      <kbd>F1</kbd>
      <span>Keys</span>
    </button>

    <div
      v-if="helpOpen"
      data-kbd-overlay="help"
      class="kbd-overlay"
      role="dialog"
      aria-modal="true"
      aria-label="Keyboard shortcuts"
      @click.self="helpOpen = false"
    >
      <div class="kbd-panel">
        <div class="kbd-panel__head">
          <div>
            <h2>Keyboard shortcuts</h2>
            <p>Each key is unique across the app. Customise them in Settings → Keyboard.</p>
          </div>
          <button type="button" class="kbd-panel__x" aria-label="Close" @click="helpOpen = false">Esc</button>
        </div>
        <div class="kbd-panel__grid">
          <section v-for="group in groupedHelp" :key="group.page">
            <h3>{{ group.page }}</h3>
            <ul>
              <li v-for="item in group.items" :key="item.id">
                <span>{{ item.label }}</span>
                <kbd>{{ item.chord }}</kbd>
              </li>
            </ul>
          </section>
        </div>
      </div>
    </div>

    <div
      v-if="paletteOpen"
      data-kbd-overlay="palette"
      class="kbd-overlay"
      role="dialog"
      aria-modal="true"
      aria-label="Command palette"
      @click.self="paletteOpen = false"
    >
      <div class="kbd-palette">
        <input
          ref="paletteInput"
          v-model="paletteQuery"
          type="search"
          placeholder="Go to page…"
          aria-label="Jump to page"
          @keydown.down.prevent="paletteIndex = Math.min(filteredPages.length - 1, paletteIndex + 1)"
          @keydown.up.prevent="paletteIndex = Math.max(0, paletteIndex - 1)"
          @keydown.enter.prevent="visitPalette(filteredPages[paletteIndex])"
        />
        <ul>
          <li
            v-for="(page, index) in filteredPages"
            :key="page.route"
            :class="{ 'is-active': index === paletteIndex }"
            @mousedown.prevent="visitPalette(page)"
          >
            {{ page.name }}
          </li>
          <li v-if="!filteredPages.length" class="is-empty">No matching page</li>
        </ul>
      </div>
    </div>
  </div>
</template>

<script>
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue'
import { router, usePage } from '@inertiajs/vue3'
import { actionByChord, catalog, chordFromEvent, closeTopOverlay, isTypingTarget, runAction } from '../composables/useHotkeys'

export default {
  name: 'KeyboardHost',
  props: {
    navigation: { type: Array, default: () => [] },
  },
  setup(props) {
    const helpOpen = ref(false)
    const paletteOpen = ref(false)
    const paletteQuery = ref('')
    const paletteIndex = ref(0)
    const paletteInput = ref(null)
    const page = usePage()

    const groupedHelp = computed(() => {
      const groups = {}
      for (const item of catalog()) {
        groups[item.page] = groups[item.page] || []
        groups[item.page].push(item)
      }
      return Object.entries(groups).map(([pageName, items]) => ({ page: pageName, items }))
    })

    const flatPages = computed(() => {
      const out = []
      const walk = (items) => {
        for (const item of items || []) {
          if (item.route) out.push({ name: item.name, route: item.route })
          if (item.children) walk(item.children)
        }
      }
      walk(props.navigation)
      out.push({ name: 'Keyboard settings', route: 'settings.keyboard' })
      return out
    })

    const filteredPages = computed(() => {
      const q = paletteQuery.value.trim().toLowerCase()
      if (!q) return flatPages.value.slice(0, 12)
      return flatPages.value.filter((item) => item.name.toLowerCase().includes(q)).slice(0, 12)
    })

    watch(filteredPages, () => { paletteIndex.value = 0 })
    watch(paletteOpen, async (open) => {
      if (open) {
        paletteQuery.value = ''
        await nextTick()
        paletteInput.value?.focus()
      }
    })

    const visitPalette = (item) => {
      if (!item?.route) return
      paletteOpen.value = false
      try {
        router.visit(route(item.route))
      } catch (_) {}
    }

    const actionMeta = (id) => catalog().find((item) => item.id === id)

    const onKeydown = (event) => {
      if (event.isComposing) return
      if (document.querySelector('.keyboard-settings .is-recording')) return
      const chord = chordFromEvent(event)
      if (!chord) return

      const id = actionByChord(chord)
      if (!id) return

      const meta = actionMeta(id)
      const typing = isTypingTarget(event.target)

      if (id === 'global.help') {
        event.preventDefault()
        helpOpen.value = !helpOpen.value
        paletteOpen.value = false
        return
      }

      if (id === 'global.palette') {
        event.preventDefault()
        paletteOpen.value = !paletteOpen.value
        helpOpen.value = false
        return
      }

      if (id === 'global.close') {
        if (helpOpen.value || paletteOpen.value) {
          event.preventDefault()
          helpOpen.value = false
          paletteOpen.value = false
          return
        }
        const closed = closeTopOverlay()
        if (closed) event.preventDefault()
        return
      }

      if (helpOpen.value || paletteOpen.value) return

      if (typing && meta && meta.allow_in_input === false) return

      const ran = runAction(id)
      if (ran) event.preventDefault()
    }

    onMounted(() => document.addEventListener('keydown', onKeydown, true))
    onUnmounted(() => document.removeEventListener('keydown', onKeydown, true))

    watch(() => page.url, () => {
      helpOpen.value = false
      paletteOpen.value = false
    })

    return {
      helpOpen,
      paletteOpen,
      paletteQuery,
      paletteIndex,
      paletteInput,
      groupedHelp,
      filteredPages,
      visitPalette,
    }
  },
}
</script>
