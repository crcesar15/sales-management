import axios from "axios";
import { nextTick, reactive, watch, type Ref } from "vue";
import { useI18n } from "vue-i18n";
import { useToast } from "primevue";
import type { ToastMessageOptions } from "primevue/toast";

export const productFieldIds = {
  name: "name",
  description: "description",
  categories_ids: "categories",
  brand_id: "brand",
  measurement_unit_id: "measurement-unit",
  status: "status",
};

export function optionNameIssue(names: string[], index: number) {
  const name = names[index];
  if (!name.trim()) return "Name is required";
  if (names.some((other, i) => i !== index && other === name)) return "This option name is already in use.";
}

export function useProductFormFeedback(registeredControlIds: Record<string, string>, extraControlIds?: () => Record<string, string>) {
  const registeredFields = Object.keys(registeredControlIds);
  const controlIds = () => ({ ...registeredControlIds, ...extraControlIds?.() });
  const { t, te } = useI18n();
  const toast = useToast();
  let validationToast: ToastMessageOptions | undefined;
  const serverErrors = reactive<Record<string, string>>({});
  let form: {
    errors: Readonly<Ref<Record<string, string | undefined>>>;
    setErrors: (errors: Record<string, string | undefined>) => void;
  };

  function clearServerError(field: string) {
    const error = serverErrors[field];
    if (!error) return;
    delete serverErrors[field];
    if (registeredFields.includes(field) && form.errors.value[field] === error) {
      form.setErrors({ [field]: undefined });
    }
  }

  function clearServerErrors() {
    for (const field of Object.keys(serverErrors)) clearServerError(field);
  }

  function trackFieldChanges(values: Record<string, unknown>, errors: typeof form.errors, setErrors: typeof form.setErrors) {
    form = { errors, setErrors };
    for (const field of registeredFields) {
      watch(() => values[field], () => clearServerError(field), { deep: true, flush: "sync" });
    }
  }

  const message = (value: string) => te(value) ? t(value) : value;

  function splitErrors(errors: Record<string, string | undefined>) {
    const fieldErrors: Record<string, string> = {};
    const otherErrors: [string, string][] = [];
    const messages = new Map<string, Set<string>>();
    const fields = controlIds();

    for (const [path, error] of Object.entries(errors)) {
      if (!error) continue;
      // Indexed category errors all belong to the same multiselect.
      const field = /^categories_ids(?:\.\d+|\[\d+\])$/.test(path) ? "categories_ids" : path;
      if (!Object.prototype.hasOwnProperty.call(fields, field)) {
        otherErrors.push([path, message(error)]);
        continue;
      }
      const fieldMessages = messages.get(field) ?? new Set<string>();
      fieldMessages.add(message(error));
      messages.set(field, fieldMessages);
    }

    for (const [field, fieldMessages] of messages) fieldErrors[field] = [...fieldMessages].join(" ");
    return { fieldErrors, otherErrors };
  }

  function clearValidationToast() {
    if (!validationToast) return;
    toast.remove(validationToast);
    validationToast = undefined;
  }

  function visibleErrors(clientErrors: Record<string, string | undefined>) {
    return { ...serverErrors, ...splitErrors(clientErrors).fieldErrors };
  }

  function applyServerErrors(errors: Record<string, string | undefined>) {
    const { fieldErrors, otherErrors } = splitErrors(errors);
    clearServerErrors();
    Object.assign(serverErrors, fieldErrors);
    // Only VeeValidate fields are mirrored; option names are owned by the option editor.
    const registeredErrors = Object.fromEntries(registeredFields.filter((field) => fieldErrors[field]).map((field) => [field, fieldErrors[field]]));
    form.setErrors(registeredErrors);
    return otherErrors;
  }

  function reportInvalidFields(fieldErrors: Record<string, string>) {
    const ids = Object.entries(controlIds()).filter(([field]) => fieldErrors[field]).map(([, id]) => id);
    clearValidationToast();
    if (!ids.length) return;
    validationToast = { severity: "warn", summary: t("{count} fields need attention", ids.length), life: 3000 };
    toast.add(validationToast);

    nextTick(() => {
      const control = document.getElementById(ids[0]);
      if (!control?.matches('[aria-invalid="true"]') || control.closest("[inert]")) return;
      const modal = document.querySelector('[role="dialog"][aria-modal="true"]');
      if (modal && !modal.contains(control)) return;
      control.focus({ preventScroll: true });
      control.scrollIntoView({ block: "center" });
    });
  }

  function reportDialogRejection(error: unknown) {
    if (!axios.isAxiosError<{ errors?: Record<string, string[]> }>(error) || error.response?.status !== 422) {
      clearServerErrors();
      return [t("An unexpected error occurred.")];
    }
    const otherErrors = applyServerErrors(Object.fromEntries(
      Object.entries(error.response.data?.errors ?? {}).map(([field, messages]) => [field, messages[0]]),
    ));
    reportInvalidFields(serverErrors);
    if (!Object.keys(serverErrors).length && !otherErrors.length) return [t("An unexpected error occurred.")];
    return otherErrors.map(([, error]) => error);
  }

  return { serverErrors, clearServerErrors, trackFieldChanges, visibleErrors, applyServerErrors, clearValidationToast, reportInvalidFields, reportDialogRejection };
}
