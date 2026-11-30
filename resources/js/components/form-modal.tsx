import type { ReactNode, SubmitEvent } from 'react';
import { Button } from '@/components/button';
import { Feedback } from '@/components/feedback';
import { Modal } from '@/components/modal';

type FormModalProps = {
    title: string;
    processing: boolean;
    failure: string | null;
    onSubmit: () => void;
    onClose: () => void;
    /** The form fields. */
    children: ReactNode;
};

export function FormModal({
    title,
    processing,
    failure,
    onSubmit,
    onClose,
    children,
}: FormModalProps) {
    function submit(event: SubmitEvent) {
        event.preventDefault();
        onSubmit();
    }

    return (
        <Modal title={title} onClose={onClose}>
            <form onSubmit={submit} className="space-y-4">
                <Feedback error={failure} />
                {children}
                <div className="flex justify-end gap-2">
                    <Button type="button" variant="secondary" onClick={onClose}>
                        Cancel
                    </Button>
                    <Button type="submit" disabled={processing}>
                        {processing ? 'Saving…' : 'Save'}
                    </Button>
                </div>
            </form>
        </Modal>
    );
}
