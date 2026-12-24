import { afterEach, describe, expect, it, vi } from 'vitest';
import {
    AGENT_URL,
    agentAction,
    detectAgent,
    printDirect,
    printerLabel,
} from './printer';

const status = {
    agent: 'TechComputerImpresion' as const,
    version: '1.0.0',
    printer: 'XP-80C',
    width: 80 as const,
    ready: true,
};
const json = (data: unknown, code = 200) =>
    new Response(JSON.stringify(data), { status: code });

afterEach(() => vi.useRealTimers());

describe('agente de impresión', () => {
    it('detecta la impresora y muestra su ancho', async () => {
        const fetcher = vi.fn<typeof fetch>().mockResolvedValue(json(status));
        expect(await detectAgent(fetcher)).toEqual(status);
        expect(printerLabel(status)).toBe('Impresora lista: XP-80C · 80 mm');
        expect(fetcher.mock.calls[0][0]).toBe(`${AGENT_URL}/status`);
    });

    it('permite el respaldo si está ausente o no está lista', async () => {
        const offline = vi
            .fn<typeof fetch>()
            .mockRejectedValue(new TypeError());
        expect(await printDirect('/ticket.escpos', false, offline)).toBeNull();
        expect(offline).toHaveBeenCalledTimes(1);
        const unready = vi
            .fn<typeof fetch>()
            .mockResolvedValue(json({ ...status, ready: false }));
        expect(await printDirect('/ticket.escpos', false, unready)).toBeNull();
        expect(unready).toHaveBeenCalledTimes(1);
        expect(printerLabel(null)).toBe(
            'Sin agente: se imprimirá desde el navegador',
        );
    });

    it('distingue un agente activo con impresora no lista', () => {
        expect(printerLabel({ ...status, ready: false })).toBe(
            'Agente activo, pero la impresora no está lista. Se imprimirá desde el navegador.',
        );
        expect(
            printerLabel({
                ...status,
                ready: false,
                detail: 'Sin conexión TCP',
            }),
        ).toBe(
            'Agente activo, pero la impresora no está lista: Sin conexión TCP. Se imprimirá desde el navegador.',
        );
    });

    it('muestra el aviso sin impedir la impresión directa', async () => {
        const warning = {
            ...status,
            version: '1.0.1',
            detail: 'Windows la reporta sin conexión',
        };
        expect(printerLabel(warning)).toBe(
            'Impresora lista: XP-80C · 80 mm · Aviso: Windows la reporta sin conexión',
        );
        expect(printerLabel({ ...warning, detail: '' })).toBe(
            'Impresora lista: XP-80C · 80 mm',
        );
        const fetcher = vi
            .fn<typeof fetch>()
            .mockResolvedValueOnce(json(warning))
            .mockResolvedValueOnce(json({ data: 'G0A=' }))
            .mockResolvedValueOnce(json({ ok: true }));
        expect(await printDirect('/ticket.escpos', false, fetcher)).toEqual(
            warning,
        );
        expect(fetcher.mock.calls[2][0]).toBe(`${AGENT_URL}/print`);
    });

    it('descarta respuestas de otro programa o anchos inválidos', async () => {
        for (const invalid of [
            { ...status, agent: 'Otro' },
            { ...status, width: 90 },
            { ...status, ready: 'true' },
            { ...status, detail: 123 },
        ]) {
            expect(
                await detectAgent(
                    vi.fn<typeof fetch>().mockResolvedValue(json(invalid)),
                ),
            ).toBeNull();
        }
    });

    it('interrumpe la detección con tiempo de espera corto', async () => {
        vi.useFakeTimers();
        const fetcher = vi.fn<typeof fetch>().mockImplementation(
            (_url, init) =>
                new Promise((_resolve, reject) => {
                    init?.signal?.addEventListener('abort', () =>
                        reject(
                            new DOMException('Tiempo agotado', 'AbortError'),
                        ),
                    );
                }),
        );
        const result = detectAgent(fetcher, 50);
        await vi.advanceTimersByTimeAsync(50);
        expect(await result).toBeNull();
        expect(vi.getTimerCount()).toBe(0);
    });

    it('pide el ancho del agente y el cajón solo cuando se solicita', async () => {
        for (const drawer of [false, true]) {
            const fetcher = vi
                .fn<typeof fetch>()
                .mockResolvedValueOnce(json({ ...status, width: 58 }))
                .mockResolvedValueOnce(json({ data: 'G0BUaWNrZXQ=' }))
                .mockResolvedValueOnce(json({ ok: true }));
            expect(
                await printDirect('/sale/ticket.escpos', drawer, fetcher),
            ).toMatchObject({ width: 58 });
            expect(fetcher.mock.calls[1][0]).toBe(
                `/sale/ticket.escpos?ancho=58&cajon=${drawer ? '1' : '0'}`,
            );
            expect(fetcher.mock.calls[2][0]).toBe(`${AGENT_URL}/print`);
            expect(fetcher.mock.calls[2][1]).toMatchObject({
                method: 'POST',
                credentials: 'omit',
                body: JSON.stringify({ data: 'G0BUaWNrZXQ=' }),
            });
        }
    });

    it('propaga errores del servidor y del agente para activar el respaldo', async () => {
        const denied = vi
            .fn<typeof fetch>()
            .mockResolvedValueOnce(json(status))
            .mockResolvedValueOnce(json({}, 403));
        await expect(
            printDirect('/ticket.escpos', false, denied),
        ).rejects.toThrow();
        expect(denied).toHaveBeenCalledTimes(2);
        const broken = vi
            .fn<typeof fetch>()
            .mockResolvedValueOnce(json(status))
            .mockResolvedValueOnce(json({ data: 'G0A=' }))
            .mockResolvedValueOnce(json({}, 503));
        await expect(
            printDirect('/ticket.escpos', false, broken),
        ).rejects.toThrow();
        const rejected = vi
            .fn<typeof fetch>()
            .mockResolvedValue(json({ ok: false }));
        await expect(agentAction('drawer', {}, rejected)).rejects.toThrow();
    });

    it('abre el cajón con POST al agente', async () => {
        const fetcher = vi
            .fn<typeof fetch>()
            .mockResolvedValue(json({ ok: true }));
        await agentAction('drawer', {}, fetcher);
        expect(fetcher.mock.calls[0]).toEqual([
            `${AGENT_URL}/drawer`,
            expect.objectContaining({ method: 'POST', body: '{}' }),
        ]);
    });
});
