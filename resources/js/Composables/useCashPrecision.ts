import { computed } from "vue";
import { useI18n } from "vue-i18n";
import { string } from "yup";
import { useAuth } from "@composables/useAuth";

const cashDecimal = /^(?:\d+(?:[.,]\d*)?|[.,]\d+)$/;

export function cashAmountText(value: string): string {
  return value.replace(",", ".").replace(/^\./, "0.").replace(/\.$/, "");
}

export function cashDecimalPlaces(value: string): number | null {
  if (!cashDecimal.test(value)) return null;
  return (value.split(/[.,]/)[1] ?? "").replace(/0+$/, "").length;
}

export function useCashPrecision() {
  const { getSetting } = useAuth();
  const { t } = useI18n();
  const precision = computed(() => {
    const setting = String(getSetting("finance", "decimal_precision") ?? "").trim();
    return /^(?:\+?[0-6]|-0)$/.test(setting) ? Math.abs(Number(setting)) : 6;
  });

  function precisionMessage(places: number) {
    return places === 6
      ? t("Enter a non-negative amount with up to six decimal places.")
      : t("Enter a non-negative amount with up to {places} decimal places.", { places });
  }

  function amountRule(requiredMessage: string) {
    return string().required(requiredMessage).test("cash-precision", (value, context) => {
      if (!value) return true;
      const places = cashDecimalPlaces(value);
      return (places !== null && places <= precision.value) || context.createError({ message: precisionMessage(precision.value) });
    });
  }

  function cashError(message: string) {
    const limit = /^The amount cannot have more than ([0-6]) significant decimal places\.$/.exec(message);
    return limit ? t("The amount cannot have more than {places} significant decimal places.", { places: limit[1] }) : t(message);
  }

  return { amountRule, cashError, precisionMessage };
}
