<script setup lang="ts">
import { computed, onMounted, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useUserStore } from '../../../../stores/user.store'
import { useDashboardStore } from '../store'
import { ABILITIES } from '@/scripts/config/abilities'
import { formatPeriodRange, periodParams, reportPresets, yearPresets } from '@/scripts/utils/period'
import ReceivablesHero from '../components/ReceivablesHero.vue'
import PayablesCard from '../components/PayablesCard.vue'
import DashboardChart from '../components/DashboardChart.vue'
import BilledItemsCard from '../components/BilledItemsCard.vue'
import DashboardTable from '../components/DashboardTable.vue'
import SendInvoiceModal from '@/scripts/features/company/invoices/components/SendInvoiceModal.vue'
import CreditNoteModal from '@/scripts/features/company/invoices/components/CreditNoteModal.vue'
import SendEstimateModal from '@/scripts/features/company/estimates/components/SendEstimateModal.vue'

interface Count {
  key: string
  to: string
  value: number
  label: string
}

const route = useRoute()
const router = useRouter()
const userStore = useUserStore()
const dashboardStore = useDashboardStore()
const { t } = useI18n()

const presets = computed(() => [
  ...reportPresets(t).filter(({ key }) => ['Today', 'This Week', 'This Month', 'Previous Month'].includes(key)),
  ...yearPresets(t),
])

// The dates behind the current choice, e.g. what "This year" means for a
// fiscal year that opens in April
const periodSummary = computed<string>(() => {
  const resolved = dashboardStore.resolvedPeriod

  return resolved
    ? formatPeriodRange(resolved.from, resolved.to, userStore.currentUserSettings.language)
    : ''
})

// The customer, invoice and estimate counts: context, so they stay quiet
const counts = computed<Count[]>(() => {
  const stats = dashboardStore.stats
  const list: Count[] = []

  if (userStore.hasAbilities(ABILITIES.VIEW_CUSTOMER) && !dashboardStore.customerActivity) {
    list.push({ key: 'customers', to: '/admin/customers', value: stats.totalCustomerCount, label: t('dashboard.counts.customers', stats.totalCustomerCount) })
  }
  if (userStore.hasAbilities(ABILITIES.VIEW_INVOICE)) {
    list.push({ key: 'invoices', to: '/admin/invoices', value: stats.totalInvoiceCount, label: t('dashboard.counts.invoices', stats.totalInvoiceCount) })
  }
  if (userStore.hasAbilities(ABILITIES.VIEW_ESTIMATE)) {
    list.push({ key: 'estimates', to: '/admin/estimates', value: stats.totalEstimateCount, label: t('dashboard.counts.estimates', stats.totalEstimateCount) })
  }

  return list
})

function load(): void {
  if (userStore.hasAbilities('dashboard')) {
    void dashboardStore.loadData({
      ...periodParams(dashboardStore.period),
      ...(dashboardStore.period.preset === 'Today' && {
        hourly_timezone: Intl.DateTimeFormat().resolvedOptions().timeZone,
      }),
    })
  }
}

watch(() => dashboardStore.period, load, { immediate: true })

onMounted(() => {
  const meta = route.meta as { ability?: string; isOwner?: boolean }

  if (meta.ability && !userStore.hasAbilities(meta.ability)) {
    router.push({ name: 'settings.account' })
  } else if (meta.isOwner && !userStore.isOwner) {
    router.push({ name: 'settings.account' })
  }
})
</script>

<template>
  <BasePage>
    <BasePageHeader :help="$t('page_help.dashboard')" :title="$t('navigation.dashboard')" phone-actions="inline">
      <template #actions>
        <BasePeriodPicker
          v-model="dashboardStore.period"
          :presets="presets"
          :summary="periodSummary"
        />
      </template>
    </BasePageHeader>

    <div class="flex flex-col gap-5 md:gap-6">
      <!-- A failed load says so, instead of leaving the placeholders up -->
      <div
        v-if="dashboardStore.loadError"
        class="flex flex-wrap items-center justify-between gap-3 p-4 border rounded-xl border-line-light bg-surface"
        role="alert"
      >
        <span class="text-sm text-body">{{ $t('dashboard.load_failed') }}</span>
        <BaseButton size="sm" variant="primary-outline" @click="load">
          {{ $t('general.retry') }}
        </BaseButton>
      </div>

      <template v-if="dashboardStore.isDashboardDataLoaded || !dashboardStore.loadError">
        <ReceivablesHero v-if="userStore.hasAbilities(ABILITIES.VIEW_INVOICE)" />

        <div
          v-if="counts.some((count) => count.value > 0) && dashboardStore.isDashboardDataLoaded"
          class="flex flex-wrap items-center -mt-1 gap-x-6 gap-y-2 md:-mt-2"
        >
          <router-link
            v-for="count in counts"
            :key="count.key"
            :to="count.to"
            class="text-sm rounded-md text-muted hover:text-heading focus-visible:outline-2"
          >
            <span class="font-semibold tabular text-heading">{{ count.value }}</span>
            {{ count.label }}
          </router-link>
        </div>

        <div
          class="grid gap-5 md:gap-6"
          :class="userStore.hasAbilities(ABILITIES.VIEW_INVOICE) ? 'xl:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]' : ''"
        >
          <DashboardChart class="min-w-0" />
          <BilledItemsCard v-if="userStore.hasAbilities(ABILITIES.VIEW_INVOICE)" />
        </div>

        <section
          v-if="dashboardStore.customerActivity && userStore.hasAbilities(ABILITIES.VIEW_CUSTOMER) && userStore.hasAbilities(ABILITIES.VIEW_INVOICE)"
          class="space-y-4 rounded-2xl border border-line-light bg-surface p-5 shadow-card"
          aria-labelledby="dashboard-customer-activity"
        >
          <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 id="dashboard-customer-activity" class="text-base font-semibold text-heading">{{ $t('dashboard.activity.customers') }}</h2>
            <router-link to="/admin/customers" class="text-sm font-medium text-primary-600 hover:underline">{{ $t('navigation.customers') }}</router-link>
          </div>
          <dl class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <div>
              <dt class="text-sm text-muted">{{ $t('dashboard.activity.registered') }}</dt>
              <dd class="text-2xl font-semibold tabular-nums text-heading">{{ dashboardStore.stats.totalCustomerCount }}</dd>
            </div>
            <div>
              <dt class="text-sm text-muted">{{ $t('dashboard.activity.invoiced') }}</dt>
              <dd class="text-2xl font-semibold tabular-nums text-heading">{{ dashboardStore.customerActivity.invoiced }}</dd>
            </div>
            <div>
              <dt class="text-sm text-muted">{{ $t('dashboard.activity.first_invoiced') }}</dt>
              <dd class="text-2xl font-semibold tabular-nums text-heading">{{ dashboardStore.customerActivity.first_invoiced }}</dd>
            </div>
          </dl>
          <p v-if="periodSummary" class="text-xs text-muted">{{ $t('dashboard.activity.customer_period', { period: periodSummary }) }}</p>
        </section>
        <PayablesCard v-if="userStore.hasAbilities('view-bill')" />
        <DashboardTable v-if="dashboardStore.isDashboardDataLoaded" />

        <section
          v-if="dashboardStore.upcomingRecurring?.length && userStore.hasAbilities('view-recurring-invoice')"
          class="space-y-3 rounded-2xl border border-line-light bg-surface p-5 shadow-card"
          aria-labelledby="dashboard-upcoming-recurring"
        >
          <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 id="dashboard-upcoming-recurring" class="text-base font-semibold text-heading">{{ $t('dashboard.activity.upcoming') }}</h2>
            <router-link to="/admin/invoices?view=recurring" class="text-sm font-medium text-primary-600 hover:underline">{{ $t('dashboard.activity.view_recurring') }}</router-link>
          </div>
          <ul class="divide-y divide-line-light">
            <li v-for="invoice in dashboardStore.upcomingRecurring" :key="invoice.id">
              <router-link
                :to="{ name: 'recurring-invoices.view', params: { id: invoice.id } }"
                class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 py-2.5 text-sm hover:underline"
              >
                <span class="min-w-0 break-words font-medium text-heading">{{ invoice.customer || invoice.date }}</span>
                <span v-if="invoice.customer" class="text-muted">{{ invoice.date }}</span>
                <BaseFormatMoney :amount="invoice.amount" :currency="invoice.currency" class="font-semibold text-heading" />
              </router-link>
            </li>
          </ul>
        </section>
      </template>
    </div>
  </BasePage>

  <SendInvoiceModal />
  <CreditNoteModal />
  <SendEstimateModal />
</template>
