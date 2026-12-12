<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { dashboardService } from '@/scripts/api/services/dashboard.service'
import { useCompanyStore } from '@/scripts/stores/company.store'
import { useUserStore } from '../../../../stores/user.store'
import { useDashboardStore } from '../store'
import InvoiceDropdown from '@/scripts/features/company/invoices/components/InvoiceDropdown.vue'

import type { ColumnDef } from '@/scripts/components/table/DataTable.vue'

type TableColumn = Omit<ColumnDef, 'label'> & { label?: string }

const ABILITIES = {
  VIEW_INVOICE: 'view-invoice',
  CREATE_INVOICE: 'create-invoice',
  EDIT_INVOICE: 'edit-invoice',
  DELETE_INVOICE: 'delete-invoice',
  SEND_INVOICE: 'send-invoice',
  CREATE_PAYMENT: 'create-payment',
  VIEW_PAYMENT: 'view-payment',
  CREATE_ESTIMATE: 'create-estimate',
} as const

const dashboardStore = useDashboardStore()
const companyStore = useCompanyStore()
const { t } = useI18n()
const userStore = useUserStore()

const invoiceTableComponent = ref<InstanceType<typeof Object> | null>(null)

const dueInvoiceColumns = computed<TableColumn[]>(() => [
  {
    key: 'user',
    label: t('dashboard.recent_invoices_card.customer'),
    sortable: false,
    mobile: 'title',
  },
  {
    key: 'formattedDueDate',
    label: t('dashboard.recent_invoices_card.due_on'),
    sortable: false,
    mobile: 'subtitle',
  },
  {
    key: 'due_amount',
    label: t('dashboard.recent_invoices_card.amount_due'),
    align: 'end',
    sortable: false,
    mobile: 'trailing',
  },
  {
    key: 'actions',
    tdClass: 'text-end text-sm font-medium w-12',
    thClass: 'text-end',
    sortable: false,
    mobile: 'actions',
  },
])

const recentPaymentColumns = computed<TableColumn[]>(() => [
  { key: 'customer', label: t('dashboard.recent_invoices_card.customer'), sortable: false, mobile: 'title' },
  { key: 'date', label: t('payments.date'), sortable: false, mobile: 'subtitle' },
  { key: 'method', label: t('payments.payment_mode'), sortable: false, mobile: 'trailing-sub' },
  { key: 'amount', label: t('payments.amount'), align: 'end', sortable: false, mobile: 'trailing' },
])

function tablePage<T>(data: T[], totalCount: number, page: number) {
  return { data, pagination: { currentPage: page, totalPages: Math.ceil(totalCount / 5), totalCount, count: data.length, limit: 5 } }
}

const loadDueInvoices = computed(() => {
  const firstPage = tablePage(dashboardStore.recentDueInvoices, dashboardStore.recentDueInvoicesTotal, 1)
  return async ({ page }: { page: number }) => {
    if (page === 1) return firstPage

    const result = await dashboardService.load({ due_page: page })
    return tablePage(result.recent_due_invoices, result.recent_due_invoices_total, page)
  }
})

const loadRecentPayments = computed(() => {
  const firstPage = tablePage(dashboardStore.recentPayments, dashboardStore.recentPaymentsTotal, 1)
  return async ({ page }: { page: number }) => {
    if (page === 1) return firstPage

    const result = await dashboardService.load({ payments_page: page })
    return tablePage(result.recent_payments, result.recent_payments_total, page)
  }
})

function invoiceLink(row: { id?: number | string }): string {
  return `/admin/invoices/${row.id}/view`
}

function paymentLink(row: { id?: number | string }): string {
  return `/admin/payments/${row.id}/view`
}

function hasAtleastOneInvoiceAbility(): boolean {
  return userStore.hasAbilities([
    ABILITIES.DELETE_INVOICE,
    ABILITIES.EDIT_INVOICE,
    ABILITIES.VIEW_INVOICE,
    ABILITIES.SEND_INVOICE,
  ])
}

// Invoice ability props
const canViewInvoice = computed(() => userStore.hasAbilities(ABILITIES.VIEW_INVOICE))
const canCreateInvoice = computed(() => userStore.hasAbilities(ABILITIES.CREATE_INVOICE))
const canEditInvoice = computed(() => userStore.hasAbilities(ABILITIES.EDIT_INVOICE))
const canDeleteInvoice = computed(() => userStore.hasAbilities(ABILITIES.DELETE_INVOICE))
const canSendInvoice = computed(() => userStore.hasAbilities(ABILITIES.SEND_INVOICE))
const canCreatePayment = computed(() => userStore.hasAbilities(ABILITIES.CREATE_PAYMENT))

const canCreateEstimate = computed(() => userStore.hasAbilities(ABILITIES.CREATE_ESTIMATE))
</script>

<template>
  <div>
    <div class="grid grid-cols-1 gap-5 md:gap-6 xl:grid-cols-2">
      <!-- Due Invoices -->
      <div
        v-if="userStore.hasAbilities(ABILITIES.VIEW_INVOICE)"
        class="due-invoices"
      >
        <div class="flex items-center justify-between mb-3">
          <h2 class="flex items-center gap-2.5 font-semibold text-section text-heading">
            <span class="flex items-center justify-center w-8 h-8 rounded-lg bg-surface-secondary text-muted" aria-hidden="true">
              <BaseIcon name="DocumentTextIcon" class="w-4.5 h-4.5" />
            </span>
            {{ $t('dashboard.recent_invoices_card.title') }}
          </h2>

          <router-link
            to="/admin/invoices"
            class="text-sm font-medium rounded-md text-primary-600 hover:text-primary-700 focus-visible:outline-2"
          >
            {{ $t('dashboard.recent_invoices_card.view_all') }}
          </router-link>
        </div>

        <BaseTable
          :key="companyStore.selectedCompany?.id"
          :data="loadDueInvoices"
          :columns="dueInvoiceColumns"
          :row-to="invoiceLink"
        >
          <template #cell-user="{ row }">
            <router-link
              :to="{ path: `invoices/${row.data.id}/view` }"
              class="font-medium text-heading hover:text-primary-600"
            >
              {{ row.data.customer?.name ?? "-" }}
            </router-link>
          </template>

          <template #cell-due_amount="{ row }">
            <BaseFormatMoney
              :amount="row.data.due_amount"
              :currency="row.data.customer?.currency"
            />
          </template>

          <template
            v-if="hasAtleastOneInvoiceAbility()"
            #cell-actions="{ row }"
          >
            <InvoiceDropdown
              :row="row.data"
              :table="invoiceTableComponent"
              :can-edit="canEditInvoice"
              :can-view="canViewInvoice"
              :can-create="canCreateInvoice"
              :can-delete="canDeleteInvoice"
              :can-send="canSendInvoice"
              :can-create-payment="canCreatePayment"
              :can-create-estimate="canCreateEstimate"
            />
          </template>
          <template #empty>
            <BaseEmptyPlaceholder
              compact
              art="due"
              :ghost="3"
              :title="$t('dashboard.recent_invoices_card.empty_title')"
              :description="$t('dashboard.recent_invoices_card.empty_description')"
            >
              <template v-if="userStore.hasAbilities(ABILITIES.CREATE_INVOICE)" #actions>
                <BaseButton size="sm" variant="primary-outline" @click="$router.push('/admin/invoices/create')">
                  <template #left="slotProps">
                    <BaseIcon name="PlusIcon" :class="slotProps.class" />
                  </template>
                  {{ $t('invoices.new_invoice') }}
                </BaseButton>
              </template>
            </BaseEmptyPlaceholder>
          </template>
        </BaseTable>
      </div>

      <div v-if="userStore.hasAbilities(ABILITIES.VIEW_PAYMENT)">
        <div class="flex items-center justify-between mb-3">
          <h2 class="flex items-center gap-2.5 font-semibold text-section text-heading">
            <span class="flex items-center justify-center w-8 h-8 rounded-lg bg-surface-secondary text-muted" aria-hidden="true">
              <BaseIcon name="BanknotesIcon" class="w-4.5 h-4.5" />
            </span>
            {{ $t('dashboard.activity.recent_payments') }}
          </h2>

          <router-link
            to="/admin/payments"
            class="text-sm font-medium rounded-md text-primary-600 hover:text-primary-700 focus-visible:outline-2"
          >
            {{ $t('dashboard.recent_invoices_card.view_all') }}
          </router-link>
        </div>

        <BaseTable
          :key="companyStore.selectedCompany?.id"
          :data="loadRecentPayments"
          :columns="recentPaymentColumns"
          :row-to="paymentLink"
        >
          <template #cell-method="{ row }">{{ row.data.method ?? '—' }}</template>

          <template #cell-amount="{ row }">
            <BaseFormatMoney :amount="row.data.amount" :currency="row.data.currency" />
          </template>

          <template #empty>
            <BaseEmptyPlaceholder compact :title="$t('payments.no_payments')" />
          </template>
        </BaseTable>
      </div>
    </div>
  </div>
</template>
