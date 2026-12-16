<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import AdminNav from '@/components/admin/AdminNav.vue';
import AppLayout from '@/components/AppLayout.vue';
import CountBadge from '@/components/CountBadge.vue';
import EmptyState from '@/components/EmptyState.vue';
import FilterPills from '@/components/FilterPills.vue';
import ListSearchField from '@/components/ListSearchField.vue';
import LoadError from '@/components/LoadError.vue';
import PaginationNav from '@/components/PaginationNav.vue';
import RelativeTime from '@/components/RelativeTime.vue';
import SkeletonBlock from '@/components/SkeletonBlock.vue';
import SortControl from '@/components/SortControl.vue';
import { useListSearch } from '@/composables/useListSearch';
import { usePageTitle } from '@/composables/usePageTitle';
import { http } from '@/lib/http';
import { listPanelClass, listPanelHeaderClass } from '@/lib/sections';
import type { SortCriterion } from '@/lib/sorting';
import type { PaginatedResponse } from '@/types/api';
import type { AdminUser, Role, SortDirection } from '@/types/models';

type UserSort = 'created_at' | 'last_login_at' | 'name' | 'email' | 'word_groups_count';
type RoleFilter = Role | 'all';
type VerifiedFilter = 'all' | 'verified' | 'unverified';

const DEFAULT_DIRECTIONS: Record<UserSort, SortDirection> = {
    created_at: 'desc',
    last_login_at: 'desc',
    name: 'asc',
    email: 'asc',
    word_groups_count: 'desc',
};

const { t } = useI18n();
const route = useRoute();
const router = useRouter();
usePageTitle(() => `${t('admin.users.title')} · ${t('admin.title')}`);

const { search, searchList } = useListSearch();

const roleFilter = computed<RoleFilter>({
    get() {
        const value = route.query.role;
        return value === 'user' || value === 'moderator' || value === 'admin' ? value : 'all';
    },
    set(value) {
        void router.replace({ query: { ...route.query, page: undefined, role: value === 'all' ? undefined : value } });
    },
});

const verifiedFilter = computed<VerifiedFilter>({
    get() {
        const value = route.query.verified;
        return value === 'verified' || value === 'unverified' ? value : 'all';
    },
    set(value) {
        void router.replace({ query: { ...route.query, page: undefined, verified: value === 'all' ? undefined : value } });
    },
});

const excludedFilter = computed<'all' | 'excluded'>({
    get() {
        return route.query.excluded === '1' ? 'excluded' : 'all';
    },
    set(value) {
        void router.replace({ query: { ...route.query, page: undefined, excluded: value === 'excluded' ? '1' : undefined } });
    },
});

const sort = computed<UserSort>(() => {
    const value = route.query.sort;
    return value === 'last_login_at' || value === 'name' || value === 'email' || value === 'word_groups_count' ? value : 'created_at';
});

const direction = computed<SortDirection>(() => {
    const value = route.query.direction;
    if (value === 'asc' || value === 'desc') {
        return value;
    }

    return DEFAULT_DIRECTIONS[sort.value];
});

const currentPage = computed(() => {
    const raw = Number(route.query.page);
    return Number.isInteger(raw) && raw > 1 ? raw : 1;
});

const roleOptions = computed<{ value: RoleFilter; label: string }[]>(() => [
    { value: 'user', label: t('admin.users.roles.user') },
    { value: 'moderator', label: t('admin.users.roles.moderator') },
    { value: 'admin', label: t('admin.users.roles.admin') },
]);

const verifiedOptions = computed<{ value: VerifiedFilter; label: string }[]>(() => [
    { value: 'verified', label: t('admin.users.filters.verified') },
    { value: 'unverified', label: t('admin.users.filters.unverified') },
]);

const excludedOptions = computed<{ value: 'all' | 'excluded'; label: string }[]>(() => [
    { value: 'excluded', label: t('admin.users.filters.excludedOnly') },
]);

const sortCriteria = computed<SortCriterion<UserSort>[]>(() => {
    const directionLabels = { asc: t('admin.users.sort.asc'), desc: t('admin.users.sort.desc') };
    return [
        { value: 'created_at', label: t('admin.users.sort.createdAt'), directionLabels },
        { value: 'last_login_at', label: t('admin.users.sort.lastLogin'), directionLabels },
        { value: 'name', label: t('admin.users.sort.name'), directionLabels },
        { value: 'email', label: t('admin.users.sort.email'), directionLabels },
        { value: 'word_groups_count', label: t('admin.users.sort.wordGroupsCount'), directionLabels },
    ];
});

function onSort(nextSort: UserSort, nextDirection: SortDirection): void {
    void router.replace({
        query: {
            ...route.query,
            page: undefined,
            sort: nextSort === 'created_at' ? undefined : nextSort,
            direction: nextDirection === DEFAULT_DIRECTIONS[nextSort] ? undefined : nextDirection,
        },
    });
}

const users = ref<AdminUser[]>([]);
const total = ref(0);
const lastPage = ref(1);
const isLoading = ref(true);
const hasFailed = ref(false);

async function loadUsers(): Promise<void> {
    isLoading.value = true;
    hasFailed.value = false;
    try {
        const { data } = await http.get<PaginatedResponse<AdminUser>>('/api/admin/users', {
            params: {
                search: search.value || undefined,
                role: roleFilter.value === 'all' ? undefined : roleFilter.value,
                verified: verifiedFilter.value === 'all' ? undefined : verifiedFilter.value,
                excluded: excludedFilter.value === 'excluded' ? 1 : undefined,
                sort: sort.value,
                direction: direction.value,
                page: currentPage.value,
            },
        });
        users.value = data.data;
        total.value = data.meta.total;
        lastPage.value = data.meta.last_page;
    } catch {
        hasFailed.value = true;
    } finally {
        isLoading.value = false;
    }
}

watch([search, roleFilter, verifiedFilter, excludedFilter, sort, direction, currentPage], loadUsers, { immediate: true });

function roleBadgeClass(role: Role): string {
    switch (role) {
        case 'admin':
            return 'bg-brand-100 text-brand-800 dark:bg-brand-950 dark:text-brand-200 ring-brand-200 dark:ring-brand-800';
        case 'moderator':
            return 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-200 ring-amber-200 dark:ring-amber-800';
        default:
            return 'bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300 ring-zinc-200 dark:ring-zinc-700';
    }
}
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="text-2xl font-semibold">{{ $t('admin.title') }}</h1>
            <AdminNav class="mt-4" />

            <section :class="['mt-6', listPanelClass]" aria-labelledby="admin-users-title">
                <div :class="listPanelHeaderClass">
                    <div class="flex items-center gap-2.5">
                        <h2 id="admin-users-title" class="text-lg font-semibold">{{ $t('admin.users.title') }}</h2>
                        <CountBadge v-if="!isLoading && !hasFailed" :count="total" :label="$t('admin.users.totalCount', total)" />
                    </div>
                </div>

                <div class="mt-4 flex flex-col gap-3">
                    <ListSearchField
                        :search="search"
                        :label="$t('admin.users.searchLabel')"
                        :placeholder="$t('admin.users.searchPlaceholder')"
                        :maxlength="100"
                        @search="searchList"
                    />

                    <div class="flex flex-wrap items-center gap-x-6 gap-y-2">
                        <FilterPills
                            v-model="roleFilter"
                            :options="roleOptions"
                            :legend="$t('admin.users.filters.roleLegend')"
                            :prefix="$t('admin.users.filters.rolePrefix')"
                            name="admin-users-role"
                            none-value="all"
                        />
                        <FilterPills
                            v-model="verifiedFilter"
                            :options="verifiedOptions"
                            :legend="$t('admin.users.filters.verifiedLegend')"
                            :prefix="$t('admin.users.filters.verifiedPrefix')"
                            name="admin-users-verified"
                            none-value="all"
                        />
                        <FilterPills
                            v-model="excludedFilter"
                            :options="excludedOptions"
                            :legend="$t('admin.users.filters.excludedLegend')"
                            :prefix="$t('admin.users.filters.excludedPrefix')"
                            name="admin-users-excluded"
                            none-value="all"
                        />
                    </div>

                    <SortControl
                        :criteria="sortCriteria"
                        :sort="sort"
                        :direction="direction"
                        :default-directions="DEFAULT_DIRECTIONS"
                        :legend="$t('admin.users.sort.legend')"
                        @sort="onSort"
                    />
                </div>

                <LoadError v-if="hasFailed" :message="$t('admin.users.loadFailed')" class="mt-5" @retry="loadUsers" />

                <div v-else-if="isLoading" class="mt-5 space-y-3">
                    <div v-for="i in 6" :key="i" class="flex items-center justify-between gap-4 rounded-lg border border-zinc-200 dark:border-zinc-800 p-3">
                        <div class="space-y-1.5">
                            <SkeletonBlock class="h-4 w-36" />
                            <SkeletonBlock class="h-3.5 w-48" />
                        </div>
                        <SkeletonBlock class="h-5 w-16 rounded-full" />
                    </div>
                </div>

                <EmptyState v-else-if="users.length === 0" :message="$t('admin.users.empty')" icon="search" class="mt-5" />

                <div v-else class="mt-5 overflow-x-auto">
                    <table class="w-full min-w-[44rem] border-collapse text-left text-sm">
                        <thead>
                            <tr class="border-b border-zinc-200 dark:border-zinc-800 text-xs font-medium text-zinc-500 dark:text-zinc-400">
                                <th scope="col" class="py-2.5 pr-4">{{ $t('admin.users.columns.user') }}</th>
                                <th scope="col" class="px-3 py-2.5">{{ $t('admin.users.columns.role') }}</th>
                                <th scope="col" class="px-3 py-2.5">{{ $t('admin.users.columns.status') }}</th>
                                <th scope="col" class="px-3 py-2.5">{{ $t('admin.users.columns.auth') }}</th>
                                <th scope="col" class="px-3 py-2.5">{{ $t('admin.users.columns.activity') }}</th>
                                <th scope="col" class="px-3 py-2.5">{{ $t('admin.users.columns.lastLogin') }}</th>
                                <th scope="col" class="py-2.5 pl-3 text-right">{{ $t('admin.users.columns.joined') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800/80">
                            <tr v-for="user in users" :key="user.id" class="hover:bg-zinc-50/70 dark:hover:bg-zinc-800/40">
                                <td class="py-3 pr-4">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <RouterLink
                                            :to="{ name: 'admin.users.show', params: { id: user.id } }"
                                            class="font-medium text-zinc-900 dark:text-zinc-100 hover:text-brand-700 dark:hover:text-brand-300 hover:underline"
                                        >
                                            {{ user.name }}
                                        </RouterLink>
                                        <span
                                            v-if="user.suspended_at"
                                            class="inline-flex items-center rounded-full bg-red-100 px-2 py-0.5 text-[11px] font-medium text-red-700 dark:bg-red-950/60 dark:text-red-300"
                                        >
                                            {{ $t('admin.users.status.suspended') }}
                                        </span>
                                    </div>
                                    <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ user.email }}</p>
                                </td>
                                <td class="px-3 py-3">
                                    <span
                                        class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset"
                                        :class="roleBadgeClass(user.role)"
                                    >
                                        {{ $t(`admin.users.roles.${user.role}`) }}
                                    </span>
                                </td>
                                <td class="px-3 py-3">
                                    <span
                                        class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium"
                                        :class="
                                            user.email_verified_at
                                                ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300'
                                                : 'bg-zinc-100 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-400'
                                        "
                                    >
                                        {{ user.email_verified_at ? $t('admin.users.status.verified') : $t('admin.users.status.unverified') }}
                                    </span>
                                </td>
                                <td class="px-3 py-3 text-xs text-zinc-600 dark:text-zinc-400">
                                    <span v-if="user.has_password && user.has_google">
                                        {{ $t('admin.users.auth.password') }} · {{ $t('admin.users.auth.google') }}
                                    </span>
                                    <span v-else-if="user.has_google">{{ $t('admin.users.auth.google') }}</span>
                                    <span v-else>{{ $t('admin.users.auth.password') }}</span>
                                </td>
                                <td class="px-3 py-3 text-xs text-zinc-600 dark:text-zinc-400">
                                    {{ $t('admin.users.activity.groups', user.word_groups_count ?? 0) }} ·
                                    {{ $t('admin.users.activity.collections', user.group_collections_count ?? 0) }} ·
                                    {{ $t('admin.users.activity.games', user.organized_games_count ?? 0) }}
                                    <span
                                        v-if="(user.exclusions_count ?? 0) > 0"
                                        class="ml-1.5 inline-flex items-center rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-medium text-amber-800 dark:bg-amber-950/60 dark:text-amber-300"
                                    >
                                        {{ $t('admin.users.activity.exclusions', user.exclusions_count ?? 0) }}
                                    </span>
                                </td>
                                <td class="px-3 py-3 text-xs text-zinc-500 dark:text-zinc-400 whitespace-nowrap">
                                    <RelativeTime v-if="user.last_login_at" :date="user.last_login_at" />
                                    <span v-else>{{ $t('admin.users.status.never') }}</span>
                                </td>
                                <td class="py-3 pl-3 text-right text-xs text-zinc-500 dark:text-zinc-400 whitespace-nowrap">
                                    <RelativeTime v-if="user.created_at" :date="user.created_at" />
                                    <span v-else>—</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <PaginationNav :current-page="currentPage" :last-page="lastPage" class="mt-5" />
            </section>
        </div>
    </AppLayout>
</template>
