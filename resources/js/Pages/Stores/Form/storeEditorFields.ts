import type { StoreResponse } from "@/Types/store-types";

export interface StoreEditorUser {
  id: number;
  full_name: string;
  email: string;
}

export type EditableStore = Omit<StoreResponse, "users"> & { users?: StoreEditorUser[] };

export const storeFieldIds = {
  name: "name",
  code: "code",
  address: "address",
  city: "city",
  state: "state",
  zip_code: "zip-code",
  phone: "phone",
  email: "email",
  status: "status",
} as const;

export type StoreFieldName = keyof typeof storeFieldIds;
export const storeFieldNames = Object.keys(storeFieldIds) as StoreFieldName[];
export const storeUsersId = "store-users";
