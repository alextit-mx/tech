type Batch<T> = {
    prepare?: (signal: AbortSignal) => Promise<void>;
    arrive: (item: T, signal: AbortSignal) => Promise<void>;
    onStart?: (item: T) => void;
    onArrive?: (item: T) => void;
    onComplete?: () => void;
};

/** Una sola coreografía vigente; nunca más de dos llegadas simultáneas. */
export class ArrivalQueue {
    private controller: AbortController | null = null;

    cancel(): void {
        this.controller?.abort();
        this.controller = null;
    }

    async run<T>(items: readonly T[], batch: Batch<T>): Promise<boolean> {
        this.cancel();
        const controller = new AbortController();
        this.controller = controller;
        const { signal } = controller;
        let abort!: () => void;
        const cancelled = new Promise<false>((resolve) => {
            abort = () => resolve(false);
            signal.addEventListener('abort', abort, { once: true });
        });
        const work = async (): Promise<boolean> => {
            await batch.prepare?.(signal);
            if (signal.aborted) return false;
            let index = 0;
            const worker = async () => {
                while (!signal.aborted && index < items.length) {
                    const item = items[index++];
                    batch.onStart?.(item);
                    if (signal.aborted) return;
                    await batch.arrive(item, signal);
                    if (signal.aborted) return;
                    batch.onArrive?.(item);
                }
            };
            await Promise.all(
                Array.from({ length: Math.min(2, items.length) }, worker),
            );
            if (signal.aborted) return false;
            batch.onComplete?.();
            return true;
        };
        try {
            return await Promise.race([work(), cancelled]);
        } catch (error) {
            controller.abort();
            throw error;
        } finally {
            signal.removeEventListener('abort', abort);
            if (this.controller === controller) this.controller = null;
        }
    }
}
