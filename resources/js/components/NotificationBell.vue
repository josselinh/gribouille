<script setup lang="ts">
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter, type RouteLocationRaw } from 'vue-router';
import AppIcon from '@/components/AppIcon.vue';
import RelativeTime from '@/components/RelativeTime.vue';
import { formatGameStart } from '@/lib/games';
import { itemKey } from '@/lib/i18n';
import { useNotificationsStore } from '@/stores/notifications';
import type { AppNotification } from '@/types/models';

/**
 * Bell of the header, with the number of unread notifications; it opens their list, loaded on each opening. A
 * notification is marked as read when clicked, and leads to the page of its item (group, collection or game), if it may
 * name it and it still exists.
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
        case 'game_cancelled':
            return notification.game?.rescheduled_to_id ? 'notifications.games.rescheduled' : 'notifications.games.cancelled';
        case 'game_suspended':
            return 'notifications.games.suspended';
        case 'game_deleted':
            return 'notifications.games.deleted';
        case 'game_favorited':
            return 'notifications.games.favorited';
        case 'game_reminder':
            return `notifications.games.reminder.${notification.game?.reminder ?? 'day'}`;
    }
}

/** Where a notification leads: the page of its item, of the game replacing a rescheduled one; nowhere for a deleted game. */
function destination(notification: AppNotification): RouteLocationRaw | null {
    const item = notification.item;
    if (item === null || item.id === null) {
        return null;
    }
    if (item.kind === 'games') {
        return { name: 'games.show', params: { id: notification.game?.rescheduled_to_id ?? item.id } };
    }

    return { name: item.kind === 'word-groups' ? 'word-groups.show' : 'group-collections.show', params: { id: item.id } };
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
    <div class="relative" @focusout="onFocusOut" @keydown.esc="close">
        <button
            type="button"
            class="relative flex size-9 items-center justify-center rounded-full text-zinc-600 dark:text-zinc-300 hover:bg-zinc-100 dark:hover:bg-zinc-800 focus-visible:outline-2 focus-visible:outline-brand-600 dark:focus-visible:outline-brand-400"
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

        <div
            v-if="isOpen"
            id="notification-list"
            class="absolute -right-12 z-20 mt-2 w-88 max-w-[calc(100vw-2rem)] overflow-hidden rounded-xl border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 shadow-lg sm:right-0"
        >
            <h2 class="border-b border-zinc-100 dark:border-zinc-800 px-4 py-2 text-sm font-semibold">{{ $t('notifications.title') }}</h2>
            <div class="max-h-[min(28rem,70vh)] overflow-y-auto">
                <p v-if="notifications.hasFailed" role="alert" class="px-4 py-3 text-sm text-red-600 dark:text-red-400">
                    {{ $t('notifications.loadFailed') }}
                    <button type="button" class="underline" @click="notifications.load()">{{ $t('common.retry') }}</button>
                </p>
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
                    <li v-for="notification in notifications.notifications" :key="notification.id">
                        <button
                            type="button"
                            class="flex w-full gap-3 px-4 py-3 text-left text-sm hover:bg-zinc-50 dark:hover:bg-zinc-800 focus:bg-zinc-50 dark:focus:bg-zinc-800 focus:outline-none"
                            :class="destination(notification) ? 'cursor-pointer' : 'cursor-default'"
                            @click="open(notification)"
                        >
                            <span
                                class="mt-1.5 size-2 shrink-0 rounded-full"
                                :class="notification.read_at === null ? 'bg-brand-600 dark:bg-brand-400' : 'bg-transparent'"
                                aria-hidden="true"
                            />
                            <span class="min-w-0 flex-1" :class="notification.read_at === null ? '' : 'text-zinc-600 dark:text-zinc-400'">
                                <span v-if="notification.read_at === null" class="sr-only">{{ $t('notifications.unreadMarker') }} </span>
                                <i18n-t :keypath="keypath(notification)" tag="span" scope="global" class="break-words">
                                    <template #user>
                                        <strong class="font-semibold">{{ notification.actor?.name ?? $t('common.deletedAccount') }}</strong>
                                    </template>
                                    <template #item>
                                        <strong class="font-semibold">{{ notification.item?.name }}</strong>
                                    </template>
                                    <template v-if="notification.game" #date>
                                        {{ formatGameStart(notification.game.scheduled_at, notification.game.timezone) }}
                                    </template>
                                </i18n-t>
                                <span v-if="notification.created_at" class="mt-0.5 block text-xs text-zinc-500 dark:text-zinc-400">
                                    <RelativeTime :date="notification.created_at" capitalized />
                                </span>
                            </span>
                        </button>
                    </li>
                </ul>
            </div>
        </div>
    </div>
</template>
