import { ref } from 'vue';

/**
 * Short sounds of the room of a game (a turn starting for the player, a word found, the last seconds, the end of a
 * turn), synthesized with the Web Audio API (no file to download). They can be muted, a choice remembered on the
 * device (`localStorage` key `roomSoundsMuted`).
 */
export type RoomSound = 'turn' | 'found' | 'tick' | 'turnEnd';

const STORAGE_KEY = 'roomSoundsMuted';

/** Notes of each sound: frequency (Hz), start and length (s). */
const NOTES: Record<RoomSound, [number, number, number][]> = {
    turn: [
        [523.25, 0, 0.12],
        [659.25, 0.12, 0.12],
        [783.99, 0.24, 0.2],
    ],
    found: [
        [880, 0, 0.1],
        [1318.51, 0.1, 0.22],
    ],
    tick: [[1046.5, 0, 0.05]],
    turnEnd: [
        [659.25, 0, 0.15],
        [523.25, 0.15, 0.25],
    ],
};

export const areRoomSoundsMuted = ref(readMuted());

let audioContext: AudioContext | null = null;

function readMuted(): boolean {
    try {
        return localStorage.getItem(STORAGE_KEY) === '1';
    } catch {
        return false;
    }
}

export function setRoomSoundsMuted(isMuted: boolean): void {
    areRoomSoundsMuted.value = isMuted;
    try {
        localStorage.setItem(STORAGE_KEY, isMuted ? '1' : '0');
    } catch {
        // Private browsing: the choice lasts as long as the page.
    }
    if (!isMuted) {
        unlockRoomSounds();
    }
}

/**
 * Browsers only play sounds after a gesture of the user: called on their first tap in the room.
 */
export function unlockRoomSounds(): void {
    if (audioContext === null && typeof AudioContext !== 'undefined') {
        audioContext = new AudioContext();
    }
    void audioContext?.resume();
}

export function playRoomSound(sound: RoomSound): void {
    if (areRoomSoundsMuted.value || audioContext === null || audioContext.state !== 'running') {
        return;
    }
    const start = audioContext.currentTime;
    for (const [frequency, offset, length] of NOTES[sound]) {
        const oscillator = audioContext.createOscillator();
        const gain = audioContext.createGain();
        oscillator.type = 'sine';
        oscillator.frequency.value = frequency;
        gain.gain.setValueAtTime(0.0001, start + offset);
        gain.gain.exponentialRampToValueAtTime(0.2, start + offset + 0.01);
        gain.gain.exponentialRampToValueAtTime(0.0001, start + offset + length);
        oscillator.connect(gain).connect(audioContext.destination);
        oscillator.start(start + offset);
        oscillator.stop(start + offset + length + 0.02);
    }
}

/** A short vibration on the devices that have one (Android; iPhones ignore it). */
export function vibrate(pattern: number | number[]): void {
    if (!areRoomSoundsMuted.value && 'vibrate' in navigator) {
        navigator.vibrate(pattern);
    }
}
