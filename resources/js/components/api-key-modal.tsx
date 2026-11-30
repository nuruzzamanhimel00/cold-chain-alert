import { Button } from '@/components/button';
import { Feedback } from '@/components/feedback';
import { Modal } from '@/components/modal';
import { useApi } from '@/hooks/use-api';
import { store } from '@/routes/api/sensor-api-key';

/** Generates the company's sensor API key and shows it once. */
export function ApiKeyModal({ onClose }: { onClose: () => void }) {
    const { http, failure, send } = useApi<
        Record<string, never>,
        { data: { api_key: string } }
    >({});
    const apiKey = http.response?.data.api_key;

    return (
        <Modal title="Sensor API key" onClose={onClose}>
            <div className="space-y-4 text-sm">
                {apiKey ? (
                    <>
                        <p>
                            Copy this key to your sensors now. It will not be
                            shown again.
                        </p>
                        <code className="block rounded-md bg-slate-100 p-3 break-all select-all">
                            {apiKey}
                        </code>
                        <div className="flex justify-end">
                            <Button type="button" onClick={onClose}>
                                Done
                            </Button>
                        </div>
                    </>
                ) : (
                    <>
                        <p>
                            Your sensors use one shared key to send readings.
                            Generating a new key immediately stops the current
                            one from working.
                        </p>
                        <Feedback error={failure} />
                        <div className="flex justify-end gap-2">
                            <Button
                                type="button"
                                variant="secondary"
                                onClick={onClose}
                            >
                                Cancel
                            </Button>
                            <Button
                                type="button"
                                disabled={http.processing}
                                onClick={() => send(store())}
                            >
                                Generate new key
                            </Button>
                        </div>
                    </>
                )}
            </div>
        </Modal>
    );
}
