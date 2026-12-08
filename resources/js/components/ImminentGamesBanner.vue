<script lang="ts">
import { ref } from 'vue';
import type { Game } from '@/types/models';

/**
 * The games last loaded, kept across pages (each page mounts its own layout): they are loaded again only when the
 * version of the site or the user changed, or once they are a minute old.
 */
const games = ref<Game[]>([]);
let loadedFor: string | null = null;
let loadedAt = 0;

const CACHE_MS = 60_000;
</script>

<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, watch } from 'vue';
import { RouterLink, useRoute, type RouteLocationRaw } from 'vue-router';
import { fetchImminentGames } from '@/api/games';
import AppIcon from '@/components/AppIcon.vue';
import { useNow } from '@/composables/useNow';
import { intlLocale } from '@/lib/i18n';
import { currentSiteVersion } from '@/lib/siteVersion';
import { useAuthStore } from '@/stores/auth';

/**
 * Strip under the header announcing the games of this version of the site that are ongoing or start within three hours
 * (`GET /api/games/imminent`): the user's own game first, with a link to its page, where the link of the room appears,
 * followed by the number of other games, with a link to "Find a game"; otherwise the game, or the number of games, they can still take a seat in. Hidden on "Find a game", which lists them,
 * and for the game whose page is shown. Dismissing it hides the games announced, on this device, until another one comes.
 * The games are loaded again when the version of the site or the user changes, every few minutes, when the tab comes
 * back into view and on another page, once a minute old.
 */
const REFRESH_INTERVAL_MS = 5 * 60_000;

/** Storage key of the ids of the games whose announcement was dismissed. */
const DISMISSED_STORAGE_KEY = 'dismissedImminentGames';

const route = useRoute();
const auth = useAuthStore();
const now = useNow();

const dismissedIds = ref<string[]>(readDismissedIds());

function readDismissedIds(): string[] {
    try {
        const stored: unknown = JSON.parse(localStorage.getItem(DISMISSED_STORAGE_KEY) ?? '[]');

        return Array.isArray(stored) ? stored.filter((id): id is string => typeof id === 'string') : [];
    } catch {
        return [];
    }
}

/** Loads the games, unless those kept are for the same version of the site and user, and less than a minute old. */
async function load(): Promise<void> {
    const key = `${currentSiteVersion()}|${auth.user?.id ?? ''}`;
    if (key === loadedFor && Date.now() - loadedAt < CACHE_MS) {
        return;
    }
    if (key !== loadedFor) {
        games.value = [];
    }
    try {
        games.value = await fetchImminentGames(currentSiteVersion());
        loadedFor = key;
        loadedAt = Date.now();
    } catch {
        // Keeps the games already announced: the strip is only a hint.
    }
}

/** The games to announce: not over in the meantime, not dismissed, and not the one whose page is shown. */
const announcedGames = computed(() =>
    games.value.filter(
        (game) =>
            new Date(game.ends_at) > now.value &&
            !dismissedIds.value.includes(game.id) &&
            !(route.name === 'games.show' && route.params.id === game.id),
    ),
);

const ownGame = computed(() => announcedGames.value.find((game) => game.is_registered) ?? null);

function hasStarted(game: Game): boolean {
    return new Date(game.scheduled_at) <= now.value;
}

/** When the game starts, on the device's clock: "20:30". */
function startTime(game: Game): string {
    return new Intl.DateTimeFormat(intlLocale(), { hour: 'numeric', minute: '2-digit' }).format(new Date(game.scheduled_at));
}

interface Announcement {
    text: string;
    textParams: Record<string, unknown>;
    link: string;
    to: RouteLocationRaw;
    /** The number of other games, after the user's own game. */
    otherGamesCount: number;
}

const announcement = computed<Announcement | null>(() => {
    if (route.name === 'games.find' || announcedGames.value.length === 0) {
        return null;
    }
    const game = ownGame.value ?? (announcedGames.value.length === 1 ? announcedGames.value[0] : undefined) ?? null;
    if (game === null) {
        return {
            text: 'layout.imminentGames.several',
            textParams: { n: announcedGames.value.length },
            link: 'layout.imminentGames.seeGames',
            to: { name: 'games.find' },
            otherGamesCount: 0,
        };
    }

    return {
        text: `layout.imminentGames.${ownGame.value ? 'own' : 'one'}.${hasStarted(game) ? 'ongoing' : 'upcoming'}`,
        textParams: { title: game.title, time: startTime(game) },
        link: ownGame.value ? 'layout.imminentGames.goToGame' : 'layout.imminentGames.seeGame',
        to: { name: 'games.show', params: { id: game.id } },
        otherGamesCount: announcedGames.value.length - 1,
    };
});

/** Hides the games announced; the ids of the games no longer listed are forgotten. */
function dismiss(): void {
    const listedIds = games.value.map((game) => game.id);
    dismissedIds.value = [...new Set([...dismissedIds.value.filter((id) => listedIds.includes(id)), ...announcedGames.value.map((game) => game.id)])];
    try {
        localStorage.setItem(DISMISSED_STORAGE_KEY, JSON.stringify(dismissedIds.value));
    } catch {
        // Storage unavailable: hidden until the page is reloaded.
    }
}

watch(() => [currentSiteVersion(), auth.user?.id], () => void load(), { immediate: true });

let timer: number | undefined;

function onVisibilityChange(): void {
    if (document.visibilityState === 'visible') {
        void load();
    }
}

onMounted(() => {
    timer = window.setInterval(() => void load(), REFRESH_INTERVAL_MS);
    document.addEventListener('visibilitychange', onVisibilityChange);
});

onBeforeUnmount(() => {
    window.clearInterval(timer);
    document.removeEventListener('visibilitychange', onVisibilityChange);
});
</script>

<template>
    <aside
        v-if="announcement"
        class="border-b border-brand-200 dark:border-brand-900 bg-brand-50 dark:bg-brand-950 text-sm text-brand-900 dark:text-brand-100"
        :aria-label="$t('layout.imminentGames.title')"
    >
        <div class="mx-auto flex max-w-5xl items-center gap-3 px-4 py-2">
            <AppIcon name="games" class="shrink-0 text-brand-700 dark:text-brand-300" />
            <p class="flex-1">
                {{ $t(announcement.text, announcement.textParams) }}
                <RouterLink
                    :to="announcement.to"
                    class="font-medium whitespace-nowrap text-brand-700 dark:text-brand-300 underline underline-offset-2 hover:no-underline"
                >
                    {{ $t(announcement.link) }}
                </RouterLink>
                <template v-if="announcement.otherGamesCount > 0">
                    <span aria-hidden="true" class="mx-1.5">·</span>
                    {{ $t('layout.imminentGames.otherGames', { n: announcement.otherGamesCount }, announcement.otherGamesCount) }}
                    <RouterLink
                        :to="{ name: 'games.find' }"
                        class="font-medium whitespace-nowrap text-brand-700 dark:text-brand-300 underline underline-offset-2 hover:no-underline"
                    >
                        {{ $t('layout.imminentGames.seeGames') }}
                    </RouterLink>
                </template>
            </p>
            <button
                type="button"
                class="-my-1 flex size-8 shrink-0 items-center justify-center rounded-full text-brand-700 dark:text-brand-300 hover:bg-brand-100 dark:hover:bg-brand-900 focus-visible:outline-2 focus-visible:outline-brand-600 dark:focus-visible:outline-brand-400"
                :aria-label="$t('layout.imminentGames.dismiss')"
                :title="$t('layout.imminentGames.dismiss')"
                @click="dismiss"
            >
                <AppIcon name="close" />
            </button>
        </div>
    </aside>
</template>
