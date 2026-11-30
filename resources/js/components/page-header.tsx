import type { ReactNode } from 'react';

export function PageHeader({
    title,
    children,
}: {
    title: string;
    /** Page-level buttons. */
    children?: ReactNode;
}) {
    return (
        <div className="flex flex-wrap items-center justify-between gap-3">
            <h1 className="text-xl font-semibold">{title}</h1>
            <div className="flex gap-2">{children}</div>
        </div>
    );
}
