<script setup lang="ts">
import { isAxiosError } from 'axios';
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import AdminNav from '@/components/admin/AdminNav.vue';
import AppLayout from '@/components/AppLayout.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import LoadError from '@/components/LoadError.vue';
import RelativeTime from '@/components/RelativeTime.vue';
import SkeletonBlock from '@/components/SkeletonBlock.vue';
import { usePageTitle } from '@/composables/usePageTitle';
import { useToasts } from '@/composables/useToasts';
import { dangerButtonClass, secondaryButtonClass } from '@/lib/buttons';
import { http } from '@/lib/http';
import { listPanelClass } from '@/lib/sections';
import { useAuthStore } from '@/stores/auth';
import type { ResourceResponse } from '@/types/api';
import type { AdminUserDetail, Role } from '@/types/models';

const { t } = useI18n();
const route = useRoute();
const router = useRouter();
const auth = useAuthStore();
const { showToast } = useToasts();

const userId = computed(() => String(route.params.id ?? ''));
const user = ref<AdminUserDetail | null>(null);
const isLoading = ref(true);
const hasFailed = ref(false);

usePageTitle(() => (user.value ? `${user.value.name} · ${t('admin.title')}` : t('admin.title')));

const isSelf = computed(() => user.value?.id === auth.user?.id);
const canModerateTarget = computed(() => !isSelf.value && (auth.isAdmin || user.value?.role === 'user'));
const canImpersonateTarget = computed(
    () => auth.isAdmin && !isSelf.value && !auth.isImpersonating && user.value?.suspended_at === null,
);
const selectedRole = ref<Role>('user');
const isConfirmingRole = ref(false);
const isUpdatingRole = ref(false);
const roleError = ref<string | null>(null);

const nameInput = ref('');
const nameError = ref<string | null>(null);
const isUpdatingName = ref(false);

const isConfirmingSuspend = ref(false);
const suspendReason = ref('');
const isUpdatingSuspend = ref(false);
const suspendError = ref<string | null>(null);

const isConfirmingImpersonate = ref(false);
const isImpersonatingUser = ref(false);
const impersonateError = ref<string | null>(null);

const isConfirmingDelete = ref(false);
const isDeleting = ref(false);
const deleteError = ref<string | null>(null);

async function loadUser(): Promise<void> {
    isLoading.value = true;
    hasFailed.value = false;
    try {
        const { data } = await http.get<ResourceResponse<AdminUserDetail>>(`/api/admin/users/${userId.value}`);
        user.value = data.data;
        selectedRole.value = data.data.role;
        nameInput.value = data.data.name;
        nameError.value = null;
    } catch {
        hasFailed.value = true;
    } finally {
        isLoading.value = false;
    }
}

watch(userId, loadUser, { immediate: true });

async function updateName(): Promise<void> {
    if (!user.value) {
        return;
    }
    const trimmed = nameInput.value.trim();
    if (!trimmed || trimmed === user.value.name) {
        return;
    }
    isUpdatingName.value = true;
    nameError.value = null;
    try {
        const { data } = await http.patch<ResourceResponse<AdminUserDetail>>(`/api/admin/users/${user.value.id}/name`, {
            name: trimmed,
        });
        user.value = data.data;
        nameInput.value = data.data.name;
        showToast(t('admin.users.detail.nameSaved'));
    } catch (error) {
        if (isAxiosError(error) && error.response?.status === 422) {
            const errors = error.response.data?.errors as Record<string, string[]> | undefined;
            nameError.value = errors?.name?.[0] ?? t('admin.users.detail.nameFailed');
        } else {
            nameError.value = t('admin.users.detail.nameFailed');
        }
    } finally {
        isUpdatingName.value = false;
    }
}

function askRoleConfirmation(): void {
    if (!user.value || isSelf.value || selectedRole.value === user.value.role) {
        return;
    }
    roleError.value = null;
    isConfirmingRole.value = true;
}

function cancelRoleChange(): void {
    if (user.value) {
        selectedRole.value = user.value.role;
    }
    roleError.value = null;
    isConfirmingRole.value = false;
}

async function updateRole(): Promise<void> {
    if (!user.value || isSelf.value || selectedRole.value === user.value.role) {
        return;
    }
    isUpdatingRole.value = true;
    roleError.value = null;
    try {
        const { data } = await http.patch<ResourceResponse<AdminUserDetail>>(`/api/admin/users/${user.value.id}/role`, {
            role: selectedRole.value,
        });
        user.value = data.data;
        selectedRole.value = data.data.role;
        isConfirmingRole.value = false;
        showToast(t('admin.users.detail.roleSaved'));
    } catch {
        roleError.value = t('admin.users.detail.roleFailed');
    } finally {
        isUpdatingRole.value = false;
    }
}

async function toggleSuspend(): Promise<void> {
    if (!user.value || isSelf.value) {
        return;
    }
    isUpdatingSuspend.value = true;
    suspendError.value = null;
    try {
        const wasSuspended = user.value.suspended_at !== null;
        const { data } = wasSuspended
            ? await http.delete<ResourceResponse<AdminUserDetail>>(`/api/admin/users/${user.value.id}/suspend`)
            : await http.post<ResourceResponse<AdminUserDetail>>(`/api/admin/users/${user.value.id}/suspend`, {
                  reason: suspendReason.value.trim() || undefined,
              });
        user.value = data.data;
        isConfirmingSuspend.value = false;
        suspendReason.value = '';
        showToast(t(wasSuspended ? 'admin.users.detail.unsuspendedToast' : 'admin.users.detail.suspendedToast'));
    } catch {
        suspendError.value = t('admin.users.detail.suspendFailed');
    } finally {
        isUpdatingSuspend.value = false;
    }
}

async function impersonateUser(): Promise<void> {
    if (!user.value || !canImpersonateTarget.value) {
        return;
    }
    isImpersonatingUser.value = true;
    impersonateError.value = null;
    try {
        await auth.impersonate(user.value.id);
        isConfirmingImpersonate.value = false;
        showToast(t('admin.impersonation.startedToast', { name: auth.user?.name ?? '' }));
        await router.push({ name: 'home' });
    } catch {
        impersonateError.value = t('admin.impersonation.failed');
    } finally {
        isImpersonatingUser.value = false;
    }
}

async function deleteAccount(): Promise<void> {
    if (!user.value || isSelf.value) {
        return;
    }
    isDeleting.value = true;
    deleteError.value = null;
    try {
        await http.delete(`/api/admin/users/${user.value.id}`);
        isConfirmingDelete.value = false;
        showToast(t('admin.users.detail.deletedToast'));
        await router.push({ name: 'admin.users' });
    } catch {
        deleteError.value = t('admin.users.detail.deleteFailed');
    } finally {
        isDeleting.value = false;
    }
}
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="text-2xl font-semibold">{{ $t('admin.title') }}</h1>
            <AdminNav class="mt-4" />

            <div class="mt-4">
                <RouterLink :to="{ name: 'admin.users' }" class="text-sm text-brand-700 dark:text-brand-300 hover:underline">
                    ← {{ $t('admin.users.detail.backToList') }}
                </RouterLink>
            </div>

            <LoadError v-if="hasFailed" :message="$t('admin.users.detail.loadFailed')" class="mt-4" @retry="loadUser" />

            <div v-else-if="isLoading" class="mt-4 space-y-4">
                <div :class="listPanelClass">
                    <SkeletonBlock class="h-6 w-48" />
                    <SkeletonBlock class="mt-2 h-4 w-64" />
                </div>
            </div>

            <div v-else-if="user" class="mt-4 space-y-6">
                <section :class="listPanelClass">
                    <div class="flex flex-wrap items-start justify-between gap-4">
                        <div>
                            <div class="flex flex-wrap items-center gap-2.5">
                                <h2 class="text-xl font-semibold">{{ user.name }}</h2>
                                <span
                                    v-if="user.suspended_at"
                                    class="inline-flex items-center rounded-full bg-red-100 px-2.5 py-0.5 text-xs font-medium text-red-700 dark:bg-red-950/60 dark:text-red-300"
                                >
                                    {{ $t('admin.users.status.suspended') }}
                                </span>
                                <span
                                    class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium"
                                    :class="
                                        user.email_verified_at
                                            ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300'
                                            : 'bg-zinc-100 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-400'
                                    "
                                >
                                    {{ user.email_verified_at ? $t('admin.users.status.verified') : $t('admin.users.status.unverified') }}
                                </span>
                            </div>
                            <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">{{ user.email }}</p>
                            <p v-if="user.created_at" class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                                {{ $t('admin.users.columns.joined') }}: <RelativeTime :date="user.created_at" />
                            </p>
                            <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">
                                {{ $t('admin.users.columns.lastLogin') }}:
                                <RelativeTime v-if="user.last_login_at" :date="user.last_login_at" />
                                <span v-else>{{ $t('admin.users.status.never') }}</span>
                            </p>
                            <p
                                v-if="user.suspended_at && user.suspension_reason"
                                class="mt-2 rounded-lg bg-red-50 px-3 py-1.5 text-xs text-red-700 dark:bg-red-950/40 dark:text-red-300"
                            >
                                {{ $t('admin.users.detail.suspendedReasonDisplay', { reason: user.suspension_reason }) }}
                            </p>
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            <button
                                v-if="canImpersonateTarget"
                                type="button"
                                :disabled="isImpersonatingUser"
                                :class="secondaryButtonClass"
                                @click="impersonateError = null; isConfirmingImpersonate = true"
                            >
                                {{ $t('admin.impersonation.button') }}
                            </button>
                            <RouterLink :to="{ name: 'users.show', params: { id: user.id } }" :class="secondaryButtonClass">
                                {{ $t('admin.users.detail.publicProfile') }}
                            </RouterLink>
                        </div>
                    </div>

                    <div class="mt-5 grid grid-cols-2 gap-3 sm:grid-cols-5">
                        <div class="rounded-lg border border-zinc-200 dark:border-zinc-800 p-3">
                            <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ $t('admin.dashboard.cards.wordGroups') }}</p>
                            <p class="mt-1 text-xl font-semibold">{{ user.counts.word_groups }}</p>
                        </div>
                        <div class="rounded-lg border border-zinc-200 dark:border-zinc-800 p-3">
                            <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ $t('admin.dashboard.cards.groupCollections') }}</p>
                            <p class="mt-1 text-xl font-semibold">{{ user.counts.group_collections }}</p>
                        </div>
                        <div class="rounded-lg border border-zinc-200 dark:border-zinc-800 p-3">
                            <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ $t('admin.dashboard.cards.games') }}</p>
                            <p class="mt-1 text-xl font-semibold">{{ user.counts.organized_games }}</p>
                        </div>
                        <div class="rounded-lg border border-zinc-200 dark:border-zinc-800 p-3">
                            <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ $t('admin.users.detail.recentReports') }}</p>
                            <p class="mt-1 text-xl font-semibold">{{ user.counts.drawing_reports }}</p>
                        </div>
                        <div class="rounded-lg border border-zinc-200 dark:border-zinc-800 p-3">
                            <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ $t('admin.users.detail.exclusionsCount') }}</p>
                            <p class="mt-1 text-xl font-semibold">{{ user.counts.exclusions }}</p>
                        </div>
                    </div>
                </section>

                <section :class="listPanelClass">
                    <h3 class="text-base font-semibold">{{ $t('admin.users.detail.dangerZone') }}</h3>
                    <p v-if="isSelf" class="mt-2 text-sm text-zinc-500 dark:text-zinc-400">
                        {{ $t('admin.users.detail.selfActionDisabled') }}
                    </p>

                    <form v-if="canModerateTarget" class="mt-4 flex flex-wrap items-start gap-2" @submit.prevent="updateName">
                        <div class="flex flex-col gap-1">
                            <div class="flex items-center gap-2">
                                <label for="admin-user-name" class="text-sm font-medium">{{ $t('admin.users.detail.nameLabel') }}</label>
                                <input
                                    id="admin-user-name"
                                    v-model="nameInput"
                                    type="text"
                                    maxlength="255"
                                    required
                                    :disabled="isUpdatingName"
                                    class="rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-900 px-3 py-1.5 text-sm"
                                />
                                <button
                                    type="submit"
                                    :disabled="isUpdatingName || !nameInput.trim() || nameInput.trim() === user.name"
                                    :class="secondaryButtonClass"
                                >
                                    {{ $t('admin.users.detail.rename') }}
                                </button>
                            </div>
                            <p v-if="nameError" role="alert" class="text-xs text-red-600 dark:text-red-400">{{ nameError }}</p>
                        </div>
                    </form>

                    <div class="mt-4 flex flex-wrap items-center gap-4 border-t border-zinc-100 dark:border-zinc-800 pt-4">
                        <div v-if="auth.isAdmin" class="flex items-center gap-2">
                            <label for="admin-user-role" class="text-sm font-medium">{{ $t('admin.users.detail.roleLabel') }}</label>
                            <select
                                id="admin-user-role"
                                v-model="selectedRole"
                                :disabled="isSelf || isUpdatingRole"
                                class="rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-900 px-3 py-1.5 text-sm disabled:opacity-50"
                                @change="askRoleConfirmation"
                            >
                                <option value="user">{{ $t('admin.users.roles.user') }}</option>
                                <option value="moderator">{{ $t('admin.users.roles.moderator') }}</option>
                                <option value="admin">{{ $t('admin.users.roles.admin') }}</option>
                            </select>
                        </div>

                        <button
                            v-if="canModerateTarget && user.suspended_at"
                            type="button"
                            :disabled="isUpdatingSuspend"
                            :class="secondaryButtonClass"
                            @click="toggleSuspend"
                        >
                            {{ $t('admin.users.detail.unsuspend') }}
                        </button>
                        <button
                            v-else-if="canModerateTarget"
                            type="button"
                            :disabled="isUpdatingSuspend"
                            :class="secondaryButtonClass"
                            @click="suspendError = null; suspendReason = ''; isConfirmingSuspend = true"
                        >
                            {{ $t('admin.users.detail.suspend') }}
                        </button>

                        <button
                            v-if="auth.isAdmin"
                            type="button"
                            :disabled="isSelf || isDeleting"
                            :class="dangerButtonClass"
                            @click="deleteError = null; isConfirmingDelete = true"
                        >
                            {{ $t('admin.users.detail.delete') }}
                        </button>
                    </div>
                </section>

                <div class="grid gap-6 md:grid-cols-2">
                    <section :class="listPanelClass">
                        <h3 class="text-base font-semibold">{{ $t('admin.users.detail.recentGroups') }}</h3>
                        <p v-if="user.recent_word_groups.length === 0" class="mt-3 text-sm text-zinc-500 dark:text-zinc-400">
                            {{ $t('admin.users.detail.none') }}
                        </p>
                        <ul v-else class="mt-3 divide-y divide-zinc-100 dark:divide-zinc-800 text-sm">
                            <li v-for="group in user.recent_word_groups" :key="group.id" class="flex items-center justify-between gap-2 py-2">
                                <RouterLink :to="{ name: 'word-groups.show', params: { id: group.id } }" class="truncate hover:underline">
                                    {{ group.name }}
                                </RouterLink>
                                <span class="shrink-0 text-xs text-zinc-500 dark:text-zinc-400">{{ group.language.toUpperCase() }}</span>
                            </li>
                        </ul>
                    </section>

                    <section :class="listPanelClass">
                        <h3 class="text-base font-semibold">{{ $t('admin.users.detail.recentReports') }}</h3>
                        <p v-if="user.recent_reports.length === 0" class="mt-3 text-sm text-zinc-500 dark:text-zinc-400">
                            {{ $t('admin.users.detail.none') }}
                        </p>
                        <ul v-else class="mt-3 divide-y divide-zinc-100 dark:divide-zinc-800 text-sm">
                            <li v-for="report in user.recent_reports" :key="report.id" class="flex items-center justify-between gap-2 py-2">
                                <span class="truncate font-medium">{{ report.word }}</span>
                                <span class="shrink-0 text-xs text-zinc-500 dark:text-zinc-400">
                                    {{ report.reviewed_at ? $t('admin.reports.status.reviewed') : $t('admin.reports.status.pending') }}
                                </span>
                            </li>
                        </ul>
                    </section>

                    <section :class="['md:col-span-2', listPanelClass]">
                        <h3 class="text-base font-semibold">{{ $t('admin.users.detail.recentExclusions') }}</h3>
                        <p v-if="user.recent_exclusions.length === 0" class="mt-3 text-sm text-zinc-500 dark:text-zinc-400">
                            {{ $t('admin.users.detail.none') }}
                        </p>
                        <ul v-else class="mt-3 divide-y divide-zinc-100 dark:divide-zinc-800 text-sm">
                            <li v-for="(exclusion, idx) in user.recent_exclusions" :key="`${exclusion.game_id}-${exclusion.kind}-${idx}`" class="flex flex-wrap items-center justify-between gap-2 py-2">
                                <div class="flex items-center gap-2 min-w-0">
                                    <RouterLink :to="{ name: 'games.show', params: { id: exclusion.game_id } }" class="truncate font-medium hover:underline">
                                        {{ exclusion.game_title }}
                                    </RouterLink>
                                    <span class="shrink-0 rounded-full bg-zinc-100 dark:bg-zinc-800 px-2 py-0.5 text-xs text-zinc-600 dark:text-zinc-400">
                                        {{ $t(`admin.exclusions.kinds.${exclusion.kind}`) }}
                                    </span>
                                    <span class="shrink-0 text-xs text-zinc-500 dark:text-zinc-400">
                                        {{ exclusion.votes_count > 0 ? $t('admin.exclusions.votes', exclusion.votes_count) : $t('admin.exclusions.organizer') }}
                                    </span>
                                </div>
                                <span class="shrink-0 text-xs text-zinc-500 dark:text-zinc-400">
                                    <RelativeTime :date="exclusion.excluded_at" />
                                </span>
                            </li>
                        </ul>
                    </section>
                </div>
            </div>

            <ConfirmDialog
                v-if="user"
                :open="isConfirmingRole"
                tone="primary"
                :title="$t('admin.users.detail.roleConfirmTitle', { name: user.name })"
                :message="$t('admin.users.detail.roleConfirmMessage', { from: $t(`admin.users.roles.${user.role}`), to: $t(`admin.users.roles.${selectedRole}`) })"
                :confirm-label="$t('admin.users.detail.roleConfirmButton')"
                :is-processing="isUpdatingRole"
                :error="roleError"
                @update:open="(open) => { if (!open) cancelRoleChange(); }"
                @confirm="updateRole"
            />

            <ConfirmDialog
                v-if="user"
                v-model:open="isConfirmingSuspend"
                :title="$t('admin.users.detail.suspendConfirmTitle', { name: user.name })"
                :message="$t('admin.users.detail.suspendConfirmMessage')"
                :confirm-label="$t('admin.users.detail.suspend')"
                :is-processing="isUpdatingSuspend"
                :error="suspendError"
                @confirm="toggleSuspend"
            >
                <div class="mt-4">
                    <label for="admin-suspend-reason" class="block text-sm font-medium text-zinc-700 dark:text-zinc-300">
                        {{ $t('admin.users.detail.suspendReasonLabel') }}
                    </label>
                    <textarea
                        id="admin-suspend-reason"
                        v-model="suspendReason"
                        rows="2"
                        maxlength="500"
                        :placeholder="$t('admin.users.detail.suspendReasonPlaceholder')"
                        class="mt-1.5 w-full rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-900 px-3 py-2 text-sm"
                    />
                </div>
            </ConfirmDialog>

            <ConfirmDialog
                v-if="user"
                v-model:open="isConfirmingImpersonate"
                tone="primary"
                :title="$t('admin.impersonation.confirmTitle', { name: user.name })"
                :message="$t('admin.impersonation.confirmMessage')"
                :confirm-label="$t('admin.impersonation.confirmButton')"
                :is-processing="isImpersonatingUser"
                :error="impersonateError"
                @confirm="impersonateUser"
            />

            <ConfirmDialog
                v-if="user"
                v-model:open="isConfirmingDelete"
                :title="$t('admin.users.detail.deleteConfirmTitle', { name: user.name })"
                :message="$t('admin.users.detail.deleteConfirmMessage')"
                :confirm-label="$t('admin.users.detail.delete')"
                :is-processing="isDeleting"
                :error="deleteError"
                @confirm="deleteAccount"
            />
        </div>
    </AppLayout>
</template>
