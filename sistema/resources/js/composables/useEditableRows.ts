import { onScopeDispose } from 'vue';
import { notify } from '@/portal/notify';

export function useEditableRows<T extends object>(rows: () => T[]) {
    const keys = new WeakMap<T, number>();
    let sequence = 0;
    const notices = new Set<string | number>();

    function key(row: T) {
        const existing = keys.get(row);
        if (existing !== undefined) return existing;
        const next = sequence++;
        keys.set(row, next);
        return next;
    }

    function remove(index: number) {
        const list = rows();
        const [row] = list.splice(index, 1);
        if (!row) return;
        const next = list[index];
        const previous = list[index - 1];
        const id = notify.info('Partida quitada', {
            action: {
                label: 'Deshacer',
                onClick: () => {
                    if (rows() !== list) return;
                    const nextIndex = next ? list.indexOf(next) : -1;
                    const previousIndex = previous
                        ? list.indexOf(previous)
                        : -1;
                    const at =
                        nextIndex >= 0
                            ? nextIndex
                            : previousIndex >= 0
                              ? previousIndex + 1
                              : index;
                    list.splice(at, 0, row);
                },
            },
            onDismiss: () => notices.delete(id),
            onAutoClose: () => notices.delete(id),
        });
        notices.add(id);
    }

    function clearUndo() {
        for (const id of notices) notify.dismiss(id);
        notices.clear();
    }

    onScopeDispose(clearUndo);
    return { key, remove, clearUndo };
}

export function disableLeavingRow(row: Element) {
    row.setAttribute('inert', '');
    row.setAttribute('aria-hidden', 'true');
}
