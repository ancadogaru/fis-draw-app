<script setup lang="ts">
import { useRoute, useRouter } from 'vue-router'
import { api } from './lib/api'
import { canDraw, isAdmin, session, signOut } from './lib/session'

const route = useRoute()
const router = useRouter()

async function logout() {
  await api('/auth/logout', { method: 'POST' }).catch(() => undefined)
  signOut()
  router.push('/login')
}
</script>

<template>
  <header v-if="!route.meta.bare" class="bar">
    <strong>FIS start order draw</strong>
    <RouterLink to="/draws">Draws</RouterLink>
    <template v-if="canDraw()">
      <RouterLink to="/ceremonies/new">New ceremony</RouterLink>
      <RouterLink to="/draws/new">Quick draw</RouterLink>
      <RouterLink to="/draws/import">Import offline draw</RouterLink>
    </template>
    <RouterLink v-if="isAdmin()" to="/operations">Operations</RouterLink>
    <span class="spacer" />
    <template v-if="session.user">
      <span>{{ session.user.name }} ({{ session.user.role }})</span>
      <a href="#" @click.prevent="logout">Sign out</a>
    </template>
    <RouterLink v-else to="/login">Sign in</RouterLink>
  </header>
  <main v-if="!route.meta.bare"><RouterView /></main>
  <RouterView v-else />
</template>
