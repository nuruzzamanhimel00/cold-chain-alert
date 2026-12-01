import type { ReactNode, SubmitEvent } from 'react';
import { Button } from '@/components/button';
import { Feedback } from '@/components/feedback';

type SettingsCardProps = {
    title: string;
    description: string;
    children: ReactNode;
};

/** The box of one settings section, with roomier controls than elsewhere. */
export function SettingsCard({
    title,
    description,
    children,
}: SettingsCardProps) {
    return (
        <section className="rounded-2xl border border-slate-200 bg-white p-6 shadow-lg shadow-slate-200/60 sm:p-8 [&_input]:shadow-xs [&_input:not([type=file])]:py-3 [&_select]:py-3 [&_select]:shadow-xs">
            <h2 className="text-xl font-semibold">{title}</h2>
            <p className="mt-1 text-slate-500">{description}</p>
            <div className="mt-6">{children}</div>
        </section>
    );
}

type SettingsFormProps = {
    /** False until the saved values arrived. */
    loaded: boolean;
    loadFailure: string | null;
    processing: boolean;
    notice: string | null;
    failure: string | null;
    onSubmit: (event: SubmitEvent) => void;
    children: ReactNode;
};

/** The fields of a settings section with its save button and messages. */
export function SettingsForm({
    loaded,
    loadFailure,
    processing,
    notice,
    failure,
    onSubmit,
    children,
}: SettingsFormProps) {
    if (!loaded) {
        return loadFailure ? (
            <Feedback error={loadFailure} />
        ) : (
            <p className="animate-pulse text-sm text-slate-500">Loading…</p>
        );
    }

    return (
        <form onSubmit={onSubmit} className="space-y-5">
            {children}
            <Button type="submit" variant="accent" disabled={processing}>
                {processing ? 'Saving…' : 'Save settings'}
            </Button>
            <Feedback notice={notice} error={failure} />
        </form>
    );
}
