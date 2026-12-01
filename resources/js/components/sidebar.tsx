import { Link, usePage } from '@inertiajs/react';
import { Icon } from '@/components/icon';
import type { IconName } from '@/components/icon';
import { cn } from '@/lib/utils';
import {
    alerts,
    deliveries,
    home,
    logout,
    sensors,
    settings,
    users,
    webhooks,
} from '@/routes';

type NavLink = { label: string; icon: IconName; href: string };

type SidebarProps = {
    /** Called when a link is followed, so a drawer can close. */
    onNavigate?: () => void;
};

/** The company, the main navigation and the signed in user. */
export function Sidebar({ onNavigate }: SidebarProps) {
    const { url, props } = usePage();
    const { user } = props.auth;
    const { company } = props;

    // Navigation only hides links; the API enforces the permissions.
    const links: NavLink[] = [
        { label: 'Sensors', icon: 'sensors', href: sensors.url() },
        { label: 'Alerts', icon: 'alerts', href: alerts.url() },
        {
            label: 'Webhook deliveries',
            icon: 'deliveries',
            href: deliveries.url(),
        },
        ...(user.role === 'owner'
            ? [
                  {
                      label: 'Webhook endpoints',
                      icon: 'endpoints' as const,
                      href: webhooks.url(),
                  },
                  {
                      label: 'Users',
                      icon: 'users' as const,
                      href: users.url(),
                  },
                  {
                      label: 'Settings',
                      icon: 'settings' as const,
                      href: settings.url(),
                  },
              ]
            : []),
    ];

    return (
        <div className="flex h-full w-full flex-col bg-slate-900 text-slate-300">
            <Link
                href={home()}
                onClick={onNavigate}
                className="flex items-center gap-3 border-b border-white/10 px-5 py-4"
            >
                <span className="rounded-lg bg-sky-500 p-2 text-white">
                    <Icon name="snowflake" />
                </span>
                <span className="min-w-0">
                    <span className="block truncate font-semibold text-white">
                        {company.name}
                    </span>
                    <span className="block text-xs text-slate-400">
                        Cold-Chain Alerts
                    </span>
                </span>
            </Link>

            <nav aria-label="Main" className="flex-1 overflow-y-auto p-3">
                <ul className="space-y-1">
                    {links.map((link) => {
                        const active = url.startsWith(link.href);

                        return (
                            <li key={link.href}>
                                <Link
                                    href={link.href}
                                    onClick={onNavigate}
                                    aria-current={active ? 'page' : undefined}
                                    className={cn(
                                        'flex items-center gap-3 rounded-md px-3 py-2 text-sm font-medium hover:bg-white/5 hover:text-white',
                                        active &&
                                            'bg-sky-500/15 text-white hover:bg-sky-500/15',
                                    )}
                                >
                                    <Icon
                                        name={link.icon}
                                        className={cn(active && 'text-sky-400')}
                                    />
                                    {link.label}
                                </Link>
                            </li>
                        );
                    })}
                </ul>
            </nav>

            <div className="border-t border-white/10 p-4">
                <p className="truncate text-sm font-medium text-white">
                    {user.name}
                </p>
                <p className="truncate text-xs text-slate-400">{user.email}</p>
                <span className="mt-2 inline-block rounded-full bg-white/10 px-2 py-0.5 text-xs font-medium capitalize">
                    {user.role}
                </span>
                <Link
                    href={logout()}
                    as="button"
                    className="mt-3 flex w-full cursor-pointer items-center justify-center gap-2 rounded-md border border-white/15 px-3 py-2 text-sm font-medium hover:bg-white/5 hover:text-white"
                >
                    <Icon name="logout" className="size-4" />
                    Log out
                </Link>
            </div>
        </div>
    );
}
