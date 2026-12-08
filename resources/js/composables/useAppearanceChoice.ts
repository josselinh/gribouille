import { computed, type ComputedRef } from 'vue';
import { useI18n } from 'vue-i18n';
import { useToasts } from '@/composables/useToasts';
import { applyStyle, applyTheme, currentStyle, currentTheme } from '@/lib/theme';
import { useAuthStore } from '@/stores/auth';
import type { Style, Theme } from '@/types/models';

/** The theme choices, in the order they are offered. */
export const THEMES: Theme[] = ['system', 'light', 'dark'];

/** The style choices, in the order they are offered. */
export const STYLES: Style[] = ['colorful', 'sober', 'spring', 'summer', 'autumn', 'christmas'];

/**
 * Changing the colour theme and the style, from the appearance menu (`AppearanceMenu`): applied at once and remembered on this device;
 * a logged-in user's choice is also saved on their account (optimistic, reverted on failure), so that it follows
 * them on their other devices.
 */
export function useAppearanceChoice(): {
    theme: ComputedRef<Theme>;
    changeTheme: (theme: Theme) => Promise<void>;
    style: ComputedRef<Style>;
    changeStyle: (style: Style) => Promise<void>;
} {
    const auth = useAuthStore();
    const { showToast } = useToasts();
    const { t } = useI18n();

    /** Applies the new value, then saves it on the account of a logged-in user, applying the previous one back on failure. */
    async function change<T>(newValue: T, previousValue: T, apply: (value: T) => void, save: (value: T) => Promise<void>): Promise<void> {
        if (newValue === previousValue) {
            return;
        }
        apply(newValue);
        if (!auth.isAuthenticated) {
            return;
        }
        try {
            await save(newValue);
            showToast(t('profile.preferences.saved'));
        } catch {
            apply(previousValue);
            showToast(t('profile.preferences.failed'), 'error');
        }
    }

    return {
        theme: computed(currentTheme),
        changeTheme: (theme) => change(theme, currentTheme(), applyTheme, (value) => auth.updatePreferences({ theme: value })),
        style: computed(currentStyle),
        changeStyle: (style) => change(style, currentStyle(), applyStyle, (value) => auth.updatePreferences({ style: value })),
    };
}
