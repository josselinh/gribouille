import { intlLocale } from '@/lib/i18n';

/** Longest name of a word (Word::NAME_MAX_LENGTH). */
export const WORD_MAX_LENGTH = 32;

/** How the words of an export are separated: by commas, or one per line. */
export type ExportSeparator = 'comma' | 'line';

export const EXPORT_SEPARATORS: readonly ExportSeparator[] = ['comma', 'line'];

const SEPARATORS: Record<ExportSeparator, string> = { comma: ', ', line: '\n' };

/** Formats words as a list, separated by commas or one per line. */
export function formatWordList(words: readonly string[], separator: ExportSeparator): string {
    return words.join(SEPARATORS[separator]);
}

/** Separator of the exports remembered on this device: the user's last choice, commas otherwise. */
const SEPARATOR_STORAGE_KEY = 'exportSeparator';

export function rememberedExportSeparator(): ExportSeparator {
    try {
        const stored = localStorage.getItem(SEPARATOR_STORAGE_KEY);
        if (stored === 'comma' || stored === 'line') {
            return stored;
        }
    } catch {
        // Storage unavailable.
    }

    return 'comma';
}

export function rememberExportSeparator(separator: ExportSeparator): void {
    try {
        localStorage.setItem(SEPARATOR_STORAGE_KEY, separator);
    } catch {
        // Storage unavailable.
    }
}

/** Splits a typed or pasted list into words: separated by commas or line breaks, trimmed, empty ones dropped. */
export function parseWordList(text: string): string[] {
    return text
        .split(/[,\n]/)
        .map((word) => word.trim())
        .filter((word) => word !== '');
}

/** Highest exclusion threshold: excluding from −1 leaves out every word with more downvotes than upvotes. */
export const SCORE_THRESHOLD_MAX = -1;

/** Leaves out the words whose score is at or below the threshold. */
export function excludeLowScoredWords<T extends { score: number }>(words: readonly T[], threshold: number): T[] {
    return words.filter((word) => word.score > threshold);
}

/** Keeps the first occurrence of each word, ignoring case. */
export function deduplicateWords(words: readonly string[]): string[] {
    const seen = new Set<string>();

    return words.filter((word) => {
        const key = word.toLocaleLowerCase(intlLocale());
        if (seen.has(key)) {
            return false;
        }
        seen.add(key);

        return true;
    });
}

/** Returns a shuffled copy (Fisher–Yates). */
export function shuffleWords(words: readonly string[]): string[] {
    const shuffled = [...words];
    for (let index = shuffled.length - 1; index > 0; index--) {
        const otherIndex = Math.floor(Math.random() * (index + 1));
        [shuffled[index], shuffled[otherIndex]] = [shuffled[otherIndex]!, shuffled[index]!];
    }

    return shuffled;
}

/** Random selection of at most `count` words. */
export function drawWords(words: readonly string[], count: number): string[] {
    return shuffleWords(words).slice(0, Math.max(0, count));
}
