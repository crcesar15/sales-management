export interface ActivityLogProperties {
  old: Record<string, unknown> | null;
  attributes: Record<string, unknown> | null;
  old_timezone?: string;
  new_timezone?: string;
  effective_at?: string;
  receipt_id?: number;
  source_sales_order_id?: number;
  target_sales_order_id?: number;
}

export interface ActivityLogCauser {
  id: number | null;
  full_name: string | null;
}

export interface AccessAuditContext {
  client_ip?: string | null;
  attempted_identifier?: string;
  source?: "admin_replacement" | "own_change" | "email_recovery";
  permissions_added?: string[];
  permissions_removed?: string[];
  members_added?: number[];
  members_removed?: number[];
  roles_added?: number[];
  roles_removed?: number[];
}

export interface ActivityLog {
  id: number;
  log_name: string;
  description: string;
  event: string | null;
  subject_type: string | null;
  subject_id: number | null;
  properties: ActivityLogProperties;
  access_context?: AccessAuditContext;
  access_actor?: "verified" | "unverified_attempt" | "unavailable";
  text_change_fields: string[];
  causer: ActivityLogCauser | null;
  created_at: string | null;
}

export interface ActivityLogFilters {
  filter: string | null;
  event: string | null;
  order_by: string;
  order_direction: "asc" | "desc";
  per_page: number;
}

export interface ActivityLogCollection {
  data: ActivityLog[];
  meta: {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
  };
}
