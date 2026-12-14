<script setup lang="ts">
import { AppHeader } from '@fis-draw/ui'
import { useRoute, useRouter } from 'vue-router'
import { logout as revokeToken } from './api/auth'
import { RoutePath } from './router/routes'
import { canDraw, isAdmin, session, signOut } from './stores/auth'

const route = useRoute()
const router = useRouter()

async function logout() {
  await revokeToken().catch(() => undefined)
  signOut()
  router.push(RoutePath.Login)
}
</script>

<template>
  <AppHeader v-if="!route.meta.bare" title="FIS start order draw">
    <RouterLink :to="RoutePath.Draws">Draws</RouterLink>
    <template v-if="canDraw()">
      <RouterLink :to="RoutePath.NewDraw">New draw</RouterLink>
      <RouterLink :to="RoutePath.ImportOffline">Import offline draw</RouterLink>
    </template>
    <RouterLink v-if="isAdmin()" :to="RoutePath.Operations">Operations</RouterLink>
    <template #right>
      <template v-if="session.user">
        <span>{{ session.user.name }} ({{ session.user.role }})</span>
        <a href="#" @click.prevent="logout">Sign out</a>
      </template>
      <RouterLink v-else :to="RoutePath.Login">Sign in</RouterLink>
    </template>
  </AppHeader>
  <main v-if="!route.meta.bare"><RouterView /></main>
  <RouterView v-else />
</template>
