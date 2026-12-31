import { onMounted, onUnmounted } from "vue";
import { router } from "@inertiajs/vue3";
import { useI18n } from "vue-i18n";

export function useStoreDraftGuard(isDirty: () => boolean, isBusy: () => boolean) {
  const { t } = useI18n();
  const navigation = (window as Window & { navigation?: EventTarget }).navigation;
  let stopBefore: (() => void) | undefined;

  function mayLeave() {
    return !isBusy() && (!isDirty() || window.confirm(t("You have unsaved changes. Leave this page without saving?")));
  }

  function guardHistory(event: Event) {
    if (event.cancelable && "navigationType" in event && event.navigationType === "traverse" && !mayLeave()) event.preventDefault();
  }

  function beforeUnload(event: BeforeUnloadEvent) {
    if (!isDirty()) return;
    event.preventDefault();
    event.returnValue = true;
  }

  onMounted(() => {
    stopBefore = router.on("before", ({ detail: { visit } }) => {
      if (visit.method === "get" && !visit.async) return mayLeave();
    });
    navigation?.addEventListener("navigate", guardHistory);
    window.addEventListener("beforeunload", beforeUnload);
  });
  onUnmounted(() => {
    stopBefore?.();
    navigation?.removeEventListener("navigate", guardHistory);
    window.removeEventListener("beforeunload", beforeUnload);
  });

  return { fallbackMayLeave: navigation ? undefined : mayLeave };
}
