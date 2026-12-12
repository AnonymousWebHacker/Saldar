<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { client } from '@/scripts/api/client'

interface ActiveDatabase {
  switch_enabled: boolean
  can_restore: boolean
  preset_available: boolean
  driver: string
  version: string | null
  database: string
  host: string | null
  port: number | string | null
  username: string | null
}

const engines: Record<string, string> = {
  sqlite: 'SQLite',
  pgsql: 'PostgreSQL',
  mysql: 'MySQL',
  mariadb: 'MariaDB',
  sqlsrv: 'SQL Server',
}

const endpoint = '/api/v1/super-admin/active-database'
const database = ref<ActiveDatabase | null>(null)
const editing = ref(false)
const restoring = ref(false)
const usePreset = ref(false)
const tested = ref(false)
const busy = ref(false)
const result = ref('')
const fields = reactive({ host: '', port: '5432', database: '', username: '', password: '' })
const valid = computed(() => usePreset.value || Boolean(fields.host && fields.port && fields.database && fields.username))

watch([fields, usePreset], () => {
  tested.value = false
  result.value = ''
})

function openEditor() {
  const active = database.value
  if (!active) return

  usePreset.value = active.driver === 'sqlite' && active.preset_available
  if (active.driver === 'pgsql') {
    fields.host = active.host ?? ''
    fields.port = String(active.port ?? 5432)
    fields.database = active.database
    fields.username = active.username ?? ''
  }
  editing.value = true
}

async function run(action: 'test' | 'change' | 'restore') {
  busy.value = true
  result.value = ''
  if (action === 'test') tested.value = false

  try {
    await client.post(`${endpoint}/${action}`, action === 'restore' || usePreset.value ? {} : fields)
    if (action === 'test') {
      tested.value = true
      result.value = 'test_ok'
    } else {
      window.location.reload()
    }
  } catch {
    result.value = action === 'restore' ? 'restore_error' : 'change_error'
    tested.value = false
  } finally {
    busy.value = false
  }
}

const failed = ref(false)
const remoteDetails = ['host', 'port', 'username'] as const

onMounted(async () => {
  try {
    const { data } = await client.get<ActiveDatabase>(endpoint)
    database.value = data
  } catch {
    failed.value = true
  }
})
</script>

<template>
  <BaseSettingCard class="mt-6" :title="$t('active_database.title')">
    <dl v-if="database" class="mt-4 grid gap-4 text-sm sm:grid-cols-2">
      <div>
        <dt class="text-muted">{{ $t('active_database.driver') }}</dt>
        <dd class="font-medium text-heading">{{ engines[database.driver] ?? database.driver }}</dd>
      </div>
      <div>
        <dt class="text-muted">{{ $t('active_database.version') }}</dt>
        <dd class="font-medium text-heading">{{ database.version ?? '—' }}</dd>
      </div>
      <div class="min-w-0">
        <dt class="text-muted">
          {{ $t(database.driver === 'sqlite' ? 'active_database.file' : 'database_migration.database') }}
        </dt>
        <dd class="break-words font-medium text-heading">{{ database.database || '—' }}</dd>
      </div>
      <template v-if="database.driver !== 'sqlite'">
        <div v-for="key in remoteDetails" :key="key" class="min-w-0">
          <dt class="text-muted">{{ $t(`database_migration.${key}`) }}</dt>
          <dd class="break-words font-medium text-heading">{{ database[key] ?? '—' }}</dd>
        </div>
      </template>
    </dl>
    <p v-else role="status" class="mt-4 text-sm text-muted">
      {{ $t(failed ? 'active_database.error' : 'database_migration.working') }}
    </p>
    <div v-if="database?.switch_enabled" class="mt-5 space-y-4">
      <div class="flex flex-wrap gap-3">
        <BaseButton v-if="!editing && !restoring" variant="primary-outline" @click="openEditor">
          {{ $t('active_database.change') }}
        </BaseButton>
        <BaseButton v-if="database.can_restore && !editing && !restoring" variant="primary-outline" @click="restoring = true; result = ''">
          {{ $t('active_database.restore') }}
        </BaseButton>
      </div>

      <div v-if="editing" class="space-y-4">
        <p class="text-sm text-muted">{{ $t('active_database.change_help') }}</p>
        <label v-if="database.preset_available" class="flex items-center gap-2 text-sm text-body">
          <input v-model="usePreset" type="checkbox" :disabled="busy" />
          {{ $t('database_migration.use_preset') }}
        </label>
        <fieldset v-if="!usePreset" :disabled="busy" class="grid gap-4 sm:grid-cols-2">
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
          <BaseButton variant="primary-outline" :disabled="busy || !valid" @click="run('test')">
            {{ $t('active_database.test') }}
          </BaseButton>
          <BaseButton variant="primary" :disabled="busy || !tested" @click="run('change')">
            {{ $t('active_database.activate') }}
          </BaseButton>
          <BaseButton variant="primary-outline" :disabled="busy" @click="editing = false; tested = false; fields.password = ''; result = ''">
            {{ $t('general.cancel') }}
          </BaseButton>
        </div>
      </div>

      <div v-if="restoring" class="space-y-3">
        <p class="text-sm text-muted">{{ $t('active_database.restore_help') }}</p>
        <div class="flex flex-wrap gap-3">
          <BaseButton variant="primary" :disabled="busy" @click="run('restore')">
            {{ $t('active_database.confirm_restore') }}
          </BaseButton>
          <BaseButton variant="primary-outline" :disabled="busy" @click="restoring = false; result = ''">
            {{ $t('general.cancel') }}
          </BaseButton>
        </div>
      </div>

      <p v-if="busy || result" role="status" class="text-sm text-body">
        {{ $t(busy ? 'database_migration.working' : `active_database.${result}`) }}
      </p>
    </div>
  </BaseSettingCard>
</template>
