import { describe, expect, it } from 'vitest';
import { ASSEMBLY_DURATION, ASSEMBLY_HOLD, assemblySteps } from './hero-assembly.js';

describe('secuencias de armado del hero', () => {
    const modes = ['ats', 'rgb', 'frost', 'amber'];

    it.each(modes)('%s instala cuatro piezas, llega a 100 %% y sostiene el resultado 4 segundos', mode => {
        const steps = assemblySteps(mode);
        expect(steps).toHaveLength(4);
        expect(steps.map(step => step.percent)).toEqual([25, 50, 75, 100]);
        steps.slice(1).forEach((step, index) => {
            expect(step.start).toBeCloseTo(steps[index].start + steps[index].duration);
        });
        const last = steps.at(-1)!;
        expect((last.start + last.duration) * 1000 + ASSEMBLY_HOLD).toBeCloseTo(ASSEMBLY_DURATION);
        expect(ASSEMBLY_DURATION).toBe(12000);
        expect(ASSEMBLY_HOLD).toBe(4000);
        expect(steps[0].start).toBe(0);
        expect(steps.reduce((sum, step) => sum + step.duration, 0)).toBeCloseTo(8);
    });

    it.each([
        ['ats', [1.1, 1.4, 1.1, 1.4]],
        ['rgb', [0.9, 1.2, 1.6, 1.3]],
        ['frost', [1.5, 1.3, 1.2, 1]],
        ['amber', [1.6, 1.2, 1.1, 1.1]],
    ] as const)('conserva las proporciones del ritmo %s', (mode, weights) => {
        assemblySteps(mode).forEach((step, index) => {
            expect(step.duration).toBeCloseTo(weights[index] * 1.6);
        });
    });

    it('da a cada modo un ritmo distinto', () => {
        expect(new Set(modes.map(mode => JSON.stringify(assemblySteps(mode)))).size).toBe(4);
    });
});
