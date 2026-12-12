<script setup lang="ts">
import { isAxiosError } from 'axios'
import { onMounted, ref } from 'vue'
import { client } from '@/scripts/api/client'

type Step = 'connection' | 'validate' | 'execute'
type Result = 'connected' | 'validated' | 'copied' | 'connection_error' | 'copy_error'

const endpoint = '/api/v1/super-admin/database-migration'
const ready = ref(false)
const busy = ref(true)
const token = ref('')
const confirmed = ref(false)
const result = ref<Result | 'request_error' | 'validation_required' | ''>('')
const detail = ref('')

onMounted(async () => {
  try {
    const { data } = await client.get<{ ready: boolean }>(endpoint)
    ready.value = data.ready
  } catch {
    result.value = 'request_error'
  } finally {
    busy.value = false
  }
})

async function run(step: Step) {
  busy.value = true
  result.value = ''
  detail.value = ''
  confirmed.value = false

  const headers = step === 'execute' ? { 'X-Migration-Validation': token.value } : {}
  token.value = ''

  try {
    const { data } = await client.post<{ result: Result; token?: string }>(`${endpoint}/${step}`, {}, { headers })
    result.value = data.result
    token.value = data.token ?? ''
  } catch (error) {
    if (isAxiosError<{ result?: Result; detail?: string }>(error)) {
      result.value = error.response?.data?.result
        ?? (step === 'execute' && error.response?.status === 409 ? 'validation_required' : 'request_error')
      detail.value = error.response?.data?.detail ?? ''
    } else {
      result.value = 'request_error'
    }
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <BaseSettingCard
    class="mt-6"
    :title="$t('database_migration.title')"
    :description="$t('database_migration.description')"
  >
    <p v-if="!ready && !busy && !result" class="mt-4 text-sm text-muted">
      {{ $t('database_migration.setup') }}
    </p>

    <div v-if="ready" class="mt-5 space-y-4">
      <div class="flex flex-wrap gap-3">
        <BaseButton variant="primary-outline" :disabled="busy" @click="run('connection')">
          {{ $t('database_migration.connection') }}
        </BaseButton>
        <BaseButton variant="primary-outline" :disabled="busy" @click="run('validate')">
          {{ $t('database_migration.validate') }}
        </BaseButton>
      </div>

      <div v-if="token" class="space-y-3 rounded-lg border border-line-default p-4">
        <label class="flex items-start gap-2 text-sm text-body">
          <input v-model="confirmed" type="checkbox" class="mt-0.5" />
          {{ $t('database_migration.confirm') }}
        </label>
        <BaseButton variant="primary" :disabled="busy || !confirmed" @click="run('execute')">
          {{ $t('database_migration.execute') }}
        </BaseButton>
      </div>
    </div>

    <div role="status" class="mt-4 text-sm text-body">
      <p v-if="busy">{{ $t('database_migration.working') }}</p>
      <p v-else-if="result">{{ $t(`database_migration.${result}`) }}</p>
      <p v-if="detail" class="mt-2 break-words text-muted">{{ detail }}</p>
    </div>
  </BaseSettingCard>
</template>
