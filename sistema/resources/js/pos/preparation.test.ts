import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

type PrepareEvent = {
    data: { type: string; canSell?: boolean };
    ports: { postMessage: (message: unknown) => void }[];
    waitUntil: (promise: Promise<unknown>) => void;
};
let receive: (event: PrepareEvent) => void;
let fetcher: ReturnType<typeof vi.fn<typeof fetch>>;
let assetPut: ReturnType<typeof vi.fn>;
let pagePut: ReturnType<typeof vi.fn>;
const origin = 'https://techcomputer.test';
const url = `${origin}/build/assets/app-12345678.js`;
const html = () =>
    new Response(`<html><script src="${url}"></script></html>`, {
        headers: { 'Content-Type': 'text/html' },
    });

beforeEach(async () => {
    vi.resetModules();
    const assets = new Map<string, Response>();
    const assetDelete = vi.fn(async (key: string) => assets.delete(key));
    assetPut = vi.fn(async (request: Request, response: Response) => {
        assets.set(request.url, response);
    });
    const pages = new Map<string, Response>();
    pagePut = vi.fn(async (key: string, response: Response) => {
        pages.set(key, response);
    });
    fetcher = vi.fn<typeof fetch>().mockImplementation(async (input) =>
        String(input instanceof Request ? input.url : input) === url
            ? new Response('export {}', {
                  headers: { 'Content-Type': 'text/javascript' },
              })
            : html(),
    );
    vi.stubGlobal('fetch', fetcher);
    vi.stubGlobal('caches', {
        open: vi.fn(async (name: string) =>
            name === 'pos-pages-v1'
                ? {
                      put: pagePut,
                      match: async (key: string) => pages.get(key)?.clone(),
                      delete: async (key: string) => pages.delete(key),
                  }
                : {
                      match: async (input: string | Request) =>
                          assets
                              .get(
                                  typeof input === 'string' ? input : input.url,
                              )
                              ?.clone(),
                      put: assetPut,
                      keys: async () =>
                          [...assets.keys()].map((key) => new Request(key)),
                      delete: assetDelete,
                  },
        ),
    });
    vi.stubGlobal('self', {
        location: { origin },
        skipWaiting: vi.fn(),
        clients: { claim: vi.fn().mockResolvedValue(undefined) },
        addEventListener: (type: string, listener: typeof receive) => {
            if (type === 'message') receive = listener;
        },
    });
    vi.spyOn(console, 'warn').mockImplementation(() => {});
    await import('../../../public/pos-sw.js');
});
afterEach(() => {
    vi.unstubAllGlobals();
    vi.restoreAllMocks();
});

async function prepare(canSell = true) {
    const postMessage = vi.fn();
    let finished: Promise<unknown> | undefined;
    receive({
        data: { type: 'POS_PREPARE', canSell },
        ports: [{ postMessage }],
        waitUntil: (promise) => {
            finished = promise;
        },
    });
    await finished;
    return postMessage.mock.calls[0][0] as {
        ok: boolean;
        savedAt?: string;
        reason?: string;
    };
}

describe('confirmación POS_PREPARE del worker', () => {
    it('responde con la fecha de la página después de guardar sus recursos', async () => {
        const result = await prepare();
        expect(result.ok).toBe(true);
        expect(Number.isFinite(Date.parse(result.savedAt!))).toBe(true);
        expect(assetPut).toHaveBeenCalledOnce();
        expect(pagePut).toHaveBeenCalledWith(
            `${origin}/admin/punto-de-venta`,
            expect.any(Response),
        );
        expect(
            (pagePut.mock.calls.at(-1)![1] as Response).headers.get(
                'X-POS-Saved-At',
            ),
        ).toBe(result.savedAt);
    });
    it('guarda ambas páginas y conserva la unión de recursos exclusivos y compartidos', async () => {
        const posAsset = `${origin}/build/assets/pos-12345678.js`;
        const inquiryAsset = `${origin}/build/assets/inquiry-12345678.js`;
        fetcher.mockImplementation(async (input) => {
            if (input instanceof Request)
                return new Response('export {}', {
                    headers: { 'Content-Type': 'text/javascript' },
                });
            const exclusive = String(input).endsWith('/consulta')
                ? inquiryAsset
                : posAsset;
            return new Response(
                `<script src="${url}"></script><script src="${exclusive}"></script>`,
                { headers: { 'Content-Type': 'text/html' } },
            );
        });
        expect((await prepare()).ok).toBe(true);
        expect(pagePut.mock.calls.map((call) => call[0])).toEqual([
            `${origin}/admin/punto-de-venta`,
            `${origin}/admin/consulta`,
        ]);
        const cache = await caches.open('pos-assets-v1');
        expect(await cache.match(posAsset)).toBeDefined();
        expect(await cache.match(inquiryAsset)).toBeDefined();
        expect(await cache.match(url)).toBeDefined();
        expect(await cache.keys()).toHaveLength(3);
    });
    it('prepara únicamente consulta cuando no puede vender', async () => {
        expect((await prepare(false)).ok).toBe(true);
        expect(pagePut).toHaveBeenCalledOnce();
        expect(pagePut.mock.calls[0][0]).toBe(`${origin}/admin/consulta`);
    });
    it('explica una respuesta que no sea HTML 200', async () => {
        fetcher.mockResolvedValue(
            new Response('{}', {
                headers: { 'Content-Type': 'application/json' },
            }),
        );
        expect(await prepare()).toEqual({
            ok: false,
            reason: expect.stringContaining('la respuesta no era HTML 200'),
        });
        expect(pagePut).not.toHaveBeenCalled();
    });
    it('identifica la URL del recurso que falló', async () => {
        fetcher.mockImplementation(async (input) => {
            if (input instanceof Request)
                throw new TypeError('Failed to fetch');
            return html();
        });
        expect(await prepare()).toEqual({
            ok: false,
            reason: `No se pudo guardar el recurso ${url}: TypeError: Failed to fetch`,
        });
        expect(pagePut).not.toHaveBeenCalled();
    });
    it('rechaza una respuesta HTML para un recurso JavaScript', async () => {
        fetcher.mockResolvedValue(html());
        expect(await prepare()).toEqual({
            ok: false,
            reason: expect.stringContaining(url),
        });
        expect(pagePut).not.toHaveBeenCalled();
    });
    it('comunica almacenamiento bloqueado al guardar la página', async () => {
        pagePut.mockRejectedValue(
            new DOMException('sin espacio', 'QuotaExceededError'),
        );
        expect(await prepare()).toEqual({
            ok: false,
            reason: 'almacenamiento bloqueado: QuotaExceededError: sin espacio',
        });
        expect(console.warn).toHaveBeenCalledWith(
            '[POS sin internet]',
            expect.anything(),
        );
    });
    it('no confirma una página sin recursos compilados', async () => {
        fetcher.mockResolvedValue(
            new Response('<html>', {
                headers: { 'Content-Type': 'text/html' },
            }),
        );
        expect(await prepare()).toEqual({
            ok: false,
            reason: expect.stringContaining('no hay recursos compilados'),
        });
        expect(pagePut).not.toHaveBeenCalled();
    });
});
