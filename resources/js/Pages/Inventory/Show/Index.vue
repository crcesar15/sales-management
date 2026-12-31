<script setup lang="ts">
import { Button, Card, Select, Tab, TabList, TabPanel, TabPanels, Tabs } from "primevue";

import { Head, router } from "@inertiajs/vue3";
import { computed, onMounted, onUnmounted, ref, watch } from "vue";
import { useI18n } from "vue-i18n";
import { route } from "ziggy-js";
import AppLayout from "@layouts/admin.vue";
import AdminPageHeader from "@layouts/Components/AdminPageHeader.vue";
import { useAuth } from "@composables/useAuth";
import type { InventoryProductDetail, InventoryVariantDetail, VariantNavigationItem } from "@app-types/inventory-variant-types";
import type { MeasurementUnitResponse } from "@app-types/measurement-unit-types";
import type { StockStoreBreakdown } from "@app-types/stock-overview-types";
import type { VariantLocationStore } from "@app-types/inventory-variant-types";
import ImagesTab from "./Components/ImagesTab.vue";
import OverviewTab from "./Components/OverviewTab.vue";
import PricingTab from "./Components/PricingTab.vue";
import PricingCostSummary from "./Components/PricingCostSummary.vue";
import UnitsTab from "./Components/UnitsTab.vue";
import VariantContextPanel from "./Components/VariantContextPanel.vue";
import LocationsTab from "./Components/LocationsTab.vue";

type ConfigurationTab = "overview" | "pricing" | "units" | "images" | "locations";

defineOptions({ layout: AppLayout });

const props = withDefaults(
  defineProps<{
    product: InventoryProductDetail;
    variant: InventoryVariantDetail;
    siblings: VariantNavigationItem[];
    stores: StockStoreBreakdown[];
    locationStores: VariantLocationStore[];
    measurementUnits: Pick<MeasurementUnitResponse, "id" | "name" | "abbreviation">[];
    initialTab?: ConfigurationTab;
  }>(),
  { initialTab: "overview" },
);
const { t } = useI18n();
const { can } = useAuth();

const hasPricing = computed(() => props.variant.pricing !== null || props.variant.actual_costs !== null);
const pricedVariant = computed(() => props.variant.pricing ? { ...props.variant, pricing: props.variant.pricing } : null);
const initialTabUnavailable = (props.initialTab === "images" && !props.product.has_variants) || (props.initialTab === "pricing" && !hasPricing.value);
const activeTab = ref<ConfigurationTab>(initialTabUnavailable ? "overview" : props.initialTab);
watch(hasPricing, (available) => {
  if (!available && activeTab.value === "pricing") activeTab.value = "overview";
});
const overviewDirty = ref(false);
const pricingDirty = ref(false);
const imagesDirty = ref(false);
const locationsDirty = ref(false);
const canEditProduct = computed(() => can("product.manage"));
const canEditLocations = computed(() => can("inventory.edit"));
const hasFormFooter = computed(() => activeTab.value === "locations"
  ? canEditLocations.value && props.locationStores.length > 0
  : canEditProduct.value && (
    activeTab.value === "overview" || (activeTab.value === "pricing" && pricedVariant.value !== null)
    || (activeTab.value === "images" && props.product.has_variants && props.product.media.length > 0)
  ));
const isPageDirty = computed(() => overviewDirty.value || pricingDirty.value || imagesDirty.value || locationsDirty.value);
const currentSiblingIndex = computed(() => props.siblings.findIndex((sibling) => sibling.id === props.variant.id));
const previousSibling = computed(() => props.siblings[currentSiblingIndex.value - 1] ?? null);
const nextSibling = computed(() => props.siblings[currentSiblingIndex.value + 1] ?? null);

const visitVariant = (variantId: number) => {
  if (variantId === props.variant.id) return;

  router.visit(route("inventory.variants.show", { variant: variantId, tab: activeTab.value }));
};

const confirmLeaving = () => !isPageDirty.value || window.confirm(t("You have unsaved changes. Leave this page without saving?"));

const handleBeforeUnload = (event: BeforeUnloadEvent) => {
  if (!isPageDirty.value) return;

  event.preventDefault();
  event.returnValue = true;
};

let removeBeforeListener: (() => void) | undefined;

onMounted(() => {
  removeBeforeListener = router.on("before", (event) => {
    if (event.detail.visit.method === "get") return confirmLeaving();
  });
  window.addEventListener("beforeunload", handleBeforeUnload);
});

onUnmounted(() => {
  removeBeforeListener?.();
  window.removeEventListener("beforeunload", handleBeforeUnload);
});
</script>

<template>
  <div :class="hasFormFooter ? 'admin-form-page flex min-w-0 flex-1 flex-col' : undefined">
    <Head :title="`${t('Configure Variant')} · ${product.name}`" />

    <AdminPageHeader
      :title="`${t('Configure Variant')} #${variant.id} · ${product.name}`"
      :compact-title="t('Variant #{id}', { id: variant.id })"
      :may-leave="confirmLeaving"
      class="mb-4 [html:not(.app-dark)_&_.compact-list]:[--p-button-outlined-secondary-color:var(--p-surface-600)]"
    />

    <p class="mb-3 mt-0 wrap-anywhere font-medium md:hidden">{{ product.name }}</p>
    <div v-if="siblings.length > 1" class="mb-4 max-w-xl">
      <label for="workspace-variant" class="mb-1 block text-sm font-medium">{{ t("Select variant") }}</label>
      <div class="flex min-w-0 items-center gap-2">
        <Button icon="fa fa-chevron-left" text rounded severity="secondary" class="!min-h-11 !min-w-11 shrink-0" :aria-label="t('Previous variant')" :disabled="previousSibling === null" @click="previousSibling && visitVariant(previousSibling.id)" />
        <Select input-id="workspace-variant" :model-value="variant.id" :options="siblings" option-label="label" option-value="id" class="min-w-0 flex-1" :aria-label="t('Select variant')" @update:model-value="visitVariant" />
        <Button icon="fa fa-chevron-right" text rounded severity="secondary" class="!min-h-11 !min-w-11 shrink-0" :aria-label="t('Next variant')" :disabled="nextSibling === null" @click="nextSibling && visitVariant(nextSibling.id)" />
      </div>
      <p class="mb-0 mt-1 text-sm text-surface-600 dark:text-surface-300">
        {{ t("Variant {current} of {total}", { current: currentSiblingIndex + 1, total: siblings.length }) }}
      </p>
    </div>

    <div class="grid grid-cols-12 gap-4">
      <main class="col-span-12 min-w-0 2xl:col-span-8" :aria-label="t('Configure Variant')">
        <Card class="border border-surface-300 !shadow-none dark:border-surface-700">
          <template #content>
            <Tabs v-model:value="activeTab" class="variant-tabs">
              <TabList :pt="{ tabList: { class: 'flex-wrap gap-1' }, activeBar: { class: 'hidden' } }">
                <Tab value="overview" :aria-label="overviewDirty ? t('{tab} · Unsaved changes', { tab: t('Overview') }) : undefined">
                  <span class="flex items-center gap-2">
                    {{ t("Overview") }}
                    <i
                      v-if="overviewDirty"
                      class="fa fa-circle text-[0.45rem] text-primary"
                      :title="t('Unsaved changes')"
                      aria-hidden="true"
                    />
                  </span>
                </Tab>
                <Tab v-if="hasPricing" value="pricing" :aria-label="pricingDirty ? t('{tab} · Unsaved changes', { tab: t('Pricing') }) : undefined">
                  <span class="flex items-center gap-2">
                    {{ t("Pricing") }}
                    <i
                      v-if="pricingDirty"
                      class="fa fa-circle text-[0.45rem] text-primary"
                      :title="t('Unsaved changes')"
                      aria-hidden="true"
                    />
                  </span>
                </Tab>
                <Tab value="units">{{ t("Units") }}</Tab>
                <Tab value="locations" :aria-label="locationsDirty ? t('{tab} · Unsaved changes', { tab: t('Locations') }) : undefined">
                  <span class="flex items-center gap-2">
                    {{ t("Locations") }}
                    <i
                      v-if="locationsDirty"
                      class="fa fa-circle text-[0.45rem] text-primary"
                      :title="t('Unsaved changes')"
                      aria-hidden="true"
                    />
                  </span>
                </Tab>
                <Tab v-if="product.has_variants" value="images" :aria-label="imagesDirty ? t('{tab} · Unsaved changes', { tab: t('Images') }) : undefined">
                  <span class="flex items-center gap-2">
                    {{ t("Images") }}
                    <i
                      v-if="imagesDirty"
                      class="fa fa-circle text-[0.45rem] text-primary"
                      :title="t('Unsaved changes')"
                      aria-hidden="true"
                    />
                  </span>
                </Tab>
              </TabList>
              <TabPanels
                :pt="{
                  root: {
                    class: ['!mx-0 !px-0'],
                  },
                }"
              >
                <TabPanel value="overview">
                  <OverviewTab
                    :active="activeTab === 'overview'"
                    :variant="variant"
                    :can-edit="canEditProduct"
                    :sibling-count="siblings.length - 1"
                    @update:dirty="overviewDirty = $event"
                  />
                </TabPanel>
                <TabPanel v-if="hasPricing" value="pricing">
                  <PricingTab
                    v-if="pricedVariant"
                    :active="activeTab === 'pricing'"
                    :variant="pricedVariant"
                    :can-edit="canEditProduct"
                    :sibling-count="siblings.length - 1"
                    @update:dirty="pricingDirty = $event"
                  />
                  <PricingCostSummary v-else-if="variant.actual_costs" :costs="variant.actual_costs" :base-unit="product.measurement_unit?.name ?? t('Unit')" />
                </TabPanel>
                <TabPanel value="units">
                  <UnitsTab
                    :product="product"
                    :variant="variant"
                    :measurement-units="measurementUnits"
                    :sibling-count="siblings.length - 1"
                  />
                </TabPanel>
                <TabPanel value="locations">
                  <LocationsTab
                    :active="activeTab === 'locations'"
                    :variant-id="variant.id"
                    :stores="locationStores"
                    :can-edit="canEditLocations"
                    :sibling-count="siblings.length - 1"
                    @update:dirty="locationsDirty = $event"
                  />
                </TabPanel>
                <TabPanel v-if="product.has_variants" value="images">
                  <ImagesTab
                    :active="activeTab === 'images'"
                    :product="product"
                    :variant="variant"
                    :can-edit="canEditProduct"
                    :can-edit-product="canEditProduct"
                    @update:dirty="imagesDirty = $event"
                  />
                </TabPanel>
              </TabPanels>
            </Tabs>
          </template>
        </Card>
      </main>

      <aside class="col-span-12 min-w-0 2xl:col-span-4" :aria-label="t('Summary')">
        <VariantContextPanel :product="product" :variant="variant" :stores="stores" :can-edit-product="canEditProduct" />
      </aside>
    </div>
    <div v-if="hasFormFooter" class="mt-auto grid grid-cols-12 gap-4 pt-4">
      <div id="inventory-form-actions" class="@container col-span-full 2xl:col-span-8" />
    </div>
  </div>
</template>

<style scoped>
.variant-tabs > :deep(.p-tablist .p-tab) {
  min-height: 44px;
  padding: .5rem .75rem;
  white-space: normal;
}

.variant-tabs > :deep(.p-tablist .p-tab-active) {
  border-bottom-color: currentColor;
}
</style>
