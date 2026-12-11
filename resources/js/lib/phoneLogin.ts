/** The code of a request to log a device in with a phone, as typed: in capitals, without spaces nor dashes. */
export function normalizePhoneLoginCode(code: string): string {
    return code.toUpperCase().replace(/[^A-Z0-9]/g, '');
}

/** The code split in two halves to be read more easily ("KDX-482"). */
export function formatPhoneLoginCode(code: string): string {
    const half = Math.ceil(code.length / 2);

    return `${code.slice(0, half)}-${code.slice(half)}`;
}
