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
import { useListSearch } from '@/composables/useListSearch';
import { usePageTitle } from '@/composables/usePageTitle';
import { http } from '@/lib/http';
import { listPanelClass, listPanelHeaderClass } from '@/lib/sections';
import type { PaginatedResponse } from '@/types/api';
import type { AdminExclusion } from '@/types/models';

type KindFilter = 'all' | 'player' | 'spectator';

const { t } = useI18n();
const route = useRoute();
const router = useRouter();
usePageTitle(() => `${t('admin.exclusions.title')} · ${t('admin.title')}`);

const { search, searchList } = useListSearch();

const kindFilter = computed<KindFilter>({
    get() {
        const value = route.query.kind;
        return value === 'player' || value === 'spectator' ? value : 'all';
    },
    set(value) {
        void router.replace({ query: { ...route.query, page: undefined, kind: value === 'all' ? undefined : value } });
    },
});

const currentPage = computed(() => {
    const raw = Number(route.query.page);
    return Number.isInteger(raw) && raw > 1 ? raw : 1;
});

const kindOptions = computed<{ value: KindFilter; label: string }[]>(() => [
    { value: 'player', label: t('admin.exclusions.filters.player') },
    { value: 'spectator', label: t('admin.exclusions.filters.spectator') },
]);

const exclusions = ref<AdminExclusion[]>([]);
const total = ref(0);
const lastPage = ref(1);
const isLoading = ref(true);
const hasFailed = ref(false);

async function loadExclusions(): Promise<void> {
    isLoading.value = true;
    hasFailed.value = false;
    try {
        const { data } = await http.get<PaginatedResponse<AdminExclusion>>('/api/admin/exclusions', {
            params: {
                search: search.value || undefined,
                kind: kindFilter.value === 'all' ? undefined : kindFilter.value,
                page: currentPage.value,
            },
        });
        exclusions.value = data.data;
        total.value = data.meta.total;
        lastPage.value = data.meta.last_page;
    } catch {
        hasFailed.value = true;
    } finally {
        isLoading.value = false;
    }
}

watch([search, kindFilter, currentPage], loadExclusions, { immediate: true });
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="text-2xl font-semibold">{{ $t('admin.title') }}</h1>
            <AdminNav class="mt-4" />

            <section :class="['mt-6', listPanelClass]" aria-labelledby="admin-exclusions-title">
                <div :class="listPanelHeaderClass">
                    <div class="flex items-center gap-2.5">
                        <h2 id="admin-exclusions-title" class="text-lg font-semibold">{{ $t('admin.exclusions.title') }}</h2>
                        <CountBadge v-if="!isLoading && !hasFailed" :count="total" :label="$t('admin.exclusions.totalCount', total)" />
                    </div>
                </div>

                <div class="mt-4 flex flex-col gap-3">
                    <ListSearchField
                        :search="search"
                        :label="$t('admin.exclusions.searchLabel')"
                        :placeholder="$t('admin.exclusions.searchPlaceholder')"
                        :maxlength="100"
                        @search="searchList"
                    />
                    <FilterPills
                        v-model="kindFilter"
                        :options="kindOptions"
                        :legend="$t('admin.exclusions.filters.kindLegend')"
                        :prefix="$t('admin.exclusions.filters.kindPrefix')"
                        name="admin-exclusions-kind"
                        none-value="all"
                    />
                </div>

                <LoadError v-if="hasFailed" :message="$t('admin.exclusions.loadFailed')" class="mt-5" @retry="loadExclusions" />

                <div v-else-if="isLoading" class="mt-5 space-y-3">
                    <div v-for="i in 6" :key="i" class="flex items-center justify-between gap-4 rounded-lg border border-zinc-200 dark:border-zinc-800 p-3">
                        <div class="space-y-1.5">
                            <SkeletonBlock class="h-4 w-36" />
                            <SkeletonBlock class="h-3.5 w-48" />
                        </div>
                        <SkeletonBlock class="h-5 w-16 rounded-full" />
                    </div>
                </div>

                <EmptyState v-else-if="exclusions.length === 0" :message="$t('admin.exclusions.empty')" icon="search" class="mt-5" />

                <div v-else class="mt-5 overflow-x-auto">
                    <table class="w-full min-w-[36rem] border-collapse text-left text-sm">
                        <thead>
                            <tr class="border-b border-zinc-200 dark:border-zinc-800 text-xs font-medium text-zinc-500 dark:text-zinc-400">
                                <th scope="col" class="py-2.5 pr-4">{{ $t('admin.exclusions.columns.user') }}</th>
                                <th scope="col" class="px-3 py-2.5">{{ $t('admin.exclusions.columns.game') }}</th>
                                <th scope="col" class="px-3 py-2.5">{{ $t('admin.exclusions.columns.kind') }}</th>
                                <th scope="col" class="px-3 py-2.5">{{ $t('admin.exclusions.columns.reason') }}</th>
                                <th scope="col" class="py-2.5 pl-3 text-right">{{ $t('admin.exclusions.columns.date') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800/80">
                            <tr v-for="(item, idx) in exclusions" :key="`${item.user.id}-${item.game.id}-${item.kind}-${idx}`" class="hover:bg-zinc-50/70 dark:hover:bg-zinc-800/40">
                                <td class="py-3 pr-4">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <RouterLink
                                            :to="{ name: 'admin.users.show', params: { id: item.user.id } }"
                                            class="font-medium text-zinc-900 dark:text-zinc-100 hover:text-brand-700 dark:hover:text-brand-300 hover:underline"
                                        >
                                            {{ item.user.name }}
                                        </RouterLink>
                                        <span
                                            v-if="item.user.suspended_at"
                                            class="inline-flex items-center rounded-full bg-red-100 px-2 py-0.5 text-[11px] font-medium text-red-700 dark:bg-red-950/60 dark:text-red-300"
                                        >
                                            {{ $t('admin.users.status.suspended') }}
                                        </span>
                                    </div>
                                    <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ item.user.email }}</p>
                                </td>
                                <td class="px-3 py-3">
                                    <RouterLink
                                        :to="{ name: 'games.show', params: { id: item.game.id } }"
                                        class="text-zinc-700 dark:text-zinc-300 hover:underline"
                                    >
                                        {{ item.game.title }}
                                    </RouterLink>
                                </td>
                                <td class="px-3 py-3">
                                    <span class="inline-flex items-center rounded-full bg-zinc-100 dark:bg-zinc-800 px-2 py-0.5 text-xs font-medium text-zinc-700 dark:text-zinc-300">
                                        {{ $t(`admin.exclusions.kinds.${item.kind}`) }}
                                    </span>
                                </td>
                                <td class="px-3 py-3 text-xs text-zinc-600 dark:text-zinc-400">
                                    {{ item.votes_count > 0 ? $t('admin.exclusions.votes', item.votes_count) : $t('admin.exclusions.organizer') }}
                                </td>
                                <td class="py-3 pl-3 text-right text-xs text-zinc-500 dark:text-zinc-400 whitespace-nowrap">
                                    <RelativeTime :date="item.excluded_at" />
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
