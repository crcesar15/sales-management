import { router } from "@inertiajs/vue3";
import { onMounted, onUnmounted } from "vue";
import { useI18n } from "vue-i18n";

export function useReceptionDraftGuard(readDraft: () => unknown, isSaving: () => boolean) {
  const { t } = useI18n();
  const snapshot = () => JSON.stringify(readDraft());
  let baseline = snapshot();
  const isDirty = () => snapshot() !== baseline;
  let stopBefore: (() => void) | undefined;

  function confirmLeaving() {
    return !isSaving() && (!isDirty() || window.confirm(t("You have unsaved changes. Leave this page without saving?")));
  }

  function beforeUnload(event: BeforeUnloadEvent) {
    if (!isDirty()) return;
    event.preventDefault();
    event.returnValue = true;
  }

  onMounted(() => {
    stopBefore = router.on("before", ({ detail: { visit } }) => {
      // Form mutations are not exits. Only a successful save updates the draft baseline.
      if (visit.method === "get") return confirmLeaving();
    });
    window.addEventListener("beforeunload", beforeUnload);
  });

  onUnmounted(() => {
    stopBefore?.();
    window.removeEventListener("beforeunload", beforeUnload);
  });

  function captureSubmission() {
    const submitted = snapshot();
    return () => { baseline = submitted; };
  }

  return { confirmLeaving, captureSubmission };
}
