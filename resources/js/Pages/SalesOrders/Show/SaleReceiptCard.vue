<script setup lang="ts">
import { computed, nextTick, shallowRef, useId, useTemplateRef } from "vue";
import { Button, Drawer, Tag } from "primevue";
import { useI18n } from "vue-i18n";
import { useCurrencyFormatter } from "@composables/useCurrencyFormatter";
import { useDatetimeFormatter } from "@composables/useDatetimeFormatter";
import { formatSaleAmount, saleDecimal } from "@/Utils/salesOrderTotals";
import type { PaymentAnnulmentOffer, PaymentReplacementHistory as ReplacementEntry, PaymentReplacementTarget, SalesOrderPayment, SalesReceipt } from "@app-types/sales-order-types";
import PaymentReplacementHistory from "../Components/PaymentReplacementHistory.vue";
import PaymentAnnulment from "./PaymentAnnulment.vue";

type Action = "correct" | "reassign" | "annul";
type ResolveOpener = () => HTMLElement | null;
const { saleId, receipt, collectionNumber, originalPayment, correction, annulledLabel, annulmentOffer, targets, reassign } = defineProps<{
  saleId: number;
  receipt: SalesReceipt;
  collectionNumber?: number;
  originalPayment?: SalesOrderPayment;
  correction?: { currentPayment: SalesOrderPayment; entries: ReplacementEntry[] };
  annulledLabel?: string;
  annulmentOffer?: PaymentAnnulmentOffer;
  targets: ReadonlyMap<number, PaymentReplacementTarget>;
  reassign?: (trigger: HTMLElement | null, fallback: ResolveOpener) => void;
}>();
const emit = defineEmits<{ correct: [payment: SalesOrderPayment, trigger: HTMLElement | null, fallback: ResolveOpener] }>();
const card = useTemplateRef<HTMLElement>("card");
const details = useTemplateRef<HTMLElement>("details");
const annulment = useTemplateRef<InstanceType<typeof PaymentAnnulment>>("annulment");
const drawerId = useId();
const drawerVisible = shallowRef(false);
let pendingAction: Action | undefined;
const { t } = useI18n();
const collectionLabel = computed(() => collectionNumber === undefined
  ? t('Receipt #{id}', { id: receipt.id })
  : t('Collection {number}', { number: collectionNumber }));
const { currencyCode } = useCurrencyFormatter();
const { formatDateOnly, formatZonedDatetime } = useDatetimeFormatter();
const money = (value?: string | null) => value == null ? "—" : formatSaleAmount(value, currencyCode, receipt.monetary_precision);
const instant = (value?: string | null) => value ? formatZonedDatetime(value, "UTC", "YYYY-MM-DD HH:mm:ss") : "—";
const id = (value?: number | null) => value == null ? "—" : `#${value}`;
const method = computed(() => {
  const labels: Record<string, string> = { cash: "Cash", qr: "QR", credit_card: "Credit Card", transfer: "Transfer" };
  return t(labels[receipt.payment_method] ?? receipt.payment_method);
});
const payment = computed(() => correction?.currentPayment ?? originalPayment);
const received = computed(() => correction ? correction.currentPayment.exact.received_amount : receipt.received_amount);
const applied = computed(() => correction ? correction.currentPayment.exact.amount : receipt.applied_amount ?? originalPayment?.exact.amount);
const canCorrect = computed(() => (correction || !annulledLabel) && payment.value
  && targets.has(payment.value.id) && payment.value.exact.received_amount != null);
const actionsLabel = computed(() => t('Actions for {receipt}', { receipt: collectionLabel.value }));
const actions = computed(() => {
  const items: { action: Action; label: string; name: string; severity: "secondary" | "danger" }[] = [];
  if (canCorrect.value && payment.value) items.push({
    action: "correct", label: t('Correct amount'), severity: "secondary",
    name: collectionNumber === undefined ? t('Correct amount for payment #{id}', { id: payment.value.id }) : t('Correct amount for collection {number}', { number: collectionNumber }),
  });
  if (reassign && originalPayment) {
    const name = collectionNumber === undefined ? t('Reassign receipt #{id}', { id: originalPayment.id }) : t('Reassign collection {number}', { number: collectionNumber });
    items.push({ action: "reassign", label: name, name, severity: "secondary" });
  }
  if (originalPayment && annulmentOffer?.can_annul && !annulmentOffer.annulment) items.push({
    action: "annul", label: t('Annul'), severity: "danger",
    name: collectionNumber === undefined ? t('Annul payment #{id}', { id: originalPayment.id }) : t('Annul collection {number}', { number: collectionNumber }),
  });
  return items;
});

function receiptControl(action?: Action) {
  const overflow = card.value?.querySelector<HTMLElement>("[data-receipt-overflow]");
  if (overflow?.getClientRects().length) return overflow;
  const direct = card.value?.querySelector<HTMLElement>(action ? `[data-receipt-action="${action}"]` : "[data-receipt-action]");
  return direct?.getClientRects().length ? direct : details.value;
}

function launchAction(action: Action, trigger: HTMLElement | null) {
  if (!actions.value.some((item) => item.action === action)) return;
  const fallback = () => receiptControl(action);
  if (action === "correct" && payment.value) emit("correct", payment.value, trigger, fallback);
  else if (action === "reassign") reassign?.(trigger, fallback);
  else if (action === "annul") annulment.value?.open(trigger, fallback);
}

function launchDirectAction(action: Action, event: MouseEvent) {
  launchAction(action, event.currentTarget instanceof HTMLElement ? event.currentTarget : null);
}

function chooseAction(action: Action) {
  pendingAction = action;
  drawerVisible.value = false;
}

async function afterDrawerHide() {
  const action = pendingAction;
  pendingAction = undefined;
  // Let PrimeVue remove the Drawer mask and release its focus trap before opening another modal.
  await nextTick();
  if (drawerVisible.value) return;
  const trigger = receiptControl(action);
  trigger?.focus();
  if (action) launchAction(action, trigger);
}

const showApplied = computed(() => (correction || !annulledLabel) && applied.value != null
  && (received.value == null || !saleDecimal(applied.value).equals(saleDecimal(received.value))));
const originalFacts = computed(() => [
  ["Amount applied", money(receipt.applied_amount ?? originalPayment?.exact.amount)],
  ["Amount received", money(receipt.received_amount)],
  ["Collection rounding", money(receipt.settlement_rounding)],
  ["Excess amount", money(receipt.excess_amount)],
  ...(receipt.payment_method === "cash" ? [["Cash tendered", money(receipt.tendered_amount)], ["Change due", money(receipt.change_amount)]] : []),
  ["Effective date", formatDateOnly(receipt.effective_business_date)],
  ["Effective time", instant(receipt.effective_at)],
  ["Registered at", instant(receipt.registered_at)],
  ...(receipt.confirmed_at ? [["QR confirmed at", instant(receipt.confirmed_at)]] : []),
  ["Collector", originalPayment?.user_name ?? id(receipt.user_id)],
  ["Receiving shift", id(receipt.cash_register_shift_id)],
  ["Receiving store", originalPayment?.receiving_store_name ?? id(receipt.receiving_store_id)],
  ["Reference", receipt.reference ?? "—"],
]);
</script>

<template>
  <article ref="card" :aria-label="collectionLabel" class="@container min-w-0">
    <div class="flex min-w-0 items-start gap-2">
      <div class="grid min-w-0 flex-1 gap-2 @sm:grid-cols-[minmax(0,1fr)_auto] @sm:items-start">
        <div class="flex min-w-0 flex-wrap items-center gap-2 wrap-anywhere">
          <h3 class="m-0 font-semibold">{{ collectionLabel }} · {{ method }}</h3>
          <Tag v-if="correction" severity="info" :value="t('Corrected')" />
          <Tag v-else-if="annulledLabel" severity="warn" :value="annulledLabel" />
          <Tag v-else-if="receipt.sales_order_payment_id === null" severity="secondary" :value="t('No sale application')" />
        </div>
        <div class="min-w-0 @sm:text-right">
          <span class="block text-sm text-surface-600 dark:text-surface-300">
            {{ t(correction || (!annulledLabel && payment) ? 'Current amount' : 'Amount received') }}
          </span>
          <strong class="text-lg tabular-nums wrap-anywhere">{{ money(received) }}</strong>
          <p v-if="showApplied" class="m-0 text-sm text-surface-600 dark:text-surface-300">
            {{ t('Amount applied') }}: {{ money(applied) }}
          </p>
        </div>
      </div>
      <div v-if="actions.length" class="@lg:hidden">
        <Button
          type="button" severity="secondary" text rounded icon="fa fa-ellipsis"
          class="min-h-11 min-w-11" data-receipt-overflow
          :aria-label="actionsLabel" :title="actionsLabel" aria-haspopup="dialog" :aria-expanded="drawerVisible"
          :aria-controls="drawerVisible ? drawerId : undefined" @click="drawerVisible = true"
        />
      </div>
    </div>
    <div v-if="actions.length" class="mt-2 hidden flex-wrap items-center gap-2 @lg:flex">
      <Button
        v-for="{ action, label, name, severity } in actions" :key="action"
        :id="action === 'correct' ? `replace-payment-${payment?.id}` : undefined"
        type="button" :severity="severity" outlined class="min-h-11 max-w-full wrap-anywhere"
        :label="label" :aria-label="name" :data-receipt-action="action"
        @click="launchDirectAction(action, $event)"
      />
    </div>
    <PaymentAnnulment
      v-if="originalPayment && annulmentOffer" ref="annulment" embedded
      :sale-id="saleId" :payment="originalPayment" :offer="annulmentOffer" :collection-number="collectionNumber"
    />
    <details class="group mt-2 min-w-0">
      <summary ref="details" :aria-label="collectionNumber === undefined ? t('View receipt #{id} details', { id: receipt.id }) : t('View details for collection {number}', { number: collectionNumber })" class="flex min-h-11 cursor-pointer list-none items-center gap-2 rounded text-sm font-medium text-primary wrap-anywhere focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary [&::-webkit-details-marker]:hidden">
        <i aria-hidden="true" class="fa fa-chevron-right shrink-0 group-open:rotate-90" />
        {{ t('View details') }}
      </summary>
      <div class="grid gap-3 border-t border-surface-200 pt-3 dark:border-surface-700">
        <div class="min-w-0">
          <h4 class="m-0 mb-2 font-semibold">{{ t(correction ? 'Original receipt details' : 'Receipt details') }}</h4>
          <p class="mt-1 mb-1 text-sm text-surface-600 dark:text-surface-300">{{ t('Receipt #{id}', { id: receipt.id }) }}</p>
          <p v-if="correction || originalPayment" class="mt-1 mb-2 text-sm text-surface-600 dark:text-surface-300">
            {{ t('Payment application #{id}', { id: receipt.sales_order_payment_id }) }}
            <template v-if="correction"> · <span>{{ t('Application annulled') }}</span></template>
          </p>
          <dl class="grid gap-x-8 gap-y-2 text-sm @2xl:grid-cols-2">
            <div v-for="[label, value] in originalFacts" :key="label" class="flex min-w-0 flex-wrap justify-between gap-x-3 gap-y-1">
              <dt class="text-surface-600 dark:text-surface-300">{{ t(label) }}</dt>
              <dd class="m-0 min-w-0 text-right tabular-nums wrap-anywhere">{{ value }}</dd>
            </div>
          </dl>
          <a
            v-if="receipt.proof_url" :href="receipt.proof_url"
            class="inline-flex min-h-11 items-center gap-2 rounded text-primary underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
          >
            <i class="fa fa-download" aria-hidden="true" /> {{ t('Download proof for registered collection #{id}', { id: receipt.id }) }}
          </a>
        </div>
        <PaymentReplacementHistory v-if="correction" :corrections="correction.entries" />
      </div>
    </details>
    <Drawer
      v-model:visible="drawerVisible" :header="collectionLabel" position="bottom" modal block-scroll :dismissable="false"
      :close-button-props="{ 'aria-label': t('Close'), severity: 'secondary', text: true, rounded: true, class: 'min-h-11 min-w-11 shrink-0' }"
      :pt="{
        root: { id: drawerId, 'aria-label': actionsLabel, class: 'h-auto! max-h-[calc(100dvh-max(1rem,env(safe-area-inset-top)))] motion-reduce:transition-none!' },
        header: { class: 'pb-0!' },
        title: { class: 'min-w-0 wrap-anywhere' },
        mask: { class: 'motion-reduce:animate-none! motion-reduce:transition-none!' },
        content: { class: 'overscroll-contain pb-[max(1rem,env(safe-area-inset-bottom))]!' },
      }"
      @after-hide="afterDrawerHide"
    >
      <div class="mt-4 flex flex-col gap-2 border-t border-surface-200 pt-4 dark:border-surface-700">
        <Button
          v-for="{ action, label, name, severity } in actions" :key="action"
          type="button" :severity="severity" outlined class="min-h-12 w-full wrap-anywhere"
          :label="label" :aria-label="name" @click="chooseAction(action)"
        />
      </div>
    </Drawer>
  </article>
</template>
