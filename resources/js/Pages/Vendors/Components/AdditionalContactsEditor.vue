<script setup lang="ts">
import { Button, InputText } from "primevue";
import { useI18n } from "vue-i18n";
import type { AdditionalContact } from "@/Types/vendor-types";
import VendorFormError from "./VendorFormError.vue";

defineProps<{ errors: Record<string, string>; disabled: boolean }>();
const emit = defineEmits<{ removed: [index: number] }>();
const contacts = defineModel<AdditionalContact[]>({ required: true });

const { t } = useI18n();
const fields = [
  { name: "name", label: "Contact Name", inputmode: "text" },
  { name: "phone", label: "Phone", inputmode: "tel" },
  { name: "email", label: "Email", inputmode: "email" },
  { name: "role", label: "Role", inputmode: "text" },
] as const;

function addContact() {
  contacts.value = [...contacts.value, { name: "", phone: "", email: "", role: "" }];
}

function changeContact(index: number, field: keyof AdditionalContact, value: string | undefined) {
  contacts.value = contacts.value.map((contact, i) => i === index ? { ...contact, [field]: value ?? "" } : contact);
}

function removeContact(index: number) {
  contacts.value = contacts.value.filter((_, i) => i !== index);
  emit("removed", index);
}
</script>

<template>
  <div class="@container flex min-w-0 flex-col gap-3">
    <p v-if="contacts.length === 0" class="m-0 text-sm text-surface-600 dark:text-surface-300">
      {{ t('No additional contacts added') }}
    </p>
    <div
      v-for="(contact, index) in contacts" :key="index" class="min-w-0 rounded-border border border-surface-200 p-3 dark:border-surface-700"
      role="group" :aria-label="`${t('Additional Contacts')} ${index + 1}`"
    >
      <div class="mb-2 flex justify-end">
        <Button
          v-tooltip.top="t('Remove Contact')" type="button" icon="fa fa-trash" :aria-label="`${t('Remove Contact')} ${index + 1}`"
          severity="danger" outlined class="min-h-11 min-w-11" :disabled="disabled" @click="removeContact(index)"
        />
      </div>
      <div class="grid gap-3 @md:grid-cols-2">
        <div v-for="field in fields" :key="field.name" class="flex min-w-0 flex-col gap-1">
          <label :for="`contact-${field.name}-${index}`">
            {{ t(field.label) }}
            <span v-if="field.name === 'name'" aria-hidden="true" class="text-red-700 dark:text-red-300">*</span>
          </label>
          <InputText
            :id="`contact-${field.name}-${index}`" :model-value="contact[field.name]" :inputmode="field.inputmode" autocomplete="off" fluid
            :aria-required="field.name === 'name' || undefined" :disabled="disabled"
            :invalid="!!errors[`additional_contacts.${index}.${field.name}`]"
            :aria-describedby="errors[`additional_contacts.${index}.${field.name}`] ? `contact-${field.name}-${index}-error` : undefined"
            @update:model-value="changeContact(index, field.name, $event)"
          />
          <VendorFormError
            :id="`contact-${field.name}-${index}-error`" :message="errors[`additional_contacts.${index}.${field.name}`]"
          />
        </div>
      </div>
    </div>
    <div class="flex justify-end">
      <Button type="button" icon="fa fa-plus" text :label="t('Add Contact')" class="min-h-11" :disabled="disabled" @click="addContact" />
    </div>
  </div>
</template>
