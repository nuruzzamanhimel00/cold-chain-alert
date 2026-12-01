import { Head, Link, usePage } from '@inertiajs/react';
import { AlertEmailSettingsForm } from '@/components/alert-email-settings-form';
import { ContactSettingsForm } from '@/components/contact-settings-form';
import { GeneralSettingsForm } from '@/components/general-settings-form';
import { MailSettingsForm } from '@/components/mail-settings-form';
import { cn } from '@/lib/utils';
import { settings } from '@/routes';

const tabs = [
    { id: 'general', label: 'General', Section: GeneralSettingsForm },
    { id: 'contact', label: 'Contact', Section: ContactSettingsForm },
    { id: 'mail', label: 'Mail', Section: MailSettingsForm },
    {
        id: 'alert-emails',
        label: 'Alert emails',
        Section: AlertEmailSettingsForm,
    },
];

export default function SettingsIndex() {
    // The open tab is part of the address, so reloading keeps it.
    const { url } = usePage();
    const requested = new URLSearchParams(url.split('?')[1]).get('tab');
    const active = tabs.find((tab) => tab.id === requested) ?? tabs[0];

    return (
        <>
            <Head title="Settings" />
            <h1 className="text-3xl font-bold">Settings</h1>
            <p className="mt-1 text-slate-500">
                Configure your company details and alert emails.
            </p>

            <div className="mt-6 flex flex-col gap-6 lg:flex-row lg:items-start">
                <nav
                    aria-label="Settings"
                    className="shrink-0 overflow-x-auto lg:w-60"
                >
                    <ul className="flex gap-1 lg:flex-col">
                        {tabs.map((tab) => (
                            <li key={tab.id}>
                                <Link
                                    href={settings({ query: { tab: tab.id } })}
                                    preserveScroll
                                    aria-current={
                                        tab === active ? 'page' : undefined
                                    }
                                    className={cn(
                                        'block rounded-lg px-5 py-3 font-medium whitespace-nowrap text-slate-500 hover:bg-slate-100 hover:text-slate-900',
                                        tab === active &&
                                            'bg-blue-50 text-slate-900 hover:bg-blue-50',
                                    )}
                                >
                                    {tab.label}
                                </Link>
                            </li>
                        ))}
                    </ul>
                </nav>

                <div className="max-w-3xl min-w-0 flex-1">
                    <active.Section key={active.id} />
                </div>
            </div>
        </>
    );
}
