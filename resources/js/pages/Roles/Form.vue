<template>
  <div class="space-y-6">
    <PageHeader
      :title="isEdit ? 'Edit Role' : 'Create Role'"
      :subtitle="isEdit ? 'Change this role’s module Read / Write access' : 'Define a new role and tick Read or Write per module'"
    >
      <template #actions>
        <UiButton variant="outline" @click="$inertia.get(route('roles.index'))">Back</UiButton>
      </template>
    </PageHeader>

    <form class="space-y-6" @submit.prevent="submit">
      <UiCard>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6 p-1">
          <div>
            <UiLabel for="name" required>Role name</UiLabel>
            <UiInput id="name" v-model="form.name" placeholder="e.g. Store Manager" :error="form.errors.name" required />
          </div>
          <div>
            <UiLabel for="slug">Slug</UiLabel>
            <UiInput
              id="slug"
              v-model="form.slug"
              placeholder="store-manager"
              :error="form.errors.slug"
              :disabled="role?.is_system"
            />
            <p class="mt-1 text-xs text-gray-500">Used internally. System roles cannot change slug.</p>
          </div>
          <div class="md:col-span-2">
            <UiLabel for="description">Description</UiLabel>
            <UiInput id="description" v-model="form.description" placeholder="What this role is allowed to do" :error="form.errors.description" />
          </div>
          <label class="flex items-center gap-2 text-sm">
            <input v-model="form.is_active" type="checkbox" class="rounded border-gray-400" :disabled="role?.is_super" />
            Active
          </label>
        </div>
      </UiCard>

      <UiCard>
        <template #header>
          <h3 class="text-lg font-medium text-gray-900 dark:text-white">Module access</h3>
          <p class="text-sm text-gray-500 dark:text-gray-400">
            Read = open the page. Write = create, edit, delete and post. Write includes Read.
          </p>
        </template>

        <div v-if="role?.is_super" class="mb-4 rounded-lg bg-purple-50 dark:bg-purple-900/20 p-3 text-sm text-purple-800 dark:text-purple-200">
          Administrator always has full access. Ticks below are stored for documentation; the bypass still applies.
        </div>

        <div class="flex gap-3 mb-4">
          <UiButton type="button" size="sm" variant="outline" @click="setAll(true, true)">Grant all</UiButton>
          <UiButton type="button" size="sm" variant="outline" @click="setAll(true, false)">Read only</UiButton>
          <UiButton type="button" size="sm" variant="outline" @click="setAll(false, false)">Clear</UiButton>
        </div>

        <div class="overflow-x-auto">
          <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
            <thead>
              <tr class="text-left text-xs uppercase tracking-wider text-gray-500">
                <th class="px-4 py-3">Module</th>
                <th class="px-4 py-3 w-28">Read</th>
                <th class="px-4 py-3 w-28">Write</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-200 dark:divide-gray-800">
              <tr v-for="mod in modules" :key="mod.key">
                <td class="px-4 py-3">
                  <div class="font-medium text-gray-900 dark:text-white">{{ mod.name }}</div>
                  <div class="text-xs text-gray-500">{{ mod.description }}</div>
                </td>
                <td class="px-4 py-3">
                  <input
                    v-model="form.matrix[mod.key].read"
                    type="checkbox"
                    class="h-4 w-4 rounded"
                    @change="onReadToggle(mod.key)"
                  />
                </td>
                <td class="px-4 py-3">
                  <input
                    v-model="form.matrix[mod.key].write"
                    type="checkbox"
                    class="h-4 w-4 rounded"
                    @change="onWriteToggle(mod.key)"
                  />
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </UiCard>

      <div class="flex justify-end gap-3">
        <UiButton type="button" variant="outline" @click="$inertia.get(route('roles.index'))">Cancel</UiButton>
        <UiButton type="submit" variant="primary" :loading="form.processing">
          {{ isEdit ? 'Save role' : 'Create role' }}
        </UiButton>
      </div>
    </form>
  </div>
</template>

<script setup>
import { computed, watch } from 'vue'
import { useForm } from '@inertiajs/vue3'
import PageHeader from '@/components/PageHeader.vue'
import UiCard from '@/components/UiCard.vue'
import UiButton from '@/components/UiButton.vue'
import UiInput from '@/components/UiInput.vue'
import UiLabel from '@/components/UiLabel.vue'

const props = defineProps({
  role: { type: Object, default: null },
  modules: { type: Array, required: true },
  matrix: { type: Object, required: true },
})

const isEdit = computed(() => !!props.role)

const slugify = (value) =>
  String(value || '')
    .toLowerCase()
    .trim()
    .replace(/[^a-z0-9]+/g, '-')
    .replace(/^-|-$/g, '')

const form = useForm({
  name: props.role?.name || '',
  slug: props.role?.slug || '',
  description: props.role?.description || '',
  is_active: props.role?.is_active ?? true,
  matrix: JSON.parse(JSON.stringify(props.matrix)),
})

watch(
  () => form.name,
  (name) => {
    if (!isEdit.value || !props.role?.is_system) {
      if (!props.role) {
        form.slug = slugify(name)
      }
    }
  }
)

const onWriteToggle = (key) => {
  if (form.matrix[key].write) {
    form.matrix[key].read = true
  }
}

const onReadToggle = (key) => {
  if (!form.matrix[key].read) {
    form.matrix[key].write = false
  }
}

const setAll = (read, write) => {
  props.modules.forEach((mod) => {
    form.matrix[mod.key].read = read || write
    form.matrix[mod.key].write = write
  })
}

const submit = () => {
  if (isEdit.value) {
    form.put(route('roles.update', props.role.id), { preserveScroll: true })
  } else {
    form.post(route('roles.store'), { preserveScroll: true })
  }
}
</script>
