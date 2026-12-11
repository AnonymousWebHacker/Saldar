<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useCompanyStore } from '@/scripts/stores/company.store'
import { useDashboardStore } from '../store'

const { t } = useI18n()
const companyStore = useCompanyStore()
const dashboard = useDashboardStore()
const selected = ref<'bars' | 'donut'>('donut')

const title = computed(() => t(companyStore.selectedCompany?.catalog_type === 'services'
  ? 'dashboard.activity.billed_services'
  : 'dashboard.activity.billed_items'))
const rows = computed(() => [
  ...dashboard.billedItems,
  ...(dashboard.otherBilledItems === null ? [] : [{ name: t('dashboard.activity.other'), amount: dashboard.otherBilledItems }]),
].filter(({ amount }) => amount !== 0))
const total = computed(() => rows.value.reduce((sum, row) => sum + row.amount, 0))
const largest = computed(() => Math.max(1, ...rows.value.map(({ amount }) => Math.abs(amount))))
const canShowDonut = computed(() => rows.value.length > 0 && rows.value.every(({ amount }) => amount > 0))
const showDonut = computed(() => canShowDonut.value && selected.value === 'donut')
const palette = [
  'var(--color-chart-1)',
  'var(--color-chart-2)',
  'var(--color-chart-3)',
  'var(--color-primary-700)',
  'var(--color-primary-400)',
  'var(--color-muted)',
]
const percent = computed(() => new Intl.NumberFormat(undefined, { style: 'percent', maximumFractionDigits: 1 }))

const donut = computed(() => {
  if (!canShowDonut.value) return ''
  let start = 0
  const segments = rows.value.map(({ amount }, index) => {
    const end = start + amount / total.value * 100
    const segment = `${palette[index]} ${start}% ${end}%`
    start = end
    return segment
  })
  return `conic-gradient(${segments.join(', ')})`
})

const chartTypes = [
  { value: 'bars', icon: 'ChartBarIcon', label: 'dashboard.cashflow.bars' },
  { value: 'donut', icon: 'ChartPieIcon', label: 'dashboard.activity.donut' },
] as const
</script>

<template>
  <section class="min-w-0 space-y-5 rounded-2xl border border-line-light bg-surface p-5 shadow-card">
    <div class="flex items-center justify-between gap-3">
      <h2 class="text-base font-semibold text-heading">{{ title }}</h2>
      <div v-if="canShowDonut" role="group" :aria-label="$t('dashboard.cashflow.chart_style')" class="inline-flex shrink-0 rounded-lg border border-line-default p-0.5">
        <button
          v-for="option in chartTypes"
          :key="option.value"
          v-tooltip="{ content: $t(option.label) }"
          type="button"
          :aria-label="$t(option.label)"
          :aria-pressed="selected === option.value"
          class="grid size-9 place-items-center rounded-md focus-visible:outline-2"
          :class="selected === option.value ? 'bg-primary-500/15 text-primary-600' : 'text-muted hover:bg-hover'"
          @click="selected = option.value"
        >
          <BaseIcon :name="option.icon" class="size-4" aria-hidden="true" />
        </button>
      </div>
    </div>

    <p v-if="!dashboard.isDashboardDataLoaded" class="text-sm text-muted">{{ $t('general.loading') }}</p>
    <p v-else-if="!rows.length" class="text-sm text-muted">{{ $t('dashboard.activity.no_billing') }}</p>
    <template v-else>
      <div v-if="showDonut" class="relative mx-auto grid size-44 place-items-center rounded-full" :style="{ background: donut }">
        <div class="grid size-34 place-content-center rounded-full bg-surface px-2 text-center">
          <span class="text-xs text-muted">{{ $t('dashboard.activity.billed_total') }}</span>
          <BaseFormatMoney :amount="total" :currency="companyStore.selectedCompanyCurrency" class="text-sm font-semibold text-heading" />
        </div>
      </div>
      <ol class="space-y-3">
        <li v-for="(row, index) in rows" :key="index" class="space-y-1.5">
          <div class="flex items-start justify-between gap-3 text-sm">
            <span class="flex items-center gap-2 break-words text-body [overflow-wrap:anywhere]">
              <span v-if="showDonut" class="size-2.5 shrink-0 rounded-full" :style="{ background: palette[index] }" aria-hidden="true" />
              {{ row.name }}
            </span>
            <span class="shrink-0 text-end font-semibold text-heading">
              <BaseFormatMoney :amount="row.amount" :currency="companyStore.selectedCompanyCurrency" />
              <span v-if="showDonut" class="block text-xs font-normal text-muted">{{ percent.format(row.amount / total) }}</span>
            </span>
          </div>
          <div v-if="!showDonut" class="h-2 overflow-hidden rounded-full bg-surface-muted" aria-hidden="true">
            <div
              class="h-full rounded-full"
              :class="row.amount < 0 ? 'bg-status-red' : 'bg-chart-1'"
              :style="{ width: `${Math.abs(row.amount) / largest * 100}%` }"
            />
          </div>
        </li>
      </ol>
    </template>
  </section>
</template>
