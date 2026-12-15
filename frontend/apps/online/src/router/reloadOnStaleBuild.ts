import type { Router } from 'vue-router'

/** Remembers the page we reloaded for, so a chunk that is missing on the new build too cannot reload forever. */
const RELOADED_FOR = 'fis-draw.reloaded-for'

/** Chrome, Firefox and Safari word a failed dynamic import differently. */
const CHUNK_LOAD_FAILURE = /dynamically imported module|Importing a module script failed|Unable to preload CSS/i

/**
 * A tab opened before the app was rebuilt still asks for the old hashed page files, which the
 * new build no longer has. The router then cancels the navigation and the click does nothing.
 * Load the page in full instead, which brings the new build.
 */
export function reloadOnStaleBuild(router: Router): void {
  router.onError((error: unknown, target) => {
    const message = error instanceof Error ? error.message : String(error)
    const href = router.resolve(target).href
    if (!CHUNK_LOAD_FAILURE.test(message) || sessionStorage.getItem(RELOADED_FOR) === href) {
      return
    }
    sessionStorage.setItem(RELOADED_FOR, href)
    window.location.assign(href)
  })

  router.afterEach((_target, _from, failure) => {
    if (!failure) {
      sessionStorage.removeItem(RELOADED_FOR)
    }
  })
}
