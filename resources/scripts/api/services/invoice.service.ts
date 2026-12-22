import { client } from '../client'
import { API } from '../endpoints'
import type {
  Invoice,
  InvoiceTableRow,
  CreateInvoicePayload,
  CreateCreditNotePayload,
} from '@/scripts/types/domain/invoice'
import type {
  ApiResponse,
  PaginatedResponse,
  ListParams,
  DateRangeParams,
  NextNumberResponse,
  DeletePayload,
} from '@/scripts/types/api'

export interface InvoiceListParams extends ListParams, DateRangeParams {
  status?: string
  customer_id?: number
}

export interface InvoiceListMeta {
  current_page: number
  last_page: number
  per_page: number
  total: number
  invoice_total_count: number
}

export interface InvoiceListResponse<Row = Invoice> {
  data: Row[]
  meta: InvoiceListMeta
}

export interface SendInvoicePayload {
  id: number
  subject?: string | null
  body?: string | null
  from?: string | null
  to?: string | null
  cc?: string | null
  bcc?: string | null
}

export interface InvoiceMailDefaults extends Omit<SendInvoicePayload, 'id'> {
  document: {
    number: string
    balance: string
    dueDate: string | null
    attachPdf: boolean
    paymentRecipients: Record<string, string>
  }
}

export interface InvoiceStatusPayload {
  id: number
  status: string
}

export interface SendPreviewParams {
  id: number
  from?: string | null
  to?: string | null
  cc?: string | null
  bcc?: string | null
  subject?: string | null
  body?: string | null
}

export interface InvoiceTemplate {
  name: string
  label?: string
  path: string
  thumbnail?: string | null
}

export interface InvoiceTemplatesResponse {
  invoiceTemplates: InvoiceTemplate[]
}

export const invoiceService = {
  async list(params?: InvoiceListParams): Promise<InvoiceListResponse> {
    const { data } = await client.get(API.INVOICES, { params })
    return data
  },

  async listTable(params: InvoiceListParams): Promise<InvoiceListResponse<InvoiceTableRow>> {
    const { data } = await client.get(API.INVOICES, { params: { ...params, view: 'table' } })
    return data
  },

  async get(id: number, signal?: AbortSignal): Promise<ApiResponse<Invoice>> {
    const { data } = await client.get(`${API.INVOICES}/${id}`, { signal })
    return data
  },

  async create(payload: CreateInvoicePayload): Promise<ApiResponse<Invoice>> {
    const { data } = await client.post(API.INVOICES, payload)
    return data
  },

  async update(id: number, payload: Partial<CreateInvoicePayload>): Promise<ApiResponse<Invoice>> {
    const { data } = await client.put(`${API.INVOICES}/${id}`, payload)
    return data
  },

  async delete(payload: DeletePayload): Promise<{ success: boolean }> {
    const { data } = await client.post(API.INVOICES_DELETE, payload)
    return data
  },

  async shareLink(id: number): Promise<string> {
    const { data } = await client.post<{ url: string }>(`${API.INVOICES}/${id}/share-link`)
    return data.url
  },

  async send(payload: SendInvoicePayload): Promise<ApiResponse<Invoice>> {
    const { data } = await client.post(`${API.INVOICES}/${payload.id}/send`, payload)
    return data
  },

  async sendDefaults(id: number): Promise<InvoiceMailDefaults> {
    const { data } = await client.get(`${API.INVOICES}/${id}/send/defaults`)
    return data
  },

  async sendPreview(params: SendPreviewParams): Promise<ApiResponse<string>> {
    const { data } = await client.get(`${API.INVOICES}/${params.id}/send/preview`, { params })
    return data
  },

  async clone(id: number): Promise<ApiResponse<Invoice>> {
    const { data } = await client.post(`${API.INVOICES}/${id}/clone`)
    return data
  },

  async convertToEstimate(id: number): Promise<ApiResponse<Record<string, unknown>>> {
    const { data } = await client.post(`${API.INVOICES}/${id}/convert-to-estimate`)
    return data
  },

  /**
   * Credit an invoice. Omitting `payload.items` reverses every remaining
   * quantity; supplying them credits only those lines.
   */
  async createCreditNote(
    id: number,
    payload?: CreateCreditNotePayload,
  ): Promise<ApiResponse<Invoice>> {
    const { data } = await client.post(`${API.INVOICES}/${id}/credit-note`, payload ?? {})
    return data
  },

  async changeStatus(payload: InvoiceStatusPayload): Promise<ApiResponse<Invoice>> {
    const { data } = await client.post(`${API.INVOICES}/${payload.id}/status`, payload)
    return data
  },

  async getNextNumber(params?: { key?: string }): Promise<NextNumberResponse> {
    const { data } = await client.get(API.NEXT_NUMBER, { params: { key: 'invoice', ...params } })
    return data
  },

  async getTemplates(previews = true): Promise<InvoiceTemplatesResponse> {
    const { data } = await client.get(API.INVOICE_TEMPLATES, { params: { previews: previews ? 1 : 0 } })
    return data
  },
}
