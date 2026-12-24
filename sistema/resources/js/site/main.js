import "../../css/tokens.css";
import "../../css/site.css";
import "../../css/shop.css";
import "../../css/modes.css";
import "../../css/site-design.css";
import "../../css/header.css";
import "../../css/catalog-hud.css";
import "../../css/shop-hero.css";
import "../../css/hero-assembly.css";
import "../../css/site-performance.css";
import "../../css/assistant-fab.css";
import "../../css/hud-soft.css";
import "../../css/ads.css";
import "./site.js";
import "./design.js";
import "./theme.js";
import "./cart.js";
import "./banners.js";
import "./ads.js";
import "./shop.js";
if (document.querySelector('[data-gallery]')) import('./gallery.js');

/* Asistente: el chat (JS y CSS) se descarga solo cuando alguien lo abre. data-assistant-prompt envía una pregunta. */
document.addEventListener("click", (event) => {
    const trigger = event.target.closest?.("[data-assistant-open]");
    if (!trigger || !document.querySelector(".assistant-fab")) return;
    event.preventDefault();
    hideThought();
    spinAvatar();
    import("./assistant.js").then(({ openAssistant }) => openAssistant(trigger.dataset.assistantPrompt, trigger));
});

/* Avatar del asistente: se inclina hacia el cursor, gira al hacer clic y "piensa" frases para invitar a chatear. */
const avatar = document.querySelector(".assistant-avatar");
const thought = document.querySelector("[data-assistant-thought]");
const calm = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
const THOUGHTS = ["Chatea conmigo", "¿Te ayudo a armar tu PC?", "Pregúntame precios y existencias", "Te cotizo con folio y PDF"];

function hideThought() {
    thought?.classList.remove("is-visible");
}

/* Con la última línea del pie a la vista ("Acceso del personal") el globo no sale, para no taparla. */
let footerInView = false;
const footerLegal = document.querySelector(".site-footer .legal");
if (thought && footerLegal && "IntersectionObserver" in window) {
    new IntersectionObserver(([entry]) => {
        footerInView = entry.isIntersecting;
        if (footerInView) hideThought();
    }).observe(footerLegal);
}

/** Aparece unos segundos, se oculta y vuelve con otra frase; solo mientras el chat está cerrado. */
function thinkLoop(index = 0) {
    if (!thought) return;
    const text = thought.querySelector("[data-assistant-thought-text]");
    const chatOpen = document.documentElement.classList.contains("assistant-open");
    if (!chatOpen && !footerInView) {
        text.textContent = THOUGHTS[index % THOUGHTS.length];
        thought.classList.add("is-visible");
        window.setTimeout(hideThought, 5_000);
    }
    window.setTimeout(() => thinkLoop(chatOpen ? index : index + 1), 8_000);
}

function spinAvatar() {
    if (!avatar || calm) return;
    avatar.classList.remove("is-spinning");
    void avatar.offsetWidth; // reinicia la animación si se vuelve a pulsar
    avatar.classList.add("is-spinning");
}

if (avatar) {
    avatar.addEventListener("animationend", (event) => {
        if (event.animationName === "avatar-spin") avatar.classList.remove("is-spinning");
    });
    const tilt = avatar.querySelector(".assistant-avatar-tilt");
    if (tilt && !calm && window.matchMedia("(hover: hover) and (pointer: fine)").matches) {
        let frame = 0;
        window.addEventListener(
            "pointermove",
            (event) => {
                if (frame) return;
                frame = requestAnimationFrame(() => {
                    frame = 0;
                    const box = avatar.getBoundingClientRect();
                    const dx = event.clientX - (box.left + box.width / 2);
                    const dy = event.clientY - (box.top + box.height / 2);
                    const clamp = (value, max) => Math.max(-max, Math.min(max, value));
                    tilt.style.setProperty("--ry", `${clamp(dx / 30, 22)}deg`);
                    tilt.style.setProperty("--rx", `${clamp(-dy / 40, 12)}deg`);
                });
            },
            { passive: true },
        );
    }
    // Con movimiento reducido el globo se queda fijo con la primera frase; si no, entra y sale cada 8 s.
    if (calm) thought?.classList.add("is-visible");
    else window.setTimeout(() => thinkLoop(), 1_500);
}
