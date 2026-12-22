<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useNotificationStore } from '@/scripts/stores/notification.store'
import { rolePresetService } from '@/scripts/api/services/role-preset.service'
import { getErrorTranslationKey, handleApiError } from '@/scripts/utils/error-handling'
import AbilityMatrix from '@/scripts/features/shared/roles/AbilityMatrix.vue'
import type { AbilityDefinition } from '@/scripts/features/shared/roles/abilities'
import type { RolePreset, RoleSettingsMenu } from '@/scripts/types/domain/role'

/**
 * Saving reaches every company. The Owner preset allows menu customization.
 */
const props = defineProps<{
  show: boolean
  preset: RolePreset | null
  catalogue: AbilityDefinition[]
}>()

const emit = defineEmits<{ close: []; saved: [] }>()

const { t } = useI18n()
const notificationStore = useNotificationStore()

const title = ref<string>('')
const abilities = ref<string[]>([])
const settingsMenu = ref<RoleSettingsMenu | null>(null)
const settingsMenuKeys = ['company_info', 'preferences', 'exchange_rate', 'tax_types', 'sms_manager'] as const
const titleError = ref<string | null>(null)
const abilitiesError = ref<string | null>(null)
const isSaving = ref<boolean>(false)

const readonly = computed<boolean>(() => props.preset?.is_owner === true)
const heading = computed<string>(() => {
  if (!props.preset) return t('settings.role_presets.add')
  return t('settings.role_presets.edit')
})

watch(
  () => [props.show, props.preset] as const,
  ([show]) => {
    if (!show) return
    title.value = props.preset?.title ?? ''
    abilities.value = [...(props.preset?.abilities ?? [])]
    settingsMenu.value = props.preset ? { ...props.preset.settings_menu } : { company_info: false, preferences: false, exchange_rate: true, tax_types: true, sms_manager: false }
    titleError.value = null
    abilitiesError.value = null
  },
  { immediate: true }
)

watch(title, (value) => {
  if (value.trim() !== '') titleError.value = null
})

watch(abilities, (value) => {
  if (value.length > 0) abilitiesError.value = null
})

async function save(): Promise<void> {
  titleError.value = title.value.trim() === '' ? t('validation.required') : null
  abilitiesError.value = abilities.value.length === 0 ? t('validation.at_least_one_ability') : null
  if (titleError.value || abilitiesError.value) return

  isSaving.value = true
  try {
    const payload = {
      title: title.value.trim(),
      abilities: abilities.value,
      ...(settingsMenu.value ? { settings_menu: settingsMenu.value } : {}),
    }
    if (props.preset) {
      await rolePresetService.update(props.preset.id, payload)
      notificationStore.showNotification({ type: 'success', message: t('settings.role_presets.updated') })
    } else {
      await rolePresetService.create(payload)
      notificationStore.showNotification({ type: 'success', message: t('settings.role_presets.created') })
    }
    emit('saved')
    emit('close')
  } catch (err: unknown) {
    const error = handleApiError(err)
    if (error.validationErrors.title) {
      titleError.value = error.validationErrors.title[0]
    } else {
      notificationStore.showNotification({
        type: 'error',
        message: getErrorTranslationKey(error.message) ?? error.message,
      })
    }
  } finally {
    isSaving.value = false
  }
}
</script>

<template>
  <BaseModal :show="show" closable size="lg" @close="emit('close')">
    <template #header>
      {{ heading }}
    </template>

    <form @submit.prevent="save">
      <div class="px-4 md:px-8 py-4 md:py-6 space-y-3">
        <p class="text-sm text-muted">
          {{ readonly ? $t('settings.role_presets.owner_hint') : $t('settings.role_presets.applies_everywhere') }}
        </p>
        <BaseInputGroup :label="$t('settings.role_presets.name')" :error="titleError" :required="!readonly">
          <BaseInput v-model="title" :disabled="readonly" :invalid="!!titleError" type="text" />
        </BaseInputGroup>
      </div>

      <fieldset v-if="settingsMenu" class="mx-4 mb-5 space-y-3 rounded-md border border-line-default p-4 md:mx-8">
        <legend class="px-1 font-medium text-heading">{{ $t('settings.role_presets.settings_menu') }}</legend>
        <p class="text-sm text-muted">{{ $t('settings.role_presets.settings_menu_hint') }}</p>
        <label v-for="key in settingsMenuKeys" :key="key" class="flex items-center gap-2 text-sm text-body">
          <input v-model="settingsMenu[key]" type="checkbox" />
          {{ $t(`settings.role_presets.menu_${key}`) }}
        </label>
      </fieldset>

      <AbilityMatrix v-model="abilities" :abilities="catalogue" :error="abilitiesError" />

      <div class="z-0 flex justify-end p-4 border-t border-solid border-line-default">
        <BaseButton
          class="me-3 text-sm"
          variant="primary-outline"
          type="button"
          @click="emit('close')"
        >
          {{ $t('general.cancel') }}
        </BaseButton>
        <BaseButton :loading="isSaving" :disabled="isSaving" variant="primary" type="submit">
          <template #left="slotProps">
            <BaseIcon name="ArrowDownOnSquareIcon" :class="slotProps.class" />
          </template>
          {{ $t('general.save') }}
        </BaseButton>
      </div>
    </form>
  </BaseModal>
</template>
