import { createMemoryHistory, createRouter, type Router } from 'vue-router'
import { defineComponent, h } from 'vue'

const Blank = defineComponent({ render: () => h('div') })

/** A router with every app path and empty pages, so a view can call useRoute and useRouter. */
export async function testRouter(at = '/', paths: { path: string; meta?: Record<string, unknown> }[] = []): Promise<Router> {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      ...paths.map((p) => ({ ...p, component: Blank })),
      { path: '/:any(.*)*', component: Blank },
    ],
  })
  await router.push(at)
  await router.isReady()
  return router
}
