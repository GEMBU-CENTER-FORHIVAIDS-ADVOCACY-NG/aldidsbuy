import { usePage } from '@inertiajs/react';
import { useEffect, useRef } from 'react';
import { toast } from 'sonner';
import AppLayoutTemplate from '@/layouts/app/app-sidebar-layout';
import type { BreadcrumbItem } from '@/types';

/**
 * Page container system for domain pages:
 * - standard pages: centered max-width column with comfortable padding
 *   (prevents content stretching edge-to-edge on wide screens)
 * - POS: fluid width (till operators need every pixel)
 * - settings/*: the kit SettingsLayout provides its own padding,
 *   so we only cap the width here
 */
export default function AppLayout({
    breadcrumbs = [],
    children,
}: {
    breadcrumbs?: BreadcrumbItem[];
    children: React.ReactNode;
}) {
    const page = usePage();
    const component = page.component as string;
    const flash = page.props.flash as
        { success?: string | null; error?: string | null } | undefined;
    const shownFlash = useRef<string | null>(null);

    useEffect(() => {
        const message = flash?.error || flash?.success;
        if (message && shownFlash.current !== message) {
            shownFlash.current = message;
            if (flash?.error) {
                toast.error(flash.error);
            } else {
                toast.success(flash?.success);
            }
        }
    }, [flash]);

    const containerClass =
        component === 'pos/index'
            ? 'mx-auto w-full max-w-[1600px] px-3 py-4 sm:px-5'
            : component.startsWith('settings/')
              ? 'mx-auto w-full max-w-[1400px]'
              : 'mx-auto w-full max-w-[1400px] px-4 py-6 sm:px-6';

    return (
        <AppLayoutTemplate breadcrumbs={breadcrumbs}>
            <div className={containerClass}>{children}</div>
        </AppLayoutTemplate>
    );
}
