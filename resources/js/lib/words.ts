/** Longest name of a word (`Word::NAME_MAX_LENGTH`). */
export const WORD_MAX_LENGTH = 32;

/** Highest exclusion threshold: excluding from −1 leaves out every word with more downvotes than upvotes. */
export const SCORE_THRESHOLD_MAX = -1;

/** Splits a typed or pasted list into words: separated by commas or line breaks, trimmed, empty ones dropped. */
export function parseWordList(text: string): string[] {
    return text
        .split(/[,\n]/)
        .map((word) => word.trim())
        .filter((word) => word !== '');
}
