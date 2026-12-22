<template>
  <BasePage>
    <BasePageHeader :title="$t('administration.companies.title')">
      <BaseBreadcrumb>
        <BaseBreadcrumbItem :title="$t('general.home')" to="dashboard" />
        <BaseBreadcrumbItem
          :title="$t('administration.companies.title')"
          to="#"
          active
        />
      </BaseBreadcrumb>

      <template #actions>
        <div class="flex flex-wrap items-center justify-end gap-3">
          <BaseButton @click="$router.push({ name: 'admin.companies.create' })">
            {{ $t('company_switcher.add_new_company') }}
          </BaseButton>
          <BaseButton
            variant="primary-outline"
            :aria-expanded="showFilters"
            @click="toggleFilter"
          >
            {{ $t('general.filter') }}
            <template #right="slotProps">
              <BaseIcon
                v-if="!showFilters"
                name="FunnelIcon"
                :class="slotProps.class"
              />
              <BaseIcon v-else name="XMarkIcon" :class="slotProps.class" />
            </template>
          </BaseButton>
        </div>
      </template>
    </BasePageHeader>

    <BaseFilterWrapper :show="showFilters" @clear="clearFilter">
      <BaseInputGroup
        :label="$t('administration.companies.company_name')"
        class="flex-1"
      >
        <BaseInput
          v-model="filters.search"
          type="text"
          name="search"
          autocomplete="off"
        />
      </BaseInputGroup>
    </BaseFilterWrapper>

    <BaseEmptyPlaceholder
      v-show="showEmptyScreen"
      icon="BuildingOfficeIcon"
      :title="$t('administration.companies.no_companies')"
      :description="$t('administration.companies.list_description')"
    />

    <div v-show="!showEmptyScreen" class="relative table-container">
      <BaseTable
        ref="tableRef"
        :data="fetchData"
        :columns="companyTableColumns"
        :row-to="companyLink"
      >
        <template #cell-name="{ row }">
          <router-link
            :to="{
              name: 'admin.companies.edit',
              params: { id: row.data.id },
            }"
            class="font-medium text-heading hover:text-primary-600"
          >
            {{ row.data.name }}
          </router-link>
        </template>

        <template #cell-owner="{ row }">
          <span v-if="row.data.owner">{{ row.data.owner.name }}</span>
          <span v-else class="text-subtle">-</span>
        </template>

        <template #cell-owner_email="{ row }">
          <span v-if="row.data.owner">{{ row.data.owner.email }}</span>
          <span v-else class="text-subtle">-</span>
        </template>

        <template #cell-actions="{ row }">
          <AdminCompanyDropdown
            :row="row.data"
            @delete="companyToDelete = row.data; confirmationName = ''; deleteError = ''"
          />
        </template>
      </BaseTable>
    </div>
    <BaseModal :show="Boolean(companyToDelete)" @close="closeDelete">
      <form class="space-y-4 p-6" @submit.prevent="deleteCompany">
        <h2 class="text-lg font-semibold text-heading">{{ $t('settings.company_info.are_you_absolutely_sure') }}</h2>
        <p class="text-sm text-body">{{ $t('settings.company_info.delete_company_modal_desc', { company: companyToDelete?.name }) }}</p>
        <BaseInputGroup :label="$t('settings.company_info.delete_company_modal_label', { company: companyToDelete?.name })">
          <BaseInput v-model="confirmationName" autocomplete="off" />
        </BaseInputGroup>
        <p v-if="deleteError" role="alert" class="text-sm text-danger">{{ deleteError }}</p>
        <div class="flex justify-end gap-3">
          <BaseButton type="button" variant="primary-outline" @click="closeDelete">{{ $t('general.cancel') }}</BaseButton>
          <BaseButton type="submit" variant="danger" :loading="deleting" :disabled="deleting || confirmationName !== companyToDelete?.name">
            {{ $t('general.delete') }}
          </BaseButton>
        </div>
      </form>
    </BaseModal>
  </BasePage>
</template>

<script setup lang="ts">
import type { ColumnDef } from '@/scripts/components/table/DataTable.vue'
import { computed, ref, reactive, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useAdminStore } from '../stores/admin.store'
import { client } from '@/scripts/api/client'
import { API } from '@/scripts/api/endpoints'
import { useGlobalStore } from '@/scripts/stores/global.store'
import AdminCompanyDropdown from '../components/AdminCompanyDropdown.vue'
import type { Company } from '../../../types/domain/company'

type TableColumn = Omit<ColumnDef, 'label'> & { label?: string }

interface FetchParams {
  page: number
  filter: Record<string, unknown>
  sort: { fieldName: string; order: string }
}

interface TableResult {
  data: Company[]
  pagination: {
    totalPages: number
    currentPage: number
    totalCount: number
    limit: number
  }
}

const adminStore = useAdminStore()
const { t } = useI18n()

const globalStore = useGlobalStore()
const companyToDelete = ref<Company | null>(null)
const confirmationName = ref('')
const deleteError = ref('')
const deleting = ref(false)

function closeDelete(): void {
  if (!deleting.value) companyToDelete.value = null
}

async function deleteCompany(): Promise<void> {
  const company = companyToDelete.value
  if (!company || company.name !== confirmationName.value || deleting.value) return

  deleting.value = true
  deleteError.value = ''
  try {
    await client.delete(`${API.SUPER_ADMIN_COMPANIES}/${company.id}`, { data: { name: confirmationName.value } })
    companyToDelete.value = null
    refreshTable()
    await globalStore.bootstrap()
  } catch {
    deleteError.value = t('settings.company_info.company_delete_error')
  } finally {
    deleting.value = false
  }
}

const showFilters = ref<boolean>(false)
const isFetchingInitialData = ref<boolean>(true)
const tableRef = ref<{ refresh: () => void } | null>(null)

const filters = reactive({
  search: '',
})

const companyTableColumns = computed<TableColumn[]>(() => [
  {
    key: 'name',
    label: t('administration.companies.company_name'),
    thClass: 'extra',
    tdClass: 'font-medium text-heading',
    mobile: 'title',
  },
  {
    key: 'owner',
    label: t('administration.companies.owner'),
    sortable: false,
    mobile: 'subtitle',
  },
  {
    key: 'owner_email',
    label: t('general.email'),
    sortable: false,
    mobile: 'subtitle',
  },
  {
    key: 'actions',
    tdClass: 'text-end text-sm font-medium',
    sortable: false,
    mobile: 'actions',
  },
])

function companyLink(row: { id?: number | string }): string {
  return `/admin/administration/companies/${row.id}/edit`
}

const showEmptyScreen = computed<boolean>(() => {
  return !adminStore.totalCompanies && !isFetchingInitialData.value
})

watch(
  filters,
  () => {
    refreshTable()
  },
  { deep: true }
)

function refreshTable(): void {
  tableRef.value?.refresh()
}

async function fetchData({ page, sort }: FetchParams): Promise<TableResult> {
  const params = {
    search: filters.search || '',
    orderByField: sort.fieldName || 'name',
    orderBy: sort.order || 'asc',
    page,
  }

  isFetchingInitialData.value = true

  const response = await adminStore.fetchCompanies({ ...params, view: 'table' })

  isFetchingInitialData.value = false

  return {
    data: response.data,
    pagination: {
      totalPages: response.meta.last_page,
      currentPage: page,
      totalCount: response.meta.total,
      limit: 10,
    },
  }
}

function clearFilter(): void {
  filters.search = ''
}

function toggleFilter(): void {
  if (showFilters.value) {
    clearFilter()
  }
  showFilters.value = !showFilters.value
}
</script>
