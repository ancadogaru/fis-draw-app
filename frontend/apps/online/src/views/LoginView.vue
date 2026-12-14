<script setup lang="ts">
import { ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { login } from '../api/auth'
import { ApiError } from '../api/http'
import { NEXT_QUERY, RoutePath } from '../router/routes'
import { signIn } from '../stores/auth'

const email = ref('')
const password = ref('')
const error = ref('')
const busy = ref(false)
const route = useRoute()
const router = useRouter()

async function submit() {
  busy.value = true
  error.value = ''
  try {
    const data = await login(email.value, password.value)
    signIn(data.token, data.user, data.expires_at)
    router.push((route.query[NEXT_QUERY] as string) || RoutePath.Draws)
  } catch (failure) {
    error.value = failure instanceof ApiError ? failure.message : String(failure)
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <h1>Sign in</h1>
  <section class="card" style="max-width: 420px">
    <form @submit.prevent="submit">
      <label for="email">Email</label>
      <input id="email" v-model="email" type="email" autocomplete="username" required />
      <label for="password">Password</label>
      <input id="password" v-model="password" type="password" autocomplete="current-password" required />
      <p v-if="error" class="notice bad">{{ error }}</p>
      <p><button type="submit" :disabled="busy">Sign in</button></p>
    </form>
    <p class="muted">Draws that the TD has confirmed are public: you do not need to sign in to see or verify them.</p>
  </section>
</template>
