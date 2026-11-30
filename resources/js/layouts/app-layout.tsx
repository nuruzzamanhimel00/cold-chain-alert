import { Link, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { logout } from '@/routes';

export default function AppLayout({ children }: { children: ReactNode }) {
    const { auth } = usePage().props;

    return (
        <div className="min-h-screen bg-slate-50 text-slate-900">
            <header className="border-b border-slate-200 bg-white">
                <div className="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-3 px-4 py-3">
                    <p className="font-semibold">{auth.user.tenant.name}</p>
                    <div className="flex items-center gap-3 text-sm">
                        <span>{auth.user.name}</span>
                        <span className="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-600 capitalize">
                            {auth.user.role}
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
