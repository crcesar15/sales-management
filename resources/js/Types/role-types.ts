import type { Permission } from "./permission-types";

interface RoleBase {
  name: string;
}

export interface RoleResponse extends RoleBase {
  id: number;
  created_at: string;
  updated_at: string;
  permissions: Permission[];
}

export interface RoleListState {
  protected: boolean;
  occupied: boolean;
}

export interface RoleListSettings {
  order_by: string;
  order_direction: 'asc' | 'desc';
  per_page: number;
}

export interface RolePayload extends RoleBase {
  permissions: string[];
}
