<template>
  <div>
    <p class="flex mb-2 text-sm font-medium text-heading">
      {{ $t('general.select_template') }}
      <span class="text-sm text-danger" aria-hidden="true">&nbsp;*</span>
    </p>
    <BaseButton
      type="button"
      :loading="loadingPreviews"
      :disabled="disabled || loadingPreviews"
      class="flex justify-center w-full text-sm lg:w-auto hover:bg-surface-muted"
      variant="gray"
      :aria-label="`${$t('general.select_template')}: ${templateName}`"
      aria-haspopup="dialog"
      @click="openTemplateModal"
    >
      <template #right="slotProps">
        <BaseIcon name="PencilIcon" :class="slotProps.class" />
      </template>
      {{ templateName }}
    </BaseButton>
  </div>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useModalStore } from '@/scripts/stores/modal.store'
import type { DocumentFormSlots, DocumentFormData } from './use-document-calculations'

interface Props {
  store: DocumentFormSlots & {
    templates: Array<{ name: string; label?: string; path?: string }>
  }
  storeProp: keyof DocumentFormSlots
  isMarkAsDefault?: boolean
  disabled?: boolean
  loadPreviews?: () => Promise<unknown>
}

const props = withDefaults(defineProps<Props>(), {
  isMarkAsDefault: false,
  loadPreviews: undefined,
})

const { t } = useI18n()
const modalStore = useModalStore()
const loadingPreviews = ref(false)

const formData = computed<DocumentFormData>(() => {
  return props.store[props.storeProp] as DocumentFormData
})

const templateName = computed<string>(() => {
  const name = formData.value.template_name ?? ''
  return props.store.templates.find((template) => template.name === name)?.label ?? name
})

async function openTemplateModal(): Promise<void> {
  if (props.loadPreviews) {
    loadingPreviews.value = true
    try {
      await props.loadPreviews()
    } catch {
      // Keep the available template names selectable if previews fail.
    } finally {
      loadingPreviews.value = false
    }
  }

  let markAsDefaultDescription = ''
  if (props.storeProp === 'newEstimate') {
    markAsDefaultDescription = t('estimates.mark_as_default_estimate_template_description')
  } else if (props.storeProp === 'newInvoice') {
    markAsDefaultDescription = t('invoices.mark_as_default_invoice_template_description')
  }

  modalStore.openModal({
    title: t('general.choose_template'),
    componentName: 'SelectTemplate',
    data: {
      templates: props.store.templates,
      store: props.store,
      storeProp: props.storeProp,
      isMarkAsDefault: props.isMarkAsDefault,
      markAsDefaultDescription,
    },
  })
}
</script>
