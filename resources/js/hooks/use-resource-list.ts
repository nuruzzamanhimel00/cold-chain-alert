import { useEffect, useState } from 'react';
import { useApi } from '@/hooks/use-api';
import type { Paginated } from '@/types';
import type { RouteDefinition } from '@/wayfinder';

/**
 * The state behind a list page: the paginated rows, deleting a row and the
 * messages that result.
 */
export function useResourceList<T>(
    listRoute: (page: number) => RouteDefinition<'get'>,
) {
    const list = useApi<Record<string, never>, Paginated<T>>({});
    const removal = useApi<Record<string, never>, null>({});
    const [notice, setNotice] = useState<string | null>(null);
    const meta = list.http.response?.meta;
    // Validation errors: invalid list filters, or a refused delete such as
    // removing the last owner.
    const refusal = Object.values({
        ...list.http.errors,
        ...removal.http.errors,
    })[0] as string | undefined;

    function load(page = 1) {
        list.send(listRoute(page), (response) => {
            // The last row of the last page was removed.
            if (response.data.length === 0 && page > 1) {
                load(page - 1);
            }
        });
    }

    useEffect(() => {
        load();
    }, []);

    /** Show a success message and refresh the current page. */
    function succeeded(message: string) {
        removal.http.clearErrors();
        setNotice(message);
        load(meta?.current_page);
    }

    function remove(label: string, deleteRoute: RouteDefinition<'delete'>) {
        if (!window.confirm(`Delete ${label}? This cannot be undone.`)) {
            return;
        }

        setNotice(null);
        removal.send(deleteRoute, () => succeeded(`${label} was deleted.`));
    }

    return {
        items: list.http.response?.data,
        meta,
        hasNext: !!list.http.response?.links.next,
        loading: list.http.processing,
        removing: removal.http.processing,
        error: list.failure ?? removal.failure ?? refusal,
        notice,
        clearNotice: () => setNotice(null),
        load,
        succeeded,
        remove,
    };
}
