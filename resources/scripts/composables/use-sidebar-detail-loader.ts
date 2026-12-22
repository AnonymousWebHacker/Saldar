import { onBeforeUnmount, ref } from 'vue'
import { handleApiError } from '@/scripts/utils/error-handling'

/** Keep only the latest selected record and coalesce switches while it loads. */
export function useSidebarDetailLoader(fetch: (signal: AbortSignal) => Promise<void>) {
  const failed = ref(false)
  let active: AbortController | undefined
  let pending: ReturnType<typeof setTimeout> | undefined

  function cancel(): void {
    active?.abort()
    active = undefined
    clearTimeout(pending)
    pending = undefined
  }

  async function load(): Promise<void> {
    cancel()
    failed.value = false
    const controller = new AbortController()
    active = controller

    try {
      await fetch(controller.signal)
    } catch (error) {
      if (!controller.signal.aborted) {
        failed.value = true
        handleApiError(error)
      }
    } finally {
      if (active === controller) active = undefined
    }
  }

  function select(): void {
    const inFlight = active !== undefined || pending !== undefined
    cancel()
    failed.value = false
    if (inFlight) {
      pending = setTimeout(() => void load(), 95)
    } else {
      void load()
    }
  }

  onBeforeUnmount(cancel)

  return { failed, load, select }
}
