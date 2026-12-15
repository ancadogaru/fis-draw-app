import { createRouter, createWebHistory } from 'vue-router'
import { canDraw, isAdmin, session } from '../stores/auth'
import { reloadOnStaleBuild } from './reloadOnStaleBuild'
import { NEXT_QUERY, RoutePath } from './routes'

declare module 'vue-router' {
  interface RouteMeta {
    /** Only officials and admins. */
    draw?: boolean
    /** Only admins. */
    admin?: boolean
    /** Without the header and the page frame. */
    bare?: boolean
  }
}

const BASE = '/app/'

export const router = createRouter({
  history: createWebHistory(BASE),
  routes: [
    { path: RoutePath.Home, redirect: RoutePath.Draws },
    { path: RoutePath.Login, component: () => import('../views/LoginView.vue') },
    { path: RoutePath.Draws, component: () => import('../views/DrawListView.vue') },
    { path: RoutePath.NewDraw, component: () => import('../views/NewDrawView.vue'), meta: { draw: true } },
    { path: RoutePath.ImportOffline, component: () => import('../views/OfflineImportView.vue'), meta: { draw: true } },
    { path: RoutePath.draw(':id'), component: () => import('../views/DrawView.vue'), props: true },
    { path: RoutePath.Operations, component: () => import('../views/OperationsView.vue'), meta: { admin: true } },
  ],
})

router.beforeEach((target) => {
  if ((target.meta.draw && !canDraw()) || (target.meta.admin && !isAdmin())) {
    return session.token ? RoutePath.Draws : { path: RoutePath.Login, query: { [NEXT_QUERY]: target.fullPath } }
  }
})

reloadOnStaleBuild(router)
