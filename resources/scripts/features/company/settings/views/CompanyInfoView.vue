<script setup lang="ts">
import { reactive, ref, computed, onMounted } from 'vue'
import { bootstrapService } from '@/scripts/api/services/bootstrap.service'
import { handleApiError } from '@/scripts/utils/error-handling'
import { useI18n } from 'vue-i18n'
import { required, minLength, helpers } from '@vuelidate/validators'
import { useVuelidate } from '@vuelidate/core'
import CustomFieldInput from '@/scripts/features/shared/custom-fields/CustomFieldInput.vue'
import { useCustomFields } from '@/scripts/features/shared/custom-fields/use-custom-fields'
import type { CustomFieldValue } from '@/scripts/types/domain/custom-field'
import { useGlobalStore } from '../../../../stores/global.store'
import { useCompanyStore } from '../../../../stores/company.store'
import { useUserStore } from '../../../../stores/user.store'
import { useModalStore } from '../../../../stores/modal.store'

interface CompanyFormData {
  catalog_type: 'products' | 'services'
  name: string | null
  logo: string | null
  tax_id: string | null
  vat_id: string | null
  address: {
    address_street_1: string
    address_street_2: string
    website: string
    country_id: number | null
    state: string
    city: string
    phone: string
    zip: string
  }
}

interface FilePreview {
  image: string
}

const companyStore = useCompanyStore()
const globalStore = useGlobalStore()
const modalStore = useModalStore()
const userStore = useUserStore()
const canEditTaxId = computed(() =>
  !!userStore.currentUser && userStore.currentUser.id === companyStore.selectedCompany?.owner_id
)
const { t } = useI18n()

const isLoading = ref(true)
const isReady = ref(false)
const isSaving = ref<boolean>(false)
const yapeQr = ref<string | null>()
const qrError = ref('')
const qrPreview = computed(() =>
  yapeQr.value === undefined ? companyStore.selectedCompany?.yape_qr : yapeQr.value
)
const qrInput = ref<HTMLInputElement | null>(null)
const catalogOptions = computed(() => [
  { value: 'products', label: t('settings.company_info.catalog_products') },
  { value: 'services', label: t('settings.company_info.catalog_services') },
])


const companyForm = reactive<CompanyFormData>({
  catalog_type: companyStore.selectedCompany?.catalog_type ?? 'products',
  name: companyStore.selectedCompany?.name ?? null,
  logo: companyStore.selectedCompany?.logo ?? null,
  tax_id: companyStore.selectedCompany?.tax_id ?? null,
  vat_id: companyStore.selectedCompany?.vat_id ?? null,
  address: {
    address_street_1: companyStore.selectedCompany?.address?.address_street_1 ?? '',
    address_street_2: companyStore.selectedCompany?.address?.address_street_2 ?? '',
    website: companyStore.selectedCompany?.address?.website ?? '',
    country_id: companyStore.selectedCompany?.address?.country_id ?? null,
    state: companyStore.selectedCompany?.address?.state ?? '',
    city: companyStore.selectedCompany?.address?.city ?? '',
    phone: companyStore.selectedCompany?.address?.phone ?? '',
    zip: companyStore.selectedCompany?.address?.zip ?? '',
  },
})

const isPeruvianCompany = computed(() =>
  globalStore.countries.some(country => country.id === companyForm.address.country_id && country.code === 'PE')
)

const customFieldScope = 'companyCustomFields'

const customFieldHolder = reactive({
  company: {
    customFields: [] as CustomFieldValue[],
    fields: (companyStore.selectedCompany?.fields ?? []) as CustomFieldValue[],
  },
})

const customFields = useCustomFields({
  store: customFieldHolder,
  storeProp: 'company',
  type: 'Company',
  // A company always exists, so its answers are always being edited.
  isEdit: () => true,
})

const previewLogo = ref<FilePreview[]>([])
const logoFileBlob = ref<string | null>(null)
const logoFileName = ref<string | null>(null)
const isCompanyLogoRemoved = ref<boolean>(false)

onMounted(async () => {
  try {
    const { data } = await bootstrapService.getCurrentCompany()
    if (companyStore.selectedCompany?.id !== data.id) return

    companyStore.selectedCompany = data
    companyForm.catalog_type = data.catalog_type ?? 'products'
    companyForm.name = data.name
    companyForm.logo = data.logo
    companyForm.tax_id = data.tax_id
    companyForm.vat_id = data.vat_id
    for (const key of Object.keys(companyForm.address) as (keyof CompanyFormData['address'])[]) {
      if (key === 'country_id') {
        companyForm.address.country_id = data.address?.country_id ?? null
      } else {
        companyForm.address[key] = data.address?.[key] ?? ''
      }
    }
    customFieldHolder.company.fields = data.fields ?? []
    if (data.logo) previewLogo.value = [{ image: data.logo }]
    isReady.value = true
  } catch (error) {
    handleApiError(error)
  } finally {
    isLoading.value = false
  }
})

const rules = computed(() => ({
  name: {
    required: helpers.withMessage(t('validation.required'), required),
    minLength: helpers.withMessage(t('validation.name_min_length'), minLength(3)),
  },
  address: {
    country_id: {
      required: helpers.withMessage(t('validation.required'), required),
    },
  },
}))

const v$ = useVuelidate(
  rules,
  computed(() => companyForm)
)

globalStore.fetchCountries()

function onFileInputChange(
  _fileName: string,
  file: string,
  _fileCount: number,
  fileList: { name: string }
): void {
  logoFileName.value = fileList.name
  logoFileBlob.value = file
}

function onFileInputRemove(): void {
  logoFileBlob.value = null
  isCompanyLogoRemoved.value = true
}

function selectYapeQr(file?: File): void {
  if (!file) return

  if (!['image/png', 'image/jpeg'].includes(file.type) || file.size > 44000) {
    qrError.value = t('settings.company_info.yape_qr_format')
    return
  }

  qrError.value = ''
  const reader = new FileReader()
  reader.onload = () => { yapeQr.value = String(reader.result) }
  reader.readAsDataURL(file)
}

async function updateCompanyData(): Promise<void> {
  v$.value.$touch()
  if (v$.value.$invalid) return

  isSaving.value = true

  try {
    const res = await companyStore.updateCompany({
      catalog_type: companyForm.catalog_type,
      ...(yapeQr.value !== undefined ? { yape_qr: yapeQr.value } : {}),
      name: companyForm.name ?? '',
      ...(canEditTaxId.value ? { tax_id: companyForm.tax_id } : {}),
      vat_id: companyForm.vat_id,
      address: companyForm.address,
      customFields: customFieldHolder.company.customFields,
    })

    if (res.data) {
      yapeQr.value = undefined
      if (logoFileBlob.value || isCompanyLogoRemoved.value) {
        const logoData = new FormData()

        if (logoFileBlob.value) {
          logoData.append(
            'company_logo',
            JSON.stringify({
              name: logoFileName.value,
              data: logoFileBlob.value,
            })
          )
        }
        logoData.append('is_company_logo_removed', String(isCompanyLogoRemoved.value))

        await companyStore.updateCompanyLogo(logoData)
        logoFileBlob.value = null
        isCompanyLogoRemoved.value = false
      }
    }
  } finally {
    isSaving.value = false
  }
}
</script>

<template>
  <form v-if="isReady" @submit.prevent="updateCompanyData">
    <BaseSettingCard
      :title="$t('settings.company_info.company_info')"
      :description="$t('settings.company_info.section_description')"
    >
      <BaseInputGrid class="mt-5">
        <BaseInputGroup :label="$t('settings.company_info.company_logo')">
          <BaseFileUploader
            v-model="previewLogo"
            base64
            @change="onFileInputChange"
            @remove="onFileInputRemove"
          />
        </BaseInputGroup>
        <BaseInputGroup
          :label="$t('settings.company_info.yape_qr')"
          :error="qrError"
        >
          <div
            class="relative flex min-h-[100px] w-full flex-col items-center justify-center rounded-md border border-dashed border-line-strong bg-surface-secondary p-3 text-center text-xs text-subtle has-[input:focus-visible]:ring-2 has-[input:focus-visible]:ring-focus hover:bg-hover"
          >
            <input
              ref="qrInput"
              class="absolute inset-0 z-10 size-full cursor-pointer opacity-0"
              type="file"
              accept="image/png,image/jpeg"
              :aria-label="$t('settings.company_info.upload_yape_qr')"
              @dragover.prevent
              @drop.prevent="selectYapeQr($event.dataTransfer?.files[0])"
              @change="selectYapeQr(($event.target as HTMLInputElement).files?.[0]); ($event.target as HTMLInputElement).value = ''"
            />
            <div v-if="qrPreview" class="pointer-events-none relative z-20 my-1">
              <img
                :src="qrPreview"
                :alt="$t('settings.company_info.yape_qr')"
                class="pointer-events-none size-24 rounded border border-line-default object-contain"
              />
              <button
                type="button"
                class="pointer-events-auto absolute -bottom-2 -end-2 flex size-7 items-center justify-center rounded-full border border-line-default bg-surface text-body hover:bg-hover"
                :aria-label="$t('settings.company_info.remove_yape_qr')"
                @click="yapeQr = null; qrError = ''"
              >
                <BaseIcon name="XMarkIcon" class="size-4" />
              </button>
            </div>
            <BaseIcon v-else name="CloudArrowUpIcon" class="mb-2 size-5" />
            <p v-if="!qrPreview">
              {{ $t('general.file_upload.drag_a_file') }}
              <button
                type="button"
                class="relative z-20 text-primary-500 hover:underline"
                @click="qrInput?.click()"
              >
                {{ $t('general.file_upload.browse') }}
              </button>
              {{ $t('general.file_upload.to_choose') }}
            </p>
          </div>
          <p class="mt-1 text-sm text-muted">{{ $t('settings.company_info.yape_qr_format') }}</p>
        </BaseInputGroup>
      </BaseInputGrid>

      <BaseInputGrid class="mt-5">
        <BaseInputGroup
          :label="$t('settings.company_info.company_name')"
          :error="v$.name.$error && v$.name.$errors[0]?.$message"
          required
        >
          <BaseInput
            v-model="companyForm.name"
            :invalid="v$.name.$error"
            @blur="v$.name.$touch()"
          />
        </BaseInputGroup>

        <BaseInputGroup :label="$t('settings.company_info.catalog_type')">
            <BaseMultiselect
              v-model="companyForm.catalog_type"
              :options="catalogOptions"
              :can-clear="false"
              :can-deselect="false"
            />
          </BaseInputGroup>
        <BaseInputGroup :label="$t('settings.company_info.phone')">
          <BaseInput v-model="companyForm.address.phone" />
        </BaseInputGroup>

        <BaseInputGroup
          :label="$t('settings.company_info.country')"
          :error="
            v$.address.country_id.$error &&
            v$.address.country_id.$errors[0]?.$message
          "
          required
        >
          <BaseMultiselect
            v-model="companyForm.address.country_id"
            label="name"
            :invalid="v$.address.country_id.$error"
            :options="globalStore.countries"
            value-prop="id"
            :can-deselect="true"
            :can-clear="false"
            searchable
            track-by="name"
          />
        </BaseInputGroup>

        <BaseInputGroup :label="$t('settings.company_info.state')">
          <BaseInput v-model="companyForm.address.state" name="state" type="text" />
        </BaseInputGroup>

        <BaseInputGroup :label="$t('settings.company_info.city')">
          <BaseInput v-model="companyForm.address.city" type="text" />
        </BaseInputGroup>

        <BaseInputGroup :label="$t('settings.company_info.zip')">
          <BaseInput v-model="companyForm.address.zip" />
        </BaseInputGroup>

        <div class="md:col-span-2">
          <BaseInputGroup :label="$t('settings.company_info.address')">
            <BaseTextarea v-model="companyForm.address.address_street_1" rows="2" />
          </BaseInputGroup>
          <BaseTextarea
            v-model="companyForm.address.address_street_2"
            :aria-label="$t('general.street_2')"
            rows="2"
            class="mt-2"
          />
        </div>

        <BaseInputGroup :label="isPeruvianCompany ? 'RUC' : $t('settings.company_info.tax_id')">
          <BaseInput v-model="companyForm.tax_id" type="text" :disabled="!canEditTaxId" />
        </BaseInputGroup>

        <BaseInputGroup :label="$t('settings.company_info.vat_id')">
          <BaseInput v-model="companyForm.vat_id" type="text" />
        </BaseInputGroup>

        <CustomFieldInput
          v-for="field in customFields"
          :key="field.id"
          :custom-field-scope="customFieldScope"
          :field="field"
        />
      </BaseInputGrid>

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
        {{ $t('settings.company_info.save') }}
      </BaseButton>

    </BaseSettingCard>
  </form>
  <p v-else-if="isLoading" role="status" class="text-muted">{{ $t('general.loading') }}</p>
</template>
