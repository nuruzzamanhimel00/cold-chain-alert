import { Link, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';
import {
    alerts,
    deliveries,
    home,
    logout,
    sensors,
    users,
    webhooks,
} from '@/routes';

export default function AppLayout({ children }: { children: ReactNode }) {
    const { url, props } = usePage();
    const { user } = props.auth;

    // Navigation only hides links; the API enforces the permissions.
    const links = [
        { label: 'Sensors', href: sensors.url() },
        { label: 'Alerts', href: alerts.url() },
        { label: 'Deliveries', href: deliveries.url() },
        ...(user.role === 'owner'
            ? [
                  { label: 'Webhooks', href: webhooks.url() },
                  { label: 'Users', href: users.url() },
              ]
            : []),
    ];

    return (
        <div className="min-h-screen bg-slate-50 text-slate-900">
            <header className="border-b border-slate-200 bg-white">
                <div className="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-3 px-4 py-3">
                    <div className="flex flex-wrap items-center gap-x-6 gap-y-2">
                        <Link href={home()} className="font-semibold">
                            {user.tenant.name}
                        </Link>
                        <nav className="flex flex-wrap gap-4 text-sm">
                            {links.map((link) => (
                                <Link
                                    key={link.href}
                                    href={link.href}
                                    className={cn(
                                        'font-medium text-slate-500 hover:text-slate-900',
                                        url.startsWith(link.href) &&
                                            'text-slate-900',
                                    )}
                                >
                                    {link.label}
                                </Link>
                            ))}
                        </nav>
                    </div>
                    <div className="flex items-center gap-3 text-sm">
                        <span>{user.name}</span>
                        <span className="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-600 capitalize">
                            {user.role}
                        </span>
                        <Link
                            href={logout()}
                            as="button"
                            className="cursor-pointer font-medium text-slate-600 hover:text-slate-900"
                        >
                            Log out
                        </Link>
                    </div>
                </div>
            </header>
            <main className="mx-auto max-w-6xl px-4 py-6">{children}</main>
        </div>
    );
}
