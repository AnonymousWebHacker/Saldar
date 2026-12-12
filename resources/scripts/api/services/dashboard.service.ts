import { client } from '../client'
import { API } from '../endpoints'
import type { PurchasePayables } from '@/scripts/types/domain/purchase'

export interface DashboardParams {
  due_page?: number
  payments_page?: number
  hourly_timezone?: string
  previous_year?: number
  from_date?: string
  to_date?: string
}

/** The dates the money chart covers, and whether it counts by day or month */
export interface ResolvedPeriod {
  from: string
  to: string
  granularity: 'hour' | 'day' | 'month'
}

export interface ChartData {
  months: string[]
  invoice_totals: number[]
  expense_totals: number[]
  receipt_totals: number[]
  net_income_totals: number[]
}

export interface ReceivablesSummary {
  outstanding: number
  outstanding_count: number
  overdue: number
  overdue_count: number
  due_soon: number
  due_later: number
}

export interface DashboardBilledItem {
  name: string
  amount: number
}

export interface UpcomingRecurringInvoice {
  id: number
  customer: string | null
  date: string
  amount: number
  currency: import('@/scripts/utils/format-money').CurrencyConfig | null
}

export interface DashboardResponse {
  customer_activity?: { invoiced: number; first_invoiced: number } | null
  billed_items?: DashboardBilledItem[]
  other_billed_items?: number | null
  upcoming_recurring?: UpcomingRecurringInvoice[] | null
  total_amount_due: number
  receivables?: ReceivablesSummary
  payables?: PurchasePayables | null
  total_customer_count: number
  total_invoice_count: number
  total_estimate_count: number
  chart_data: ChartData
  total_sales: string
  total_receipts: string
  total_expenses: string
  total_net_income: string
  period?: ResolvedPeriod
  recent_due_invoices: Array<{
    id: number
    invoice_number: string
    due_amount: number
    formatted_due_date: string
    customer?: {
      id: number
      name: string
    }
  }>
  recent_due_invoices_total: number
  recent_payments_total: number
  recent_payments: Array<{ id: number; customer: string | null; date: string; amount: number; method: string | null; currency: UpcomingRecurringInvoice['currency'] }>
  recent_estimates: Array<{
    id: number
    estimate_number: string
    total: number
    status: string
    customer?: {
      id: number
      name: string
    }
  }>
}

export const dashboardService = {
  async dueInvoices(page: number): Promise<Pick<DashboardResponse, 'recent_due_invoices' | 'recent_due_invoices_total'>> {
    const { data } = await client.get(API.DASHBOARD, { params: { section: 'due_invoices', due_page: page } })
    return data
  },

  async recentPayments(page: number): Promise<Pick<DashboardResponse, 'recent_payments' | 'recent_payments_total'>> {
    const { data } = await client.get(API.DASHBOARD, { params: { section: 'recent_payments', payments_page: page } })
    return data
  },

  async load(params?: DashboardParams): Promise<DashboardResponse> {
    const { data } = await client.get(API.DASHBOARD, { params })
    return data
  },
}
