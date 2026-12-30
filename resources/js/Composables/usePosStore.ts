import { computed, ref } from "vue";
import { defineStore } from "pinia";
import type { CashRegister, CashRegisterShift, PosCartItem, PosCustomer, PosDiscountType, PosSession, PosStore } from "@/Types/pos";
import type { CustomerPayload } from "@/Types/customer-types";
import type { SalesOrderResponse } from "@/Types/sales-order-types";

import { previewSale, savedOrderLine, savedSale } from "@/Utils/salesOrderTotals";

export const usePosStore = defineStore("pos", () => {
  // ========== State ==========
  const store = ref<PosStore | null>(null);
  const register = ref<CashRegister | null>(null);
  const shift = ref<CashRegisterShift | null>(null);
  const userId = ref<number | null>(null);
  const cartItems = ref<PosCartItem[]>([]);
  const customer = ref<PosCustomer | null>(null);
  const isWalkIn = ref(false);
  const discountType = ref<PosDiscountType>("flat");
  const discountValue = ref("0");
  const currentTax = ref("0");
  const precision = ref(2);
  const historicalSale = ref<ReturnType<typeof savedSale> | null>(null);
  const draftId = ref<number | null>(null);
  const originalDraftCustomerId = ref<number | null>(null);

  // ========== Getters ==========
  const isShiftOpen = computed(() => shift.value?.status === "open");
  const isCashier = computed(() => shift.value?.user_id === userId.value);
  const hasRegister = computed(() => register.value !== null);
  const hasShift = computed(() => shift.value !== null);
  const customerChoiceMade = computed(() => customer.value !== null || isWalkIn.value);
  const taxRate = computed(() => historicalSale.value ? historicalSale.value.taxRate : currentTax.value);
  const savedLines = computed(() => historicalSale.value?.inputs.lines);
  const preview = computed(() => previewSale(
    { lines: cartItems.value, discountType: discountType.value, discountValue: discountValue.value || "0", maximumPercentage: 100 },
    precision.value,
    currentTax.value,
    historicalSale.value,
  ));

  // ========== Actions ==========
  function setStore(data: PosStore): void {
    store.value = data;
  }

  function setRegister(data: CashRegister): void {
    register.value = data;
  }

  function setShift(data: CashRegisterShift | null): void {
    shift.value = data;
  }

  function setSession(data: PosSession): void {
    store.value = data.store;
    register.value = data.register;
    shift.value = data.shift;
  }

  function setUserId(id: number): void {
    userId.value = id;
  }

  function addCartItem(item: PosCartItem): boolean {
    const matchingItems = cartItems.value.filter((entry) => entry.product_variant_id === item.product_variant_id);
    const snapshot = matchingItems.find((entry) => entry.stock != null)?.stock ?? item.stock ?? null;
    const allocated = matchingItems.reduce((total, entry) => total + entry.quantity * (entry.conversion_factor > 0 ? entry.conversion_factor : 1), 0);
    const additional = item.conversion_factor > 0 ? item.conversion_factor : 1;
    if (snapshot !== null && snapshot - allocated < additional) return false;

    const existingIndex = cartItems.value.findIndex(
      (cartItem) => cartItem.product_variant_id === item.product_variant_id && cartItem.sale_unit_id === item.sale_unit_id,
    );

    if (existingIndex === -1) {
      cartItems.value = [...cartItems.value, item];
      return true;
    }

    const existing = cartItems.value[existingIndex];
    const updated = [...cartItems.value];
    updated[existingIndex] = {
      ...existing,
      stock: existing.stock ?? item.stock,
      quantity: existing.quantity + 1,
    };
    cartItems.value = updated;

    return true;
  }

  function setCartItems(items: PosCartItem[]): void {
    cartItems.value = items;
  }

  function selectCustomer(value: PosCustomer): void {
    customer.value = value;
    isWalkIn.value = false;
  }

  function selectWalkIn(): void {
    customer.value = null;
    isWalkIn.value = true;
  }

  function clearCustomer(): void {
    customer.value = null;
    isWalkIn.value = false;
  }

  function clearArchivedCustomerSelection(customerId: number): void {
    // A replacement selection on an existing draft is not its saved buyer.
    if (customer.value?.id === customerId && originalDraftCustomerId.value !== customerId) clearCustomer();
  }

  function updateCustomer(customerId: number, data: CustomerPayload): void {
    if (customer.value?.id !== customerId) return;

    customer.value = {
      ...customer.value,
      first_name: data.first_name ?? "",
      last_name: data.last_name ?? "",
      email: data.email ?? null,
      phone: data.phone ?? null,
      tax_id: data.tax_id,
      tax_id_name: data.tax_id_name,
    };
  }

  function setDiscount(type: PosDiscountType, value: string): void {
    discountType.value = type;
    discountValue.value = value;
  }

  function setCommercialSettings(rate: string, decimalPrecision: number): void {
    currentTax.value = rate;
    precision.value = decimalPrecision;
  }

  function hydrateDraft(order: SalesOrderResponse): void {
    draftId.value = order.id;
    originalDraftCustomerId.value = order.customer_id;
    customer.value = order.customer?.id
      ? {
          id: order.customer.id,
          first_name: order.customer.first_name ?? "",
          last_name: order.customer.last_name ?? "",
          email: order.customer.email,
          phone: order.customer.phone,
          tax_id: order.customer.tax_id ?? "",
          tax_id_name: order.customer.tax_id_name ?? "",
        }
      : null;
    isWalkIn.value = order.customer_id === null;
    discountType.value = order.discount_type;
    historicalSale.value = savedSale(order);
    discountValue.value = historicalSale.value.inputs.discountValue;
    cartItems.value = (order.items ?? []).map((item) => ({
      id: String(item.id),
      product_variant_id: item.product_variant_id,
      product_name: item.product_variant?.product?.name ?? "",
      brand_name: item.product_variant?.product?.brand?.name ?? null,
      location_code: item.product_variant?.location_code ?? null,
      base_unit_name: item.product_variant?.product?.measurement_unit?.name ?? null,
      variant_identity: item.product_variant?.option_values || item.product_variant?.identifier || null,
      variant_label: item.product_variant?.name ?? null,
      identifier: item.product_variant?.identifier ?? null,
      barcode: item.product_variant?.barcode ?? null,
      has_multiple_sale_units: (item.product_variant?.sale_units?.length ?? 0) > 0,
      sale_unit_id: item.sale_unit_id,
      quantity: item.quantity,
      ...savedOrderLine(item),
      conversion_factor: item.conversion_factor,
      stock: item.stock ?? null,
      minimum_stock_level: item.product_variant?.minimum_stock_level ?? null,
      sale_units: item.product_variant?.sale_units ?? [],
      sale_unit: item.sale_unit,
    }));
  }

  function clearSale(): void {
    cartItems.value = [];
    clearCustomer();
    discountType.value = "flat";
    discountValue.value = "0";
    historicalSale.value = null;
    draftId.value = null;
    originalDraftCustomerId.value = null;
  }

  function clearSession(): void {
    store.value = null;
    register.value = null;
    shift.value = null;
    clearSale();
  }

  return {
    // State
    store,
    register,
    shift,
    userId,
    cartItems,
    customer,
    isWalkIn,
    discountType,
    discountValue,
    taxRate,
    draftId,
    // Getters
    isShiftOpen,
    isCashier,
    hasRegister,
    hasShift,
    customerChoiceMade,
    preview,
    savedLines,
    // Actions
    setStore,
    setRegister,
    setShift,
    setSession,
    setUserId,
    addCartItem,
    setCartItems,
    selectCustomer,
    selectWalkIn,
    clearCustomer,
    clearArchivedCustomerSelection,
    updateCustomer,
    setDiscount,
    setCommercialSettings,
    hydrateDraft,
    clearSale,
    clearSession,
  };
});
