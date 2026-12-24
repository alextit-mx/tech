/* Un reloj por carrusel; conserva el tiempo restante durante cada pausa. */
/**
 * @param {*} root
 * @param {() => void} advance
 * @param {{available?: () => boolean, progress?: () => Element | null, button?: HTMLElement | null, started?: boolean, onStateChange?: (playing: boolean, reduced: boolean) => void}} options
 */
export function createAutoplay(root, advance, { available = () => true, progress = () => root.querySelector('[data-carousel-progress]'), button = root.querySelector('[data-carousel-pause]'), started = true, onStateChange = () => {} } = {}) {
    const duration = Number(root.dataset.autoplayInterval) || 4500;
    const motion = window.matchMedia('(prefers-reduced-motion: reduce)');
    let remaining = duration;
    let since = 0;
    let timer = null;
    let animation = null;
    let manual = false;
    const holds = new Set();

    root.dataset.autoplayInterval = String(duration);
    const pause = () => {
        if (timer !== null) {
            clearTimeout(timer);
            timer = null;
            remaining = Math.max(0, remaining - (performance.now() - since));
        }
        animation?.pause();
    };
    const sync = () => {
        if (button) {
            button.hidden = !available();
            button.disabled = motion.matches;
            button.setAttribute('aria-pressed', String(manual));
            button.setAttribute('aria-label', manual ? 'Reproducir carrusel' : 'Pausar carrusel');
            const label = button.querySelector('span');
            if (label) label.textContent = manual ? 'Reproducir' : 'Pausar';
        }
        const playing = started && available() && !motion.matches && !document.hidden && !manual && holds.size === 0;
        root.dataset.autoplayState = playing ? 'playing' : 'paused';
        onStateChange(playing, motion.matches);
        if (!playing) return pause();
        if (timer !== null) return;
        animation?.play();
        since = performance.now();
        timer = setTimeout(() => {
            timer = null;
            advance();
            reset();
        }, remaining);
    };
    const reset = () => {
        pause();
        remaining = duration;
        animation?.cancel();
        animation = progress()?.animate([{ transform: 'scaleX(0)' }, { transform: 'scaleX(1)' }], { duration, fill: 'forwards' }) ?? null;
        animation?.pause();
        sync();
    };
    button?.addEventListener('click', () => { manual = !manual; sync(); });
    document.addEventListener('visibilitychange', sync);
    motion.addEventListener('change', reset);
    reset();
    return { reset, refresh: sync, hold: (reason, on) => { if (on) holds.add(reason); else holds.delete(reason); sync(); }, start: () => { started = true; reset(); } };
}
