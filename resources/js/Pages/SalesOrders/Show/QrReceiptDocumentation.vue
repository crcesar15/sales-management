<script setup lang="ts">
import { router } from "@inertiajs/vue3";
import { toTypedSchema } from "@vee-validate/yup";
import { Button, Dialog, InputText, Textarea, useToast } from "primevue";
import { useForm } from "vee-validate";
import { nextTick, shallowRef } from "vue";
import { useI18n } from "vue-i18n";
import { mixed, object, string } from "yup";
import { route } from "ziggy-js";
import { useDatetimeFormatter } from "@/Composables/useDatetimeFormatter";
import type { SalesReceipt, SalesReceiptDocumentation } from "@/Types/sales-order-types";

const props = defineProps<{ saleId: number; receipt: SalesReceipt; documentation: SalesReceiptDocumentation; collectionNumber?: number }>();
const { t } = useI18n();
const toast = useToast();
const { formatDatetimeWithOffset } = useDatetimeFormatter();
const visible = shallowRef(false);
const processing = shallowRef(false);
const uncertain = shallowRef(false);
const formError = shallowRef("");
const fields = ["reference", "reason", "proof"] as const;
type Field = typeof fields[number];
const id = (name: string) => `qr-documentation-${props.receipt.id}-${name}`;
const formId = id("form");
let opener: HTMLElement | null = null;
let operationId = "";
let expectedVersion = 0;
const fileHelp = "Choose a JPG, PNG or PDF file no larger than 5 MiB.";
const { defineField, errors, resetForm, handleSubmit, setFieldValue, setErrors } = useForm({
  validationSchema: toTypedSchema(object({
    reference: string().trim().required().max(255),
    reason: string().trim().required().max(2000),
    proof: mixed<File>().required().test("proof", () => t(fileHelp), (file) =>
      !file || (file.size > 0 && file.size <= 5 * 1024 * 1024 && /\.(jpe?g|png|pdf)$/i.test(file.name))),
  })),
});
const [reference, referenceAttrs] = defineField("reference", { validateOnModelUpdate: false });
const [reason, reasonAttrs] = defineField("reason", { validateOnModelUpdate: false });

function open(event: MouseEvent) {
  opener = event.currentTarget instanceof HTMLElement ? event.currentTarget : null;
  resetForm({ values: { reference: props.documentation.corrections.at(-1)?.reference ?? props.receipt.reference ?? "" } });
  formError.value = "";
  uncertain.value = false;
  operationId = crypto.randomUUID();
  expectedVersion = props.documentation.version;
  visible.value = true;
}

function focusField(field: Field) {
  const input = document.getElementById(id(field));
  input?.scrollIntoView({ block: "nearest" });
  input?.focus({ preventScroll: true });
}

async function afterHide() {
  resetForm();
  await nextTick();
  (opener?.isConnected ? opener : document.getElementById(id("section")))?.focus();
  opener = null;
}

function selectProof(event: Event) {
  if (event.target instanceof HTMLInputElement) setFieldValue("proof", event.target.files?.[0]);
}

function reportInvalid(fieldErrors: Partial<Record<Field, string>>) {
  const invalid = fields.filter((field) => fieldErrors[field]);
  const first = invalid[0];
  if (!first) return;
  toast.add({ severity: "error", summary: t("{count} fields need attention", invalid.length), life: 3000 });
  void nextTick(() => focusField(first));
}

const submit = handleSubmit((values) => {
  if (processing.value) return;
  processing.value = true;
  formError.value = "";
  router.post(route("sales-orders.receipts.document-corrections.store", [props.saleId, props.receipt.id]), {
    ...values,
    operation_id: operationId,
    expected_version: expectedVersion,
  }, {
    forceFormData: true,
    preserveScroll: true,
    onSuccess: () => { visible.value = false; },
    onError: (responseErrors) => {
      uncertain.value = false;
      const localErrors = { reference: responseErrors.reference, reason: responseErrors.reason, proof: responseErrors.proof };
      setErrors(localErrors);
      formError.value = responseErrors.document_correction ?? "";
      reportInvalid(localErrors);
    },
    onHttpException: (response) => {
      if (response.status === 403 || response.status === 404) {
        formError.value = t("This QR documentation action is no longer available. Close and refresh the sale.");
      } else {
        uncertain.value = true;
        formError.value = t("The result is not confirmed. Try saving again without editing, or close and refresh the sale.");
      }
      return false;
    },
    onNetworkError: () => {
      uncertain.value = true;
      formError.value = t("The result is not confirmed. Try saving again without editing, or close and refresh the sale.");
      return false;
    },
    onFinish: () => { processing.value = false; },
  });
}, ({ errors: invalid }) => reportInvalid(invalid));
</script>

<template>
  <section :id="id('section')" :aria-labelledby="id('heading')" tabindex="-1" class="mt-4 flex min-w-0 flex-col gap-3 border-t border-surface-200 pt-4 dark:border-surface-700">
    <div class="flex min-w-0 flex-wrap items-center justify-between gap-2">
      <h3 :id="id('heading')" class="m-0 text-base font-semibold wrap-anywhere">{{ collectionNumber === undefined ? t('QR documentation for collection #{id}', { id: receipt.id }) : t('QR documentation for collection {number}', { number: collectionNumber }) }}</h3>
      <Button
        v-if="documentation.can_correct" type="button" severity="secondary" outlined
        class="min-h-11 max-w-full text-left wrap-anywhere" :label="collectionNumber === undefined ? t('Correct QR documentation #{id}', { id: receipt.id }) : t('Correct QR documentation for collection {number}', { number: collectionNumber })" @click="open"
      />
    </div>
    <p class="m-0 text-sm text-surface-600 wrap-anywhere dark:text-surface-300">
      <span class="font-semibold">{{ t("Original reference") }}:</span> {{ receipt.reference || t("Not provided") }}
    </p>
    <ol v-if="documentation.corrections.length" class="m-0 list-none divide-y divide-surface-200 p-0 dark:divide-surface-700">
      <li v-for="item in documentation.corrections" :key="item.id" class="flex min-w-0 flex-col gap-1 py-2 wrap-anywhere">
        <p class="m-0 font-semibold">{{ t("Documentary correction {version}", { version: item.version }) }}: {{ item.reference }}</p>
        <p class="m-0 whitespace-pre-wrap text-sm">{{ item.reason }}</p>
        <p class="m-0 text-sm text-surface-600 dark:text-surface-300">{{ item.actor_name ?? t("Unknown user") }} · {{ formatDatetimeWithOffset(item.created_at) }}</p>
        <a
          :href="route('sales-orders.receipts.document-corrections.proof', [saleId, receipt.id, item.id])"
          class="inline-flex min-h-11 items-center gap-2 self-start rounded text-primary underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
        ><i class="fa fa-download" aria-hidden="true" /> {{ t("Download proof for documentary correction {version}", { version: item.version }) }}</a>
      </li>
    </ol>
    <Dialog
      v-model:visible="visible" modal :header="collectionNumber === undefined ? t('Correct QR documentation #{id}', { id: receipt.id }) : t('Correct QR documentation for collection {number}', { number: collectionNumber })" :draggable="false"
      :closable="!processing" :close-on-escape="!processing"
      :close-button-props="{ severity: 'secondary', text: true, rounded: true, class: 'min-h-11 min-w-11' }"
      class="max-h-[calc(100dvh_-_2rem)] w-[calc(100%_-_2rem)] max-w-xl" @show="focusField('reference')" @after-hide="afterHide"
    >
      <form :id="formId" novalidate class="flex flex-col gap-4" @submit.prevent="submit">
        <div class="flex flex-col gap-1 text-sm">
          <p class="m-0">{{ t("Only the reference and proof are corrected. The original receipt, balance and shift close stay unchanged.") }}</p>
          <p class="m-0 text-surface-600 dark:text-surface-300">{{ t("* Required fields") }}</p>
        </div>
        <p v-if="formError" role="alert" class="m-0 text-sm text-red-700 dark:text-red-300">{{ formError }}</p>
        <fieldset :disabled="processing || uncertain" class="m-0 flex min-w-0 flex-col gap-4 border-0 p-0">
          <div v-for="field in fields" :key="field" class="flex min-w-0 flex-col gap-1">
            <label :for="id(field)" class="font-medium">
              {{ t(field === 'reference' ? 'Reference' : field === 'reason' ? 'Reason' : 'Correction proof') }} <span aria-hidden="true">*</span>
            </label>
            <InputText
              v-if="field === 'reference'" :id="id(field)" v-model="reference" v-bind="referenceAttrs" required maxlength="255"
              :invalid="!!errors[field]" :aria-describedby="errors[field] ? id(`${field}-error`) : undefined" class="min-h-11 w-full"
            />
            <Textarea
              v-else-if="field === 'reason'" :id="id(field)" v-model="reason" v-bind="reasonAttrs" required maxlength="2000" :rows="3"
              :invalid="!!errors[field]" :aria-describedby="errors[field] ? id(`${field}-error`) : undefined" class="w-full"
            />
            <template v-else>
              <input
                :id="id(field)" type="file" required accept=".jpg,.jpeg,.png,.pdf" :aria-invalid="!!errors[field]"
                :aria-describedby="errors[field] ? `${id('proof-help')} ${id(`${field}-error`)}` : id('proof-help')"
                class="min-h-11 w-full min-w-0 rounded-md border px-2 text-sm file:me-2 file:min-h-10 file:border-0 file:bg-transparent file:font-semibold focus-visible:outline-2 focus-visible:outline-primary"
                :class="errors[field] ? 'border-red-600 dark:border-red-400' : 'border-surface-400 dark:border-surface-500'" @change="selectProof"
              />
              <small :id="id('proof-help')" class="text-surface-600 dark:text-surface-300">{{ t(fileHelp) }}</small>
            </template>
            <small v-if="errors[field]" :id="id(`${field}-error`)" class="text-red-700 dark:text-red-300"><i class="fa fa-circle-exclamation" aria-hidden="true" /> {{ errors[field] }}</small>
          </div>
        </fieldset>
      </form>
      <template #footer>
        <Button type="button" :label="t('Cancel')" severity="secondary" outlined :disabled="processing" class="min-h-11" @click="visible = false" />
        <Button type="submit" :form="formId" :label="t(processing ? 'Saving…' : 'Save correction')" :loading="processing" :disabled="processing" class="min-h-11" />
      </template>
    </Dialog>
  </section>
</template>
