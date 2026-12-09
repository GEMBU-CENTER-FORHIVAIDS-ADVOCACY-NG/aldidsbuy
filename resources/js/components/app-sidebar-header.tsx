import { usePage } from '@inertiajs/react';
import { Breadcrumbs } from '@/components/breadcrumbs';
import { SidebarTrigger } from '@/components/ui/sidebar';
import type { BreadcrumbItem as BreadcrumbItemType } from '@/types';

const SECTION_TITLES: Record<string, string> = {
    dashboard: 'Dashboard',
    pos: 'Point of Sale',
    products: 'Products',
    catalog: 'Catalog',
    inventory: 'Inventory',
    customers: 'Customers',
    sales: 'Sales',
    reports: 'Reports',
    shops: 'Shop settings',
    settings: 'Settings',
    payables: 'Payables',
    shifts: 'Shifts',
    labels: 'Barcode Labels',
    messages: 'Messages',
    currencies: 'Currencies',
    audit: 'Audit Log',
    suppliers: 'Suppliers',
    invitations: 'Invitation',
};

export function AppSidebarHeader({
    breadcrumbs = [],
}: {
    breadcrumbs?: BreadcrumbItemType[];
}) {
    const page = usePage();
    const section = String(page.component).split('/')[0];
    const fallback: BreadcrumbItemType[] =
        breadcrumbs.length > 0
            ? breadcrumbs
            : [
                  {
                      title: SECTION_TITLES[section] ?? 'Dashboard',
                      href: page.url,
                  },
              ];

    return (
        <header className="theme-topbar flex h-14 shrink-0 items-center gap-2 px-6 transition-[width,height] ease-linear group-has-data-[collapsible=icon]/sidebar-wrapper:h-12 md:px-4">
            <div className="flex items-center gap-2">
                <SidebarTrigger className="-ml-1" />
                <Breadcrumbs breadcrumbs={fallback} />
            </div>
        </header>
    );
}
