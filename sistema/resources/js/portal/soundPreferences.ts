export type SoundPreferences = { enabled: boolean; volume: number };

const defaults: SoundPreferences = { enabled: true, volume: 35 };
const key = (userId: number) => `techcomputer-portal-sound:${userId}`;

export function readSoundPreferences(storage: Storage, userId: number) {
    try {
        const saved = JSON.parse(storage.getItem(key(userId)) ?? 'null');
        return {
            enabled:
                typeof saved?.enabled === 'boolean'
                    ? saved.enabled
                    : defaults.enabled,
            volume:
                typeof saved?.volume === 'number' &&
                Number.isFinite(saved.volume)
                    ? Math.max(0, Math.min(100, saved.volume))
                    : defaults.volume,
        };
    } catch {
        return { ...defaults };
    }
}

export function saveSoundPreferences(
    storage: Storage,
    userId: number,
    value: SoundPreferences,
) {
    try {
        storage.setItem(key(userId), JSON.stringify(value));
    } catch {
        /* La preferencia sigue activa en esta pestaña. */
    }
}
