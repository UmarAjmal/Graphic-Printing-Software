<template>
  
    <PageHeader
      title="Edit User"
      :subtitle="`Edit ${user.name}'s account details`"
    >
      <template #actions>
        <UiButton
          @click="$inertia.get(route('users.index'))"
          variant="outline"
        >
          Back to Users
        </UiButton>
      </template>
    </PageHeader>

    <!-- Edit User Form -->
    <UiCard>
      <form @submit.prevent="submit" class="space-y-6">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
          <!-- Name -->
          <div>
            <UiLabel for="name" required>Full Name</UiLabel>
            <UiInput
              id="name"
              v-model="form.name"
              type="text"
              placeholder="Enter full name"
              :error="form.errors.name"
              required
            />
          </div>

          <!-- Email -->
          <div>
            <UiLabel for="email" required>Email Address</UiLabel>
            <UiInput
              id="email"
              v-model="form.email"
              type="email"
              placeholder="Enter email address"
              :error="form.errors.email"
              required
            />
          </div>

          <!-- Role -->
          <div>
            <UiLabel for="role" required>User Role</UiLabel>
            <select
              id="role"
              v-model="form.role"
              class="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-800 shadow-sm focus:border-blue-500 focus:ring-blue-500"
              :class="form.errors.role ? 'border-red-500' : ''"
              required
            >
              <option v-for="role in roles" :key="role.slug" :value="role.slug">{{ role.name }}</option>
            </select>
            <p v-if="form.errors.role" class="mt-1 text-sm text-red-600">{{ form.errors.role }}</p>
          </div>

          <!-- Status Placeholder for symmetry -->
          <div></div>

          <!-- Password -->
          <div>
            <UiLabel for="password">New Password</UiLabel>
            <UiInput
              id="password"
              v-model="form.password"
              type="password"
              placeholder="Leave blank to keep current password"
              :error="form.errors.password"
            />
            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
              Leave blank to keep current password. Minimum 8 characters if changing.
            </p>
          </div>

          <!-- Confirm Password -->
          <div>
            <UiLabel for="password_confirmation">Confirm New Password</UiLabel>
            <UiInput
              id="password_confirmation"
              v-model="form.password_confirmation"
              type="password"
              placeholder="Confirm new password"
              :error="form.errors.password_confirmation"
            />
          </div>
        </div>

        <!-- Role Permissions Info -->
        <div class="bg-blue-50 dark:bg-blue-900/20 rounded-lg p-4">
          <h4 class="text-sm font-medium text-blue-900 dark:text-blue-200 mb-2">Role access</h4>
          <p class="text-sm text-blue-800 dark:text-blue-300">
            {{ selectedRole?.description || 'This role’s Read / Write matrix is managed under Roles & Access.' }}
          </p>
        </div>

        <!-- Self-Edit Warning -->
        <div v-if="user.id === $page.props.auth.user.id" class="bg-yellow-50 dark:bg-yellow-900/20 rounded-lg p-4">
          <div class="flex">
            <ModernIcon name="info" class="w-5 h-5 text-yellow-400" />
            <div class="ml-3">
              <h4 class="text-sm font-medium text-yellow-800 dark:text-yellow-200">
                Editing Your Own Account
              </h4>
              <p class="text-sm text-yellow-700 dark:text-yellow-300 mt-1">
                Be careful when changing your own role or password. Make sure you remember your new credentials.
              </p>
            </div>
          </div>
        </div>

        <!-- Action Buttons -->
        <div class="flex items-center justify-end gap-3 pt-6 border-t border-gray-200 dark:border-gray-700">
          <UiButton
            @click="$inertia.get(route('users.index'))"
            type="button"
            variant="outline"
          >
            Cancel
          </UiButton>
          <UiButton
            type="submit"
            variant="primary"
            :loading="form.processing"
          >
            Update User
          </UiButton>
        </div>
      </form>
    </UiCard>
  
</template>

<script setup>
import { computed } from 'vue'
import { useForm } from '@inertiajs/vue3'
import AppLayout from '@/layouts/AppLayout.vue'
import PageHeader from '@/components/PageHeader.vue'
import UiCard from '@/components/UiCard.vue'
import UiButton from '@/components/UiButton.vue'
import UiInput from '@/components/UiInput.vue'
import UiLabel from '@/components/UiLabel.vue'
import ModernIcon from '@/components/ModernIcon.vue'

// Props
const props = defineProps({
  user: Object,
  roles: { type: Array, default: () => [] },
})

const form = useForm({
  name: props.user.name,
  email: props.user.email,
  role: props.user.role,
  password: '',
  password_confirmation: ''
})

const selectedRole = computed(() => props.roles.find((role) => role.slug === form.role))

// Submit form
const submit = () => {
  form.put(route('users.update', props.user.id), {
    onSuccess: () => {
      // Redirect handled by controller
    }
  })
}
</script>