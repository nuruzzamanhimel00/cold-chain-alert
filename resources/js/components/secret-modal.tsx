import { Button } from '@/components/button';
import { Modal } from '@/components/modal';

/** The signing secret of a new endpoint, shown once. */
export function SecretModal({
    secret,
    onClose,
}: {
    secret: string;
    onClose: () => void;
}) {
    return (
        <Modal title="Signing secret" onClose={onClose}>
            <div className="space-y-4 text-sm">
                <p>
                    Copy this secret to your receiver now. It will not be shown
                    again. Each request carries the HMAC-SHA256 of its body,
                    made with this secret, in the X-Signature header.
                </p>
                <code className="block rounded-md bg-slate-100 p-3 break-all select-all">
                    {secret}
                </code>
                <div className="flex justify-end">
                    <Button type="button" onClick={onClose}>
                        Done
                    </Button>
                </div>
            </div>
        </Modal>
    );
}
