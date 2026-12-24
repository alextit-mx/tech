/* Asistente con IA del sitio: se carga solo al abrirlo para no pesar en la primera carga. */
import "../../css/assistant.css";

const SUGGESTIONS = ["Quiero una PC gamer para 1080p", "PC gamer de hasta $25,000", "Busca una RTX 5060", "Cotiza una PC para Valorant y Fortnite"];
const WELCOME = "¡Hola! Soy el asistente de Tech Computer. Te ayudo a encontrar piezas, elegir una PC gamer o armar tu cotización con PDF. ¿Qué buscas?";

let panel = null;
let log;
let input;
let send;
let chips;
let trap;
let opener = null;
let busy = false;
let confirmBar;

/* Sesión: a los 5 min sin respuesta pregunta si sigue ahí (sin costo de IA) y a los 10 la cierra. */
const IDLE_ASK_MS = 5 * 60_000;
const IDLE_END_MS = 10 * 60_000;
const IDLE_ASK = "¿Sigues en línea? Si necesitas algo más, escríbeme. Si no, cerraré esta conversación en unos minutos.";
const IDLE_BYE = "Cerré la conversación por inactividad. Cuando quieras, escríbeme de nuevo y empezamos.";
let active = false;
let idleAsk = 0;
let idleEnd = 0;

function clearIdle() {
    clearTimeout(idleAsk);
    clearTimeout(idleEnd);
}

function scheduleIdle(lastAt = Date.now()) {
    clearIdle();
    if (!active) return;
    const elapsed = Math.max(0, Date.now() - lastAt);
    if (elapsed >= IDLE_END_MS) {
        endConversation(IDLE_BYE);
        return;
    }
    idleAsk = window.setTimeout(() => addMessage("assistant", IDLE_ASK).classList.add("is-system"), Math.max(0, IDLE_ASK_MS - elapsed));
    idleEnd = window.setTimeout(() => endConversation(IDLE_BYE), IDLE_END_MS - elapsed);
}

/** Termina la sesión en el servidor y deja el chat listo para una conversación nueva. */
async function endConversation(farewell) {
    clearIdle();
    active = false;
    if (confirmBar) confirmBar.hidden = true;
    try {
        await api("/asistente/reiniciar", {});
    } catch {
        /* Aunque falle, el servidor la cierra solo tras 15 min sin actividad. */
    }
    log.replaceChildren();
    if (farewell) addMessage("assistant", farewell).classList.add("is-system");
    addMessage("assistant", WELCOME);
    renderChips(true);
}

const money = (value) =>
    value === null || value === undefined ? "Precio por cotizar" : new Intl.NumberFormat("es-MX", { style: "currency", currency: "MXN" }).format(value);

function xsrf() {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
    return match ? decodeURIComponent(match[1]) : document.querySelector('meta[name="csrf-token"]')?.content ?? "";
}

async function api(url, body) {
    const response = await fetch(url, {
        method: body ? "POST" : "GET",
        headers: { Accept: "application/json", "Content-Type": "application/json", "X-XSRF-TOKEN": xsrf(), "X-Requested-With": "XMLHttpRequest" },
        credentials: "same-origin",
        body: body ? JSON.stringify(body) : undefined,
    });
    if (response.status === 429) throw new Error("Vas muy rápido. Espera un momento y vuelve a intentar.");
    if (response.status === 419) throw new Error("La página expiró. Recárgala e intenta de nuevo.");
    if (response.status >= 500) throw new Error("Tuvimos un problema al responder. Intenta de nuevo en un momento o escríbenos por WhatsApp.");
    if (!response.ok) {
        let message = "No se pudo enviar. Intenta de nuevo.";
        try {
            message = (await response.json()).message || message;
        } catch {
            /* Respuesta sin JSON. */
        }
        throw new Error(message);
    }
    return response.json();
}

/** Solo enlaces del propio sitio o de WhatsApp. */
function safeUrl(value) {
    try {
        const url = new URL(value, location.origin);
        return ["http:", "https:"].includes(url.protocol) && (url.host === location.host || url.host === "wa.me") ? url : null;
    } catch {
        return null;
    }
}

const escape = (text) => text.replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[c]);

function inline(text) {
    return escape(text)
        .replace(/\*\*(.+?)\*\*/g, "<strong>$1</strong>")
        .replace(/https?:\/\/[^\s<]+[^\s<.,;:)]/g, (raw) => {
            const url = safeUrl(raw.replace(/&amp;/g, "&"));
            if (!url) return raw;
            const label = url.host === "wa.me" ? "WhatsApp" : escape(url.pathname === "/" ? url.host : url.pathname);
            return `<a href="${escape(url.href)}"${url.host === "wa.me" ? ' target="_blank" rel="noopener"' : ""}>${label}</a>`;
        });
}

/** Texto del modelo a HTML seguro: negritas, viñetas, saltos y enlaces permitidos. */
function format(text) {
    const out = [];
    let list = null;
    for (const line of text.split(/\r?\n/)) {
        const item = line.match(/^\s*(?:[-•*]|\d+[.)])\s+(.*)$/);
        if (item) {
            list ??= [];
            list.push(`<li>${inline(item[1])}</li>`);
            continue;
        }
        if (list) {
            out.push(`<ul>${list.join("")}</ul>`);
            list = null;
        }
        if (line.trim()) out.push(`<p>${inline(line)}</p>`);
    }
    if (list) out.push(`<ul>${list.join("")}</ul>`);
    return out.join("");
}

function el(tag, className, text) {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined) node.textContent = text;
    return node;
}

function link(href, className, text, external = false) {
    const url = safeUrl(href);
    const a = el("a", className, text);
    a.href = url ? url.href : "#";
    if (external) {
        a.target = "_blank";
        a.rel = "noopener";
    }
    return a;
}

function card(item) {
    const node = el("li", `assistant-card is-${item.kind === "build" ? "build" : "product"}`);
    const visual = el("div", "assistant-card-visual");
    visual.setAttribute("aria-hidden", "true");
    if (item.image && safeUrl(item.image)) {
        const img = el("img");
        img.src = safeUrl(item.image).href;
        img.alt = "";
        img.loading = "lazy";
        img.width = 72;
        img.height = 72;
        visual.append(img);
    } else {
        visual.append(el("span", "assistant-card-symbol", item.kind === "build" ? "PC" : "ATS"));
    }
    node.append(visual);
    const body = el("div", "assistant-card-body");
    body.append(el("p", "assistant-card-kind", item.kind === "build" ? "Armado sugerido" : "Del catálogo"));
    body.append(link(item.url, "assistant-card-name", item.name));
    if (item.parts?.length) {
        const parts = el("ul", "assistant-card-parts");
        for (const part of item.parts.slice(0, 8)) {
            const row = el("li");
            const separator = part.indexOf(":");
            if (separator > 0) {
                row.append(el("span", "assistant-part-label", part.slice(0, separator)));
                row.append(el("span", "", part.slice(separator + 1).trim()));
            } else row.textContent = part;
            parts.append(row);
        }
        body.append(parts);
    }
    const meta = el("p", "assistant-card-meta");
    meta.append(el("strong", "", money(item.price)));
    if (item.availability) {
        const state = { "Entrega inmediata": "ready", "Disponible en 24 horas": "soon", "Sobre pedido": "order" }[item.availability] ?? "order";
        meta.append(el("span", `assistant-stock is-${state}`, item.availability));
    }
    body.append(meta);
    node.append(body);
    return node;
}

function quoteCard(quote) {
    const node = el("div", "assistant-quote");
    node.append(el("p", "assistant-eyebrow", "Cotización guardada"));
    node.append(el("p", "assistant-quote-folio", quote.folio));
    node.append(el("p", "assistant-quote-label", "Total estimado · MXN · IVA incluido"));
    node.append(el("p", "assistant-quote-total", quote.precios_pendientes ? `${money(quote.total)} + partidas por cotizar` : money(quote.total)));
    const actions = el("div", "assistant-quote-actions");
    actions.append(link(quote.pdf, "assistant-btn is-primary", "Descargar PDF", true));
    if (quote.pdf_anexos) actions.append(link(quote.pdf_anexos, "assistant-btn", "PDF con fichas", true));
    actions.append(link(quote.url, "assistant-btn", "Ver cotización"));
    if (quote.whatsapp) actions.append(link(quote.whatsapp, "assistant-btn", "Enviar por WhatsApp", true));
    node.append(actions);
    return node;
}

function addMessage(role, text, extra = {}) {
    const item = el("li", `assistant-msg is-${role}`);
    const bubble = el("div", "assistant-bubble");
    if (role === "assistant") bubble.innerHTML = format(text);
    else bubble.textContent = text;
    item.append(el("p", "assistant-msg-label", role === "assistant" ? "ATS / Asistente" : "Tú"), bubble);
    if (role === "assistant" && text === WELCOME) {
        item.classList.add("is-welcome");
        bubble.prepend(el("h3", "assistant-welcome-title", "Tu próxima PC empieza aquí."));
    }
    if (extra.cards?.length) {
        const list = el("ul", "assistant-cards");
        for (const item_ of extra.cards) list.append(card(item_));
        item.append(list);
    }
    if (extra.quote) item.append(quoteCard(extra.quote));
    log.append(item);
    log.scrollTop = log.scrollHeight;
    return item;
}

function setBusy(value) {
    busy = value;
    send.disabled = value;
    input.setAttribute("aria-busy", String(value));
    // El avatar "piensa": ventiladores acelerados y el de la cabecera brinca.
    document.documentElement.classList.toggle("assistant-thinking", value);
}

function renderChips(show) {
    chips.replaceChildren();
    chips.hidden = !show;
    if (!show) return;
    for (const text of SUGGESTIONS) {
        const chip = el("button", "assistant-chip", text);
        chip.type = "button";
        chip.addEventListener("click", () => submit(text));
        chips.append(chip);
    }
}

async function submit(text) {
    const message = text.trim().slice(0, 500);
    if (!message || busy) return;
    renderChips(false);
    addMessage("user", message);
    input.value = "";
    autosize();
    active = true;
    clearIdle();
    setBusy(true);
    const typing = addMessage("assistant", "");
    typing.classList.add("is-typing");
    typing.querySelector(".assistant-bubble").innerHTML = '<span class="assistant-processing"><span class="assistant-dots" aria-hidden="true"><i></i><i></i><i></i></span>Preparando tu respuesta…</span>';
    try {
        const data = await api("/asistente/mensaje", { mensaje: message, website: trap.value });
        typing.remove();
        addMessage("assistant", data.reply, { cards: data.cards, quote: data.quote });
    } catch (error) {
        typing.remove();
        addMessage("assistant", error.message || "No se pudo enviar. Intenta de nuevo.").classList.add("is-error");
    } finally {
        setBusy(false);
        scheduleIdle();
        input.focus();
    }
}

function autosize() {
    input.style.height = "auto";
    input.style.height = `${Math.min(input.scrollHeight, 120)}px`;
}

async function restore() {
    try {
        const data = await api("/asistente/historial");
        if (data.available === false) {
            addMessage("assistant", `Por ahora el asistente no está disponible. Escríbenos por WhatsApp: https://wa.me/${window.TC?.whatsapp ?? ""}`);
            return;
        }
        if (!data.messages?.length) {
            addMessage("assistant", WELCOME);
            renderChips(true);
            return;
        }
        for (const message of data.messages) addMessage(message.role, message.text, message);
        active = true;
        scheduleIdle(Date.parse(data.last_at) || Date.now());
    } catch {
        addMessage("assistant", WELCOME);
        renderChips(true);
    }
}

function build() {
    panel = el("section", "assistant");
    panel.id = "assistant";
    panel.setAttribute("role", "dialog");
    panel.setAttribute("aria-label", "Asistente de Tech Computer");
    // La portada usa Lenis (scroll suave): sin esto atrapa la rueda y mueve la página en vez de los mensajes.
    panel.setAttribute("data-lenis-prevent", "");
    for (const type of ["wheel", "touchmove"]) panel.addEventListener(type, (event) => event.stopPropagation(), { passive: true });
    panel.innerHTML = `
        <header class="assistant-head">
            <div class="assistant-brand">
                <div class="assistant-emblem is-avatar"><img src="/img/avatar/front.webp" alt="" width="44" height="44" /></div>
                <div><p class="assistant-eyebrow">Tech Computer / IA</p><h2>Asistente<span class="assistant-online"><i aria-hidden="true"></i>En línea</span></h2></div>
            </div>
            <div class="assistant-head-actions">
                <button type="button" class="assistant-icon" data-minimize title="Minimizar" aria-label="Minimizar asistente"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 12h12" /></svg></button>
                <button type="button" class="assistant-icon" data-close title="Terminar conversación" aria-label="Terminar conversación"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m6 6 12 12M6 18 18 6" /></svg></button>
            </div>
        </header>
        <div class="assistant-confirm" role="alertdialog" aria-label="Terminar conversación" hidden>
            <p>¿Terminar la conversación? Se borrará este chat.</p>
            <div><button type="button" class="assistant-btn is-primary" data-end-yes>Terminar</button><button type="button" class="assistant-btn" data-end-no>Seguir</button></div>
        </div>
        <ol class="assistant-log"></ol>
        <div class="assistant-chips" hidden></div>
        <form class="assistant-form">
            <input class="assistant-trap" type="text" name="website" tabindex="-1" autocomplete="off" aria-hidden="true" />
            <label class="assistant-input-label" for="assistant-input">Tu siguiente movimiento</label>
            <div class="assistant-compose">
                <textarea id="assistant-input" name="message" autocomplete="off" rows="1" maxlength="500" placeholder="Pregunta por una PC o pieza…"></textarea>
                <button type="submit" class="assistant-send" aria-label="Enviar"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m5 12 7-7 7 7M12 5v15" /></svg></button>
            </div>
        </form>
        <p class="assistant-note">Respuestas con IA. Precios y existencias del catálogo; un asesor confirma tu pedido.</p>`;
    document.body.append(panel);
    log = panel.querySelector(".assistant-log");
    log.setAttribute("aria-live", "polite");
    input = panel.querySelector("textarea");
    send = panel.querySelector(".assistant-send");
    chips = panel.querySelector(".assistant-chips");
    trap = panel.querySelector(".assistant-trap");

    panel.querySelector("form").addEventListener("submit", (event) => {
        event.preventDefault();
        submit(input.value);
    });
    input.addEventListener("input", autosize);
    input.addEventListener("keydown", (event) => {
        if (event.key === "Enter" && !event.shiftKey) {
            event.preventDefault();
            submit(input.value);
        }
    });
    confirmBar = panel.querySelector(".assistant-confirm");
    // Minimizar conserva la conversación; la X la termina (con confirmación si ya hubo mensajes).
    panel.querySelector("[data-minimize]").addEventListener("click", closeAssistant);
    panel.querySelector("[data-close]").addEventListener("click", () => {
        if (busy) return;
        if (!active) {
            closeAssistant();
            return;
        }
        confirmBar.hidden = false;
        confirmBar.querySelector("[data-end-yes]").focus();
    });
    confirmBar.querySelector("[data-end-no]").addEventListener("click", () => {
        confirmBar.hidden = true;
        input.focus();
    });
    confirmBar.querySelector("[data-end-yes]").addEventListener("click", async () => {
        await endConversation();
        closeAssistant();
    });
    panel.addEventListener("keydown", (event) => {
        if (event.key !== "Escape") return;
        if (!confirmBar.hidden) {
            confirmBar.hidden = true;
            input.focus();
            return;
        }
        closeAssistant();
    });
    return restore();
}

export async function openAssistant(prompt, trigger) {
    opener = trigger ?? document.activeElement;
    const first = !panel;
    if (first) await build();
    panel.classList.add("is-open");
    document.documentElement.classList.add("assistant-open");
    document.querySelectorAll("[data-assistant-open]").forEach((button) => button.setAttribute("aria-expanded", "true"));
    if (prompt) submit(prompt);
    else focusInput();
}

/** Al abrir, el campo sigue invisible unos milisegundos por su transición y el navegador ignora el foco: se reintenta. */
function focusInput(tries = 15) {
    input.focus();
    if (document.activeElement !== input && tries > 0) window.setTimeout(() => focusInput(tries - 1), 30);
}

export function closeAssistant() {
    panel?.classList.remove("is-open");
    document.documentElement.classList.remove("assistant-open");
    document.querySelectorAll("[data-assistant-open]").forEach((button) => button.setAttribute("aria-expanded", "false"));
    opener?.focus?.();
}
