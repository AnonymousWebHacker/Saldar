<script setup lang="ts">
import { useId } from 'vue'
import { useCustomerStore } from '../store'

const customerStore = useCustomerStore()
const documentId = useId()
</script>

<template>
  <BaseInputGroup label="DNI">
    <BaseInput
      v-model="customerStore.currentCustomer.dni"
      name="dni"
      type="text"
      inputmode="numeric"
      pattern="[0-9]{8}"
      maxlength="8"
      :required="customerStore.currentCustomer.fiscal_document_type === 'dni'"
    />
  </BaseInputGroup>
  <BaseInputGroup label="RUC">
    <BaseInput
      v-model="customerStore.currentCustomer.ruc"
      name="ruc"
      type="text"
      inputmode="numeric"
      pattern="[0-9]{11}"
      maxlength="11"
      :required="customerStore.currentCustomer.fiscal_document_type === 'ruc'"
    />
  </BaseInputGroup>
  <div class="flex flex-col gap-1.5">
    <label :for="documentId" class="text-sm font-medium text-body">{{ $t('customers.fiscal_document') }}</label>
    <select
      :id="documentId"
      v-model="customerStore.currentCustomer.fiscal_document_type"
      class="w-full rounded-md bg-surface text-body"
      name="fiscal_document_type"
    >
      <option :value="null">{{ $t('customers.fiscal_document_unselected') }}</option>
      <option value="dni" :disabled="!customerStore.currentCustomer.dni">DNI</option>
      <option value="ruc" :disabled="!customerStore.currentCustomer.ruc">RUC</option>
    </select>
  </div>
</template>
