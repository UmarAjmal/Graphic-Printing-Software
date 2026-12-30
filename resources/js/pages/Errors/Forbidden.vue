<template>
  <div class="min-h-[60vh] flex items-center justify-center p-6">
    <div class="max-w-md text-center space-y-4">
      <p class="text-6xl font-bold text-teal-700 dark:text-teal-300">403</p>
      <h1 class="text-2xl font-semibold text-gray-900 dark:text-white">Access denied</h1>
      <p class="text-sm text-gray-500 dark:text-gray-400">
        {{ message || 'Your role does not have permission for this page. Ask an administrator to grant Read or Write access.' }}
      </p>
      <button
        type="button"
        class="inline-flex items-center px-4 py-2 rounded-lg bg-teal-700 text-white text-sm"
        @click="$inertia.visit('/')"
      >
        Back to dashboard
      </button>
    </div>
  </div>
</template>

<script setup>
defineProps({
  message: { type: String, default: '' },
})
</script>
