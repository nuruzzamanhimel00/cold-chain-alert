import type { ReactNode } from 'react';

type DataTableProps<T> = {
    columns: string[];
    /** Undefined until the first response arrives. */
    items: T[] | undefined;
    emptyMessage: string;
    failed: boolean;
    /** Adds a trailing column for row buttons. */
    hasActions?: boolean;
    /** The cells of one row. */
    row: (item: T) => ReactNode;
};

export function DataTable<T extends { id: number }>({
    columns,
    items,
    emptyMessage,
    failed,
    hasActions,
    row,
}: DataTableProps<T>) {
    if (!items) {
        return failed ? null : (
            <p className="mt-4 animate-pulse text-sm text-slate-500">
                Loading…
            </p>
        );
    }

    if (items.length === 0) {
        return <p className="mt-4 text-sm text-slate-500">{emptyMessage}</p>;
    }

    return (
        // `relative` keeps the screen-reader label inside the scroll box.
        <div className="relative mt-4 overflow-x-auto rounded-lg border border-slate-200 bg-white">
            <table className="w-full text-left text-sm">
                <thead className="border-b border-slate-200 text-slate-500">
                    <tr>
                        {columns.map((column) => (
                            <th key={column} className="px-3 py-3 font-medium">
                                {column}
                            </th>
                        ))}
                        {hasActions && (
                            <th className="px-3 py-3">
                                <span className="sr-only">Actions</span>
                            </th>
                        )}
                    </tr>
                </thead>
                <tbody className="divide-y divide-slate-100 [&_td]:px-3 [&_td]:py-3">
                    {items.map((item) => (
                        <tr key={item.id}>{row(item)}</tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}
