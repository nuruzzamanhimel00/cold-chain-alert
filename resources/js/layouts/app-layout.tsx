import { usePage } from '@inertiajs/react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { Icon } from '@/components/icon';
import { MobileMenu } from '@/components/mobile-menu';
import { Sidebar } from '@/components/sidebar';

export default function AppLayout({ children }: { children: ReactNode }) {
    const { company } = usePage().props;
    const [menuOpen, setMenuOpen] = useState(false);

    return (
        <div className="min-h-screen bg-slate-50 text-slate-900">
            <aside className="fixed inset-y-0 left-0 hidden w-60 lg:block">
                <Sidebar />
            </aside>

            <header className="flex items-center gap-3 border-b border-slate-200 bg-white px-4 py-3 lg:hidden">
                <button
                    type="button"
                    aria-label="Open menu"
                    aria-expanded={menuOpen}
                    onClick={() => setMenuOpen(true)}
                    className="cursor-pointer rounded-md border border-slate-300 p-2"
                >
                    <Icon name="menu" />
                </button>
                <span className="truncate font-semibold">{company.name}</span>
            </header>

            {menuOpen && <MobileMenu onClose={() => setMenuOpen(false)} />}

            <main className="px-4 py-6 lg:ml-60 lg:px-6">
                <div className="mx-auto max-w-7xl">{children}</div>
            </main>
        </div>
    );
}
