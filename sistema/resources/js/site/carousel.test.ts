import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { ASSEMBLY_DURATION } from './hero-assembly.js';
import { createAutoplay } from './carousel.js';

class CarouselRoot extends EventTarget {
    dataset: Record<string, string> = {};
    querySelector() { return null; }
    contains(target: EventTarget | null) { return target === this; }
}

describe('reloj de carruseles', () => {
    let root: CarouselRoot;
    let doc: EventTarget & { hidden: boolean };
    let motion: EventTarget & { matches: boolean };
    const pointer = (type: string, pointerType: string) => Object.assign(new Event(type), { pointerType });

    beforeEach(() => {
        vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout', 'performance'] });
        root = new CarouselRoot();
        doc = Object.assign(new EventTarget(), { hidden: false });
        motion = Object.assign(new EventTarget(), { matches: false });
        vi.stubGlobal('document', doc);
        vi.stubGlobal('window', { matchMedia: () => motion });
    });
    afterEach(() => { vi.useRealTimers(); vi.unstubAllGlobals(); });

    it('sigue avanzando con mouse, foco y toques', () => {
        const next = vi.fn();
        createAutoplay(root, next);
        root.dispatchEvent(pointer('pointerenter', 'mouse'));
        root.dispatchEvent(new Event('focusin'));
        root.dispatchEvent(pointer('pointerdown', 'touch'));
        vi.advanceTimersByTime(9000);
        expect(next).toHaveBeenCalledTimes(2);
        expect(root.dataset.autoplayState).toBe('playing');
    });

    it('usa siete segundos para banners y rieles configurados', () => {
        root.dataset.autoplayInterval = '7000';
        const next = vi.fn();
        createAutoplay(root, next);
        vi.advanceTimersByTime(6999);
        expect(next).not.toHaveBeenCalled();
        vi.advanceTimersByTime(1);
        expect(next).toHaveBeenCalledTimes(1);
    });

    it('reinicia el intervalo desde cada selección manual sin cancelar el autoplay', () => {
        const next = vi.fn();
        const autoplay = createAutoplay(root, next);
        for (const navigation of ['flecha', 'punto', 'pestaña', 'arrastre']) {
            vi.advanceTimersByTime(3000);
            root.dispatchEvent(pointer('pointerdown', navigation === 'arrastre' ? 'touch' : 'mouse'));
            autoplay.reset();
            next.mockClear();
            vi.advanceTimersByTime(4499);
            expect(next).not.toHaveBeenCalled();
            vi.advanceTimersByTime(1);
            expect(next).toHaveBeenCalledTimes(1);
        }
    });

    it('solo el botón reanuda una pausa explícita, incluso después de navegar y ocultar la pestaña', () => {
        const next = vi.fn();
        const button = Object.assign(new EventTarget(), {
            hidden: false, disabled: false, setAttribute: vi.fn(), querySelector: () => null,
        });
        const autoplay = createAutoplay(root, next, { button: button as unknown as HTMLElement });
        vi.advanceTimersByTime(1000);
        button.dispatchEvent(new Event('click'));
        autoplay.reset();
        root.dispatchEvent(pointer('pointerleave', 'mouse'));
        doc.hidden = true;
        doc.dispatchEvent(new Event('visibilitychange'));
        doc.hidden = false;
        doc.dispatchEvent(new Event('visibilitychange'));
        vi.advanceTimersByTime(15000);
        expect(next).not.toHaveBeenCalled();
        expect(root.dataset.autoplayState).toBe('paused');
        expect(button.setAttribute).toHaveBeenCalledWith('aria-pressed', 'true');
        button.dispatchEvent(new Event('click'));
        vi.advanceTimersByTime(4500);
        expect(next).toHaveBeenCalledTimes(1);
    });

    it('detiene el autoplay con el lightbox abierto y lo reanuda al cerrar', () => {
        const next = vi.fn();
        const autoplay = createAutoplay(root, next);
        vi.advanceTimersByTime(1000);
        autoplay.hold('lightbox', true);
        vi.advanceTimersByTime(15000);
        expect(next).not.toHaveBeenCalled();
        expect(root.dataset.autoplayState).toBe('paused');
        // Las flechas y el teclado reinician el intervalo sin liberar el modal.
        autoplay.reset();
        vi.advanceTimersByTime(15000);
        expect(next).not.toHaveBeenCalled();
        autoplay.hold('lightbox', false);
        vi.advanceTimersByTime(4499);
        expect(next).not.toHaveBeenCalled();
        vi.advanceTimersByTime(1);
        expect(next).toHaveBeenCalledTimes(1);
    });

    it('cerrar el lightbox conserva la pausa elegida con el botón', () => {
        const next = vi.fn();
        const button = Object.assign(new EventTarget(), {
            hidden: false, disabled: false, setAttribute: vi.fn(), querySelector: () => null,
        });
        const autoplay = createAutoplay(root, next, { button: button as unknown as HTMLElement });
        button.dispatchEvent(new Event('click'));
        autoplay.hold('lightbox', true);
        autoplay.reset();
        autoplay.hold('lightbox', false);
        vi.advanceTimersByTime(15000);
        expect(next).not.toHaveBeenCalled();
        expect(root.dataset.autoplayState).toBe('paused');
        button.dispatchEvent(new Event('click'));
        vi.advanceTimersByTime(4500);
        expect(next).toHaveBeenCalledTimes(1);
    });

    it('comparte la pausa y la preferencia de movimiento con la secuencia del hero', () => {
        const onStateChange = vi.fn();
        root.dataset.autoplayInterval = String(ASSEMBLY_DURATION);
        const next = vi.fn();
        createAutoplay(root, next, { onStateChange });
        expect(onStateChange).toHaveBeenLastCalledWith(true, false);
        doc.hidden = true;
        doc.dispatchEvent(new Event('visibilitychange'));
        expect(onStateChange).toHaveBeenLastCalledWith(false, false);
        motion.matches = true;
        motion.dispatchEvent(new Event('change'));
        expect(onStateChange).toHaveBeenLastCalledWith(false, true);
        doc.hidden = false;
        motion.matches = false;
        motion.dispatchEvent(new Event('change'));
        vi.advanceTimersByTime(ASSEMBLY_DURATION - 1);
        expect(next).not.toHaveBeenCalled();
        vi.advanceTimersByTime(1);
        expect(next).toHaveBeenCalledTimes(1);
    });

    it('pausa la pestaña oculta sin recuperar avances acumulados al volver', () => {
        const next = vi.fn();
        createAutoplay(root, next);
        vi.advanceTimersByTime(1000);
        doc.hidden = true;
        doc.dispatchEvent(new Event('visibilitychange'));
        vi.advanceTimersByTime(20000);
        expect(next).not.toHaveBeenCalled();
        doc.hidden = false;
        doc.dispatchEvent(new Event('visibilitychange'));
        vi.advanceTimersByTime(3500);
        expect(next).toHaveBeenCalledTimes(1);
    });

    it('respeta reducir movimiento al iniciar y al cambiar la preferencia', () => {
        const next = vi.fn();
        motion.matches = true;
        createAutoplay(root, next);
        vi.advanceTimersByTime(10000);
        expect(next).not.toHaveBeenCalled();
        motion.matches = false;
        motion.dispatchEvent(new Event('change'));
        vi.advanceTimersByTime(4500);
        expect(next).toHaveBeenCalledTimes(1);
        motion.matches = true;
        motion.dispatchEvent(new Event('change'));
        vi.advanceTimersByTime(10000);
        expect(next).toHaveBeenCalledTimes(1);
    });

    it('no avanza cuando todas las tarjetas ya caben en el riel', () => {
        const next = vi.fn();
        createAutoplay(root, next, { available: () => false });
        vi.advanceTimersByTime(10000);
        expect(next).not.toHaveBeenCalled();
    });
});
