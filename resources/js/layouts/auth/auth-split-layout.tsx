import { Link, usePage } from '@inertiajs/react';
import AppLogoIcon from '@/components/app-logo-icon';
import { home } from '@/routes';
import type { AuthLayoutProps } from '@/types';

export default function AuthSplitLayout({
    children,
    title,
    description,
}: AuthLayoutProps) {
    const { name } = usePage().props;

    return (
        <div className="relative grid h-dvh flex-col items-center justify-center px-8 sm:px-0 lg:max-w-none lg:grid-cols-2 lg:px-0">
            <div className="relative hidden h-full flex-col overflow-hidden bg-[#13110e] p-10 text-white lg:flex dark:border-r">
                <div className="absolute inset-0 bg-[radial-gradient(60%_50%_at_50%_35%,rgba(201,164,58,0.22),transparent_70%)]" />
                <div className="absolute inset-0 opacity-60 [background-image:radial-gradient(rgba(201,164,58,0.14)_1px,transparent_1px)] [background-size:22px_22px]" />
                <Link
                    href={home()}
                    className="relative z-20 flex items-center gap-2 text-lg font-medium"
                >
                    <AppLogoIcon className="size-8 overflow-hidden rounded-[3px]" />
                    {name}
                </Link>
                <div className="relative z-20 m-auto flex flex-col items-center text-center">
                    <img
                        src="/images/logo.png"
                        alt="AldidsBuy logo"
                        className="h-52 w-52 drop-shadow-[0_24px_48px_rgba(0,0,0,0.45)]"
                    />
                    <p className="mt-8 text-2xl font-extrabold tracking-[0.22em] text-[#e8d5a3]">
                        ALDIDSBUY
                    </p>
                    <p className="mt-3 max-w-xs text-sm leading-relaxed text-white/60">
                        Supermarket management for multi-shop retail —
                        inventory, POS sales, customer credit and reports.
                    </p>
                    <div className="mt-6 flex flex-wrap justify-center gap-2">
                        {[
                            'Shops',
                            'Stock',
                            'POS Sales',
                            'Customer Credit',
                            'Reports',
                        ].map((label) => (
                            <span
                                key={label}
                                className="rounded-[3px] border border-[rgba(201,164,58,0.35)] bg-[rgba(201,164,58,0.08)] px-2.5 py-1 text-[11px] font-medium tracking-wide text-[#e8d5a3]"
                            >
                                {label}
                            </span>
                        ))}
                    </div>
                </div>
                <p className="relative z-20 text-xs text-white/40">
                    Inventory · Point of Sale · Customer Wallet
                </p>
            </div>
            <div className="w-full lg:p-8">
                <div className="auth-card mx-auto flex w-full flex-col justify-center space-y-6 sm:w-[380px]">
                    <Link
                        href={home()}
                        className="relative z-20 flex items-center justify-center lg:hidden"
                    >
                        <AppLogoIcon className="h-10 fill-current text-black sm:h-12" />
                    </Link>
                    <div className="flex flex-col items-start gap-2 text-left sm:items-center sm:text-center">
                        <h1 className="text-xl font-medium">{title}</h1>
                        <p className="text-sm text-balance text-muted-foreground">
                            {description}
                        </p>
                    </div>
                    {children}
                </div>
            </div>
        </div>
    );
}
