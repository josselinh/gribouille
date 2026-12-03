import { defineStore } from 'pinia';
import { ref } from 'vue';
import { fetchNotifications, fetchUnreadNotificationCount, markAllNotificationsAsRead, markNotificationAsRead } from '@/api/notifications';
import { useToasts } from '@/composables/useToasts';
import { i18n } from '@/lib/i18n';
import type { AppNotification } from '@/types/models';

/** How often the number of unread notifications is asked while the page is visible. */
const POLL_INTERVAL_MS = 60_000;
/** `sessionStorage` key telling that the unread notifications were announced in this session, per user. */
const ANNOUNCED_KEY = 'notifications-announced';

/**
 * Notifications of the app (bell of the header) of a verified user: the number of unread ones, asked every minute
 * while the page is visible and as soon as it is shown again, and the list, loaded when the bell is opened. Once
 * per session, a toast announces the unread notifications found when the app starts.
 */
export const useNotificationsStore = defineStore('notifications', () => {
    const unreadCount = ref(0);
    const notifications = ref<AppNotification[] | null>(null);
    const isLoading = ref(false);
    const hasFailed = ref(false);

    let currentUserId: string | null = null;
    let pollTimer: ReturnType<typeof setInterval> | undefined;

    async function refreshCount(): Promise<void> {
        try {
            unreadCount.value = await fetchUnreadNotificationCount();
        } catch {
            /* Kept as it was: the next poll tries again. */
        }
    }

    async function load(): Promise<void> {
        isLoading.value = true;
        hasFailed.value = false;
        try {
            const { data, meta } = await fetchNotifications();
            notifications.value = data;
            unreadCount.value = meta.unread_count;
        } catch {
            hasFailed.value = true;
        } finally {
            isLoading.value = false;
        }
    }

    /** Optimistic: the notification shows as read at once, and unread again if the server refuses. */
    async function markAsRead(notification: AppNotification): Promise<void> {
        if (notification.read_at !== null) {
            return;
        }
        notification.read_at = new Date().toISOString();
        unreadCount.value = Math.max(0, unreadCount.value - 1);
        try {
            await markNotificationAsRead(notification.id);
        } catch {
            notification.read_at = null;
            unreadCount.value += 1;
        }
    }

    /** Optimistic too: the listed notifications show as read at once, and as they were if the server refuses. */
    async function markAllAsRead(): Promise<void> {
        const unread = (notifications.value ?? []).filter((notification) => notification.read_at === null);
        const previousCount = unreadCount.value;
        const readAt = new Date().toISOString();
        unread.forEach((notification) => (notification.read_at = readAt));
        unreadCount.value = 0;
        try {
            await markAllNotificationsAsRead();
        } catch {
            unread.forEach((notification) => (notification.read_at = null));
            unreadCount.value = previousCount;
        }
    }

    function onVisibilityChange(): void {
        if (document.visibilityState === 'visible') {
            void refreshCount();
        }
    }

    async function announceOnce(userId: string): Promise<void> {
        const key = `${ANNOUNCED_KEY}:${userId}`;
        await refreshCount();
        if (sessionStorage.getItem(key) !== null || currentUserId !== userId) {
            return;
        }
        sessionStorage.setItem(key, '1');
        if (unreadCount.value > 0) {
            useToasts().showToast(i18n.global.t('notifications.pending', { n: unreadCount.value }, unreadCount.value), 'info');
        }
    }

    /** Starts following the notifications of the user (doing nothing if already following them). */
    function start(userId: string): void {
        if (currentUserId === userId) {
            return;
        }
        stop();
        currentUserId = userId;
        void announceOnce(userId);
        pollTimer = setInterval(() => {
            if (document.visibilityState === 'visible') {
                void refreshCount();
            }
        }, POLL_INTERVAL_MS);
        document.addEventListener('visibilitychange', onVisibilityChange);
    }

    /** Stops following them and forgets them (logout, email not verified). */
    function stop(): void {
        clearInterval(pollTimer);
        document.removeEventListener('visibilitychange', onVisibilityChange);
        currentUserId = null;
        unreadCount.value = 0;
        notifications.value = null;
    }

    return { unreadCount, notifications, isLoading, hasFailed, refreshCount, load, markAsRead, markAllAsRead, start, stop };
});
