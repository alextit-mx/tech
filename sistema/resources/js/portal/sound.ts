import { ref } from 'vue';
import { readSoundPreferences, saveSoundPreferences } from './soundPreferences';
import type { SoundPreferences } from './soundPreferences';

type Note = [
    frequency: number,
    duration: number,
    delay?: number,
    wave?: OscillatorType,
    end?: number,
];
const sounds = {
    scan: [[1047, 0.085]],
    missing: [[170, 0.18, 0, 'triangle', 90]],
    stock: [
        [370, 0.1],
        [280, 0.15, 0.095],
    ],
    charge: [
        [660, 0.1],
        [988, 0.12, 0.08],
        [1319, 0.32, 0.17],
        [2093, 0.19, 0.18, 'sine'],
    ],
    success: [
        [660, 0.09],
        [880, 0.14, 0.085],
    ],
    error: [
        [260, 0.11, 0, 'triangle'],
        [185, 0.16, 0.1, 'triangle'],
    ],
    warning: [
        [440, 0.12],
        [415, 0.14, 0.12],
    ],
    offline: [
        [530, 0.12],
        [320, 0.2, 0.1],
    ],
    online: [
        [392, 0.11],
        [587, 0.17, 0.1],
    ],
    uploaded: [
        [523, 0.09],
        [660, 0.09, 0.08],
        [784, 0.18, 0.16],
    ],
    newNotice: [
        [740, 0.12],
        [990, 0.21, 0.11],
    ],
} satisfies Record<string, Note[]>;

export type PortalSound = keyof typeof sounds;
export const soundPreferences = ref<SoundPreferences>({
    enabled: true,
    volume: 35,
});
let userId: number | undefined;
let context: AudioContext | undefined;

export function initializeSound(id: number) {
    userId = id;
    soundPreferences.value = readSoundPreferences(localStorage, id);

    function unlock() {
        if (!window.AudioContext) return;
        context ??= new AudioContext();
        if (context.state === 'running') return;
        void context.resume().catch(() => undefined);
    }

    window.addEventListener('pointerdown', unlock, true);
    window.addEventListener('keydown', unlock, true);
    return () => {
        window.removeEventListener('pointerdown', unlock, true);
        window.removeEventListener('keydown', unlock, true);
        userId = undefined;
    };
}

export function updateSound(patch: Partial<SoundPreferences>) {
    const value = { ...soundPreferences.value, ...patch };
    soundPreferences.value = value;
    if (userId !== undefined) saveSoundPreferences(localStorage, userId, value);
}

export function playSound(sound: PortalSound) {
    const { enabled, volume } = soundPreferences.value;
    if (
        userId === undefined ||
        !enabled ||
        !volume ||
        context?.state !== 'running'
    )
        return;
    const now = context.currentTime;
    const notes: Note[] = sounds[sound];
    for (const [frequency, duration, delay = 0, wave = 'sine', end] of notes) {
        const start = now + delay;
        const oscillator = context.createOscillator();
        const gain = context.createGain();
        oscillator.type = wave;
        oscillator.frequency.setValueAtTime(frequency, start);
        if (end)
            oscillator.frequency.exponentialRampToValueAtTime(
                end,
                start + duration,
            );
        gain.gain.setValueAtTime(0.0001, start);
        gain.gain.exponentialRampToValueAtTime(
            Math.max(0.0002, (0.075 * volume) / 100),
            start + 0.008,
        );
        gain.gain.exponentialRampToValueAtTime(0.0001, start + duration);
        oscillator.connect(gain).connect(context.destination);
        oscillator.start(start);
        oscillator.stop(start + duration);
        oscillator.onended = () => {
            oscillator.disconnect();
            gain.disconnect();
        };
    }
}
