<script setup lang="ts">
import { router, useForm } from "@inertiajs/vue3";
import { Button, Dialog, Message, useConfirm, useToast } from "primevue";
import axios from "axios";
import { computed, nextTick, onMounted, onUnmounted, ref, shallowRef, useTemplateRef } from "vue";
import { useI18n } from "vue-i18n";
import { route } from "ziggy-js";
import PosLayout from "@layouts/pos.vue";
import { useAuth } from "@composables/useAuth";
import { useCurrencyFormatter } from "@composables/useCurrencyFormatter";
import { usePosStore } from "@composables/usePosStore";
import { usePosClient } from "@composables/usePosClient";
import PosPaymentForm from "@pages/Pos/Components/PosPaymentForm.vue";
import PosHandoverPanel from "@pages/Pos/Components/PosHandoverPanel.vue";
import type { PosPaymentPayload } from "@/Types/pos";
import type { SalesOrderHandoverPreview, SalesOrderResponse } from "@/Types/sales-order-types";
import { collectionQuote } from "@/Utils/collectionQuote";
import { formatSaleAmount, saleDecimal, salePrecision } from "@/Utils/salesOrderTotals";

defineOptions({ layout: PosLayout });

const props = defineProps<{
  order: SalesOrderResponse;
}>();

const { t } = useI18n();
const { getSetting } = useAuth();
const { currencyCode } = useCurrencyFormatter();
const posStore = usePosStore();
const posClient = usePosClient();
const confirm = useConfirm();
const toast = useToast();
const discardForm = useForm({});
const processing = ref(false);
const paymentError = ref<string>();
const paymentFieldErrors = ref<Record<string, string>>();
const uncertain = ref(false);
const qrReported = ref(false);
const recoveryLink = useTemplateRef<HTMLAnchorElement>("recoveryLink");
const exitLocked = computed(() => processing.value || discardForm.processing || uncertain.value || qrReported.value);
const handoverPreview = ref<SalesOrderHandoverPreview | null>(null);
const handoverLoading = ref(false);
const handoverError = ref<string>();
const handoverDialogVisible = shallowRef(false);
const isWideHandoverLayout = shallowRef(window.matchMedia("(min-width: 1280px)").matches);
const shouldFocusPaymentAfterDialogClose = shallowRef(false);
const paymentSection = useTemplateRef<HTMLElement>("paymentSection");
const precision = computed(() => salePrecision(getSetting("finance", "decimal_precision")));
const balance = computed(() => saleDecimal(props.order.exact.outstanding_balance));
const quote = computed(() => collectionQuote(props.order.exact.outstanding_balance, precision.value));
const rounding = computed(() => balance.value.gt(0) ? saleDecimal(quote.value).minus(balance.value) : saleDecimal("0"));
const lineDiscountTotal = computed(() => (props.order.items ?? []).reduce(
  (sum, item) => sum.plus(item.exact.line_discount), saleDecimal("0"),
));

function formatCurrency(value: string): string {
  return formatSaleAmount(value, currencyCode, precision.value);
}

const handoverLayoutQuery = window.matchMedia("(min-width: 1280px)");

function updateHandoverLayout(event: MediaQueryListEvent): void {
  isWideHandoverLayout.value = event.matches;

  if (!event.matches || !handoverDialogVisible.value) return;

  shouldFocusPaymentAfterDialogClose.value = true;
  handoverDialogVisible.value = false;
}

function focusPaymentAfterDialogClose(): void {
  if (!shouldFocusPaymentAfterDialogClose.value) return;

  shouldFocusPaymentAfterDialogClose.value = false;
  void nextTick(() => paymentSection.value?.focus());
}

async function generateHandoverPreview(): Promise<void> {
  if (uncertain.value || handoverLoading.value) return;
  handoverLoading.value = true;
  handoverError.value = undefined;
  handoverPreview.value = null;

  try {
    const preview = await posClient.generateHandoverPreview(props.order.id);
    if (preview.customer_id !== (props.order.customer?.id ?? null)) {
      handoverError.value = t("The buyer changed. Reload the page before collecting payment.");
      return;
    }
    handoverPreview.value = preview;
  } catch (error) {
    if (axios.isAxiosError<{ message?: string }>(error)) {
      handoverError.value = error.response?.data.message ?? t("Unable to generate the handover list. Please try again.");
    } else {
      handoverError.value = error instanceof Error ? error.message : t("Unable to generate the handover list. Please try again.");
    }
  } finally {
    handoverLoading.value = false;
  }
}

function markUncertain(): false {
  if (!uncertain.value) {
    uncertain.value = true;
    void nextTick(() => recoveryLink.value?.focus());
  }
  return false;
}

function submitPayment(payload: PosPaymentPayload): void {
  if (processing.value || discardForm.processing || uncertain.value || handoverLoading.value || handoverPreview.value === null) return;

  processing.value = true;
  paymentError.value = undefined;
  paymentFieldErrors.value = undefined;
  router.post(
    route("pos.sales.complete", props.order.id),
    { ...payload, handover_token: handoverPreview.value.token },
    {
      preserveScroll: true,
      onSuccess: (page) => {
        if (page.component === "Pos/Completed/Index") posStore.clearSale();
        else markUncertain();
      },
      onError: (errors) => {
        paymentFieldErrors.value = errors;
        const fields = ["cash_received", "cash_amount", "cash_reference", "cash_proof", "qr_amount", "qr_reference", "qr_proof", "qr_confirmed"];
        paymentError.value = errors.payment ?? errors.handover_token ?? errors.collection_precision ?? errors.payment_mode ??
          (fields.some((field) => errors[field]) ? undefined : t("Unable to complete the payment"));
        if (paymentError.value) {
          toast.add({ severity: "error", summary: t("Payment failed"), detail: paymentError.value, life: 4000, group: "pos" });
          void generateHandoverPreview();
        }
      },
      onNetworkError: markUncertain,
      onHttpException: markUncertain,
      onCancel: markUncertain,
      onFinish: () => {
        processing.value = false;
      },
    },
  );
}

function discardDraft(): void {
  if (exitLocked.value) return;
  confirm.require({
    header: t("Discard sale"),
    message: t("Discard this sale and return to an empty cart?"),
    icon: "fa fa-triangle-exclamation",
    rejectLabel: t("Keep sale"),
    acceptLabel: t("Discard"),
    acceptProps: { severity: "danger" },
    accept: () => {
      if (exitLocked.value) return;
      discardForm.delete(route("pos.sales.discard", props.order.id), {
        onSuccess: () => posStore.clearSale(),
      });
    },
  });
}

onMounted(() => {
  handoverLayoutQuery.addEventListener("change", updateHandoverLayout);
  void generateHandoverPreview();
});

onUnmounted(() => handoverLayoutQuery.removeEventListener("change", updateHandoverLayout));
</script>

<template>
  <div class="min-h-[calc(100dvh-3.5rem)] p-3 sm:p-4 lg:min-h-full lg:p-6">
    <div class="mx-auto flex max-w-6xl flex-col gap-4">
      <header class="flex flex-wrap items-center justify-between gap-3">
        <Button
          :label="t('Back to sale')"
          icon="fa fa-arrow-left"
          severity="secondary"
          :disabled="exitLocked"
          @click="router.visit(route('pos.sales.edit', order.id))"
        />
        <Button :label="t('Discard sale')" icon="fa fa-trash-can" severity="danger" :disabled="exitLocked" @click="discardDraft" />
      </header>

      <section
        class="rounded-lg border border-surface-200 bg-surface-0 p-5 dark:border-surface-700 dark:bg-surface-900"
        :aria-label="t('Amount due')"
      >
        <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
          <div>
            <p class="m-0 text-surface-700 dark:text-surface-200">{{ t("Amount due") }}</p>
            <h1 class="m-0 mt-1 text-4xl font-bold tabular-nums">{{ formatCurrency(quote) }}</h1>
            <div class="mt-2 flex flex-wrap gap-x-5 gap-y-1 text-sm tabular-nums">
              <span>{{ t("Commercial total") }}: <strong>{{ formatCurrency(order.exact.total) }}</strong></span>
              <span v-if="!balance.eq(order.exact.total)">
                {{ t("Outstanding Balance") }}: <strong>{{ formatCurrency(order.exact.outstanding_balance) }}</strong>
              </span>
              <span v-if="rounding.gt(0)">
                <span>{{ t("Collection rounding") }}:</span> <strong>{{ formatCurrency(rounding.toFixed()) }}</strong>
              </span>
            </div>
          </div>
          <div class="flex flex-col gap-y-2 text-left text-surface-700 dark:text-surface-200 sm:text-right">
            <span>{{ t("Sales Order") }} #{{ order.id }}</span>
            <span>{{ t("Tax ID") }}: {{ order.customer?.tax_id ?? t("Walk-in customer") }}</span>
            <span>{{ t("Tax ID Name") }}: {{ order.customer?.tax_id_name }}</span>
          </div>
        </div>
        <div
          class="mt-4 flex flex-col gap-1 border-t border-surface-200 pt-3 text-sm dark:border-surface-700 sm:flex-row sm:flex-wrap sm:justify-end sm:gap-x-5"
        >
          <span>
            {{ t("Subtotal after line discounts") }}:
            <strong>{{ formatCurrency(order.exact.sub_total) }}</strong>
          </span>
          <span>
            {{ t("Order discount") }}:
            <strong>−{{ formatCurrency(order.exact.discount) }}</strong>
          </span>
          <span v-if="lineDiscountTotal.gt(0)">
            {{ t("Line discounts included") }}: <strong>−{{ formatCurrency(lineDiscountTotal.toFixed()) }}</strong>
          </span>
          <span>
            {{ t("Tax") }}:
            <strong>{{ formatCurrency(order.exact.tax_amount) }}</strong>
          </span>
        </div>

        <div v-if="!uncertain" class="mt-4 border-t border-surface-200 pt-4 dark:border-surface-700 xl:hidden">
          <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div class="min-w-0">
              <p class="m-0 font-medium">{{ t("Products to collect") }}</p>
              <p v-if="handoverLoading" class="m-0 mt-1 text-sm text-surface-500 dark:text-surface-400" aria-live="polite">
                <i class="fa fa-spinner fa-spin mr-1" aria-hidden="true" />
                {{ t("Generating handover list") }}
              </p>
            </div>
            <Button
              :label="t('Products to collect')"
              icon="fa fa-boxes-stacked"
              severity="secondary"
              outlined
              class="min-h-12 shrink-0"
              aria-controls="pos-handover-dialog"
              aria-haspopup="dialog"
              :aria-expanded="handoverDialogVisible"
              :disabled="processing"
              @click="handoverDialogVisible = true"
            />
          </div>

          <Message v-if="handoverError" severity="error" :closable="false" class="mt-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <span>{{ handoverError }}</span>
              <Button :label="t('Retry')" icon="fa fa-rotate" severity="danger" text @click="generateHandoverPreview" />
            </div>
          </Message>
        </div>
      </section>

      <div class="grid grid-cols-1 gap-4 xl:grid-cols-[minmax(0,0.9fr)_minmax(0,1.1fr)]">
        <section
          ref="paymentSection"
          tabindex="-1"
          class="rounded-lg border border-surface-200 bg-surface-0 p-5 outline-none dark:border-surface-700 dark:bg-surface-900 xl:col-start-1 xl:row-start-1"
        >
          <div v-if="uncertain" role="alert" class="mb-6 rounded-lg border border-surface-500 p-4">
            <h2 class="m-0 text-lg font-semibold">{{ t("We could not confirm the payment result") }}</h2>
            <p class="my-2">{{ t("Do not charge again. Keep the proof and check the sale detail. If the result is still unclear, contact the register supervisor.") }}</p>
            <a
              ref="recoveryLink" :href="route('pos.sales.show', order.id)" target="_blank" rel="noopener"
              class="inline-flex min-h-11 items-center font-semibold text-primary-700 underline dark:text-primary-300"
              aria-describedby="pos-recovery-new-tab"
            >{{ t("Check sale detail") }}</a>
            <small id="pos-recovery-new-tab" class="block text-surface-700 dark:text-surface-200">{{ t("Opens in a new tab and keeps this checkout open.") }}</small>
          </div>
          <PosPaymentForm
            :quote="quote"
            :precision="precision"
            :processing="processing"
            :disabled="handoverPreview === null || handoverLoading"
            :locked="uncertain || discardForm.processing"
            :server-error="paymentError"
            :server-errors="paymentFieldErrors"
            @qr-reported="qrReported = true"
            @submit="submitPayment"
          />
        </section>

        <PosHandoverPanel
          v-if="isWideHandoverLayout && !uncertain"
          class="xl:col-start-2 xl:row-start-1"
          :preview="handoverPreview"
          :loading="handoverLoading"
          :error="handoverError"
          @regenerate="generateHandoverPreview"
        />
      </div>

      <Dialog
        v-if="!uncertain"
        id="pos-handover-dialog"
        v-model:visible="handoverDialogVisible"
        modal
        dismissable-mask
        :header="t('Products to collect')"
        :draggable="false"
        :style="{ maxHeight: 'calc(100dvh - 1rem)' }"
        class="mx-2 w-[calc(100vw-1rem)] max-w-3xl sm:mx-4 sm:w-[calc(100vw-2rem)]"
        :pt="{ content: { class: '!overflow-y-auto !p-4 sm:!p-5' }, footer: { class: '!px-4 !pb-4 sm:!px-5 sm:!pb-5' } }"
        @after-hide="focusPaymentAfterDialogClose"
      >
        <PosHandoverPanel
          embedded
          :preview="handoverPreview"
          :loading="handoverLoading"
          :error="handoverError"
          @regenerate="generateHandoverPreview"
        />

        <template #footer>
          <Button :label="t('Back to payment')" severity="secondary" @click="handoverDialogVisible = false" />
        </template>
      </Dialog>
    </div>
  </div>
</template>
