import { describe, expect, it, vi } from 'vitest';
import { ArrivalQueue } from './queue';

function deferred() {
    let resolve!: () => void;
    const promise = new Promise<void>((done) => (resolve = done));
    return { promise, resolve };
}

describe('Cola de llegadas', () => {
    it('prepara el lote completo antes de empezar cualquier llegada', async () => {
        const ready = deferred();
        const arrive = vi.fn().mockResolvedValue(undefined);
        const queue = new ArrivalQueue();
        const result = queue.run([1, 2], {
            prepare: () => ready.promise,
            arrive,
        });
        expect(arrive).not.toHaveBeenCalled();
        ready.resolve();
        expect(await result).toBe(true);
        expect(arrive.mock.calls.map(([item]) => item)).toEqual([1, 2]);
    });

    it('mantiene el orden y limita a dos las llegadas aunque haya ocho piezas', async () => {
        vi.useFakeTimers();
        try {
            const starts: number[] = [];
            let running = 0;
            let peak = 0;
            const complete = vi.fn();
            const queue = new ArrivalQueue();
            const result = queue.run([1, 2, 3, 4, 5, 6, 7, 8], {
                arrive: async () => {
                    peak = Math.max(peak, ++running);
                    await new Promise((done) => setTimeout(done, 450));
                    running--;
                },
                onStart: (item) => starts.push(item),
                onComplete: complete,
            });
            await vi.advanceTimersByTimeAsync(900);
            expect(starts).toEqual([1, 2, 3, 4, 5, 6]);
            expect(complete).not.toHaveBeenCalled();
            await vi.advanceTimersByTimeAsync(900);
            expect(await result).toBe(true);
            expect(peak).toBe(2);
            expect(starts).toEqual([1, 2, 3, 4, 5, 6, 7, 8]);
            expect(complete).toHaveBeenCalledExactlyOnceWith();
        } finally {
            vi.useRealTimers();
        }
    });

    it('cancelar durante la precarga resuelve sin esperar ni empezar llegadas', async () => {
        const ready = deferred();
        const arrive = vi.fn().mockResolvedValue(undefined);
        const complete = vi.fn();
        const queue = new ArrivalQueue();
        const result = queue.run([1, 2, 3], {
            prepare: () => ready.promise,
            arrive,
            onComplete: complete,
        });
        queue.cancel();
        expect(await result).toBe(false);
        ready.resolve();
        await Promise.resolve();
        expect(arrive).not.toHaveBeenCalled();
        expect(complete).not.toHaveBeenCalled();
    });

    it('cancelar un vuelo avisa a las animaciones y descarta sus callbacks tardíos', async () => {
        const pending = deferred();
        const signals: AbortSignal[] = [];
        const arrived = vi.fn();
        const complete = vi.fn();
        const queue = new ArrivalQueue();
        const result = queue.run([1, 2, 3, 4], {
            arrive: (_, signal) => {
                signals.push(signal);
                return pending.promise;
            },
            onArrive: arrived,
            onComplete: complete,
        });
        await Promise.resolve();
        expect(signals).toHaveLength(2);
        queue.cancel();
        expect(await result).toBe(false);
        expect(signals.every((signal) => signal.aborted)).toBe(true);
        pending.resolve();
        await Promise.resolve();
        expect(arrived).not.toHaveBeenCalled();
        expect(complete).not.toHaveBeenCalled();
    });

    it('una base nueva reemplaza a la anterior sin que la anterior cierre el lote nuevo', async () => {
        const pending = deferred();
        const oldComplete = vi.fn();
        const newComplete = vi.fn();
        const queue = new ArrivalQueue();
        const old = queue.run(['vieja'], {
            arrive: () => pending.promise,
            onComplete: oldComplete,
        });
        await Promise.resolve();
        const replacement = queue.run(['nueva'], {
            arrive: () => Promise.resolve(),
            onComplete: newComplete,
        });
        expect(await old).toBe(false);
        expect(await replacement).toBe(true);
        pending.resolve();
        await Promise.resolve();
        expect(oldComplete).not.toHaveBeenCalled();
        expect(newComplete).toHaveBeenCalledOnce();
    });

    it('un error aborta el otro vuelo y permite volver a cargar', async () => {
        const queue = new ArrivalQueue();
        const signals: AbortSignal[] = [];
        await expect(
            queue.run([1, 2], {
                arrive: (item, signal) => {
                    signals.push(signal);
                    return item === 1
                        ? Promise.reject(new Error('Modelo no disponible'))
                        : new Promise(() => {});
                },
            }),
        ).rejects.toThrow('Modelo no disponible');
        expect(signals.every((signal) => signal.aborted)).toBe(true);
        expect(await queue.run([3], { arrive: () => Promise.resolve() })).toBe(
            true,
        );
    });

    it('admite un lote vacío y llegadas instantáneas', async () => {
        const queue = new ArrivalQueue();
        const arrive = vi.fn().mockResolvedValue(undefined);
        expect(await queue.run([], { arrive })).toBe(true);
        expect(arrive).not.toHaveBeenCalled();
        expect(await queue.run([1], { arrive })).toBe(true);
        expect(arrive).toHaveBeenCalledOnce();
    });
});
