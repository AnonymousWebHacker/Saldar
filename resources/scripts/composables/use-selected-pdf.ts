import { onBeforeUnmount, shallowRef } from 'vue'
import { fetchDocumentBlob, type FetchedDocument } from '@/scripts/utils/documents'

export interface SelectedPdf {
  path: string
  result: Promise<FetchedDocument | null>
}

/** Prefetch only the selected sidebar record, never the whole list. */
export function useSelectedPdf() {
  const selectedPdf = shallowRef<SelectedPdf>()
  let active: AbortController | undefined

  function cancelPdf() {
    active?.abort()
    active = undefined
    selectedPdf.value = undefined
  }

  function startPdf(path: string) {
    cancelPdf()
    const controller = new AbortController()
    active = controller
    selectedPdf.value = {
      path,
      result: fetchDocumentBlob(path, undefined, undefined, controller.signal).catch(() => null),
    }
  }

  onBeforeUnmount(cancelPdf)

  return { selectedPdf, startPdf, cancelPdf }
}
