<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink } from 'vue-router';
import AdminNav from '@/components/admin/AdminNav.vue';
import AppLayout from '@/components/AppLayout.vue';
import LanguageCode from '@/components/LanguageCode.vue';
import LoadError from '@/components/LoadError.vue';
import SkeletonBlock from '@/components/SkeletonBlock.vue';
import { usePageTitle } from '@/composables/usePageTitle';
import { http } from '@/lib/http';
import { listPanelClass } from '@/lib/sections';
import type { ResourceResponse } from '@/types/api';
import type { AdminStats, Locale } from '@/types/models';

const { t } = useI18n();
usePageTitle(() => `${t('admin.dashboard.title')} · ${t('admin.title')}`);

const LOCALES: Locale[] = ['en', 'fr', 'de'];

const stats = ref<AdminStats | null>(null);
const isLoading = ref(true);
const hasFailed = ref(false);

async function loadStats(): Promise<void> {
    isLoading.value = true;
    hasFailed.value = false;
    try {
        const { data } = await http.get<ResourceResponse<AdminStats>>('/api/admin/stats');
        stats.value = data.data;
    } catch {
        hasFailed.value = true;
    } finally {
        isLoading.value = false;
    }
}

onMounted(loadStats);
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="text-2xl font-semibold">{{ $t('admin.title') }}</h1>
            <AdminNav class="mt-4" />

            <section class="mt-6" aria-labelledby="admin-dashboard-title">
                <div>
                    <h2 id="admin-dashboard-title" class="text-lg font-semibold">{{ $t('admin.dashboard.title') }}</h2>
                    <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">{{ $t('admin.dashboard.subtitle') }}</p>
                </div>

                <LoadError v-if="hasFailed" :message="$t('admin.dashboard.loadFailed')" class="mt-4" @retry="loadStats" />

                <div v-else-if="isLoading" class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <div v-for="i in 6" :key="i" class="rounded-xl border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 p-5 shadow-xs">
                        <SkeletonBlock class="h-4 w-24" />
                        <SkeletonBlock class="mt-3 h-8 w-16" />
                        <SkeletonBlock class="mt-3 h-3.5 w-36" />
                    </div>
                </div>

                <template v-else-if="stats">
                    <div class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        <RouterLink
                            :to="{ name: 'admin.online' }"
                            class="group rounded-xl border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 p-5 shadow-xs transition hover:border-brand-300 dark:hover:border-brand-700"
                        >
                            <p class="flex items-center gap-2 text-sm font-medium text-zinc-600 dark:text-zinc-400 group-hover:text-brand-700 dark:group-hover:text-brand-300">
                                <span class="size-2 rounded-full bg-emerald-500" aria-hidden="true" />
                                {{ $t('admin.dashboard.cards.online') }}
                            </p>
                            <p class="mt-2 text-3xl font-semibold tracking-tight">{{ stats.online.users + stats.online.guests }}</p>
                            <p class="mt-2 text-xs text-zinc-500 dark:text-zinc-400">
                                {{ $t('admin.dashboard.cards.onlineBreakdown', { users: stats.online.users, guests: stats.online.guests }) }}
                            </p>
                        </RouterLink>

                        <RouterLink
                            :to="{ name: 'admin.users' }"
                            class="group rounded-xl border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 p-5 shadow-xs transition hover:border-brand-300 dark:hover:border-brand-700"
                        >
                            <p class="text-sm font-medium text-zinc-600 dark:text-zinc-400 group-hover:text-brand-700 dark:group-hover:text-brand-300">
                                {{ $t('admin.dashboard.cards.users') }}
                            </p>
                            <p class="mt-2 text-3xl font-semibold tracking-tight">{{ stats.users.total }}</p>
                            <p class="mt-2 text-xs text-zinc-500 dark:text-zinc-400">
                                {{ $t('admin.dashboard.cards.usersVerified', { verified: stats.users.verified, recent: stats.users.last_30_days }) }}
                            </p>
                            <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                                {{ $t('admin.dashboard.cards.usersRoles', { admins: stats.users.admins, moderators: stats.users.moderators }, stats.users.admins + stats.users.moderators) }}
                            </p>
                        </RouterLink>

                        <RouterLink
                            :to="{ name: 'admin.reports' }"
                            class="group rounded-xl border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 p-5 shadow-xs transition hover:border-brand-300 dark:hover:border-brand-700"
                        >
                            <p class="text-sm font-medium text-zinc-600 dark:text-zinc-400 group-hover:text-brand-700 dark:group-hover:text-brand-300">
                                {{ $t('admin.dashboard.cards.reports') }}
                            </p>
                            <p class="mt-2 text-3xl font-semibold tracking-tight">{{ stats.reports.pending }}</p>
                            <p
                                class="mt-2 text-xs"
                                :class="
                                    stats.reports.pending > 0
                                        ? 'font-medium text-amber-700 dark:text-amber-300'
                                        : 'text-zinc-500 dark:text-zinc-400'
                                "
                            >
                                {{
                                    stats.reports.pending > 0
                                        ? $t('admin.dashboard.cards.reportsPending', { pending: stats.reports.pending })
                                        : $t('admin.dashboard.cards.reportsAllClear')
                                }}
                            </p>
                        </RouterLink>

                        <div :class="[listPanelClass, 'mx-0! rounded-xl! border! p-5!']">
                            <p class="text-sm font-medium text-zinc-600 dark:text-zinc-400">{{ $t('admin.dashboard.cards.wordGroups') }}</p>
                            <p class="mt-2 text-3xl font-semibold tracking-tight">{{ stats.word_groups.total }}</p>
                            <p class="mt-2 text-xs text-zinc-500 dark:text-zinc-400">
                                {{ $t('admin.dashboard.cards.publicCount', { count: stats.word_groups.public }) }}
                            </p>
                        </div>

                        <div :class="[listPanelClass, 'mx-0! rounded-xl! border! p-5!']">
                            <p class="text-sm font-medium text-zinc-600 dark:text-zinc-400">{{ $t('admin.dashboard.cards.groupCollections') }}</p>
                            <p class="mt-2 text-3xl font-semibold tracking-tight">{{ stats.group_collections.total }}</p>
                            <p class="mt-2 text-xs text-zinc-500 dark:text-zinc-400">
                                {{ $t('admin.dashboard.cards.publicCount', { count: stats.group_collections.public }) }}
                            </p>
                        </div>

                        <div :class="[listPanelClass, 'mx-0! rounded-xl! border! p-5!']">
                            <p class="text-sm font-medium text-zinc-600 dark:text-zinc-400">{{ $t('admin.dashboard.cards.games') }}</p>
                            <p class="mt-2 text-3xl font-semibold tracking-tight">{{ stats.games.total }}</p>
                            <p class="mt-2 text-xs text-zinc-500 dark:text-zinc-400">
                                {{ $t('admin.dashboard.cards.gamesStatus', { ongoing: stats.games.ongoing, upcoming: stats.games.upcoming }) }}
                            </p>
                        </div>
                    </div>

                    <div :class="['mt-6', listPanelClass]">
                        <h3 class="text-base font-semibold">{{ $t('admin.dashboard.byLanguage.title') }}</h3>
                        <div class="mt-4 grid gap-4 sm:grid-cols-3">
                            <div
                                v-for="locale in LOCALES"
                                :key="locale"
                                class="rounded-lg border border-zinc-200 dark:border-zinc-800 p-4"
                            >
                                <p class="flex items-center gap-2 text-sm font-semibold">
                                    <LanguageCode :locale="locale" />
                                    <span>{{ $t(`languages.names.${locale}`) }}</span>
                                </p>
                                <dl class="mt-2 space-y-1 text-xs text-zinc-600 dark:text-zinc-400">
                                    <div class="flex justify-between">
                                        <dt>{{ $t('admin.dashboard.cards.wordGroups') }}</dt>
                                        <dd class="font-medium text-zinc-900 dark:text-zinc-100">{{ stats.by_language[locale].word_groups }}</dd>
                                    </div>
                                    <div class="flex justify-between">
                                        <dt>{{ $t('admin.dashboard.cards.groupCollections') }}</dt>
                                        <dd class="font-medium text-zinc-900 dark:text-zinc-100">{{ stats.by_language[locale].group_collections }}</dd>
                                    </div>
                                    <div class="flex justify-between">
                                        <dt>{{ $t('admin.dashboard.cards.games') }}</dt>
                                        <dd class="font-medium text-zinc-900 dark:text-zinc-100">{{ stats.by_language[locale].games }}</dd>
                                    </div>
                                </dl>
                            </div>
                        </div>
                    </div>
                </template>
            </section>
        </div>
    </AppLayout>
</template>
