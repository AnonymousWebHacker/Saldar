<template>
  <section
    class="rounded-2xl border border-line-light bg-surface p-5 text-heading shadow-card company-classic:company-summary-classic md:p-7"
    :aria-labelledby="headingId"
  >
    <template v-if="loaded">
      <!--
        The heading and the invoices link share the top row, so on a phone the
        link does not take a row of its own; the figure spans the width below
      -->
      <div class="grid gap-5 xl:grid-cols-[minmax(0,1.35fr)_minmax(0,1fr)]">
        <div class="grid grid-cols-[minmax(0,1fr)_auto] content-start items-center gap-x-4">
          <h2 :id="headingId" class="flex items-center min-w-0 gap-2.5 text-sm font-medium text-body">
            <span
              class="flex items-center justify-center w-9 h-9 rounded-xl bg-surface-secondary text-muted"
              aria-hidden="true"
            >
              <BaseIcon name="BanknotesIcon" class="w-5 h-5" />
            </span>
            {{ $t('dashboard.highlights.receipts') }}
          </h2>

          <router-link
            v-if="isFirstRun && canCreateInvoice"
            to="/admin/invoices/create"
            class="
              inline-flex items-center gap-1.5 h-9 px-3.5 text-sm font-semibold transition-colors rounded-lg shrink-0
              bg-btn-primary text-on-primary hover:bg-btn-primary-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus
            "
          >
            <BaseIcon name="PlusIcon" class="w-4 h-4" />
            {{ $t('invoices.new_invoice') }}
          </router-link>

          <router-link
            v-else-if="canViewInvoices"
            to="/admin/invoices"
            class="
              inline-flex items-center h-9 px-3.5 text-sm font-medium transition-colors border rounded-lg shrink-0
              border-line-default bg-surface text-body hover:bg-hover company-classic:border-chrome-fg/20 company-classic:bg-chrome-fg/10 company-classic:hover:bg-chrome-fg/15 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus
            "
          >
            {{ $t('dashboard.receivables.view_invoices') }}
          </router-link>

          <p class="col-span-2 mt-3 min-w-0 break-words font-semibold leading-none tracking-tight text-[2.25rem] sm:text-[2.5rem] md:mt-4 md:text-[3.25rem]">
            <BaseFormatMoney :amount="displayAmounts.receipts" :currency="companyStore.selectedCompanyCurrency" proportional aria-hidden="true" />
            <BaseFormatMoney :amount="amounts.receipts" :currency="companyStore.selectedCompanyCurrency" class="sr-only" />
          </p>
          <p class="col-span-2 mt-2 text-sm md:mt-3 text-muted">
            {{ $t('dashboard.highlights.period') }}
          </p>
        </div>

        <dl class="grid gap-4 border-t border-line-light pt-4 sm:grid-cols-2 xl:border-s xl:border-t-0 xl:ps-6 xl:pt-0">
          <div v-for="highlight in highlights" :key="highlight.key" class="min-w-0">
            <dt class="flex items-center gap-2 text-sm font-medium text-body">
              <BaseIcon :name="highlight.icon" class="w-5 h-5" aria-hidden="true" />
              {{ highlight.label }}
            </dt>
            <dd class="mt-2 break-words text-2xl font-semibold tracking-tight md:text-3xl">
              <BaseFormatMoney :amount="displayAmounts[highlight.key]" :currency="companyStore.selectedCompanyCurrency" proportional aria-hidden="true" />
              <BaseFormatMoney :amount="amounts[highlight.key]" :currency="companyStore.selectedCompanyCurrency" class="sr-only" />
            </dd>
            <dd class="mt-1 text-xs text-muted">{{ highlight.detail }}</dd>
          </div>
        </dl>
      </div>

      <template v-if="summary.outstanding > 0">
        <!-- The aging bar: each segment's width is its share of what is owed -->
        <div
          class="flex w-full h-3 gap-0.5 mt-5 overflow-hidden rounded-full md:mt-6"
          role="img"
          :aria-label="barLabel"
        >
          <div
            v-for="bucket in visibleBuckets"
            :key="bucket.key"
            :class="bucket.fill"
            class="h-full min-w-1 first:rounded-s-full last:rounded-e-full"
            :style="{ width: `${bucket.share}%` }"
          />
        </div>

        <dl class="grid gap-2.5 mt-4 sm:grid-cols-3 sm:gap-6 md:mt-5">
          <div
            v-for="bucket in buckets"
            :key="bucket.key"
            class="flex items-center justify-between gap-3 sm:block"
          >
            <dt class="flex items-center gap-2 text-sm text-muted">
              <span :class="bucket.fill" class="w-2.5 h-2.5 rounded-full shrink-0" aria-hidden="true" />
              {{ bucket.label }}
            </dt>
            <dd class="text-sm font-semibold sm:mt-1 sm:ps-4.5 sm:text-base">
              <BaseFormatMoney
                :amount="bucket.amount"
                :currency="companyStore.selectedCompanyCurrency"
              />
              <span
                v-if="bucket.count !== null && bucket.amount > 0"
                class="ms-1.5 text-sm font-normal text-muted"
              >
                {{ $t('dashboard.receivables.invoice_count', { count: bucket.count }, bucket.count) }}
              </span>
            </dd>
          </div>
        </dl>
      </template>
    </template>

    <BaseContentPlaceholders v-else :rounded="true" class="opacity-70">
      <BaseContentPlaceholdersText class="w-24 h-4" :lines="1" />
      <BaseContentPlaceholdersText class="w-64 h-12 mt-3" :lines="1" />
      <BaseContentPlaceholdersText class="w-full h-3 mt-8" :lines="1" />
    </BaseContentPlaceholders>
  </section>
</template>

<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useDashboardStore } from '../store'
import { useCompanyStore } from '@/scripts/stores/company.store'
import { useUserStore } from '@/scripts/stores/user.store'
import { formatMoney } from '@/scripts/utils/format-money'
import { ABILITIES } from '@/scripts/config/abilities'

interface Bucket {
  key: string
  label: string
  amount: number
  count: number | null
  fill: string
  share: number
}

const headingId = 'dashboard-receivables'

const dashboardStore = useDashboardStore()
const companyStore = useCompanyStore()
const userStore = useUserStore()
const { t } = useI18n()

const loaded = computed<boolean>(() => dashboardStore.isDashboardDataLoaded)
const summary = computed(() => dashboardStore.receivables)
const canViewInvoices = computed<boolean>(() => userStore.hasAbilities(ABILITIES.VIEW_INVOICE))
const canCreateInvoice = computed<boolean>(() => userStore.hasAbilities(ABILITIES.CREATE_INVOICE))

// No invoice at all yet, as for a new company
const isFirstRun = computed<boolean>(() => loaded.value && !dashboardStore.stats.totalInvoiceCount)

const amounts = computed(() => ({
  receipts: dashboardStore.totalReceipts,
  outstanding: summary.value.outstanding,
  cashflow: dashboardStore.totalNetIncome,
}))

const displayAmounts = ref({ receipts: 0, outstanding: 0, cashflow: 0 })

watch([loaded, amounts], ([ready, target], _, onCleanup) => {
  if (!ready || window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
    displayAmounts.value = target
    return
  }

  displayAmounts.value = { receipts: 0, outstanding: 0, cashflow: 0 }
  const started = performance.now()
  let frame = requestAnimationFrame(tick)

  function tick(now: number): void {
    const progress = Math.min(1, (now - started) / 650)
    const eased = 1 - (1 - progress) ** 3
    displayAmounts.value = {
      receipts: Math.round(target.receipts * eased),
      outstanding: Math.round(target.outstanding * eased),
      cashflow: Math.round(target.cashflow * eased),
    }
    if (progress < 1) frame = requestAnimationFrame(tick)
  }

  onCleanup(() => cancelAnimationFrame(frame))
}, { immediate: true })

const highlights = computed(() => [
  {
    key: 'outstanding' as const,
    icon: 'WalletIcon',
    label: t('dashboard.receivables.title'),
    detail: summary.value.outstanding > 0
      ? t('dashboard.receivables.on_invoices', { count: summary.value.outstanding_count }, summary.value.outstanding_count)
      : t(isFirstRun.value ? 'dashboard.receivables.first_invoice_hint' : 'dashboard.receivables.nothing_owed'),
  },
  {
    key: 'cashflow' as const,
    icon: 'ChartBarIcon',
    label: t('dashboard.highlights.cashflow'),
    detail: t('dashboard.highlights.cashflow_hint'),
  },
])

const buckets = computed<Bucket[]>(() => {
  const total = summary.value.outstanding || 1
  const share = (amount: number): number => (amount / total) * 100

  return [
    {
      key: 'overdue',
      label: t('dashboard.receivables.overdue'),
      amount: summary.value.overdue,
      count: summary.value.overdue_count,
      fill: 'bg-status-red-fill',
      share: share(summary.value.overdue),
    },
    {
      key: 'due_soon',
      label: t('dashboard.receivables.due_soon'),
      amount: summary.value.due_soon,
      count: null,
      fill: 'bg-status-yellow-fill',
      share: share(summary.value.due_soon),
    },
    {
      key: 'due_later',
      label: t('dashboard.receivables.due_later'),
      amount: summary.value.due_later,
      count: null,
      fill: 'bg-chrome-fg/80',
      share: share(summary.value.due_later),
    },
  ]
})

const visibleBuckets = computed<Bucket[]>(() => buckets.value.filter((bucket) => bucket.amount > 0))

// Screen readers get the bar as a sentence
const barLabel = computed<string>(() => {
  const currency = companyStore.selectedCompanyCurrency ?? undefined

  return buckets.value
    .map((bucket) => `${bucket.label}: ${formatMoney(bucket.amount, currency)}`)
    .join(', ')
})
</script>
