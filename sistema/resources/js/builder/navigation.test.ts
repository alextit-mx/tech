import { describe, expect, it } from 'vitest';
import {
    buildProgress,
    dockAction,
    PAGE_SIZE,
    sectionAfterBatch,
    tabScrollLeft,
    visiblePage,
} from './navigation';
import { SLOTS } from './rules';
import type { Build, Part, Slot } from './rules';

const part = (slot: Slot): Part => ({
    id: SLOTS.indexOf(slot) + 1,
    slot,
    name: slot,
    brand: null,
    image: null,
    price: 1000,
    stock: 'ok',
    stockLabel: 'Disponible',
    specs: {},
    url: '',
});

describe('Ver más', () => {
    const rows = Array.from({ length: 26 }, (_, id) => ({ id }));

    it('muestra doce opciones y cuenta los restantes de la lista completa', () => {
        const page = visiblePage(rows);
        expect(page.items.map((row) => row.id)).toEqual(
            Array.from({ length: 12 }, (_, id) => id),
        );
        expect(page.remaining).toBe(14);
        expect(rows).toHaveLength(26);
    });

    it('agrega doce por pulsación y termina sin duplicados ni restantes negativos', () => {
        expect(visiblePage(rows, PAGE_SIZE * 2).remaining).toBe(2);
        const page = visiblePage(rows, PAGE_SIZE * 3);
        expect(page.items).toHaveLength(26);
        expect(new Set(page.items).size).toBe(26);
        expect(page.remaining).toBe(0);
    });

    it('una búsqueda encuentra opciones más allá de las primeras doce', () => {
        const page = visiblePage(rows.filter((row) => row.id === 25));
        expect(page.items).toEqual([{ id: 25 }]);
        expect(page.remaining).toBe(0);
    });

    it('maneja listas vacías o menores a doce sin botón adicional', () => {
        expect(visiblePage([])).toEqual({ items: [], remaining: 0 });
        expect(visiblePage(rows.slice(0, 8)).remaining).toBe(0);
    });
});

describe('Acción del dock', () => {
    it('invita a elegir la pieza visible cuando el armado está vacío', () => {
        expect(dockAction({}, 'cpu', false)).toEqual({
            kind: 'choose',
            slot: 'cpu',
            label: 'Elige procesador ↓',
        });
    });
    it('lleva a la siguiente pieza pendiente en el orden del armador', () => {
        expect(
            dockAction(
                { cpu: part('cpu'), motherboard: part('motherboard') },
                'motherboard',
                false,
            ),
        ).toEqual({
            kind: 'next',
            slot: 'ram',
            label: 'Siguiente: Memoria RAM',
        });
    });

    it('regresa al principio después del último slot y omite piezas ya elegidas', () => {
        expect(
            dockAction({ cpu: part('cpu'), case: part('case') }, 'case', false),
        ).toMatchObject({
            kind: 'next',
            slot: 'motherboard',
        });
    });

    it('invita a elegir la única pieza faltante cuando ya está visible', () => {
        const build = Object.fromEntries(
            SLOTS.filter((slot) => slot !== 'cpu').map((slot) => [
                slot,
                part(slot),
            ]),
        ) as Build;
        expect(dockAction(build, 'cpu', false)).toEqual({
            kind: 'choose',
            slot: 'cpu',
            label: 'Elige procesador ↓',
        });
        expect(dockAction(build, 'gpu', false)).toEqual({
            kind: 'next',
            slot: 'cpu',
            label: 'Siguiente: Procesador',
        });
    });

    it('permite finalizar un kit parcial cuando canQuote lo autoriza', () => {
        expect(dockAction({ ram: part('ram') }, 'ram', true)).toEqual({
            kind: 'finalize',
            label: 'Finalizar armado',
        });
    });

    it('ofrece finalizar un armado completo compatible', () => {
        const build = Object.fromEntries(
            SLOTS.map((slot) => [slot, part(slot)]),
        ) as Build;
        expect(dockAction(build, 'gpu', true).kind).toBe('finalize');
    });

    it('un armado completo incompatible lleva al slot que requiere corrección', () => {
        const build = Object.fromEntries(
            SLOTS.map((slot) => [slot, part(slot)]),
        ) as Build;
        expect(dockAction(build, 'case', false, 'psu')).toEqual({
            kind: 'next',
            slot: 'psu',
            label: 'Revisar: Fuente de poder',
        });
    });
});

describe('Avance compartido por panel, tira y dock', () => {
    it('empieza con las mismas siete piezas pendientes en todos los conteos', () => {
        const progress = buildProgress({});
        expect(progress.completed).toBe(0);
        expect(progress.total).toBe(7);
        expect(progress.missing).toHaveLength(
            progress.total - progress.completed,
        );
        expect(progress.ratio).toBe(0);
    });

    it('llena la barra con ocho de ocho y la reduce al quitar una pieza', () => {
        const build = Object.fromEntries(
            SLOTS.map((slot) => [slot, part(slot)]),
        ) as Build;
        expect(buildProgress(build)).toMatchObject({
            completed: 8,
            total: 8,
            ratio: 1,
            missing: [],
        });
        delete build.ram;
        expect(buildProgress(build)).toEqual({
            completed: 7,
            total: 8,
            ratio: 7 / 8,
            missing: ['ram'],
        });
    });

    it('considera opcional el enfriamiento y permite completar con gráficos integrados', () => {
        const build = Object.fromEntries(
            SLOTS.filter((slot) => slot !== 'cooler' && slot !== 'gpu').map(
                (slot) => [slot, part(slot)],
            ),
        ) as Build;
        build.cpu = { ...part('cpu'), specs: { igpu: true } };
        expect(buildProgress(build)).toEqual({
            completed: 6,
            total: 6,
            ratio: 1,
            missing: [],
        });
        build.cooler = part('cooler');
        expect(buildProgress(build)).toMatchObject({
            completed: 7,
            total: 7,
            ratio: 1,
        });
        build.gpu = part('gpu');
        expect(buildProgress(build)).toMatchObject({
            completed: 8,
            total: 8,
            ratio: 1,
        });
    });
});

describe('Sección y centrado después de lotes y restauraciones', () => {
    it('elige la primera pieza necesaria y no obliga a elegir enfriamiento opcional', () => {
        expect(sectionAfterBatch({})).toBe('cpu');
        expect(sectionAfterBatch({ cpu: part('cpu') })).toBe('motherboard');
        const build = Object.fromEntries(
            SLOTS.filter((slot) => slot !== 'cooler').map((slot) => [
                slot,
                part(slot),
            ]),
        ) as Build;
        expect(sectionAfterBatch(build)).toBe('gpu');
        delete build.ram;
        expect(sectionAfterBatch(build)).toBe('ram');
    });

    it('centra la pestaña visible usando coordenadas del mismo espacio aunque la tira tenga desplazamiento', () => {
        expect(
            tabScrollLeft(
                { left: 20, clientWidth: 390, scrollLeft: 0 },
                { left: 774, width: 154 },
            ),
        ).toBe(636);
        expect(
            tabScrollLeft(
                { left: 20, clientWidth: 390, scrollLeft: 636 },
                { left: 138, width: 154 },
            ),
        ).toBe(636);
        expect(
            tabScrollLeft(
                { left: 20, clientWidth: 390, scrollLeft: 636 },
                { left: -498, width: 154 },
            ),
        ).toBe(0);
    });
});
