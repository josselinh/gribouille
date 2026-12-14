<script setup lang="ts">
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter, type RouteLocationRaw } from 'vue-router';
import AppIcon, { type IconName } from '@/components/AppIcon.vue';
import LoadError from '@/components/LoadError.vue';
import MenuBackdrop from '@/components/MenuBackdrop.vue';
import RelativeTime from '@/components/RelativeTime.vue';
import { headerIconButtonClass } from '@/lib/buttons';
import { formatGameStart } from '@/lib/games';
import { itemKey } from '@/lib/i18n';
import { inSiteVersion } from '@/lib/siteVersion';
import { useNotificationsStore } from '@/stores/notifications';
import type { AppNotification } from '@/types/models';

/**
 * Bell of the header, with the number of unread notifications; it opens their list, loaded on each opening. A
 * notification is marked as read when clicked, or with its own button (the only way for one leading nowhere to look
 * handled), and leads to the page of its item (group, collection or game), if it may name it and it still exists. All
 * of them can be marked as read at once. Each one shows an icon telling its kind. On phones, the list fills the screen
 * under the header, sliding in from the right, like the burger menu (`NavigationMenu`); a dropdown from `sm`.
 */
const notifications = useNotificationsStore();
const router = useRouter();
const { t } = useI18n();

const isOpen = ref(false);

const buttonLabel = computed(() =>
    notifications.unreadCount > 0
        ? `${t('notifications.title')}, ${t('notifications.unread', { n: notifications.unreadCount }, notifications.unreadCount)}`
        : t('notifications.title'),
);
const badge = computed(() => (notifications.unreadCount > 99 ? '99+' : String(notifications.unreadCount)));

function toggle(): void {
    isOpen.value = !isOpen.value;
    if (isOpen.value) {
        void notifications.load();
    }
}

function close(): void {
    isOpen.value = false;
}

/** Closes the list when the focus leaves it (click elsewhere, Tab). */
function onFocusOut(event: FocusEvent): void {
    const container = event.currentTarget as HTMLElement;
    if (!container.contains(event.relatedTarget as Node | null)) {
        close();
    }
}

/** Message of a notification, whose `user` and `item` parts are filled by the template. */
function keypath(notification: AppNotification): string {
    const item = notification.item && notification.item.kind !== 'games' ? itemKey(notification.item.kind) : null;

    switch (notification.type) {
        case 'access_requested':
            return `notifications.accessRequested.${notification.purpose}.${item}`;
        case 'access_request_decided':
            return item === null
                ? 'notifications.decided.refusedHidden'
                : `notifications.decided.${notification.accepted ? 'accepted' : 'refused'}.${notification.purpose}.${item}`;
        case 'share_type_changed':
            return `notifications.shareTypeChanged.${notification.share_type}.${item}`;
        case 'item_favorited':
            return `notifications.itemFavorited.${item}`;
        case 'game_registered':
            return 'notifications.games.registered';
        case 'game_link_published':
            return 'notifications.games.linkPublished';
        case 'game_room_opened':
            return 'notifications.games.roomOpened';
        case 'game_cancelled':
            return notification.game?.rescheduled_to_id ? 'notifications.games.rescheduled' : 'notifications.games.cancelled';
        case 'game_deleted':
            return 'notifications.games.deleted';
        case 'game_reminder':
            return `notifications.games.reminder.${notification.game?.reminder ?? 'day'}`;
        case 'game_overtime':
            return 'notifications.games.overtime';
        case 'game_link_missing':
            return 'notifications.games.linkMissing';
        case 'game_full':
            return 'notifications.games.full';
        case 'game_results':
            return 'notifications.games.results';
        case 'game_alert_matched':
            return 'notifications.games.alertMatched';
    }
}

/** Icon telling the kind of a notification. */
function icon(notification: AppNotification): IconName {
    switch (notification.type) {
        case 'access_requested':
            return notification.purpose === 'contribution' ? 'contribute' : 'security';
        case 'access_request_decided':
            return notification.accepted ? 'check' : 'close';
        case 'share_type_changed':
            return 'shared';
        case 'item_favorited':
            return 'favorites';
        case 'game_registered':
            return 'invite';
        case 'game_link_published':
            return 'link';
        case 'game_room_opened':
            return 'play';
        case 'game_cancelled':
            return notification.game?.rescheduled_to_id ? 'calendar' : 'close';
        case 'game_deleted':
            return 'delete';
        case 'game_reminder':
            return 'clock';
        case 'game_overtime':
            return 'stop';
        case 'game_link_missing':
            return 'link';
        case 'game_full':
            return 'check';
        case 'game_results':
            return 'favorites';
        case 'game_alert_matched':
            return 'bell';
    }
}

/**
 * Where a notification leads: the page of its item, of the game replacing a rescheduled one (in the same language),
 * in the version of the site of its language; nowhere for a deleted game.
 */
function destination(notification: AppNotification): RouteLocationRaw | null {
    const item = notification.item;
    if (item === null || item.id === null || item.language === null) {
        return null;
    }
    if (item.kind === 'games') {
        const name = notification.type === 'game_room_opened' ? 'games.play' : notification.type === 'game_link_missing' ? 'games.edit' : 'games.show';

        return inSiteVersion({ name, params: { id: notification.game?.rescheduled_to_id ?? item.id } }, item.language);
    }

    return inSiteVersion({ name: item.kind === 'word-groups' ? 'word-groups.show' : 'group-collections.show', params: { id: item.id } }, item.language);
}

async function open(notification: AppNotification): Promise<void> {
    void notifications.markAsRead(notification);
    const to = destination(notification);
    if (to) {
        close();
        await router.push(to);
    }
}
</script>

<template>
    <!-- Not positioned on phones, so that the list is placed against the header, on its whole width. -->
    <div class="sm:relative" @focusout="onFocusOut" @keydown.esc="close">
        <!-- On phones, the list covers the page by itself: nothing to dim. -->
        <MenuBackdrop class="max-sm:hidden" :is-shown="isOpen" @close="close" />
        <button
            type="button"
            :class="[headerIconButtonClass, 'z-20 aria-expanded:bg-white dark:aria-expanded:bg-zinc-900']"
            :aria-label="buttonLabel"
            :aria-expanded="isOpen"
            aria-controls="notification-list"
            @click="toggle"
        >
            <AppIcon name="bell" class="size-5!" />
            <span
                v-if="notifications.unreadCount > 0"
                class="absolute -top-0.5 -right-0.5 min-w-4.5 rounded-full bg-red-600 px-1 text-center text-[0.6875rem] leading-4.5 font-semibold text-white"
                aria-hidden="true"
            >
                {{ badge }}
            </span>
        </button>

        <!-- On phones, a panel filling the screen under the header (whose top border is 4px high), sliding in from the
             right; from `sm`, a dropdown. -->
        <Transition
            enter-active-class="transition-transform duration-200 ease-out motion-reduce:transition-none sm:transition-none"
            enter-from-class="max-sm:translate-x-full"
            leave-active-class="transition-transform duration-150 ease-in motion-reduce:transition-none sm:transition-none"
            leave-to-class="max-sm:translate-x-full"
        >
            <div
                v-if="isOpen"
                id="notification-list"
                class="absolute z-20 flex flex-col overflow-hidden bg-white dark:bg-zinc-900 max-sm:inset-x-0 max-sm:top-full max-sm:h-[calc(100dvh-100%-4px)] sm:right-0 sm:mt-2 sm:w-88 sm:max-w-[calc(100vw-2rem)] sm:rounded-xl sm:border sm:border-zinc-200 sm:dark:border-zinc-800 sm:shadow-lg"
            >
                <div class="flex items-center justify-between gap-3 border-b border-zinc-100 dark:border-zinc-800 px-4 py-2">
                    <h2 class="text-sm font-semibold">{{ $t('notifications.title') }}</h2>
                    <button
                        v-if="notifications.unreadCount > 0 && notifications.notifications?.length"
                        type="button"
                        class="flex items-center gap-1 rounded text-xs font-medium text-brand-700 dark:text-brand-300 hover:underline focus-visible:outline-2 focus-visible:outline-brand-600 dark:focus-visible:outline-brand-400"
                        @click="notifications.markAllAsRead()"
                    >
                        <AppIcon name="check" class="size-3.5!" />
                        {{ $t('notifications.markAllAsRead') }}
                    </button>
                </div>
                <div class="min-h-0 flex-1 overflow-y-auto sm:max-h-[min(28rem,70vh)]">
                    <LoadError v-if="notifications.hasFailed" class="m-3" :message="$t('notifications.loadFailed')" @retry="notifications.load()" />
                    <p
                        v-else-if="notifications.notifications === null"
                        class="px-4 py-3 text-sm text-zinc-500 dark:text-zinc-400"
                    >
                        {{ $t('common.loading') }}
                    </p>
                    <p v-else-if="notifications.notifications.length === 0" class="px-4 py-3 text-sm text-zinc-500 dark:text-zinc-400">
                        {{ $t('notifications.empty') }}
                    </p>
                    <ul v-else class="divide-y divide-zinc-100 dark:divide-zinc-800">
                        <li
                            v-for="notification in notifications.notifications"
                            :key="notification.id"
                            class="flex items-start hover:bg-zinc-50 dark:hover:bg-zinc-800 focus-within:bg-zinc-50 dark:focus-within:bg-zinc-800"
                        >
                            <button
                                type="button"
                                class="flex min-w-0 flex-1 gap-3 py-3 pl-4 text-left text-sm focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-brand-600 dark:focus-visible:outline-brand-400"
                                :class="[destination(notification) ? 'cursor-pointer' : 'cursor-default', notification.read_at === null ? 'pr-1' : 'pr-4']"
                                @click="open(notification)"
                            >
                                <span
                                    class="relative flex size-8 shrink-0 items-center justify-center rounded-full"
                                    :class="
                                        notification.read_at === null
                                            ? 'bg-brand-50 text-brand-700 dark:bg-brand-950 dark:text-brand-300'
                                            : 'bg-zinc-100 text-zinc-500 dark:bg-zinc-800 dark:text-zinc-400'
                                    "
                                    aria-hidden="true"
                                >
                                    <AppIcon :name="icon(notification)" />
                                    <span
                                        v-if="notification.read_at === null"
                                        class="absolute -top-0.5 -right-0.5 size-2.5 rounded-full bg-brand-600 ring-2 ring-white dark:bg-brand-400 dark:ring-zinc-900"
                                    />
                                </span>
                                <span class="min-w-0 flex-1 pt-1.5" :class="notification.read_at === null ? '' : 'text-zinc-600 dark:text-zinc-400'">
                                    <span v-if="notification.read_at === null" class="sr-only">{{ $t('notifications.unreadMarker') }} </span>
                                    <i18n-t :keypath="keypath(notification)" tag="span" scope="global" class="break-words">
                                        <template #user>
                                            <strong class="font-semibold">{{ notification.actor?.name ?? $t('common.deletedAccount') }}</strong>
                                        </template>
                                        <template #item>
                                            <strong class="font-semibold">{{ notification.item?.name }}</strong>
                                        </template>
                                        <template v-if="notification.game" #date>
                                            {{ formatGameStart(notification.game.scheduled_at) }}
                                        </template>
                                    </i18n-t>
                                    <span v-if="notification.created_at" class="mt-0.5 block text-xs text-zinc-500 dark:text-zinc-400">
                                        <RelativeTime :date="notification.created_at" capitalized />
                                    </span>
                                </span>
                            </button>
                            <button
                                v-if="notification.read_at === null"
                                type="button"
                                class="mt-2.5 mr-2 flex size-7 shrink-0 items-center justify-center rounded-full text-zinc-500 dark:text-zinc-400 hover:bg-zinc-200 hover:text-zinc-700 dark:hover:bg-zinc-700 dark:hover:text-zinc-200 focus-visible:outline-2 focus-visible:outline-brand-600 dark:focus-visible:outline-brand-400"
                                :title="$t('notifications.markAsRead')"
                                :aria-label="$t('notifications.markAsRead')"
                                @click="notifications.markAsRead(notification)"
                            >
                                <AppIcon name="check" />
                            </button>
                        </li>
                    </ul>
                </div>
            </div>
        </Transition>
    </div>
</template>
