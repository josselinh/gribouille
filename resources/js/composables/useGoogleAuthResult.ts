import { useI18n } from 'vue-i18n';
import { useRoute, useRouter } from 'vue-router';

/** Why logging in with Google, or linking a Google account, failed (`GoogleAuthController`). */
const ERRORS = ['failed', 'unverified_email', 'email_taken', 'already_linked'] as const;
type GoogleAuthError = (typeof ERRORS)[number];

/**
 * Result of a round trip to Google, given by the server in the query of the page it came back to
 * (`?google=linked`, `?google_error=<code>`): read once, then removed from the address so that it does not show up
 * again on reload.
 */
export function useGoogleAuthResult(): { error: string | null; isLinked: boolean } {
    const route = useRoute();
    const router = useRouter();
    const { t } = useI18n();

    const { google, google_error: errorCode, ...query } = route.query;
    if (google === undefined && errorCode === undefined) {
        return { error: null, isLinked: false };
    }
    void router.replace({ query });

    const isKnownError = ERRORS.includes(errorCode as GoogleAuthError);

    return {
        error: errorCode === undefined ? null : t(`auth.google.errors.${isKnownError ? errorCode : 'failed'}`),
        isLinked: google === 'linked',
    };
}
