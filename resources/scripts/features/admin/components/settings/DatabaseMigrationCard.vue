<script setup lang="ts">
import { isAxiosError } from 'axios'
import { onMounted, reactive, ref, watch } from 'vue'
import { client } from '@/scripts/api/client'

type Step = 'connection' | 'validate' | 'execute'
type Result = 'connected' | 'validated' | 'copied' | 'connection_error' | 'copy_error'

const endpoint = '/api/v1/super-admin/database-migration'
const ready = ref(false)
type Destination = {
  host: string | null
  port: number | string
  database: string | null
  username: string | null
}

const preset = ref<Destination | null>(null)
const destinationKeys = ['host', 'port', 'database', 'username'] as const
const usePreset = ref(false)
const fields = reactive({ host: '', port: '5432', database: '', username: '', password: '' })

watch([fields, usePreset], () => {
  token.value = ''
  confirmed.value = false
  result.value = ''
  detail.value = ''
})
const busy = ref(true)
const token = ref('')
const confirmed = ref(false)
const result = ref<Result | 'request_error' | 'validation_required' | ''>('')
const detail = ref('')

onMounted(async () => {
  try {
    const { data } = await client.get<{ ready: boolean; preset: Destination | null }>(endpoint)
    ready.value = data.ready
    preset.value = data.preset
    usePreset.value = data.preset !== null

    if (data.preset) {
      fields.host = data.preset.host ?? ''
      fields.port = String(data.preset.port)
      fields.database = data.preset.database ?? ''
      fields.username = data.preset.username ?? ''
    }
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
    const { data } = await client.post<{ result: Result; token?: string }>(`${endpoint}/${step}`, usePreset.value ? {} : fields, { headers })
    result.value = data.result
    token.value = data.token ?? ''
  } catch (error) {
    if (isAxiosError<{ result?: Result; detail?: string; errors?: Record<string, string[]> }>(error)) {
      result.value = error.response?.data?.result
        ?? (step === 'execute' && error.response?.status === 409 ? 'validation_required' : 'request_error')
      detail.value = error.response?.data?.detail ?? Object.values(error.response?.data?.errors ?? {}).flat().join(' ')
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
      <label v-if="preset" class="flex items-center gap-2 text-sm text-body">
        <input v-model="usePreset" type="checkbox" :disabled="busy" />
        {{ $t('database_migration.use_preset') }}
      </label>
      <dl v-if="usePreset && preset" class="grid gap-4 rounded-lg border border-line-default p-4 text-sm sm:grid-cols-2">
        <div v-for="key in destinationKeys" :key="key" class="min-w-0">
          <dt class="text-muted">{{ $t(`database_migration.${key}`) }}</dt>
          <dd class="break-words text-heading">{{ preset[key] ?? '—' }}</dd>
        </div>
      </dl>
      <fieldset v-else :disabled="busy" class="grid gap-4 sm:grid-cols-2">
        <BaseInputGroup :label="$t('database_migration.host')" required>
          <BaseInput v-model="fields.host" autocomplete="off" />
        </BaseInputGroup>
        <BaseInputGroup :label="$t('database_migration.port')" required>
          <BaseInput v-model="fields.port" inputmode="numeric" />
        </BaseInputGroup>
        <BaseInputGroup :label="$t('database_migration.database')" required>
          <BaseInput v-model="fields.database" autocomplete="off" />
        </BaseInputGroup>
        <BaseInputGroup :label="$t('database_migration.username')" required>
          <BaseInput v-model="fields.username" autocomplete="off" />
        </BaseInputGroup>
        <BaseInputGroup :label="$t('database_migration.password')">
          <BaseInput v-model="fields.password" type="password" autocomplete="new-password" />
        </BaseInputGroup>
      </fieldset>
      <div class="flex flex-wrap gap-3">
        <BaseButton variant="primary-outline" :disabled="busy || (!usePreset && (!fields.host || !fields.port || !fields.database || !fields.username))" @click="run('connection')">
          {{ $t('database_migration.connection') }}
        </BaseButton>
        <BaseButton variant="primary-outline" :disabled="busy || (!usePreset && (!fields.host || !fields.port || !fields.database || !fields.username))" @click="run('validate')">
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
