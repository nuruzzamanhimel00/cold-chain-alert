import type { ReactNode } from 'react';
import { Button } from '@/components/button';

type RowActionsProps = {
    /** Leave out when the user cannot edit the row. */
    onEdit?: () => void;
    /** Leave out when the row cannot be deleted. */
    onDelete?: () => void;
    deleting?: boolean;
    /** Other row buttons, shown first. */
    children?: ReactNode;
};

export function RowActions({
    onEdit,
    onDelete,
    deleting,
    children,
}: RowActionsProps) {
    return (
        // Smaller than page buttons, so wide tables fit beside the sidebar.
        <div className="flex justify-end gap-2 [&_button]:px-3 [&_button]:py-1.5">
            {children}
            {onEdit && (
                <Button type="button" variant="secondary" onClick={onEdit}>
                    Edit
                </Button>
            )}
            {onDelete && (
                <Button
                    type="button"
                    variant="danger"
                    disabled={deleting}
                    onClick={onDelete}
                >
                    Delete
                </Button>
            )}
        </div>
    );
}
