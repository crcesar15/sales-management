<script lang="ts">
export interface RoleEditorUser {
  id: number;
  full_name: string;
  email: string;
  status?: string;
}
</script>

<script setup lang="ts">
import { computed, nextTick, shallowRef, useTemplateRef, watch } from "vue";
import { AutoComplete, Avatar, Badge, Button, Card, InputText, Tag, useToast } from "primevue";
import { router } from "@inertiajs/vue3";
import { useI18n } from "vue-i18n";
import { useForm } from "vee-validate";
import { toTypedSchema } from "@vee-validate/yup";
import { object, string } from "yup";
import { route } from "ziggy-js";
import AdminPageHeader from "@layouts/Components/AdminPageHeader.vue";
import { usePermissions } from "@composables/usePermissions";
import { useStoreDraftGuard } from "@pages/Stores/Form/useStoreDraftGuard";
import type { RawPermission } from "@app-types/permission-types";
import type { RoleResponse } from "@app-types/role-types";
import PermissionMatrix from "./PermissionMatrix.vue";

const props = defineProps<{
  role?: RoleResponse;
  protectedRole?: boolean;
  permissions?: string[];
  availablePermissions: RawPermission[];
  availableUsers: RoleEditorUser[];
  assignedUsers?: RoleEditorUser[];
}>();
const { t } = useI18n();
const toast = useToast();
const form = useTemplateRef<HTMLFormElement>("form");
const title = computed(() => props.role ? `${t('Edit role')} #${props.role.id}` : t('Add role'));
const { handleSubmit, errors, defineField, setErrors, meta, isSubmitting, submitCount } = useForm({
  validationSchema: toTypedSchema(object({ name: string().trim().required("Name is required").max(255, "Role name cannot exceed 255 characters.") })),
  initialValues: { name: props.role?.name ?? "" },
});
const [name, nameAttrs] = defineField("name");
const { matrix, filteredMatrix, searchQuery, enabledPermissionNames, changed, setPermissions } = usePermissions(props.availablePermissions, props.permissions);
const lockedPermissions = computed(() => new Set(props.protectedRole ? props.permissions : []));
const assigned = shallowRef([...(props.assignedUsers ?? [])]);
const originalIds = new Set(assigned.value.map(user => user.id));
const membershipChanged = computed(() => assigned.value.length !== originalIds.size || assigned.value.some(user => !originalIds.has(user.id)));
const userSearch = shallowRef<RoleEditorUser | string | null>(null);
const suggestions = shallowRef<RoleEditorUser[]>([]);
const membersError = shallowRef<string>();
const permissionsError = shallowRef<string>();
const formError = shallowRef<string>();
const focusId = shallowRef<string>();
const saving = shallowRef(false);
const busy = computed(() => saving.value || isSubmitting.value);
const nameError = computed(() => submitCount.value > 0 ? errors.value.name : undefined);
let saved = false;
const { fallbackMayLeave } = useStoreDraftGuard(() => !saved && (meta.value.dirty || changed.value || membershipChanged.value), () => !saved && busy.value);

function searchUsers(query: string) {
  const term = query.toLowerCase();
  suggestions.value = props.availableUsers.filter(user => !assigned.value.some(existing => existing.id === user.id) &&
    (user.full_name.toLowerCase().includes(term) || user.email.toLowerCase().includes(term)));
}

function addUser(user: RoleEditorUser) {
  if (busy.value || assigned.value.some(existing => existing.id === user.id)) return;
  assigned.value = [...assigned.value, user];
  membersError.value = undefined;
  void nextTick(() => { userSearch.value = null; });
}

function removeUser(id: number) {
  assigned.value = assigned.value.filter(user => user.id !== id);
  membersError.value = undefined;
  form.value?.querySelector<HTMLElement>("#role-users")?.focus();
}

function showFailure(messages: Record<string, string | undefined>, fromServer: boolean) {
  const nameMessage = messages.name;
  if (fromServer) setErrors({ name: nameMessage });
  for (const [field, message] of Object.entries(messages)) {
    if (!message || field === "name") continue;
    if (/^permissions(?:\.\d+|\[\d+\])?$/.test(field)) permissionsError.value ??= message;
    else if (/^users(?:\.\d+|\[\d+\])?$/.test(field)) membersError.value ??= message;
    else formError.value ??= message;
  }
  const ids = [nameMessage && "role-name", permissionsError.value && "role-permissions-filter", membersError.value && "role-users"].filter(Boolean);
  if (ids.length) toast.add({ severity: "warn", summary: t("{count} fields need attention", ids.length), life: 3500 });
  else formError.value ??= t("Please review the errors in the form");
  focusId.value = ids[0] || undefined;
}

watch([busy, focusId], ([pending, id]) => {
  if (pending || !id) return;
  const control = form.value?.querySelector<HTMLElement>(`#${id}`);
  control?.scrollIntoView({ block: "center" });
  control?.focus({ preventScroll: true });
  focusId.value = undefined;
}, { flush: "post" });

const validateAndSubmit = handleSubmit(values => {
  saving.value = true;
  const payload = {
    name: props.protectedRole && props.role ? props.role.name : values.name,
    permissions: [...new Set([...lockedPermissions.value, ...enabledPermissionNames.value])],
    users: assigned.value.map(user => user.id),
  };
  const requestFailed = () => {
    formError.value = t("Could not save the role. Your changes are still here.");
    return false;
  };
  const options = {
    preserveScroll: "errors" as const,
    onSuccess: () => { saved = true; },
    onError: (messages: Record<string, string>) => showFailure(messages, true),
    onHttpException: requestFailed,
    onNetworkError: requestFailed,
    onFinish: () => { saving.value = false; },
  };
  if (props.role) router.put(route("roles.update", props.role.id), payload, options);
  else router.post(route("roles.store"), payload, options);
}, ({ errors }) => showFailure(errors, false));

function submit() {
  if (busy.value) return;
  membersError.value = permissionsError.value = formError.value = focusId.value = undefined;
  void validateAndSubmit();
}
</script>

<template>
  <main class="admin-form-page flex min-w-0 flex-1 flex-col">
    <AdminPageHeader :title="title" :compact-title="title" :may-leave="fallbackMayLeave" :navigation-disabled="busy" stronger-list-contrast class="mb-4" />
    <form id="role-form" ref="form" class="grid min-w-0 gap-4" novalidate :aria-busy="busy" @submit.prevent="submit">
      <p class="m-0 text-sm text-surface-600 dark:text-surface-300">{{ t('Fields marked with * are required.') }}</p>
      <Card>
        <template #title><h2 class="m-0 text-xl font-semibold">{{ t('Role details') }}</h2></template>
        <template #content>
          <div class="grid gap-2">
            <label for="role-name" class="font-medium">{{ t('Name') }} <span v-if="!protectedRole" aria-hidden="true" class="text-red-700 dark:text-red-300">*</span></label>
            <InputText
              id="role-name" v-model="name" v-bind="nameAttrs" autocomplete="off" :required="!protectedRole" :readonly="protectedRole" :disabled="saving" :invalid="!!nameError"
              :aria-invalid="!!nameError" :aria-describedby="nameError ? 'role-name-error' : protectedRole ? 'protected-role-note' : undefined" fluid class="min-w-0"
            />
            <p v-if="protectedRole" id="protected-role-note" class="m-0 flex items-baseline gap-2 text-sm text-surface-600 dark:text-surface-300">
              <i class="fa fa-lock" aria-hidden="true" />{{ t('The name and existing permissions are locked. You can add permissions and manage members.') }}
            </p>
            <p v-if="nameError" id="role-name-error" role="alert" class="m-0 flex items-baseline gap-2 text-sm text-red-700 dark:text-red-300">
              <i class="fa fa-circle-exclamation" aria-hidden="true" />{{ t(nameError) }}
            </p>
          </div>
        </template>
      </Card>
      <PermissionMatrix
        v-model:search-query="searchQuery" :matrix="matrix" :visible-rows="filteredMatrix" :disabled="busy"
        :error="permissionsError ? t(permissionsError) : undefined" :locked-permissions="lockedPermissions"
        @change="(names, enabled) => { setPermissions(names.filter(name => !lockedPermissions.has(name)), enabled); permissionsError = undefined; }"
      />
      <Card>
        <template #title>
          <div class="flex items-center justify-between gap-2">
            <h2 class="m-0 text-xl font-semibold">{{ t('Assigned Users') }}</h2>
            <Badge :value="assigned.length" severity="secondary" />
          </div>
        </template>
        <template #content>
          <div class="grid min-w-0 gap-2">
            <label id="role-users-label" for="role-users" class="font-medium">{{ t('Search users...') }}</label>
            <AutoComplete
              v-model="userSearch" input-id="role-users" aria-labelledby="role-users-label" :suggestions="suggestions"
              option-label="full_name" force-selection fluid :invalid="!!membersError" :disabled="saving"
              :pt="{ pcInputText: { root: { 'aria-describedby': membersError ? 'role-users-error' : undefined } } }"
              @complete="searchUsers($event.query)" @option-select="addUser($event.value)"
            >
              <template #option="{ option }"><span class="wrap-anywhere">{{ option.full_name }}</span></template>
            </AutoComplete>
            <p v-if="membersError" id="role-users-error" role="alert" class="m-0 flex items-baseline gap-2 text-sm text-red-700 dark:text-red-300">
              <i class="fa fa-circle-exclamation" aria-hidden="true" />{{ t(membersError) }}
            </p>
            <p v-if="!assigned.length" class="m-0 py-3 text-sm text-surface-600 dark:text-surface-300">{{ t('No users assigned yet') }}</p>
            <ul v-else class="m-0 list-none divide-y divide-surface-200 p-0 dark:divide-surface-700">
              <li v-for="user in assigned" :key="user.id" class="flex min-w-0 items-center gap-3 py-2">
                <Avatar :label="user.full_name.charAt(0).toUpperCase()" aria-hidden="true" shape="circle" />
                <div class="flex min-w-0 flex-1 flex-wrap items-center gap-2">
                  <span class="wrap-anywhere">{{ user.full_name }}</span>
                  <Tag v-if="user.status === 'active' || user.status === 'inactive'" :value="t(user.status === 'active' ? 'Active' : 'Inactive')" severity="secondary" />
                </div>
                <Button
                  type="button" icon="fa fa-trash" :aria-label="t('Remove {user}', { user: user.full_name })" :disabled="busy"
                  class="min-h-11 min-w-11" text rounded severity="danger" @click="removeUser(user.id)"
                />
              </li>
            </ul>
          </div>
        </template>
      </Card>
      <p v-if="formError" role="alert" class="m-0 text-red-700 dark:text-red-300">{{ t(formError) }}</p>
    </form>
    <div class="@container mt-auto">
      <hr class="my-4 border-t border-surface-200 dark:border-surface-700" />
      <div class="flex justify-end">
        <Button
          type="submit" form="role-form" icon="fa fa-save" :label="t(saving ? 'Saving…' : 'Save')" :loading="saving" :disabled="busy"
          class="[--admin-control-min:3rem] w-full @xl:w-1/2 @4xl:w-1/3"
        />
      </div>
    </div>
  </main>
</template>
