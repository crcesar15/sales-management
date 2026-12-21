import { computed, nextTick, ref, watch, type Ref } from "vue";
import { useI18n } from "vue-i18n";
import { useToast } from "primevue";
import type { ToastMessageOptions } from "primevue/toast";

export function useVariantValidationFeedback() {
  const { t, te } = useI18n();
  const toast = useToast();
  const translate = (message: string) => te(message) ? t(message) : message;
  let notice: ToastMessageOptions | undefined;

  function report(ids: (string | null)[], formError?: string) {
    const controls = [...new Set(ids.filter(id => id != null))];
    if (notice) toast.remove(notice);
    if (!controls.length && !formError) return;
    notice = {
      severity: controls.length ? "warn" : "error",
      summary: controls.length ? t("{count} fields need attention", controls.length) : t("Error"),
      detail: formError ? translate(formError) : undefined,
      life: 3000,
    };
    toast.add(notice);
    if (!controls.length) return;
    nextTick(() => {
      const control = document.getElementById(controls[0]);
      if (!control?.getClientRects().length || control.matches(":disabled")) return;
      control.focus({ preventScroll: true });
      control.scrollIntoView({ block: "center" });
    });
  }

  return { report, translate };
}

type Errors = Record<string, string | undefined>;

// VeeValidate can re-run the schema when any field changes. Keep rejections the
// schema cannot reproduce until the affected value changes or the form resets.
export function retainVariantFieldErrors(
  clientErrors: Readonly<Ref<Errors>>,
  fieldValues: () => Record<string, unknown>,
  setErrors: (errors: Errors) => void,
) {
  const retained = ref<Errors>({});
  function clearFields(fields: string[]) {
    const cleared: Errors = {};
    for (const field of fields) {
      const error = retained.value[field];
      if (error && clientErrors.value[field] === error) cleared[field] = undefined;
      delete retained.value[field];
    }
    if (Object.keys(cleared).length) setErrors(cleared);
  }

  watch(() => ({ ...fieldValues() }), (values, previous) => {
    clearFields(Object.keys(retained.value).filter(field => !Object.is(values[field], previous[field])));
  }, { flush: "sync" });

  function clearServerErrors() {
    clearFields(Object.keys(retained.value));
  }

  function rememberServerErrors(errors: Errors) {
    clearServerErrors();
    const values = fieldValues();
    retained.value = Object.fromEntries(Object.entries(errors).filter(([field, error]) => error && Object.hasOwn(values, field)));
    setErrors(retained.value);
  }

  return {
    errors: computed(() => ({ ...clientErrors.value, ...retained.value })),
    rememberServerErrors,
    clearServerErrors,
  };
}
