export interface PendingVariantValue {
  optionId: number;
  valueId: number;
  optionLabel: string;
  valueLabel: string;
}

export interface PendingVariant {
  key: string;
  values: PendingVariantValue[];
}

export const variantKey = (ids: number[]) => [...ids].sort((a, b) => a - b).join(",");
