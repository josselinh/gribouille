<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import AdminNav from '@/components/admin/AdminNav.vue';
import AppIcon from '@/components/AppIcon.vue';
import AppLayout from '@/components/AppLayout.vue';
import CountBadge from '@/components/CountBadge.vue';
import EmptyState from '@/components/EmptyState.vue';
import FilterPills from '@/components/FilterPills.vue';
import LoadError from '@/components/LoadError.vue';
import PaginationNav from '@/components/PaginationNav.vue';
import RelativeTime from '@/components/RelativeTime.vue';
import SkeletonBlock from '@/components/SkeletonBlock.vue';
import { usePageTitle } from '@/composables/usePageTitle';
import { secondaryButtonClass } from '@/lib/buttons';
import { http } from '@/lib/http';
import { listPanelClass, listPanelHeaderClass } from '@/lib/sections';
import type { PaginatedResponse } from '@/types/api';
import type { AdminOnlineSession, Role } from '@/types/models';

type TypeFilter = 'all' | 'users' | 'guests';

const { t } = useI18n();
const route = useRoute();
const router = useRouter();
usePageTitle(() => `${t('admin.online.title')} · ${t('admin.title')}`);

const typeFilter = computed<TypeFilter>({
    get() {
        const value = route.query.type;
        return value === 'users' || value === 'guests' ? value : 'all';
    },
    set(value) {
        void router.replace({ query: { ...route.query, page: undefined, type: value === 'all' ? undefined : value } });
    },
});

const currentPage = computed(() => {
    const raw = Number(route.query.page);
    return Number.isInteger(raw) && raw > 1 ? raw : 1;
});

const typeOptions = computed<{ value: TypeFilter; label: string }[]>(() => [
    { value: 'users', label: t('admin.online.filters.users') },
    { value: 'guests', label: t('admin.online.filters.guests') },
]);

const sessions = ref<AdminOnlineSession[]>([]);
const total = ref(0);
const lastPage = ref(1);
const isLoading = ref(true);
const hasFailed = ref(false);

async function loadSessions(): Promise<void> {
    isLoading.value = true;
    hasFailed.value = false;
    try {
        const { data } = await http.get<PaginatedResponse<AdminOnlineSession>>('/api/admin/online', {
            params: {
                type: typeFilter.value === 'all' ? undefined : typeFilter.value,
                page: currentPage.value,
            },
        });
        sessions.value = data.data;
        total.value = data.meta.total;
        lastPage.value = data.meta.last_page;
    } catch {
        hasFailed.value = true;
    } finally {
        isLoading.value = false;
    }
}

watch([typeFilter, currentPage], loadSessions, { immediate: true });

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

function summarizeUserAgent(ua: string | null): string {
    if (!ua) {
        return t('admin.online.unknown');
    }
    const browser = ua.includes('Firefox/')
        ? 'Firefox'
        : ua.includes('Edg/')
          ? 'Edge'
          : ua.includes('Chrome/')
            ? 'Chrome'
            : ua.includes('Safari/')
              ? 'Safari'
              : null;
    const os = ua.includes('iPhone') || ua.includes('iPad')
        ? 'iOS'
        : ua.includes('Android')
          ? 'Android'
          : ua.includes('Mac OS X')
            ? 'macOS'
            : ua.includes('Windows')
              ? 'Windows'
              : ua.includes('Linux')
                ? 'Linux'
                : null;
    if (browser && os) {
        return `${browser} · ${os}`;
    }

    return browser ?? os ?? ua.slice(0, 48);
}
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="text-2xl font-semibold">{{ $t('admin.title') }}</h1>
            <AdminNav class="mt-4" />

            <section :class="['mt-6', listPanelClass]" aria-labelledby="admin-online-title">
                <div :class="listPanelHeaderClass">
                    <div class="flex items-center gap-2.5">
                        <span class="size-2.5 rounded-full bg-emerald-500" aria-hidden="true" />
                        <h2 id="admin-online-title" class="text-lg font-semibold">{{ $t('admin.online.title') }}</h2>
                        <CountBadge v-if="!isLoading && !hasFailed" :count="total" :label="$t('admin.online.totalCount', total)" />
                    </div>
                    <button type="button" :disabled="isLoading" :class="secondaryButtonClass" @click="loadSessions">
                        <AppIcon name="regenerate" />
                        {{ $t('admin.online.refresh') }}
                    </button>
                </div>

                <div class="mt-4">
                    <FilterPills
                        v-model="typeFilter"
                        :options="typeOptions"
                        :legend="$t('admin.online.filters.typeLegend')"
                        :prefix="$t('admin.online.filters.typePrefix')"
                        name="admin-online-type"
                        none-value="all"
                    />
                </div>

                <LoadError v-if="hasFailed" :message="$t('admin.online.loadFailed')" class="mt-5" @retry="loadSessions" />

                <div v-else-if="isLoading" class="mt-5 space-y-3">
                    <div v-for="i in 6" :key="i" class="flex items-center justify-between gap-4 rounded-lg border border-zinc-200 dark:border-zinc-800 p-3">
                        <div class="space-y-1.5">
                            <SkeletonBlock class="h-4 w-36" />
                            <SkeletonBlock class="h-3.5 w-48" />
                        </div>
                        <SkeletonBlock class="h-4 w-20" />
                    </div>
                </div>

                <EmptyState v-else-if="sessions.length === 0" :message="$t('admin.online.empty')" icon="search" class="mt-5" />

                <div v-else class="mt-5 overflow-x-auto">
                    <table class="w-full min-w-[40rem] border-collapse text-left text-sm">
                        <thead>
                            <tr class="border-b border-zinc-200 dark:border-zinc-800 text-xs font-medium text-zinc-500 dark:text-zinc-400">
                                <th scope="col" class="py-2.5 pr-4">{{ $t('admin.online.columns.user') }}</th>
                                <th scope="col" class="px-3 py-2.5">{{ $t('admin.online.columns.ip') }}</th>
                                <th scope="col" class="px-3 py-2.5">{{ $t('admin.online.columns.device') }}</th>
                                <th scope="col" class="py-2.5 pl-3 text-right">{{ $t('admin.online.columns.lastActivity') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800/80">
                            <tr v-for="session in sessions" :key="session.id" class="hover:bg-zinc-50/70 dark:hover:bg-zinc-800/40">
                                <td class="py-3 pr-4">
                                    <template v-if="session.user">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <RouterLink
                                                :to="{ name: 'admin.users.show', params: { id: session.user.id } }"
                                                class="font-medium text-zinc-900 dark:text-zinc-100 hover:text-brand-700 dark:hover:text-brand-300 hover:underline"
                                            >
                                                {{ session.user.name }}
                                            </RouterLink>
                                            <span
                                                class="inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-medium ring-1 ring-inset"
                                                :class="roleBadgeClass(session.user.role)"
                                            >
                                                {{ $t(`admin.users.roles.${session.user.role}`) }}
                                            </span>
                                        </div>
                                        <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ session.user.email }}</p>
                                    </template>
                                    <span v-else class="text-zinc-500 dark:text-zinc-400">{{ $t('admin.online.guest') }}</span>
                                </td>
                                <td class="px-3 py-3 text-xs font-mono text-zinc-600 dark:text-zinc-400">
                                    {{ session.ip_address ?? $t('admin.online.unknown') }}
                                </td>
                                <td class="px-3 py-3 text-xs text-zinc-600 dark:text-zinc-400" :title="session.user_agent ?? undefined">
                                    {{ summarizeUserAgent(session.user_agent) }}
                                </td>
                                <td class="py-3 pl-3 text-right text-xs text-zinc-500 dark:text-zinc-400 whitespace-nowrap">
                                    <RelativeTime :date="session.last_activity" />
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
