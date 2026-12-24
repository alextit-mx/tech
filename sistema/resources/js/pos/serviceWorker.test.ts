import { describe, expect, it } from 'vitest';
import {
    assetsToDelete,
    cacheablePage,
    cacheableAsset,
    pageAssets,
    requestKind,
} from '../../../public/pos-sw.js';

const origin = 'https://techcomputer.test';
function request(path: string, options: RequestInit = {}, navigate = false) {
    const value = new Request(new URL(path, origin), options);
    return navigate
        ? {
              url: value.url,
              method: value.method,
              headers: value.headers,
              mode: 'navigate',
          }
        : value;
}

describe('caché del portal', () => {
    it('recupera navegaciones del portal, con o sin consulta', () => {
        for (const path of [
            '/admin/punto-de-venta',
            '/admin/punto-de-venta?quote=2',
            '/admin',
            '/admin/consulta',
            '/admin/products',
            '/admin/punto-de-venta/',
            '/admin/punto-de-venta/catalogo',
        ])
            expect(requestKind(request(path, {}, true), origin)).toBe('page');
        for (const path of ['/', '/login', '/administrator'])
            expect(requestKind(request(path, {}, true), origin)).toBeNull();
    });
    it('deja Inertia, JSON, POST y orígenes ajenos en la red', () => {
        const cases: RequestInit[] = [
            { headers: { 'X-Inertia': 'true' } },
            { headers: { Accept: 'application/json' } },
            { method: 'POST' },
        ];
        for (const options of cases)
            expect(
                requestKind(
                    request('/admin/punto-de-venta', options, true),
                    origin,
                ),
            ).toBeNull();
        expect(
            requestKind(request('/admin/punto-de-venta'), origin),
        ).toBeNull();
        expect(
            requestKind(
                request('https://otro.test/build/assets/app-12345678.js'),
                origin,
            ),
        ).toBeNull();
    });
    it('solo guarda recursos compilados con hash', () => {
        expect(
            requestKind(request('/build/assets/app-12345678.js'), origin),
        ).toBe('asset');
        for (const path of [
            '/uploads/foto.webp',
            '/build/manifest.json',
            '/build/assets/app.js',
            '/pos-sw.js',
            '/build/assets/app-12345678.js?x=1',
        ])
            expect(requestKind(request(path), origin)).toBeNull();
    });
    it('extrae dependencias de las etiquetas, sin guardar URLs en las props', () => {
        expect(
            pageAssets(
                `
            <link rel="modulepreload" href="${origin}/build/assets/shared-12345678.js">
            <link rel="stylesheet" href="/build/assets/app-12345678.css">
            <script src="/build/assets/PointOfSale-12345678.js"></script>
            <script src="/build/assets/PointOfSale-12345678.js"></script>
            <script src="https://otro.test/build/assets/app-12345678.js"></script>
            <div data-page='{"image":"/build/assets/private-12345678.js"}'></div>
            <link href="/uploads/logo.svg">
        `,
                origin,
            ),
        ).toEqual([
            `${origin}/build/assets/shared-12345678.js`,
            `${origin}/build/assets/app-12345678.css`,
            `${origin}/build/assets/PointOfSale-12345678.js`,
        ]);
    });
    it('conserva la unión de recursos de consulta y POS al podar', () => {
        expect(
            assetsToDelete(
                ['old.js', 'pos.js', 'consulta.js', 'shared.css', 'font.woff2'],
                ['pos.js', 'shared.css'],
                ['consulta.js', 'shared.css', 'font.woff2'],
            ),
        ).toEqual(['old.js']);
    });
    it('poda hashes viejos conservando dependencias compartidas', () => {
        expect(
            assetsToDelete(
                ['old.js', 'shared.js', 'new.js', 'old.css'],
                ['shared.js', 'new.js'],
            ),
        ).toEqual(['old.js', 'old.css']);
        expect(assetsToDelete(['shared.js'], ['shared.js'])).toEqual([]);
    });
    it('rechaza respuestas JSON o HTML en recursos de la compilación', () => {
        expect(
            cacheableAsset(
                new Response('export {}', {
                    headers: { 'Content-Type': 'text/javascript' },
                }),
            ),
        ).toBe(true);
        for (const type of [
            'application/json',
            'application/problem+json',
            'text/html',
        ])
            expect(
                cacheableAsset(
                    new Response('{}', { headers: { 'Content-Type': type } }),
                ),
            ).toBe(false);
    });
    it('solo acepta HTML 200 sin redirecciones', () => {
        expect(
            cacheablePage(
                new Response('<html>', {
                    headers: { 'Content-Type': 'text/html; charset=UTF-8' },
                }),
            ),
        ).toBe(true);
        for (const response of [
            new Response('{}', {
                headers: { 'Content-Type': 'application/json' },
            }),
            new Response('<html>', {
                status: 500,
                headers: { 'Content-Type': 'text/html' },
            }),
            new Response(null, {
                status: 302,
                headers: { Location: '/login' },
            }),
        ])
            expect(cacheablePage(response)).toBeFalsy();
        const redirected = new Response('<html>', {
            headers: { 'Content-Type': 'text/html' },
        });
        Object.defineProperty(redirected, 'redirected', { value: true });
        expect(cacheablePage(redirected)).toBe(false);
    });
});
