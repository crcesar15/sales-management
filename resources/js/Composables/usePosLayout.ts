import { computed, readonly, shallowRef, watch } from "vue";
import { useAuth } from "@composables/useAuth";
import { usePosStore } from "@composables/usePosStore";

// Module-level state (shared across all component instances, same pattern as useLayout)
const POS_SIDEBAR_KEY = "pos-sidebar-collapsed";
const isSidebarCollapsed = shallowRef(localStorage.getItem(POS_SIDEBAR_KEY) !== "false");
const isCashMovementDialogVisible = shallowRef(false);
const isMobileNavigationOpen = shallowRef(false);
const isCompactViewport = shallowRef(window.innerWidth < 1024);

watch(isSidebarCollapsed, (collapsed) => {
  localStorage.setItem(POS_SIDEBAR_KEY, String(collapsed));
});

export function usePosLayout() {
  const { canAll } = useAuth();
  const posStore = usePosStore();
  const hasOwnOpenShift = computed(() => posStore.isShiftOpen && posStore.isCashier);
  const canOpenShift = computed(() => canAll(["pos.access", "shift.open"]));
  const canCloseShift = computed(() => hasOwnOpenShift.value && canAll(["pos.access", "shift.close"]));
  const canRecordCashMovement = computed(() => hasOwnOpenShift.value && canAll(["pos.access", "cash_movement.create"]));
  function toggleNavigation(): void {
    if (isCompactViewport.value) {
      isMobileNavigationOpen.value = !isMobileNavigationOpen.value;
      return;
    }

    isSidebarCollapsed.value = !isSidebarCollapsed.value;
  }

  function closeMobileNavigation(): void {
    isMobileNavigationOpen.value = false;
  }

  function setCompactViewport(isCompact: boolean): void {
    isCompactViewport.value = isCompact;
    if (!isCompact) closeMobileNavigation();
  }

  function openCashMovementDialog(): void {
    if (canRecordCashMovement.value) isCashMovementDialogVisible.value = true;
  }

  function closeCashMovementDialog(): void {
    isCashMovementDialogVisible.value = false;
  }

  return {
    isSidebarCollapsed: readonly(isSidebarCollapsed),
    isMobileNavigationOpen: readonly(isMobileNavigationOpen),
    isCompactViewport: readonly(isCompactViewport),
    isCashMovementDialogVisible,
    canOpenShift,
    canCloseShift,
    canRecordCashMovement,
    toggleNavigation,
    closeMobileNavigation,
    setCompactViewport,
    openCashMovementDialog,
    closeCashMovementDialog,
  };
}
