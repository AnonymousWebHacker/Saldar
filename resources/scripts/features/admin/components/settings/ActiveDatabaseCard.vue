<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { client } from '@/scripts/api/client'

interface ActiveDatabase {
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

const database = ref<ActiveDatabase | null>(null)
const failed = ref(false)
const remoteDetails = ['host', 'port', 'username'] as const

onMounted(async () => {
  try {
    const { data } = await client.get<ActiveDatabase>('/api/v1/super-admin/active-database')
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
  </BaseSettingCard>
</template>
