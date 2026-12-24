import gsap from 'gsap';

export const ASSEMBLY_DURATION = 12000;
export const ASSEMBLY_HOLD = 4000;

// Los cuatro ritmos terminan al mismo tiempo para compartir el reloj del hero.
const rhythms = {
    ats: [1.1, 1.4, 1.1, 1.4],
    rgb: [0.9, 1.2, 1.6, 1.3],
    frost: [1.5, 1.3, 1.2, 1],
    amber: [1.6, 1.2, 1.1, 1.1],
};

/** @returns {{start: number, duration: number, percent: number}[]} */
export function assemblySteps(mode) {
    let start = 0;
    const rhythm = rhythms[mode] ?? rhythms.ats;
    const scale = (ASSEMBLY_DURATION - ASSEMBLY_HOLD) / 1000 / rhythm.reduce((sum, duration) => sum + duration, 0);
    return rhythm.map((weight, index) => {
        const duration = weight * scale;
        const step = { start, duration, percent: (index + 1) * 25 };
        start += duration;
        return step;
    });
}

export function createHeroAssembly(slide) {
    const post = slide.querySelector('.assembly');
    const rows = [...post.querySelectorAll('[data-assembly-piece]')];
    const bar = post.querySelector('.bar i');
    const pct = post.querySelector('.pct');
    const final = post.querySelector('.assembly-final');
    const progress = { value: 0 };
    const timeline = gsap.timeline({ paused: true });
    const steps = assemblySteps(slide.dataset.mode);

    post.classList.remove('is-complete');
    rows.forEach(row => row.classList.remove('is-installing', 'is-ready'));
    gsap.set(rows, { opacity: 0, x: 0, y: 0 });
    gsap.set(bar, { scaleX: 0, transformOrigin: 'left' });
    pct.textContent = '0 %';

    rows.forEach((row, i) => {
        const { start, duration, percent } = steps[i];
        const scan = row.querySelector('.assembly-scan');
        const vertical = slide.dataset.mode === 'frost' || slide.dataset.mode === 'amber';
        timeline.call(() => row.classList.add('is-installing'), [], start)
            .fromTo(row, { opacity: 0, x: vertical ? 0 : -12, y: vertical ? 8 : 0 }, { opacity: 1, x: 0, y: 0, duration: 0.25 }, start)
            .fromTo(scan, { scaleX: 0, opacity: 0.8 }, { scaleX: 1, opacity: 0, duration, ease: 'power1.inOut' }, start)
            .call(() => {
                row.classList.remove('is-installing');
                row.classList.add('is-ready');
            }, [], start + duration - 0.3)
            .to(bar, { scaleX: percent / 100, duration: 0.3, ease: 'power2.out' }, start + duration - 0.3)
            .to(progress, { value: percent, duration: 0.3, onUpdate: () => { pct.textContent = `${Math.round(progress.value)} %`; } }, start + duration - 0.3);
    });
    const complete = (ASSEMBLY_DURATION - ASSEMBLY_HOLD) / 1000;
    timeline.call(() => post.classList.add('is-complete'), [], complete)
        .fromTo(final, { filter: 'brightness(2.2)' }, { filter: 'brightness(1)', duration: 0.4, immediateRender: false }, complete);

    return {
        sync(playing, reduced) {
            if (reduced) timeline.progress(1).pause();
            else if (playing) timeline.play();
            else timeline.pause();
        },
        destroy() { timeline.kill(); },
    };
}
