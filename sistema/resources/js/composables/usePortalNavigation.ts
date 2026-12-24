import { usePage } from '@inertiajs/vue3';
import {
    Banknote,
    Bot,
    Boxes,
    CalendarCheck,
    ClipboardList,
    Contact,
    Cpu,
    Database,
    Factory,
    FileText,
    Megaphone,
    Globe,
    LayoutDashboard,
    Plus,
    Receipt,
    Settings,
    ShieldCheck,
    ShoppingCart,
    Tags,
    Users,
    Wrench,
} from '@lucide/vue';
import { computed } from 'vue';
import {
    assistant,
    banners,
    brands,
    builds,
    cash,
    categories,
    customers,
    dashboard,
    inquiry,
    plans,
    pos,
    products,
    quotes,
    sales,
    service,
    settings,
    users,
    warranties,
} from '@/routes/admin';
import { pending } from '@/routes/admin/specs';
import type { LucideIcon } from '@lucide/vue';

export type PortalDestination = {
    title: string;
    href: string;
    icon: LucideIcon;
    count?: number | null;
};

export type PortalGroup = {
    label: string;
    icon: LucideIcon;
    items: PortalDestination[];
};

export function usePortalNavigation() {
    const page = usePage();
    const home = {
        title: 'Inicio',
        href: dashboard.url(),
        icon: LayoutDashboard,
    };
    const owner = computed(() => page.props.auth.user.role === 'owner');
    // Accesos directos arriba (los de todos los días); lo demás va en grupos plegables.
    const shortcuts = computed<PortalDestination[]>(() => [
        home,
        ...(page.props.auth.canSell
            ? [{ title: 'Punto de venta', href: pos.url(), icon: ShoppingCart }]
            : []),
    ]);
    const groups = computed<PortalGroup[]>(() =>
        [
            {
                label: 'Ventas',
                icon: Receipt,
                items: [
                    ...(page.props.auth.canSell
                        ? [
                              {
                                  title: 'Ventas',
                                  href: sales.url(),
                                  icon: Receipt,
                              },
                              {
                                  title: 'Caja',
                                  href: cash.url(),
                                  icon: Banknote,
                              },
                          ]
                        : []),
                    {
                        title: 'Cotizaciones',
                        href: quotes.url(),
                        icon: FileText,
                    },
                    { title: 'Clientes', href: customers.url(), icon: Contact },
                ],
            },
            {
                label: 'Catálogo',
                icon: Boxes,
                items: [
                    { title: 'Productos', href: products.url(), icon: Boxes },
                    ...(page.props.pendingSpecsCount != null
                        ? [
                              {
                                  title: 'Fichas pendientes',
                                  href: pending.url(),
                                  icon: ClipboardList,
                                  count: page.props.pendingSpecsCount,
                              },
                          ]
                        : []),
                    { title: 'Equipos armados', href: builds.url(), icon: Cpu },
                    { title: 'Marcas', href: brands.url(), icon: Factory },
                    ...(owner.value
                        ? [
                              {
                                  title: 'Categorías',
                                  href: categories.url(),
                                  icon: Tags,
                              },
                          ]
                        : []),
                ],
            },
            {
                label: 'Servicio',
                icon: Wrench,
                items: [
                    {
                        title: 'Servicio técnico',
                        href: service.url(),
                        icon: Wrench,
                    },
                    {
                        title: 'Garantías',
                        href: warranties.url(),
                        icon: ShieldCheck,
                    },
                    {
                        title: 'Pólizas',
                        href: plans.url(),
                        icon: CalendarCheck,
                    },
                ],
            },
            {
                label: 'Sitio web',
                icon: Globe,
                items: [
                    {
                        title: 'Publicidad',
                        href: banners.url(),
                        icon: Megaphone,
                    },
                    ...(owner.value
                        ? [
                              {
                                  title: 'Asistente IA',
                                  href: assistant.url(),
                                  icon: Bot,
                              },
                          ]
                        : []),
                ],
            },
            {
                label: 'Administración',
                icon: Settings,
                items: [
                    ...(owner.value
                        ? [
                              {
                                  title: 'Usuarios',
                                  href: users.url(),
                                  icon: Users,
                              },
                              {
                                  title: 'Configuración',
                                  href: settings.url(),
                                  icon: Settings,
                              },
                          ]
                        : []),
                    {
                        title: 'Consulta sin internet',
                        href: inquiry.url(),
                        icon: Database,
                    },
                ],
            },
        ].filter((group) => group.items.length > 0),
    );
    const destinations = computed(() => [
        ...shortcuts.value,
        ...groups.value.flatMap((group) => group.items),
    ]);
    const actions = computed<PortalDestination[]>(() => [
        {
            title: 'Nueva cotización',
            href: quotes.url({ query: { nuevo: 1 } }),
            icon: Plus,
        },
        ...(page.props.pendingSpecsCount != null
            ? [
                  {
                      title: 'Nuevo producto',
                      href: products.url({ query: { nuevo: 1 } }),
                      icon: Plus,
                  },
              ]
            : []),
        ...(page.props.auth.canSell
            ? [
                  {
                      title: 'Abrir caja',
                      href: pos.url({ query: { caja: 'abrir' } }),
                      icon: Banknote,
                  },
              ]
            : []),
    ]);
    const active = computed(() => {
        const path = page.url.split(/[?#]/)[0];
        return destinations.value.find(
            ({ href }) =>
                href === path ||
                (href !== home.href && path?.startsWith(href + '/')),
        );
    });
    /** Grupo que contiene la página abierta (se despliega solo). */
    const activeGroup = computed(
        () =>
            groups.value.find((group) =>
                group.items.some((item) => item.href === active.value?.href),
            )?.label ?? null,
    );
    return {
        home,
        shortcuts,
        groups,
        destinations,
        actions,
        active,
        activeGroup,
    };
}
