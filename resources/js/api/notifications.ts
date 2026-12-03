import { http } from '@/lib/http';
import type { AppNotification } from '@/types/models';

export interface NotificationList {
    data: AppNotification[];
    meta: { unread_count: number };
}

/** The current user's latest notifications (50 at most), most recent first, with the number of unread ones. */
export async function fetchNotifications(): Promise<NotificationList> {
    const { data } = await http.get<NotificationList>('/api/notifications');

    return data;
}

export async function fetchUnreadNotificationCount(): Promise<number> {
    const { data } = await http.get<{ data: { unread_count: number } }>('/api/notifications/unread-count');

    return data.data.unread_count;
}

export async function markNotificationAsRead(id: string): Promise<void> {
    await http.post(`/api/notifications/${id}/read`);
}

export async function markAllNotificationsAsRead(): Promise<void> {
    await http.post('/api/notifications/read-all');
}
