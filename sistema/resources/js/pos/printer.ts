export const AGENT_URL = 'http://127.0.0.1:17891';

export interface AgentStatus {
    agent: 'TechComputerImpresion';
    version: string;
    printer: string;
    width: 58 | 80;
    ready: boolean;
    detail?: string;
}

async function request(
    url: string,
    options: RequestInit,
    timeout: number,
    fetcher: typeof fetch,
): Promise<Response> {
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), timeout);
    try {
        const response = await fetcher(url, {
            ...options,
            signal: controller.signal,
            cache: 'no-store',
        });
        if (!response.ok) throw new Error('No se pudo completar la impresión.');
        return response;
    } finally {
        clearTimeout(timer);
    }
}

export async function detectAgent(
    fetcher: typeof fetch = fetch,
    timeout = 900,
): Promise<AgentStatus | null> {
    try {
        const response = await request(
            `${AGENT_URL}/status`,
            { mode: 'cors', credentials: 'omit' },
            timeout,
            fetcher,
        );
        const status = (await response.json()) as AgentStatus;
        return status.agent === 'TechComputerImpresion' &&
            typeof status.version === 'string' &&
            typeof status.printer === 'string' &&
            typeof status.ready === 'boolean' &&
            (status.detail === undefined ||
                typeof status.detail === 'string') &&
            (status.width === 58 || status.width === 80)
            ? status
            : null;
    } catch {
        return null;
    }
}

export function printerLabel(status: AgentStatus | null): string {
    if (!status) return 'Sin agente: se imprimirá desde el navegador';
    if (!status.ready) {
        return `Agente activo, pero la impresora no está lista${status.detail ? `: ${status.detail}` : ''}. Se imprimirá desde el navegador.`;
    }
    return `Impresora lista: ${status.printer} · ${status.width} mm${status.detail ? ` · Aviso: ${status.detail}` : ''}`;
}

export async function agentAction(
    path: 'print' | 'drawer',
    payload: Record<string, string> = {},
    fetcher: typeof fetch = fetch,
): Promise<void> {
    const response = await request(
        `${AGENT_URL}/${path}`,
        {
            method: 'POST',
            mode: 'cors',
            credentials: 'omit',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload),
        },
        10_000,
        fetcher,
    );
    const result = (await response.json()) as { ok?: boolean };
    if (result.ok !== true) throw new Error('El agente rechazó la impresión.');
}

export async function printDirect(
    escposUrl: string,
    drawer = false,
    fetcher: typeof fetch = fetch,
): Promise<AgentStatus | null> {
    const status = await detectAgent(fetcher);
    if (!status?.ready) return null;
    const query = new URLSearchParams({
        ancho: String(status.width),
        cajon: drawer ? '1' : '0',
    });
    const response = await request(
        `${escposUrl}${escposUrl.includes('?') ? '&' : '?'}${query}`,
        { headers: { Accept: 'application/json' }, credentials: 'same-origin' },
        10_000,
        fetcher,
    );
    const payload = (await response.json()) as { data?: string };
    if (!payload.data || typeof payload.data !== 'string')
        throw new Error('El ticket no está disponible.');
    await agentAction('print', { data: payload.data }, fetcher);
    return status;
}
