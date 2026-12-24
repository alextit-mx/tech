const PAGE = '/admin/punto-de-venta';
const INQUIRY = '/admin/consulta';
const SHELLS = [PAGE, INQUIRY];
const PAGES = 'pos-pages-v1';
const ASSETS = 'pos-assets-v1';

export function requestKind(request, origin) {
    const url = new URL(request.url);
    if (
        request.method !== 'GET' ||
        url.origin !== origin ||
        request.headers.has('X-Inertia') ||
        request.headers.get('Accept')?.includes('json')
    )
        return null;
    if (
        request.mode === 'navigate' &&
        (url.pathname === '/admin' || url.pathname.startsWith('/admin/'))
    )
        return 'page';
    return isAsset(url, origin) ? 'asset' : null;
}

function isAsset(url, origin) {
    return (
        url.origin === origin &&
        !url.search &&
        /^\/build\/assets\/[^/]+-[\w-]{8,}\.[\w.]+$/.test(url.pathname)
    );
}

export function pageAssets(html, origin) {
    const assets = new Set();
    // @vite incluye las dependencias estáticas transitivas como modulepreload.
    for (const tag of html.matchAll(/<(?:script|link)\b[^>]*>/gi)) {
        for (const attr of tag[0].matchAll(
            /\b(?:src|href)=["']([^"']+)["']/gi,
        )) {
            const url = new URL(attr[1].replaceAll('&amp;', '&'), origin);
            if (isAsset(url, origin)) assets.add(url.href);
        }
    }
    return [...assets];
}

export function assetsToDelete(cached, ...usedByPage) {
    const keep = new Set(usedByPage.flat());
    return cached.filter((url) => !keep.has(url));
}

export function cacheableAsset(response) {
    const type = response.headers.get('Content-Type') ?? '';
    return (
        response.status === 200 &&
        !response.redirected &&
        !/json|html/i.test(type)
    );
}

export function cacheablePage(response) {
    return (
        response.status === 200 &&
        !response.redirected &&
        response.headers.get('Content-Type')?.includes('text/html')
    );
}

if (typeof self !== 'undefined' && 'skipWaiting' in self) {
    let enabled = true;
    let saving = Promise.resolve();
    const origin = self.location.origin;

    async function asset(request) {
        let cache;
        try {
            cache = await caches.open(ASSETS);
            const saved = await cache.match(request);
            if (saved) return saved;
        } catch {
            /* El almacenamiento no debe impedir cargar desde la red. */
        }
        const response = await fetch(request);
        if (enabled && cache && cacheableAsset(response)) {
            try {
                await cache.put(request, response.clone());
            } catch {
                /* Conserva la respuesta aunque no haya espacio para guardarla. */
            }
        }
        return response;
    }

    async function savePage(response, path) {
        const key = new URL(path, origin).href;
        if (!enabled)
            throw new Error('La preparación se canceló al cerrar sesión');
        if (!cacheablePage(response))
            throw new Error(
                `No se pudo guardar ${key}: la respuesta no era HTML 200 sin redirecciones (HTTP ${response.status})`,
            );
        const html = await response.clone().text();
        const used = new Set(pageAssets(html, origin));
        if (!used.size)
            throw new Error(
                `No se pudo guardar ${key}: no hay recursos compilados`,
            );
        const cache = await caches.open(ASSETS);
        // Las fuentes locales de @fonts también pueden estar referidas desde CSS.
        for (const url of used) {
            let resource;
            try {
                resource = await asset(new Request(url));
            } catch (error) {
                throw new Error(
                    `No se pudo guardar el recurso ${url}: ${error.name}: ${error.message}`,
                );
            }
            if (!cacheableAsset(resource) || !(await cache.match(url)))
                throw new Error(
                    `No se pudo guardar el recurso ${url}: respuesta inválida o almacenamiento bloqueado`,
                );
            if (new URL(url).pathname.endsWith('.css')) {
                const css = await resource.text();
                for (const match of css.matchAll(
                    /url\(["']?([^"'()\s]+)["']?\)/g,
                )) {
                    const dependency = new URL(match[1], url);
                    if (isAsset(dependency, origin)) used.add(dependency.href);
                }
            }
        }
        if (!enabled)
            throw new Error('La preparación se canceló al cerrar sesión');
        const pages = await caches.open(PAGES);
        const savedAt = new Date().toISOString();
        const headers = new Headers(response.headers);
        headers.set('X-POS-Saved-At', savedAt);
        headers.set('X-POS-Assets', JSON.stringify([...used]));
        await pages.put(key, new Response(await response.text(), { headers }));
        const union = new Set(used);
        for (const other of SHELLS.filter((shell) => shell !== path)) {
            const saved = await pages.match(new URL(other, origin).href);
            if (saved) {
                const resources = saved.headers.get('X-POS-Assets');
                for (const url of resources
                    ? JSON.parse(resources)
                    : pageAssets(await saved.text(), origin))
                    union.add(url);
            }
        }
        const obsolete = assetsToDelete(
            (await cache.keys()).map((request) => request.url),
            [...union],
        );
        await Promise.all(obsolete.map((url) => cache.delete(url)));
        return savedAt;
    }

    function queueSave(response, path) {
        saving = saving.catch(() => {}).then(() => savePage(response, path));
        return saving;
    }

    async function fallback(path) {
        const key = new URL(path === PAGE ? PAGE : INQUIRY, origin).href;
        let saved;
        try {
            saved = await (await caches.open(PAGES)).match(key);
        } catch {
            /* Sin acceso a Cache API se muestra la página mínima. */
        }
        const html = saved
            ? (await saved.text()).replace(
                  /<head>/i,
                  '<head><meta name="pos-offline" content="true">',
              )
            : '<!doctype html><html lang="es-MX"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Punto de venta sin conexión</title><p>Abre el punto de venta una vez con internet para poder usarlo sin conexión</p></html>';
        const output =
            path === PAGE
                ? html
                : html
                      .replace(
                          'Abre el punto de venta una vez con internet para poder usarlo sin conexión',
                          'Abre el portal una vez con internet en esta computadora para poder consultar sin conexión',
                      )
                      .replace(
                          '<title>Punto de venta sin conexión</title>',
                          '<title>Consulta sin internet</title>',
                      );
        return new Response(output, {
            headers: {
                'Content-Type': 'text/html; charset=utf-8',
                'Cache-Control': 'no-store',
            },
        });
    }

    async function page(request, event) {
        const controller = new AbortController();
        const url = new URL(request.url);
        const timeout = SHELLS.includes(url.pathname)
            ? setTimeout(() => controller.abort(), 4000)
            : undefined;
        try {
            const response = await fetch(request, {
                signal: controller.signal,
                cache: 'no-store',
            });
            if (
                SHELLS.includes(url.pathname) &&
                !url.search &&
                cacheablePage(response)
            )
                event.waitUntil(
                    queueSave(response.clone(), url.pathname).catch(() => {}),
                );
            return response;
        } catch {
            return fallback(url.pathname);
        } finally {
            clearTimeout(timeout);
        }
    }

    self.addEventListener('install', (event) => {
        event.waitUntil(self.skipWaiting());
    });
    self.addEventListener('activate', (event) => {
        event.waitUntil(
            (async () => {
                const keys = await caches.keys();
                await Promise.all(
                    keys
                        .filter(
                            (name) =>
                                /^(pos-pages-|pos-assets-)/.test(name) &&
                                ![PAGES, ASSETS].includes(name),
                        )
                        .map((name) => caches.delete(name)),
                );
                await self.clients.claim();
            })(),
        );
    });
    self.addEventListener('fetch', (event) => {
        const kind = requestKind(event.request, origin);
        if (kind === 'page') event.respondWith(page(event.request, event));
        if (kind === 'asset') event.respondWith(asset(event.request));
    });
    self.addEventListener('message', (event) => {
        if (event.data?.type === 'POS_LOGOUT') {
            enabled = false;
            event.waitUntil(
                saving
                    .catch(() => {})
                    .then(() => event.ports[0]?.postMessage('ok')),
            );
        }
        if (event.data?.type === 'POS_PREPARE') {
            enabled = true;
            event.waitUntil(
                (async () => {
                    // También prepara la primera visita y la entrada mediante Inertia.
                    const paths =
                        event.data.canSell === false ? [INQUIRY] : SHELLS;
                    if (event.data.canSell === false)
                        await (
                            await caches.open(PAGES)
                        ).delete(new URL(PAGE, origin).href);
                    let savedAt;
                    for (const path of paths) {
                        const key = new URL(path, origin).href;
                        let response;
                        try {
                            response = await fetch(key, {
                                headers: { Accept: 'text/html' },
                                credentials: 'same-origin',
                                cache: 'no-store',
                                signal: AbortSignal.timeout(4000),
                            });
                        } catch (error) {
                            throw new Error(
                                `No se pudo guardar ${key}: ${error.name}: ${error.message}`,
                            );
                        }
                        savedAt = await queueSave(response, path);
                    }
                    // La primera navegación puede terminar después de la activación desde /admin.
                    await self.clients.claim();
                    event.ports[0]?.postMessage({ ok: true, savedAt });
                })().catch((error) => {
                    console.warn('[POS sin internet]', error);
                    const reason = [
                        'SecurityError',
                        'QuotaExceededError',
                        'InvalidStateError',
                    ].includes(error.name)
                        ? `almacenamiento bloqueado: ${error.name}: ${error.message}`
                        : error.message;
                    event.ports[0]?.postMessage({ ok: false, reason });
                }),
            );
        }
    });
}
