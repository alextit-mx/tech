import gsap from "gsap";
import { ScrollTrigger } from "gsap/ScrollTrigger";
import Lenis from "lenis";
import { createAutoplay } from "../carousel.js";
import { ASSEMBLY_DURATION, createHeroAssembly } from "../hero-assembly.js";
import { currentMode, onModeChange, setMode } from "../theme.js";

gsap.registerPlugin(ScrollTrigger);
const reduced = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
const mobile = window.matchMedia("(max-width: 860px)").matches;

/* Scroll suave. */
if (!reduced) {
    const lenis = new Lenis({ lerp: 0.09, prevent: () => false });
    lenis.on("scroll", ScrollTrigger.update);
    gsap.ticker.add((time) => lenis.raf(time * 1000));
    gsap.ticker.lagSmoothing(0);
}

let emblem = null;
/* Cede el primer pintado; las imágenes lentas y la actividad del navegador no retrasan el fondo. */
const loadEmblem = () => requestAnimationFrame(() => requestAnimationFrame(() => {
    const start = async () => {
        try {
            const { mountEmblem } = await import('../emblem.js');
            emblem = await mountEmblem({ canvas: document.getElementById('scene'), src: '/img/ats-emblema.png', scatterTrigger: '#que-hacemos', reduced, mobile });
            emblem?.setPalette(currentMode());
        } catch {
            document.documentElement.classList.add('no-webgl');
        }
    };
    void start();
}));
loadEmblem();

/* ---------------- Hero con modos ---------------- */
const hero = document.querySelector(".hero");
const slides = [...document.querySelectorAll(".hero-slide")];
const tabs = [...document.querySelectorAll(".hero-mode")];
let index = 0;
let assembly = null;
hero.dataset.autoplayInterval = String(ASSEMBLY_DURATION);
const autoplay = createAutoplay(hero, () => show((index + 1) % slides.length), {
    progress: () => tabs[index].querySelector('.bar'),
    button: document.querySelector('[data-hero-pause]'),
    started: false,
    onStateChange: (playing, reduced) => assembly?.sync(playing, reduced),
});

/* Solo la diapositiva visible ocupa el título principal del documento. */
function titleLevel(slide, active) {
    const heading = slide.querySelector('.hero-h');
    const tag = active ? 'H1' : 'H2';
    if (heading.tagName === tag) return;
    const replacement = document.createElement(tag);
    replacement.className = heading.className;
    replacement.append(...heading.childNodes);
    heading.replaceWith(replacement);
}

const parts = (slide) => ({
    lines: slide.querySelectorAll(".line span"),
    rest: slide.querySelectorAll(".lede, .actions"),
});

/* Si ya hay un modo guardado (o ?modo= en el enlace), el hero arranca directo en él. */
index = Math.max(0, slides.findIndex((s) => s.dataset.mode === currentMode()));
slides.forEach((slide, i) => {
    titleLevel(slide, i === index);
    slide.classList.toggle("is-active", i === index);
    if (i === index) slide.removeAttribute("aria-hidden");
    else slide.setAttribute("aria-hidden", "true");
    slide.querySelectorAll("a").forEach((a) => (i === index ? a.removeAttribute("tabindex") : (a.tabIndex = -1)));
});
tabs.forEach((tab, i) => {
    tab.setAttribute("aria-selected", String(i === index));
    tab.tabIndex = i === index ? 0 : -1;
});

/* Cada entrada arma sus cuatro piezas; el reloj incluye el resultado durante 2.5 s. */
assembly = createHeroAssembly(slides[index]);
gsap.set(parts(slides[index]).lines, { y: 0 });
gsap.set(parts(slides[index]).rest, { opacity: 1, y: 0 });
gsap.set('.hero-modes, .hero-pause', { opacity: 1 });
autoplay.start();

function show(next, { user = false } = {}) {
    const from = slides[index];
    const to = slides[next];
    assembly.destroy();
    gsap.killTweensOf([...parts(from).lines, ...parts(from).rest]);
    index = next;
    slides.forEach((slide, i) => {
        const active = i === next;
        titleLevel(slide, active);
        slide.classList.toggle('is-active', active);
        slide.toggleAttribute('aria-hidden', !active);
        slide.querySelectorAll('a').forEach(a => active ? a.removeAttribute('tabindex') : (a.tabIndex = -1));
    });
    tabs.forEach((tab, i) => {
        tab.setAttribute('aria-selected', String(i === next));
        tab.tabIndex = i === next ? 0 : -1;
    });
    setMode(to.dataset.mode, { persist: user });
    emblem?.setPalette(to.dataset.mode);
    const b = parts(to);
    gsap.fromTo(b.lines, { y: reduced ? 0 : '105%' }, { y: 0, duration: reduced ? 0 : 0.7, stagger: reduced ? 0 : 0.08, ease: 'expo.out' });
    gsap.fromTo(b.rest, { opacity: reduced ? 1 : 0, y: 0 }, { opacity: 1, duration: reduced ? 0 : 0.5 });
    assembly = createHeroAssembly(to);
    autoplay.reset();
}

tabs.forEach((tab, i) => {
    tab.addEventListener("click", () => show(i, { user: true }));
    tab.addEventListener("keydown", (event) => {
        const step = event.key === "ArrowRight" ? 1 : event.key === "ArrowLeft" ? -1 : 0;
        if (!step) return;
        event.preventDefault();
        const next = (i + step + tabs.length) % tabs.length;
        tabs[next].focus();
        show(next, { user: true });
    });
});

/* Deslizar en celular. */
let startX = null;
hero.addEventListener("pointerdown", (e) => (startX = e.pointerType === "mouse" ? null : e.clientX));
hero.addEventListener("pointercancel", () => (startX = null));
hero.addEventListener("pointerup", (e) => {
    if (startX === null) return;
    const dx = e.clientX - startX;
    startX = null;
    if (Math.abs(dx) > 50) show((index + (dx < 0 ? 1 : -1) + slides.length) % slides.length, { user: true });
});

/* El botón de modo del encabezado también mueve el hero. */
onModeChange((mode) => {
    const i = slides.findIndex((s) => s.dataset.mode === mode);
    if (i >= 0 && i !== index) show(i);
});

/* Encendido único y conteos del catálogo; el valor final siempre está en el HTML. */
const storefront = document.querySelector('.storefront');
if (storefront && !reduced && 'IntersectionObserver' in window) {
    const observer = new IntersectionObserver(entries => {
        entries.forEach(entry => {
            if (!entry.isIntersecting) return;
            observer.unobserve(entry.target);
            entry.target.classList.add('hud-online');
            entry.target.querySelectorAll('[data-count]').forEach(counter => {
                const final = Number(counter.dataset.count);
                const state = { value: 0 };
                gsap.to(state, { value: final, duration: 0.9, ease: 'power2.out', onUpdate: () => {
                    counter.textContent = Math.round(state.value).toLocaleString('es-MX');
                } });
            });
        });
    }, { threshold: 0.12 });
    storefront.querySelectorAll('.store-section, .rail-section').forEach(section => observer.observe(section));
}
if (storefront && !reduced && window.matchMedia('(hover: hover) and (pointer: fine)').matches) {
    storefront.querySelectorAll('.p-card').forEach(card => {
        card.addEventListener('pointermove', event => {
            if (event.pointerType !== 'mouse') return;
            const box = card.getBoundingClientRect();
            const x = (event.clientX - box.left) / box.width;
            const y = (event.clientY - box.top) / box.height;
            card.style.setProperty('--rx', `${(0.5 - y) * 3}deg`);
            card.style.setProperty('--ry', `${(x - 0.5) * 3}deg`);
            card.style.setProperty('--mx', `${x * 100}%`);
            card.style.setProperty('--my', `${y * 100}%`);
        });
        card.addEventListener('pointerleave', () => {
            card.style.setProperty('--rx', '0deg');
            card.style.setProperty('--ry', '0deg');
        });
    });
}
