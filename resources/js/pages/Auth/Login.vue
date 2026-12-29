<template>
  <div class="auth-login min-h-screen flex items-center justify-center px-4 py-12">
    <div class="auth-login__card w-full max-w-md space-y-8">
      <div>
        <div class="flex justify-center">
          <img src="/Narmer_3D_Logo.png" alt="Logo" class="h-20 w-auto" />
        </div>
        <h2 class="mt-6 text-center text-3xl font-extrabold text-white">
          Sign in to your account
        </h2>
        <p class="mt-2 text-center text-sm text-white/70">
          Narmer POS Systems - Pakistan Printing & Panaflex
        </p>
      </div>

      <form class="mt-8 space-y-6" @submit.prevent="submit">
        <div class="space-y-3">
          <div>
            <label for="email" class="sr-only">Email address</label>
            <input
              id="email"
              v-model="form.email"
              type="email"
              autocomplete="email"
              required
              class="theme-input appearance-none relative block w-full px-3 py-2.5 placeholder-gray-400 text-gray-900"
              :class="{ 'border-red-500': form.errors.email }"
              placeholder="Email address"
            />
            <div v-if="form.errors.email" class="text-red-300 text-sm mt-1">
              {{ form.errors.email }}
            </div>
          </div>

          <div>
            <label for="password" class="sr-only">Password</label>
            <input
              id="password"
              v-model="form.password"
              type="password"
              autocomplete="current-password"
              required
              class="theme-input appearance-none relative block w-full px-3 py-2.5 placeholder-gray-400 text-gray-900"
              :class="{ 'border-red-500': form.errors.password }"
              placeholder="Password"
            />
            <div v-if="form.errors.password" class="text-red-300 text-sm mt-1">
              {{ form.errors.password }}
            </div>
          </div>
        </div>

        <div class="flex items-center justify-between">
          <div class="flex items-center">
            <input
              id="remember"
              v-model="form.remember"
              type="checkbox"
              class="h-4 w-4 text-[#1C404A] focus:ring-[#f97316] border-white/30 rounded"
            />
            <label for="remember" class="ml-2 block text-sm text-white">
              Remember me
            </label>
          </div>

          <div class="text-sm">
            <a href="#" @click.prevent="showSupportModal = true" class="font-medium text-orange-400 hover:text-orange-300">
              Forgot your password?
            </a>
          </div>
        </div>

        <div>
          <button
            type="submit"
            :disabled="form.processing"
            class="primary-soft-btn w-full justify-center py-2.5 disabled:opacity-50"
          >
            <span v-if="form.processing" class="inline-flex items-center gap-2">
              <span class="premium-spinner" style="width:1rem;height:1rem"></span>
              Signing in...
            </span>
            <span v-else>Sign in</span>
          </button>
        </div>

        <div v-if="showSupportModal" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50">
          <div class="bg-white rounded-[18px] shadow-xl p-6 w-full max-w-md mx-4 relative">
            <button @click="showSupportModal = false" class="absolute top-3 right-3 text-gray-400 hover:text-gray-600" type="button">
              <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
            </button>
            <div class="text-center">
              <h3 class="text-lg leading-6 font-medium text-gray-900 mb-4">Account Recovery</h3>
              <div class="mt-2 text-sm text-gray-600">
                <p>For gaining access to System Administrator, please contact:</p>
                <div class="mt-4 p-4 bg-slate-50 rounded-xl text-left space-y-2">
                  <p class="font-bold text-[#1C404A]">Narmer Solutions</p>
                  <p><strong>Phone:</strong> 03263392082</p>
                  <p><strong>Email:</strong> narmersolutions@gmail.com</p>
                  <p><strong>Website:</strong> www.narmersolutions.com</p>
                </div>
              </div>
              <div class="mt-6">
                <button type="button" class="primary-soft-btn w-full justify-center" @click="showSupportModal = false">
                  Close
                </button>
              </div>
            </div>
          </div>
        </div>
      </form>
    </div>
  </div>
</template>

<script>
import { useForm, Link } from '@inertiajs/vue3'
import { ref } from 'vue'

export default {
  name: 'Login',
  components: {
    Link
  },
  props: {
    canResetPassword: Boolean,
    status: String,
  },
  setup() {
    const showSupportModal = ref(false)
    const form = useForm({
      email: '',
      password: '',
      remember: false,
    })

    const submit = () => {
      form.post(route('login'), {
        onFinish: () => form.reset('password'),
      })
    }

    return {
      form,
      submit,
      showSupportModal
    }
  },
}
</script>

<style scoped>
.auth-login {
  background: #1c404a;
}

.auth-login__card {
  background: rgba(255, 255, 255, 0.08);
  border: none;
  border-radius: 22px;
  padding: 2rem 1.75rem;
  box-shadow: 0 20px 50px -24px rgba(0, 0, 0, 0.45);
}
</style>
