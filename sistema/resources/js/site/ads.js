import { createAutoplay } from "./carousel.js";

/*
 * Publicidad del sitio (se administra en el portal › Sitio web › Publicidad).
 * - Ventana al entrar: aparece después de unos segundos, se cierra sola y no se repite según su frecuencia.
 * - Franja antes del pie: si hay varias, rotan cuando está a la vista.
 * - Vistas y clics: se cuentan con sendBeacon (no frena la navegación).
 */
// Vista previa desde el portal (?ver-anuncio=ID): se muestra al momento, sin frecuencia y sin contar vistas.
const preview = new URLSearchParams(location.search).get("ver-anuncio");

const track = (id, tipo) => {
    if (!id || preview) return;
    const data = new FormData();
    data.append("tipo", tipo);
    try {
        navigator.sendBeacon?.(`/publicidad/${id}/evento`, data);
    } catch (e) {}
};

document.addEventListener("click", (event) => {
    const link = event.target.closest?.("[data-ad-click]");
    if (link) track(link.closest("[data-ad-id]")?.dataset.adId, "clic");
});

/* ---------- Video de los anuncios ----------
 * Se descarga y reproduce (en silencio y en bucle) solo si está a la vista y es la diapositiva activa; si no, se pausa.
 * Con «reducir movimiento» o ahorro de datos no se carga: queda la imagen de portada. */
const videoAllowed = () =>
    !window.matchMedia("(prefers-reduced-motion: reduce)").matches && !navigator.connection?.saveData;

/*
 * Sonido: los navegadores no dejan reproducir audio sin un clic de la persona. El video arranca en silencio y, si tiene
 * audio, aparece «Activar sonido» (al activarlo empieza desde el inicio y se silencian los demás). Con { autoSound } (la
 * ventana) se intenta con sonido si la persona ya hizo clic en la página; si el navegador no deja, sigue en silencio.
 * Mientras se escucha: deja de repetirse en bucle, la ventana no se cierra sola y el carrusel no cambia (evento ad-sound).
 */
const hasAudio = (video) =>
    video.mozHasAudio ?? (video.audioTracks ? video.audioTracks.length > 0 : (video.webkitAudioDecodedByteCount ?? 1) > 0);

export function setupAdVideo(video, { autoSound = false } = {}) {
    if (!video || video.dataset.ready) return;
    if (!videoAllowed()) {
        // Anuncio solo de video y «menos movimiento»/ahorro de datos: se muestra su primer cuadro, sin reproducir.
        if (video.classList.contains("is-solo")) {
            video.preload = "metadata";
            video.src = video.dataset.src;
        }
        return;
    }
    if (video.dataset.type && !video.canPlayType(video.dataset.type)) return; // p. ej. WebM en un Safari viejo
    video.dataset.ready = "1";
    const slide = video.closest(".banner, .ad-slide");
    const scope = video.closest(".banner, .ad-slide, .ad-pop-card") ?? video.parentElement;
    const toggle = scope.querySelector("[data-ad-video-toggle]");
    const soundButton = scope.querySelector("[data-ad-video-sound]");
    let inView = false;
    let paused = false;
    let heard = false;

    const update = () => {
        const active = !slide || slide.classList.contains("is-active");
        if (inView && active && !paused && !document.hidden) {
            if (!video.src) video.src = video.dataset.src;
            video.play().catch(() => {
                // Sin permiso para sonar: sigue en silencio.
                if (!video.muted) setSound(false);
            });
        } else {
            video.pause();
        }
    };
    const setSound = (on) => {
        if (on) {
            document.querySelectorAll("[data-ad-video]").forEach((other) => other !== video && other.dispatchEvent(new Event("ad-mute")));
            if (!heard) video.currentTime = 0;
            heard = true;
        }
        video.muted = !on;
        video.loop = !on;
        if (soundButton) {
            soundButton.setAttribute("aria-pressed", String(on));
            soundButton.classList.toggle("is-on", on);
            soundButton.querySelector("[data-ad-video-sound-label]").textContent = on ? "Silenciar" : "Activar sonido";
        }
        video.dispatchEvent(new CustomEvent("ad-sound", { bubbles: true, detail: on }));
        update();
    };

    video.addEventListener("playing", () => {
        video.classList.add("is-playing");
        if (toggle) toggle.hidden = false;
        // Arrancó con sonido (el navegador lo permitió): se avisa para que nada lo interrumpa.
        if (!video.muted) video.dispatchEvent(new CustomEvent("ad-sound", { bubbles: true, detail: true }));
        // El botón de sonido solo aparece si el video trae audio.
        if (soundButton && soundButton.hidden) setTimeout(() => (soundButton.hidden = !hasAudio(video)), 1200);
    });
    video.addEventListener("error", () => video.remove());
    video.addEventListener("ad-mute", () => !video.muted && setSound(false));
    // Con sonido no se repite: al terminar vuelve al bucle en silencio (la ventana se cierra: ver más abajo).
    video.addEventListener("ended", () => setSound(false));
    soundButton?.addEventListener("click", () => setSound(video.muted));
    toggle?.addEventListener("click", () => {
        paused = !paused;
        toggle.setAttribute("aria-label", paused ? "Reproducir video" : "Pausar video");
        toggle.querySelector("span").textContent = paused ? "▶" : "❚❚";
        update();
    });
    if (autoSound && navigator.userActivation?.hasBeenActive) {
        video.muted = false;
        video.loop = false;
        heard = true;
        soundButton?.classList.add("is-on");
        soundButton?.setAttribute("aria-pressed", "true");
        soundButton?.querySelector("[data-ad-video-sound-label]")?.replaceChildren("Silenciar");
    }
    new IntersectionObserver(([entry]) => ((inView = entry.isIntersecting), update()), { threshold: 0.25 }).observe(video);
    if (slide) new MutationObserver(update).observe(slide, { attributes: true, attributeFilter: ["class"] });
    document.addEventListener("visibilitychange", update);
}
document.querySelectorAll("[data-ad-video]").forEach(setupAdVideo);

/* ---------- Franja antes del pie de página ---------- */
const strip = document.querySelector("[data-ad-strip]");
if (strip) {
    const slides = [...strip.querySelectorAll(".ad-slide")];
    const dots = [...strip.querySelectorAll(".ad-strip-dots i")];
    const seen = new Set();
    let index = 0;
    let visible = false;

    const countView = () => {
        const id = slides[index]?.dataset.adId;
        if (visible && id && !seen.has(id)) {
            seen.add(id);
            track(id, "vista");
        }
    };
    const show = (next) => {
        index = (next + slides.length) % slides.length;
        slides.forEach((slide, i) => {
            const active = i === index;
            slide.classList.toggle("is-active", active);
            slide.toggleAttribute("aria-hidden", !active);
            slide.querySelectorAll("a").forEach((a) => (active ? a.removeAttribute("tabindex") : (a.tabIndex = -1)));
        });
        dots.forEach((dot, i) => dot.classList.toggle("is-active", i === index));
        countView();
    };
    // Solo rota cuando está a la vista y se detiene con el cursor encima.
    const autoplay = createAutoplay(strip, () => show(index + 1), {
        available: () => slides.length > 1 && visible,
        progress: () => null,
        button: null,
        started: false,
    });
    let started = false;
    new IntersectionObserver(
        ([entry]) => {
            visible = entry.isIntersecting;
            countView();
            if (visible && !started) {
                started = true;
                autoplay.start();
            } else {
                autoplay.refresh();
            }
        },
        { threshold: 0.5 },
    ).observe(strip);
    strip.addEventListener("mouseenter", () => autoplay.hold("hover", true));
    strip.addEventListener("mouseleave", () => autoplay.hold("hover", false));
    // Mientras se escucha un video, la franja no cambia de anuncio.
    strip.addEventListener("ad-sound", (event) => autoplay.hold("sound", event.detail));

    const previewIndex = slides.findIndex((slide) => slide.dataset.adId === preview);
    if (previewIndex >= 0) {
        show(previewIndex);
        autoplay.hold("preview", true);
        addEventListener("load", () => strip.scrollIntoView({ behavior: "smooth", block: "center" }), { once: true });
    }
}

/* ---------- Ventana al entrar ---------- */
const pop = document.querySelector("[data-ad-pop]");
const WINDOWS = { day: 864e5, week: 6048e5 };
const store = (frequency) => (frequency === "session" ? sessionStorage : localStorage);
const recentlyShown = (template) => {
    try {
        const { adId, frequency } = template.dataset;
        const at = Number(store(frequency).getItem(`tc-ad-${adId}`));
        if (!at) return false;
        return frequency === "session" || Date.now() - at < (WINDOWS[frequency] ?? WINDOWS.day);
    } catch (e) {
        return false;
    }
};

if (pop) {
    // Una sola ventana por página: la primera (según el orden del portal) que no se haya mostrado hace poco.
    const templates = [...document.querySelectorAll("[data-ad-template]")];
    const template = preview
        ? templates.find((t) => t.dataset.adId === preview)
        : templates.find((t) => !recentlyShown(t));
    if (template) {
        const body = pop.querySelector("[data-ad-body]");
        const timer = pop.querySelector("[data-ad-timer]");
        const { adId, frequency } = template.dataset;
        const delay = preview ? 600 : Math.max(0, Number(template.dataset.delay) || 0) * 1000;
        const duration = Math.max(0, Number(template.dataset.duration) || 0) * 1000;
        let closeTimer = null;
        let left = duration;
        let since = 0;
        // La persona activó el sonido: la ventana ya no se cierra sola (se cierra al terminar el video o con la X).
        let listening = false;
        // Ventana con video: el cierre automático espera a que el video empiece.
        let waiting = false;

        const close = () => {
            clearTimeout(closeTimer);
            pop.querySelector("[data-ad-video]")?.pause();
            pop.classList.remove("is-open");
            document.removeEventListener("keydown", onKey);
            setTimeout(() => (pop.hidden = true), 320);
        };
        const onKey = (event) => event.key === "Escape" && close();
        const run = () => {
            if (!duration || listening || waiting) return;
            since = performance.now();
            closeTimer = setTimeout(close, left);
            timer.style.animationPlayState = "running";
        };
        const hold = () => {
            if (!duration || closeTimer === null) return;
            clearTimeout(closeTimer);
            closeTimer = null;
            left = Math.max(800, left - (performance.now() - since));
            timer.style.animationPlayState = "paused";
        };

        const open = async () => {
            // Si la persona ya está escribiendo o en un diálogo (asistente), no se interrumpe.
            if (document.querySelector("dialog[open], .assistant.is-open") || document.activeElement?.matches?.("input, textarea, select")) {
                return setTimeout(open, 4000);
            }
            body.append(template.content.cloneNode(true));
            const card = pop.querySelector(".ad-pop-card");
            card.dataset.adId = adId;
            // Forma de la ventana: la elegida en el portal o, en «Automática», la del VIDEO si hay (la imagen solo es su
            // portada) y si no la de la imagen. Antes mandaba la imagen: una portada vertical con video horizontal
            // abría una ventana angosta que recortaba el video.
            const SHAPES = { horizontal: 16 / 9, vertical: 9 / 16, square: 1 };
            const img = body.querySelector("img");
            const video = body.querySelector("[data-ad-video]");
            const imageReady = img?.decode?.().catch(() => {});
            let ratio = SHAPES[template.dataset.shape];
            if (!ratio && video && (videoAllowed() || !img)) {
                // Solo se piden los datos del video (medidas), no el archivo completo.
                video.preload = "metadata";
                video.src = video.dataset.src;
                await new Promise((resolve) => {
                    if (video.readyState >= 1) return resolve();
                    video.addEventListener("loadedmetadata", resolve, { once: true });
                    video.addEventListener("error", resolve, { once: true });
                    setTimeout(resolve, 5000);
                });
                if (video.videoWidth) ratio = video.videoWidth / video.videoHeight;
            }
            await imageReady; // sin tarjeta vacía: la portada ya está lista al abrir
            if (!ratio && img?.naturalWidth) ratio = img.naturalWidth / img.naturalHeight;
            ratio ||= 1;
            if (ratio >= 1.4) card.classList.add("is-wide");
            // Vertical (p. ej. video 9:16): la ventana se angosta a la proporción para no dejar franjas.
            if (ratio < 0.9) card.classList.add("is-tall");
            card.style.setProperty("--ratio", String(ratio));
            card.addEventListener("ad-sound", (event) => {
                if (!event.detail || listening) return;
                listening = true;
                clearTimeout(closeTimer);
                closeTimer = null;
                timer.hidden = true;
            });
            // Escuchado completo con sonido: se cierra al terminar.
            video?.addEventListener("ended", close);
            setupAdVideo(video, { autoSound: true });
            if (!duration) timer.hidden = true;
            pop.hidden = false;
            requestAnimationFrame(() => pop.classList.add("is-open"));
            document.addEventListener("keydown", onKey);
            try {
                if (!preview) store(frequency).setItem(`tc-ad-${adId}`, String(Date.now()));
            } catch (e) {}
            track(adId, "vista");
            if (video && duration) {
                // Con video, el cierre automático cuenta desde que empieza a verse y dura al menos el video completo
                // (antes podía cerrarse mientras el video aún cargaba).
                waiting = true;
                let started = false;
                const begin = () => {
                    if (started) return;
                    started = true;
                    waiting = false;
                    if (Number.isFinite(video.duration) && video.duration > 0) {
                        left = Math.max(duration, Math.round(video.duration * 1000) + 300);
                    }
                    timer.style.animationDuration = `${left}ms`;
                    run();
                };
                video.addEventListener("playing", begin, { once: true });
                setTimeout(begin, 8000); // si el video no arranca (red lenta, sin permiso), igual se cierra
            } else {
                if (duration) timer.style.animationDuration = `${duration}ms`;
                run();
            }
        };

        pop.querySelector("[data-ad-close]").addEventListener("click", close);
        pop.addEventListener("click", (event) => event.target === pop && close());
        const card = pop.querySelector(".ad-pop-card");
        ["mouseenter", "focusin"].forEach((name) => card.addEventListener(name, hold));
        ["mouseleave", "focusout"].forEach((name) => card.addEventListener(name, () => closeTimer === null && run()));
        setTimeout(open, delay);
    }
}
