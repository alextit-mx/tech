const hero = document.querySelector('[data-gamer-hero]');

if (hero) {
    const button = hero.querySelector('[data-gamer-motion]');
    const label = button.querySelector('span');
    const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)');
    let visible = false;
    let motionReady = false;
    let userPaused = false;

    function syncMotion() {
        const running = motionReady && visible && !document.hidden && !reducedMotion.matches && !userPaused;
        hero.dataset.motion = running ? 'running' : 'paused';
        button.hidden = reducedMotion.matches;
        button.setAttribute('aria-pressed', String(userPaused));
        label.textContent = userPaused ? 'Reanudar animación' : 'Pausar animación';
        // El reloj RGB heredado también se suspende cuando la escena descansa.
        document.documentElement.classList.toggle('gamer-motion-paused', !running);
    }

    button.addEventListener('click', () => {
        userPaused = !userPaused;
        syncMotion();
    });
    document.addEventListener('visibilitychange', syncMotion);
    reducedMotion.addEventListener('change', syncMotion);
    const observer = new IntersectionObserver(([entry]) => {
        visible = entry.isIntersecting;
        syncMotion();
    });
    const image = hero.querySelector('.gamer-hero-picture img');
    const beginMotion = () => requestAnimationFrame(() => requestAnimationFrame(() => {
        const fonts = document.createElement('link');
        fonts.rel = 'stylesheet';
        fonts.href = hero.dataset.fontsUrl;
        document.head.append(fonts);
        motionReady = true;
        hero.dataset.motionReady = 'true';
        syncMotion();
    }));
    // Primero se pinta la imagen; después se crean las capas de animación.
    image.decode().then(beginMotion, beginMotion);
    observer.observe(hero);
    syncMotion();
}
