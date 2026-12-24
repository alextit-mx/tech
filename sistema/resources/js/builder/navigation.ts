import { missingSlots, requiredSlots, SLOT_INFO, SLOTS } from './rules';
import type { Build, Slot } from './rules';

export const PAGE_SIZE = 12;

export function buildProgress(build: Build) {
    const missing = missingSlots(build);
    const slots = SLOTS.filter(
        (slot) => build[slot] || requiredSlots(build).includes(slot),
    );
    const completed = slots.length - missing.length;
    return {
        missing,
        completed,
        total: slots.length,
        ratio: completed / slots.length,
    };
}

export function sectionAfterBatch(build: Build): Slot {
    return missingSlots(build)[0] ?? 'gpu';
}

export function tabScrollLeft(
    rail: { clientWidth: number; scrollLeft: number; left: number },
    tab: { width: number; left: number },
) {
    return (
        rail.scrollLeft +
        tab.left -
        rail.left -
        (rail.clientWidth - tab.width) / 2
    );
}

export function visiblePage<T>(items: readonly T[], count = PAGE_SIZE) {
    const visible = items.slice(0, Math.max(PAGE_SIZE, count));
    return { items: visible, remaining: items.length - visible.length };
}

export function dockAction(
    build: Build,
    active: Slot,
    canQuote: boolean,
    blockingSlot?: Slot,
):
    | { kind: 'finalize'; label: string }
    | { kind: 'choose'; label: string; slot: Slot }
    | { kind: 'next'; label: string; slot: Slot } {
    if (canQuote) return { kind: 'finalize', label: 'Finalizar armado' };
    const missing = missingSlots(build);
    if (missing.includes(active))
        return {
            kind: 'choose',
            slot: active,
            label: `Elige ${SLOT_INFO[active].label.toLowerCase()} ↓`,
        };
    const index = SLOTS.indexOf(active);
    const order = [...SLOTS.slice(index + 1), ...SLOTS.slice(0, index + 1)];
    const next = order.find((slot) => missing.includes(slot));
    const slot = next ?? blockingSlot ?? active;
    return {
        kind: 'next',
        slot,
        label: `${next ? 'Siguiente' : 'Revisar'}: ${SLOT_INFO[slot].label}`,
    };
}
