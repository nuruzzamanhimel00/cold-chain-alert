import { Button } from '@/components/button';
import type { Paginated } from '@/types';

type PaginationProps = {
    meta: Paginated<unknown>['meta'];
    hasNext: boolean;
    disabled?: boolean;
    onChange: (page: number) => void;
};

export function Pagination({
    meta,
    hasNext,
    disabled,
    onChange,
}: PaginationProps) {
    // Everything fits on one page.
    if (meta.current_page <= 1 && !hasNext) {
        return null;
    }

    return (
        <nav
            aria-label="Pagination"
            className="mt-4 flex items-center justify-between gap-3 text-sm"
        >
            <span className="text-slate-500">
                Page {meta.current_page}
                {meta.last_page && ` of ${meta.last_page}`}
            </span>
            <div className="flex gap-2">
                <Button
                    type="button"
                    variant="secondary"
                    disabled={disabled || meta.current_page <= 1}
                    onClick={() => onChange(meta.current_page - 1)}
                >
                    Previous
                </Button>
                <Button
                    type="button"
                    variant="secondary"
                    disabled={disabled || !hasNext}
                    onClick={() => onChange(meta.current_page + 1)}
                >
                    Next
                </Button>
            </div>
        </nav>
    );
}
