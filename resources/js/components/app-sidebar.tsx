import { Link, router, usePage } from '@inertiajs/react';
import {
    AuditLogIcon,
    BarcodeIcon,
    CashIcon,
    ChartIcon,
    CurrenciesIcon,
    CustomersIcon,
    DashboardIcon,
    InventoryIcon,
    MessagesIcon,
    POSIcon,
    PayablesIcon,
    ProductsIcon,
    QueuesIcon,
    SalesIcon,
    SettingsIcon,
    SuppliersIcon,
    type IconComponent,
} from '@/components/domain-icons';
import AppLogo from '@/components/app-logo';
import { NavFooter } from '@/components/nav-footer';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import type { NavItem } from '@/types';
import { Check, ChevronsUpDown } from 'lucide-react';

type NavDef = {
    title: string;
    href: string;
    icon: IconComponent;
    permission?: string;
};

type NavGroup = { label: string; items: NavDef[] };

/** Supermarket navigation grouped by area, filtered per shop role. */
const NAV_GROUPS: NavGroup[] = [
    {
        label: 'Overview',
        items: [{ title: 'Dashboard', href: '/', icon: DashboardIcon }],
    },
    {
        label: 'Selling',
        items: [
            {
                title: 'Point of Sale',
                href: '/pos',
                icon: POSIcon,
                permission: 'sales.create',
            },
            {
                title: 'Sales',
                href: '/sales',
                icon: SalesIcon,
                permission: 'sales.view',
            },
            {
                title: 'Shifts',
                href: '/shifts',
                icon: CashIcon,
                permission: 'shifts.manage',
            },
        ],
    },
    {
        label: 'Catalog',
        items: [
            {
                title: 'Products',
                href: '/products',
                icon: ProductsIcon,
                permission: 'products.view',
            },
            {
                title: 'Catalog',
                href: '/catalog',
                icon: ProductsIcon,
                permission: 'catalog.manage',
            },
            {
                title: 'Barcode Labels',
                href: '/labels',
                icon: BarcodeIcon,
                permission: 'labels.print',
            },
        ],
    },
    {
        label: 'Inventory',
        items: [
            {
                title: 'Inventory',
                href: '/inventory',
                icon: InventoryIcon,
                permission: 'inventory.manage',
            },
            {
                title: 'Purchases',
                href: '/inventory/purchases',
                icon: InventoryIcon,
                permission: 'purchases.manage',
            },
            {
                title: 'Stock Transfers',
                href: '/inventory/transfers',
                icon: InventoryIcon,
                permission: 'stock.transfer',
            },
            {
                title: 'Stock Takes',
                href: '/inventory/stock-takes',
                icon: InventoryIcon,
                permission: 'stock.take',
            },
        ],
    },
    {
        label: 'Suppliers',
        items: [
            {
                title: 'Suppliers',
                href: '/suppliers',
                icon: SuppliersIcon,
                permission: 'suppliers.manage',
            },
            {
                title: 'Payables',
                href: '/payables',
                icon: PayablesIcon,
                permission: 'payables.manage',
            },
        ],
    },
    {
        label: 'Customers',
        items: [
            {
                title: 'Customers',
                href: '/customers',
                icon: CustomersIcon,
                permission: 'customers.view',
            },
            {
                title: 'Debtors',
                href: '/customers/debtors',
                icon: CustomersIcon,
                permission: 'customers.view',
            },
        ],
    },
    {
        label: 'Admin',
        items: [
            {
                title: 'Messages',
                href: '/messages',
                icon: MessagesIcon,
                permission: 'messages.send',
            },
            {
                title: 'Queues',
                href: '/queues',
                icon: QueuesIcon,
                permission: 'shop.settings',
            },
            {
                title: 'Currencies',
                href: '/currencies',
                icon: CurrenciesIcon,
                permission: 'currencies.manage',
            },
            {
                title: 'Shop Settings',
                href: '/shops/settings',
                icon: SettingsIcon,
                permission: 'shop.settings',
            },
        ],
    },
];

function ShopSwitcher() {
    const { shops, currentShop, currentRole } = usePage().props;
    if (!currentShop) {
        return null;
    }

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <button
                    type="button"
                    className="flex w-full items-center justify-between gap-2 rounded-lg border border-sidebar-border bg-sidebar-accent px-3 py-2 text-left text-sm font-medium"
                >
                    <span className="min-w-0">
                        <span className="block truncate">
                            {currentShop.name}
                        </span>
                        {currentRole && (
                            <span className="block text-xs font-normal text-sidebar-foreground/60 capitalize">
                                {currentRole.replace('_', ' ')}
                            </span>
                        )}
                    </span>
                    <ChevronsUpDown className="h-4 w-4 shrink-0 opacity-60" />
                </button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="start" className="w-56">
                {shops.map((shop) => (
                    <DropdownMenuItem
                        key={shop.id}
                        onClick={() =>
                            router.post('/shops/switch', { team_id: shop.id })
                        }
                        className="cursor-pointer"
                    >
                        <span className="flex-1">{shop.name}</span>
                        <span className="text-xs text-muted-foreground capitalize">
                            {shop.role?.replace('_', ' ')}
                        </span>
                        {shop.id === currentShop.id && (
                            <Check className="h-4 w-4" />
                        )}
                    </DropdownMenuItem>
                ))}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

export function AppSidebar() {
    const { permissions } = usePage().props;
    const allowed = (permission?: string) =>
        !permission ||
        permissions.includes('*') ||
        permissions.includes(permission);

    const toNavItems = (items: NavDef[]): NavItem[] =>
        items
            .filter((item) => allowed(item.permission))
            .map((item) => ({
                title: item.title,
                href: item.href === '/' ? dashboard() : item.href,
                icon: item.icon,
            }));

    const footerNavItems: NavItem[] = allowed('reports.view')
        ? [
              { title: 'Reports', href: '/reports', icon: ChartIcon },
              { title: 'Audit Log', href: '/audit', icon: AuditLogIcon },
          ]
        : [];

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={dashboard()} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
                <div className="px-2 pb-1">
                    <ShopSwitcher />
                </div>
            </SidebarHeader>

            <SidebarContent>
                {NAV_GROUPS.map((group) => {
                    const items = toNavItems(group.items);
                    return items.length > 0 ? (
                        <NavMain
                            key={group.label}
                            label={group.label}
                            items={items}
                        />
                    ) : null;
                })}
            </SidebarContent>

            <SidebarFooter>
                <NavFooter items={footerNavItems} className="mt-auto" />
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
