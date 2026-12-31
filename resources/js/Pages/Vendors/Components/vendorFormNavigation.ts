import { router, useRemember } from "@inertiajs/vue3";
import { onMounted, onUnmounted, unref } from "vue";
import { useI18n } from "vue-i18n";

let pendingReturn: { destination: string; query: string } | undefined;

export function visitVendorForm(destination: string) {
  const entry = {
    destination: new URL(destination, window.location.origin).pathname,
    query: window.location.search,
  };
  router.visit(destination, {
    onStart: () => { pendingReturn = entry; },
    onFinish: () => {
      if (pendingReturn === entry) pendingReturn = undefined;
    },
  });
}

export function useVendorListReturn() {
  const query = pendingReturn?.destination === window.location.pathname ? pendingReturn.query : "";
  const origin = useRemember({ query }, "vendors.form.list-return");

  return (listUrl: string) => {
    const list = new URL(listUrl, window.location.origin);
    list.search = unref(origin).query;
    return list.href;
  };
}

export function useVendorDraftGuard(readDraft: () => unknown, isSaving: () => boolean) {
  const { t } = useI18n();
  const snapshot = () => JSON.stringify(readDraft());
  let baseline = snapshot();
  const isDirty = () => snapshot() !== baseline;
  let stopBefore: (() => void) | undefined;

  function beforeUnload(event: BeforeUnloadEvent) {
    if (!isDirty()) return;
    event.preventDefault();
    event.returnValue = true;
  }

  onMounted(() => {
    stopBefore = router.on("before", ({ detail: { visit } }) => {
      if (visit.method === "get" && !visit.async) {
        return !isSaving() && (!isDirty() || window.confirm(t("You have unsaved changes. Leave this page without saving?")));
      }
    });
    window.addEventListener("beforeunload", beforeUnload);
  });

  onUnmounted(() => {
    stopBefore?.();
    window.removeEventListener("beforeunload", beforeUnload);
  });

  return {
    captureSubmission() {
      const submitted = snapshot();
      return () => { baseline = submitted; };
    },
  };
}
