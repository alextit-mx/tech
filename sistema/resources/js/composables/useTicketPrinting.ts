import { onBeforeUnmount, ref } from 'vue';
import { printDirect } from '@/pos/printer';
import { notify } from '@/portal/notify';
import { usePortalConnection } from './usePortalConnection';

export function useTicketPrinting() {
    const printing = ref(false);
    const { agent } = usePortalConnection();
    let frame: HTMLIFrameElement | null = null;
    let disposed = false;

    async function printTicket(url: string, escposUrl: string, drawer = false) {
        if (printing.value) return;
        printing.value = true;
        try {
            const status = await printDirect(escposUrl, drawer);
            agent.value = status;
            if (status) {
                notify.success('Ticket impreso', { sound: false });
                printing.value = false;
                return;
            }
        } catch {
            agent.value = null;
        }
        if (disposed) {
            printing.value = false;
            return;
        }
        notify.warning('No se pudo usar el agente de impresión.', {
            description: 'Se imprimirá desde el navegador.',
        });
        frame?.remove();
        const current = document.createElement('iframe');
        frame = current;
        current.title = 'Impresión de ticket';
        current.setAttribute('aria-hidden', 'true');
        current.style.cssText =
            'position:fixed;left:-10000px;top:0;width:320px;height:800px;border:0;';
        current.onload = async () => {
            try {
                const doc = current.contentDocument;
                const win = current.contentWindow;
                if (!doc || !win || !doc.querySelector('[data-ticket-width]'))
                    throw new Error('Ticket no disponible');
                await doc.fonts.ready;
                await Promise.all(
                    Array.from(doc.images, (img) => img.decode()),
                );
                if (frame !== current) return;
                win.focus();
                win.print();
            } catch {
                notify.error('No se pudo imprimir el ticket.', {
                    description: 'Revisa la conexión e intenta de nuevo.',
                });
            } finally {
                printing.value = false;
            }
        };
        current.src = url;
        document.body.appendChild(current);
    }

    onBeforeUnmount(() => {
        disposed = true;
        frame?.remove();
        frame = null;
    });
    return {
        printTicket,
        printing,
    };
}
