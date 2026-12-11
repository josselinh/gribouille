import { ensureCsrfCookie, http } from '@/lib/http';
import type { ResourceResponse } from '@/types/api';
import type { PhoneLoginCode, PhoneLoginRequest, PhoneLoginStatus } from '@/types/models';

/**
 * Logging in a device (a TV, a computer) with a phone where the user is logged in: the device starts a request and shows
 * its code, the phone confirms it, and the device, asking every few seconds, is then logged in.
 */

/** Starts a request on the device (`/connect`). */
export async function startPhoneLogin(): Promise<PhoneLoginRequest> {
    await ensureCsrfCookie();
    const { data } = await http.post<ResourceResponse<PhoneLoginRequest>>('/login/phone');

    return data.data;
}

/** Asks whether the request was confirmed, which logs the device in; 404 once it expired. */
export async function completePhoneLogin(secret: string, remember: boolean): Promise<PhoneLoginStatus> {
    const { data } = await http.post<ResourceResponse<{ status: PhoneLoginStatus }>>('/login/phone/session', { secret, remember });

    return data.data.status;
}

/** Checks, on the phone, that a request waits for this code; 404 otherwise. */
export async function fetchPhoneLoginCode(code: string): Promise<PhoneLoginCode> {
    const { data } = await http.get<ResourceResponse<PhoneLoginCode>>(`/api/phone-login/${encodeURIComponent(code)}`);

    return data.data;
}

/** Confirms, on the phone, the request of this code: the device is logged into the user's account. */
export async function confirmPhoneLogin(code: string): Promise<void> {
    await http.post(`/api/phone-login/${encodeURIComponent(code)}`);
}
