/** Limits of the "Custom words" field of a private Skribbl.io room. */
export const SKRIBBL_MIN_WORDS = 10;
export const SKRIBBL_MAX_WORD_LENGTH = 32;
export const SKRIBBL_MAX_CHARACTERS = 20000;

/** Separator between words in a Skribbl.io list. */
export const SKRIBBL_SEPARATOR = ', ';

/** Splits a typed or pasted list into words: separated by commas or line breaks, trimmed, empty ones dropped. */
export function parseWordList(text: string): string[] {
    return text
        .split(/[,\n]/)
        .map((word) => word.trim())
        .filter((word) => word !== '');
}
