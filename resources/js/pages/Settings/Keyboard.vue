<template>
  <div class="theme-page keyboard-settings">
    <PageHeader
      title="Keyboard shortcuts"
      subtitle="ISO-style unique keys. The same chord cannot be used on two actions or pages."
    >
      <template #actions>
        <button type="button" class="ghost-btn" :disabled="!canWrite" @click="resetDefaults">Restore defaults</button>
        <button type="button" class="primary-soft-btn" :disabled="!canWrite || saving" @click="save">Save</button>
      </template>
    </PageHeader>

    <p v-if="error" class="keyboard-settings__error">{{ error }}</p>
    <p v-if="flashSuccess" class="keyboard-settings__ok">{{ flashSuccess }}</p>

    <section v-for="group in grouped" :key="group.page" class="keyboard-settings__group">
      <h2>{{ group.page }}</h2>
      <table>
        <thead>
          <tr>
            <th>Action</th>
            <th>Shortcut</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="item in group.items" :key="item.id">
            <td>
              <div class="keyboard-settings__label">{{ item.label }}</div>
              <div class="keyboard-settings__id">{{ item.id }}</div>
            </td>
            <td>
              <kbd>{{ item.chord }}</kbd>
              <span v-if="item.is_custom" class="keyboard-settings__custom">custom</span>
            </td>
            <td class="text-right">
              <button
                type="button"
                class="ghost-btn"
                :disabled="!canWrite"
                :class="{ 'is-recording': recording === item.id }"
                @click="startRecord(item)"
              >
                {{ recording === item.id ? 'Press keys…' : 'Change' }}
              </button>
            </td>
          </tr>
        </tbody>
      </table>
    </section>
  </div>
</template>

<script setup>
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import { router, usePage } from '@inertiajs/vue3'
import { useCan } from '@/composables/useCan'
import PageHeader from '@/components/PageHeader.vue'
import { chordFromEvent } from '@/composables/useHotkeys'

const props = defineProps({
  actions: { type: Array, default: () => [] },
  reserved: { type: Array, default: () => [] },
})

const { can } = useCan()
const canWrite = computed(() => can('settings.write'))
const page = usePage()
const local = ref(props.actions.map((item) => ({ ...item })))
const recording = ref(null)
const error = ref('')
const saving = ref(false)

watch(() => props.actions, (rows) => {
  local.value = rows.map((item) => ({ ...item }))
})

const flashSuccess = computed(() => page.props.flash?.success || '')

const grouped = computed(() => {
  const groups = {}
  for (const item of local.value) {
    groups[item.page] = groups[item.page] || []
    groups[item.page].push(item)
  }
  return Object.entries(groups).map(([pageName, items]) => ({ page: pageName, items }))
})

const startRecord = (item) => {
  if (!canWrite.value) return
  error.value = ''
  recording.value = item.id
}

const applyChord = (item, chord) => {
  if (props.reserved.includes(chord)) {
    error.value = `${chord} is reserved by the browser or OS.`
    recording.value = null
    return
  }
  const clash = local.value.find((row) => row.id !== item.id && row.chord === chord)
  if (clash) {
    error.value = `${chord} is already used by “${clash.label}” (${clash.page}).`
    recording.value = null
    return
  }
  item.chord = chord
  item.is_custom = true
  error.value = ''
  recording.value = null
}

const onKeydown = (event) => {
  if (!recording.value) return
  if (['Control', 'Shift', 'Alt', 'Meta'].includes(event.key)) {
    event.preventDefault()
    return
  }
  event.preventDefault()
  event.stopPropagation()
  const item = local.value.find((row) => row.id === recording.value)
  if (!item) return
  applyChord(item, chordFromEvent(event))
}

const save = () => {
  saving.value = true
  error.value = ''
  router.put(route('settings.keyboard.update'), {
    shortcuts: local.value.map((item) => ({ action: item.id, chord: item.chord })),
  }, {
    preserveScroll: true,
    onFinish: () => { saving.value = false },
    onError: (errors) => {
      error.value = errors.shortcuts || 'Could not save shortcuts.'
    },
  })
}

const resetDefaults = () => {
  if (!confirm('Restore every shortcut to the factory defaults?')) return
  router.post(route('settings.keyboard.reset'), {}, { preserveScroll: true })
}

onMounted(() => document.addEventListener('keydown', onKeydown, true))
onUnmounted(() => document.removeEventListener('keydown', onKeydown, true))
</script>
