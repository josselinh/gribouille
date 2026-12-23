import { isAxiosError } from 'axios';
import { defineStore } from 'pinia';
import { computed, ref } from 'vue';
import { ensureCsrfCookie, http } from '@/lib/http';
import { setLocale } from '@/lib/i18n';
import type { MessageResponse, ResourceResponse } from '@/types/api';
import { applyStyle, applyTheme } from '@/lib/theme';
import type { EmailNotification, InterfaceLocale, Locale, Style, Theme, User } from '@/types/models';

export interface LoginPayload {
    email: string;
    password: string;
    remember: boolean;
}

export interface RegisterPayload {
    name: string;
    email: string;
    password: string;
    password_confirmation: string;
}

export interface ProfileInformationPayload {
    name: string;
    email: string;
}

export interface UpdatePasswordPayload {
    /** Not given by a user who signed up with Google and sets their first password. */
    current_password?: string;
    password: string;
    password_confirmation: string;
}

export interface PreferencesPayload {
    theme?: Theme;
    style?: Style;
    locale?: InterfaceLocale;
    email_notifications?: Partial<Record<EmailNotification, boolean>>;
}

export interface ResetPasswordPayload {
    token: string;
    email: string;
    password: string;
    password_confirmation: string;
}

export const useAuthStore = defineStore('auth', () => {
    const user = ref<User | null>(null);
    const hasLoaded = ref(false);
    let lastFetchedAt = 0;

    const isAuthenticated = computed(() => user.value !== null);
    const isVerified = computed(() => user.value?.email_verified_at != null);
    const isAdmin = computed(() => user.value?.role === 'admin');
    const isModerator = computed(() => user.value?.role === 'moderator');
    const isStaff = computed(() => isAdmin.value || isModerator.value);
    const isImpersonating = computed(() => user.value?.impersonator != null);

    /**
     * Stores the user and applies their theme, style and language, whatever the version of the site (a visitor keeps the
     * ones last chosen on this device).
     */
    function setUser(newUser: User): void {
        user.value = newUser;
        applyTheme(newUser.theme);
        applyStyle(newUser.style);
        setLocale(newUser.locale);
    }

    async function fetchUser(): Promise<User | null> {
        try {
            const { data } = await http.get<ResourceResponse<User>>('/api/user');
            setUser(data.data);
        } catch (error) {
            const status = isAxiosError(error) ? error.response?.status : undefined;
            const isSuspended = isAxiosError(error) && error.response?.data?.suspended === true;
            if (status !== 401 && !(status === 403 && isSuspended)) {
                throw error;
            }
            user.value = null;
        } finally {
            hasLoaded.value = true;
            lastFetchedAt = Date.now();
        }

        return user.value;
    }

    /** Loads the current user once per page load; later calls reuse the result. */
    async function ensureLoaded(): Promise<void> {
        if (!hasLoaded.value) {
            await fetchUser();
        }
    }

    /** Refreshes the user if it was fetched more than 5 seconds ago, so suspensions take effect quickly even without WebSockets. */
    async function refreshIfStale(): Promise<void> {
        if (user.value !== null && Date.now() - lastFetchedAt > 5000) {
            await fetchUser();
        }
    }

    async function login(payload: LoginPayload): Promise<void> {
        await ensureCsrfCookie();
        await http.post('/login', payload);
        await fetchUser();
    }

    async function register(payload: RegisterPayload): Promise<void> {
        await ensureCsrfCookie();
        await http.post('/register', payload);
        await fetchUser();
    }

    async function logout(): Promise<void> {
        await http.post('/logout');
        user.value = null;
    }

    async function resendVerificationEmail(): Promise<void> {
        await http.post('/email/verification-notification');
    }

    async function sendPasswordResetLink(email: string): Promise<string> {
        await ensureCsrfCookie();
        const { data } = await http.post<MessageResponse>('/forgot-password', { email });

        return data.message;
    }

    async function resetPassword(payload: ResetPasswordPayload): Promise<string> {
        await ensureCsrfCookie();
        const { data } = await http.post<MessageResponse>('/reset-password', payload);

        return data.message;
    }

    /**
     * Updates the name and email. Changing the email un-verifies the account until the new address
     * is confirmed (a verification email is sent), which the refreshed user reflects.
     */
    async function updateProfileInformation(payload: ProfileInformationPayload): Promise<void> {
        await http.put('/user/profile-information', payload);
        await fetchUser();
    }

    /** Saves the theme, the language and/or some email preferences; the other ones are kept. */
    async function updatePreferences(payload: PreferencesPayload): Promise<void> {
        const { data } = await http.patch<ResourceResponse<User>>('/api/user/preferences', payload);
        setUser(data.data);
    }

    async function updatePassword(payload: UpdatePasswordPayload): Promise<void> {
        await http.put('/user/password', payload);
    }

    /** Unlinks the Google account; refused to a user without a password, who could no longer log in. */
    async function unlinkGoogle(): Promise<void> {
        const { data } = await http.delete<ResourceResponse<User>>('/api/user/google');
        setUser(data.data);
    }

    /**
     * Deletes the account (requires the current password, if the user has one) and everything the user created; the server
     * closes the session.
     */
    async function deleteAccount(password: string): Promise<void> {
        await http.delete('/api/user', { data: { password } });
        user.value = null;
    }

    /** Starts impersonating another user (admin only). */
    async function impersonate(userId: string): Promise<void> {
        const { data } = await http.post<ResourceResponse<User>>(`/api/admin/users/${userId}/impersonate`);
        setUser(data.data);
    }

    /** Leaves the current impersonation and restores the original admin session; returns the impersonated user's ID. */
    async function stopImpersonating(): Promise<string | null> {
        const impersonatedUserId = user.value?.id ?? null;
        const { data } = await http.post<ResourceResponse<User>>('/api/impersonate/leave');
        setUser(data.data);

        return impersonatedUserId;
    }

    /** Forgets the current user locally, e.g. after the session expired server-side. */
    function clear(): void {
        user.value = null;
    }

    return {
        user,
        isAuthenticated,
        isVerified,
        isAdmin,
        isModerator,
        isStaff,
        isImpersonating,
        fetchUser,
        ensureLoaded,
        refreshIfStale,
        login,
        register,
        logout,
        resendVerificationEmail,
        sendPasswordResetLink,
        resetPassword,
        updateProfileInformation,
        updatePassword,
        updatePreferences,
        unlinkGoogle,
        deleteAccount,
        impersonate,
        stopImpersonating,
        clear,
    };
});
