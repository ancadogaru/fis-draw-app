import { createRouter, createWebHistory } from 'vue-router'
import { canDraw, isAdmin, session } from './lib/session'

export const router = createRouter({
  history: createWebHistory('/app/'),
  routes: [
    { path: '/', redirect: '/draws' },
    { path: '/login', component: () => import('./views/LoginView.vue') },
    { path: '/draws', component: () => import('./views/DrawListView.vue') },
    { path: '/draws/new', component: () => import('./views/NewDrawView.vue'), meta: { draw: true } },
    { path: '/draws/import', component: () => import('./views/OfflineImportView.vue'), meta: { draw: true } },
    { path: '/draws/:id', component: () => import('./views/DrawView.vue'), props: true },
    { path: '/ceremonies/new', component: () => import('./views/NewDrawView.vue'), props: { ceremony: true }, meta: { draw: true } },
    { path: '/ceremonies/:id', component: () => import('./views/CeremonyControlView.vue'), props: true, meta: { draw: true } },
    { path: '/ceremonies/:id/screen', component: () => import('./views/CeremonyScreenView.vue'), props: true, meta: { bare: true } },
    { path: '/operations', component: () => import('./views/OperationsView.vue'), meta: { admin: true } },
  ],
})

router.beforeEach((to) => {
  if ((to.meta.draw && !canDraw()) || (to.meta.admin && !isAdmin())) {
    return session.token ? '/draws' : { path: '/login', query: { next: to.fullPath } }
  }
})
