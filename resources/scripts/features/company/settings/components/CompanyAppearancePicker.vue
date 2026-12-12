<script setup lang="ts">
import { useId } from 'vue'
import type { CompanyAppearance } from '@/scripts/types/domain/company'

defineProps<{ disabled?: boolean }>()

const model = defineModel<CompanyAppearance>({ required: true })
const name = useId()
const appearances: CompanyAppearance[] = ['saldar', 'classic']
</script>

<template>
  <fieldset class="min-w-0" :disabled="disabled" :aria-describedby="`${name}-help`">
    <legend class="text-sm font-semibold text-heading">{{ $t('settings.company_info.appearance_style') }}</legend>
    <p :id="`${name}-help`" class="mt-1 text-sm text-muted">{{ $t('settings.company_info.appearance_help') }}</p>

    <div class="mt-3 grid gap-3 sm:grid-cols-2">
      <label v-for="appearance in appearances" :key="appearance" class="relative min-w-0 cursor-pointer">
        <input v-model="model" type="radio" :name="name" :value="appearance" class="peer sr-only" />
        <span class="block overflow-hidden rounded-xl border border-line-default bg-surface peer-checked:border-focus peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-focus">
          <span
            :data-company-appearance="appearance"
            class="flex h-24 bg-surface-tertiary company-classic:bg-ambient"
            aria-hidden="true"
          >
            <span class="flex w-1/4 min-w-8 flex-col gap-2 bg-chrome-sidebar p-2 company-classic:bg-chrome-lit">
              <span class="h-1.5 w-1/2 rounded bg-chrome-fg/80" />
              <span class="h-1.5 rounded bg-chrome-line" />
              <span class="h-1.5 w-3/4 rounded bg-chrome-line" />
            </span>
            <span class="flex min-w-0 flex-1 flex-col gap-2 p-2">
              <span class="h-9 rounded-md border border-line-light bg-surface px-2 py-2 company-classic:company-summary-classic">
                <span class="block h-1.5 w-1/3 rounded bg-heading/40" />
              </span>
              <span class="flex-1 rounded-md border border-line-light bg-surface company-classic:glass" />
            </span>
          </span>
          <span class="flex items-center justify-between gap-2 px-3 py-2.5 text-sm font-medium text-heading">
            {{ $t(`settings.company_info.appearance_${appearance}`) }}
            <BaseIcon v-if="model === appearance" name="CheckCircleIcon" class="size-5 shrink-0 text-primary-600" aria-hidden="true" />
          </span>
        </span>
      </label>
    </div>
  </fieldset>
</template>
