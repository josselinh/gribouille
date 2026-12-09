import type { ExportedWord } from '@/api/exports';
import { intlLocale } from '@/lib/i18n';
import type { GameExportSettings, WordSeparator } from '@/types/models';

/** Longest name of a word (Word::NAME_MAX_LENGTH). */
export const WORD_MAX_LENGTH = 32;

/** Skribbl.io's limits for the custom words of a room: the list warns below the first and draws within the second. */
export const SKRIBBL_MIN_WORDS = 10;
export const SKRIBBL_MAX_CHARACTERS = 20000;

/** Highest limit of characters and most words to draw the organizer can set (Game::MAX_CHARACTERS, MAX_DRAW_COUNT). */
export const EXPORT_MAX_CHARACTERS = 1000000;
export const EXPORT_MAX_DRAW_COUNT = 10000;

export const WORD_SEPARATORS: readonly WordSeparator[] = ['comma', 'line'];

const SEPARATORS: Record<WordSeparator, string> = { comma: ', ', line: '\n' };

/** Formats words as a list, separated by commas or one per line. */
export function formatWordList(words: readonly string[], separator: WordSeparator): string {
    return words.join(SEPARATORS[separator]);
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

/** Random selection of words whose list, so separated, fits in the limit of characters. */
export function drawWordsWithinCharacters(words: readonly string[], separator: WordSeparator, maxCharacters: number): string[] {
    const separatorLength = SEPARATORS[separator].length;
    const drawn: string[] = [];
    let length = 0;
    for (const word of shuffleWords(words)) {
        const addedLength = word.length + (drawn.length > 0 ? separatorLength : 0);
        if (length + addedLength <= maxCharacters) {
            drawn.push(word);
            length += addedLength;
        }
    }

    return drawn;
}

/**
 * The words of a game as its settings export them: those scored too low left out (each occurrence on its own score),
 * then duplicates removed, then shuffled; then, when asked, a number of words drawn at random, and a random selection
 * within the limit of characters when the list exceeds it. `available` counts the words before any drawing.
 */
export function exportWords(words: readonly ExportedWord[], settings: GameExportSettings): { words: string[]; available: number; isDrawn: boolean } {
    const kept = (settings.score_threshold === null ? words : excludeLowScoredWords(words, settings.score_threshold)).map((word) => word.name);
    const unique = settings.removes_duplicates ? deduplicateWords(kept) : kept;
    let exported = settings.shuffles_words ? shuffleWords(unique) : unique;
    let isDrawn = false;
    if (settings.draw_count !== null && settings.draw_count < exported.length) {
        exported = drawWords(exported, settings.draw_count);
        isDrawn = true;
    }
    if (settings.max_characters !== null && formatWordList(exported, settings.word_separator).length > settings.max_characters) {
        exported = drawWordsWithinCharacters(exported, settings.word_separator, settings.max_characters);
        isDrawn = true;
    }

    return { words: exported, available: unique.length, isDrawn };
}
