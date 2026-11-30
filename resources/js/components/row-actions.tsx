import { Button } from '@/components/button';

type RowActionsProps = {
    onEdit: () => void;
    /** Leave out when the row cannot be deleted. */
    onDelete?: () => void;
    deleting?: boolean;
};

export function RowActions({ onEdit, onDelete, deleting }: RowActionsProps) {
    return (
        <div className="flex justify-end gap-2">
            <Button type="button" variant="secondary" onClick={onEdit}>
                Edit
            </Button>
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
