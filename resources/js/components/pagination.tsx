import { Button } from '@/components/button';
import type { Paginated } from '@/types';

type PaginationProps = {
    meta: Paginated<unknown>['meta'];
    disabled?: boolean;
    onChange: (page: number) => void;
};

export function Pagination({ meta, disabled, onChange }: PaginationProps) {
    if (meta.last_page <= 1) {
        return null;
    }

    return (
        <nav
            aria-label="Pagination"
            className="mt-4 flex items-center justify-between gap-3 text-sm"
        >
            <span className="text-slate-500">
                Page {meta.current_page} of {meta.last_page}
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
                    disabled={disabled || meta.current_page >= meta.last_page}
                    onClick={() => onChange(meta.current_page + 1)}
                >
                    Next
                </Button>
            </div>
        </nav>
    );
}
