<template>
  <BasePage v-if="!isLoading">
    <BasePageHeader :title="pageTitle">
      <BaseBreadcrumb>
        <BaseBreadcrumbItem :title="$t('general.home')" to="dashboard" />
        <BaseBreadcrumbItem
          :title="$t('administration.companies.title')"
          to="/admin/administration/companies"
        />
        <BaseBreadcrumbItem
          :title="pageTitle"
          to="#"
          active
        />
      </BaseBreadcrumb>
    </BasePageHeader>

    <form @submit.prevent="submitForm">
      <BaseCard class="mt-6">
        <BaseInputGrid class="mt-5">
          <BaseInputGroup
            :label="$t('administration.companies.company_name')"
            :error="v$.name.$error && v$.name.$errors[0].$message"
            required
          >
            <BaseInput
              v-model="formData.name"
              :invalid="v$.name.$error"
              @blur="v$.name.$touch()"
            />
          </BaseInputGroup>

          <BaseInputGroup
            :label="$t('administration.companies.owner')"
            :error="v$.owner_id.$error && v$.owner_id.$errors[0].$message"
            required
          >
            <BaseMultiselect
              v-model="formData.owner_id"
              label="name"
              :invalid="v$.owner_id.$error"
              :options="searchUsers"
              value-prop="id"
              :can-deselect="false"
              :can-clear="false"
              searchable
              :filter-results="false"
              :min-chars="0"
              :resolve-on-load="true"
              :delay="300"
              object
              track-by="name"
              @select="onOwnerSelect"
            />
          </BaseInputGroup>

          <BaseInputGroup :label="$t('settings.company_info.catalog_type')">
            <BaseMultiselect
              v-model="formData.catalog_type"
              :options="catalogOptions"
              :can-clear="false"
              :can-deselect="false"
            />
          </BaseInputGroup>
          <BaseInputGroup v-if="creating" :label="$t('settings.currencies.select_currency')" required>
            <BaseMultiselect
              v-model="formData.currency"
              :options="globalStore.currencies"
              label="name"
              value-prop="id"
              searchable
            />
          </BaseInputGroup>
          <BaseInputGroup :label="$t('settings.company_info.tax_id')">
            <BaseInput v-model="formData.tax_id" type="text" />
          </BaseInputGroup>

          <BaseInputGroup :label="$t('settings.company_info.vat_id')">
            <BaseInput v-model="formData.vat_id" type="text" />
          </BaseInputGroup>
        </BaseInputGrid>

        <BaseDivider class="my-6" />

        <h3 class="text-lg font-medium text-heading mb-4">
          {{ $t('administration.companies.address') }}
        </h3>

        <BaseInputGrid>
          <BaseInputGroup :label="$t('settings.company_info.phone')">
            <BaseInput v-model="formData.address.phone" />
          </BaseInputGroup>

          <BaseInputGroup :label="$t('settings.company_info.country')">
            <BaseMultiselect
              v-model="formData.address.country_id"
              label="name"
              :options="globalStore.countries"
              value-prop="id"
              :can-deselect="true"
              :can-clear="false"
              searchable
              track-by="name"
            />
          </BaseInputGroup>

          <BaseInputGroup :label="$t('settings.company_info.state')">
            <BaseInput v-model="formData.address.state" type="text" />
          </BaseInputGroup>

          <BaseInputGroup :label="$t('settings.company_info.city')">
            <BaseInput v-model="formData.address.city" type="text" />
          </BaseInputGroup>

          <BaseInputGroup :label="$t('settings.company_info.zip')">
            <BaseInput v-model="formData.address.zip" />
          </BaseInputGroup>

          <BaseInputGroup :label="$t('settings.company_info.address')">
            <BaseTextarea
              v-model="formData.address.address_street_1"
              rows="2"
            />
          </BaseInputGroup>
        </BaseInputGrid>

        <CompanyAppearancePicker v-model="formData.appearance" class="mt-6" />

        <BaseButton
          :loading="isSaving"
          :disabled="isSaving"
          type="submit"
          class="mt-6"
        >
          <template #left="slotProps">
            <BaseIcon
              v-if="!isSaving"
              :class="slotProps.class"
              name="ArrowDownOnSquareIcon"
            />
          </template>
          {{ $t('general.save') }}
        </BaseButton>
      </BaseCard>
    </form>
    <p v-if="saveError" role="alert" class="mt-4 text-danger">{{ saveError }}</p>
  </BasePage>

  <BaseGlobalLoader v-else />
</template>

<script setup lang="ts">
import { reactive, ref, computed, onMounted } from 'vue'
import CompanyAppearancePicker from '@/scripts/features/company/settings/components/CompanyAppearancePicker.vue'
import type { CompanyAppearance } from '@/scripts/types/domain/company'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { required, helpers } from '@vuelidate/validators'
import { useVuelidate } from '@vuelidate/core'
import { useGlobalStore } from '../../../stores/global.store'
import { useAdminStore } from '../stores/admin.store'
import { client } from '../../../api/client'
import { API } from '../../../api/endpoints'

interface OwnerOption {
  id: number
  name: string
  email: string
}

interface CompanyFormData {
  appearance: CompanyAppearance
  name: string
  catalog_type: 'products' | 'services'
  currency: number | null
  owner_id: OwnerOption | null
  vat_id: string
  tax_id: string
  address: {
    address_street_1: string
    address_street_2: string
    country_id: number | null
    state: string
    city: string
    phone: string
    zip: string
  }
}

const route = useRoute()
const router = useRouter()
const globalStore = useGlobalStore()
const adminStore = useAdminStore()
const { t } = useI18n()
const creating = computed(() => !route.params.id)
const pageTitle = computed(() => t(creating.value ? 'company_switcher.new_company' : 'administration.companies.edit_company'))
const saveError = ref('')
const catalogOptions = computed(() => [
  { value: 'products', label: t('settings.company_info.catalog_products') },
  { value: 'services', label: t('settings.company_info.catalog_services') },
])


const isLoading = ref<boolean>(true)
const isSaving = ref<boolean>(false)

const formData = reactive<CompanyFormData>({
  name: '',
  appearance: 'saldar',
  catalog_type: 'products',
  currency: null,
  owner_id: null,
  vat_id: '',
  tax_id: '',
  address: {
    address_street_1: '',
    address_street_2: '',
    country_id: null,
    state: '',
    city: '',
    phone: '',
    zip: '',
  },
})

const rules = computed(() => ({
  name: {
    required: helpers.withMessage(t('validation.required'), required),
  },
  owner_id: {
    required: helpers.withMessage(t('validation.required'), required),
  },
}))

const v$ = useVuelidate(
  rules,
  computed(() => formData)
)

onMounted(async () => {
  await globalStore.fetchCountries()
  if (creating.value) {
    await globalStore.fetchCurrencies()
    isLoading.value = false
    return
  }
  const response = await adminStore.fetchCompany(route.params.id as string)
  const company = response.data

  formData.name = company.name
  formData.appearance = company.appearance ?? 'saldar'
  formData.catalog_type = company.catalog_type ?? 'products'
  formData.vat_id = company.vat_id ?? ''
  formData.tax_id = company.tax_id ?? ''

  if (company.owner) {
    formData.owner_id = {
      id: company.owner.id,
      name: company.owner.name,
      email: company.owner.email,
    }
  }

  if (company.address) {
    formData.address.address_street_1 = company.address.address_street_1 ?? ''
    formData.address.address_street_2 = company.address.address_street_2 ?? ''
    formData.address.country_id = company.address.country_id
    formData.address.state = company.address.state ?? ''
    formData.address.city = company.address.city ?? ''
    formData.address.phone = company.address.phone ?? ''
    formData.address.zip = company.address.zip ?? ''
  }

  isLoading.value = false
})

async function searchUsers(query: string): Promise<OwnerOption[]> {
  const { data } = await client.get(API.SUPER_ADMIN_USERS, {
    params: { search: query || undefined, limit: 25 },
  })

  return (data.data as Array<{ id: number; name: string; email: string }>).map((user) => ({
    id: user.id,
    name: `${user.name} (${user.email})`,
    email: user.email,
  }))
}

function onOwnerSelect(option: OwnerOption): void {
  formData.owner_id = option
}

async function submitForm(): Promise<void> {
  v$.value.$touch()

  if (v$.value.$invalid) {
    return
  }

  isSaving.value = true

  saveError.value = ''
  const payload = {
    name: formData.name,
    owner_id: formData.owner_id?.id ?? 0,
    vat_id: formData.vat_id,
    tax_id: formData.tax_id,
    address: formData.address,
    appearance: formData.appearance,
    catalog_type: formData.catalog_type,
  }

  try {
    if (creating.value) {
      await client.post(API.SUPER_ADMIN_COMPANIES, { ...payload, currency: formData.currency })
      await globalStore.bootstrap()
    } else {
      await adminStore.updateCompany(route.params.id as string, payload)
    }
    await router.push({ name: 'admin.companies.index' })
  } catch (error) {
    const errors = (error as { response?: { data?: { errors?: Record<string, string[]> } } }).response?.data?.errors
    saveError.value = Object.values(errors ?? {}).flat().join(' ') || t('settings.company_info.company_save_error')
  } finally {
    isSaving.value = false
  }
}
</script>
