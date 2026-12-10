import { configureEcho } from '@laravel/echo-vue';
import { http } from '@/lib/http';

/** Answer of `POST /api/broadcasting/auth`: the signature of the subscription, and the member's data on a presence channel. */
interface ChannelAuthorization {
    auth: string;
    channel_data?: string;
}

/**
 * Configures Laravel Echo for the real-time features (the rooms of the games played on Gribouille, the notifications of
 * a verified user), served by Reverb. Echo only connects when a channel is first used (`useEcho()`, `echo()`), so
 * visitors never open a WebSocket.
 * Private and presence channels are authorized by `POST /api/broadcasting/auth` through the shared `http` client,
 * which sends the session cookie and the XSRF token (Sanctum SPA mode).
 */
export function setUpEcho(): void {
    configureEcho({
        broadcaster: 'reverb',
        authorizer: (channel: { name: string }) => ({
            authorize: (socketId: string, callback: (error: Error | null, authorization: ChannelAuthorization | null) => void) => {
                http.post<ChannelAuthorization>('/api/broadcasting/auth', { socket_id: socketId, channel_name: channel.name })
                    .then((response) => callback(null, response.data))
                    .catch((error: Error) => callback(error, null));
            },
        }),
    });
}
