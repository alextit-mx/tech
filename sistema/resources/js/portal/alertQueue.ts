export function createAlertQueue<T, R>(
    present: (value: T, settle: (result: R) => void) => void,
) {
    const pending: (() => void)[] = [];
    let active = false;

    function advance() {
        if (active) return;
        const next = pending.shift();
        if (!next) return;
        active = true;
        next();
    }

    return (value: T) =>
        new Promise<R>((resolve) => {
            pending.push(() =>
                present(value, (result) => {
                    resolve(result);
                    queueMicrotask(() => {
                        active = false;
                        advance();
                    });
                }),
            );
            advance();
        });
}
