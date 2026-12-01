import { SelectField } from '@/components/select-field';
import { SettingsCard, SettingsForm } from '@/components/settings-card';
import { TextField } from '@/components/text-field';
import { useSettingsForm } from '@/hooks/use-settings-form';
import { show, update } from '@/routes/api/settings/alert-emails';
import type { AlertEmailSettings, MailRecipients } from '@/types';

type Form = { recipients: MailRecipients; repeat_interval_minutes: string };

/** Who is emailed about alerts, and how often while one stays open. */
export function AlertEmailSettingsForm() {
    const form = useSettingsForm<Form, { data: AlertEmailSettings }>(
        { recipients: 'all', repeat_interval_minutes: '0' },
        { show: show(), update: update() },
        ({ data }) => ({
            recipients: data.recipients,
            repeat_interval_minutes: String(data.repeat_interval_minutes),
        }),
    );
    const { data, errors, setData } = form.http;
    const everyReading = Number(data.repeat_interval_minutes) === 0;

    return (
        <SettingsCard
            title="Alert emails"
            description="Keeps your users informed about the state of each sensor."
        >
            <div className="mb-6 rounded-lg bg-blue-50 p-4 text-sm text-slate-700">
                <p className="font-medium">An email is sent</p>
                <ul className="mt-2 list-disc space-y-1 pl-5">
                    <li>when an alert starts (ALERTING);</li>
                    <li>
                        again for further readings outside the limit, as set
                        below;
                    </li>
                    <li>once when the alert is over (RESOLVED).</li>
                </ul>
                <p className="mt-2">Normal readings send nothing.</p>
            </div>

            <SettingsForm
                loaded={!!form.response}
                loadFailure={form.loadFailure}
                processing={form.http.processing}
                notice={form.notice}
                failure={form.failure}
                onSubmit={form.submit}
            >
                <SelectField
                    label="Send to"
                    name="recipients"
                    marker="required"
                    value={data.recipients}
                    onChange={(e) =>
                        setData('recipients', e.target.value as MailRecipients)
                    }
                    error={errors.recipients}
                >
                    <option value="all">Everyone (owners and staff)</option>
                    <option value="owners">Owners only</option>
                    <option value="staff">Staff only</option>
                    <option value="none">Nobody (turn emails off)</option>
                </SelectField>
                <TextField
                    label="Minutes between emails while a sensor stays alerting"
                    name="repeat_interval_minutes"
                    marker="required"
                    type="number"
                    min={0}
                    max={10080}
                    required
                    hint={
                        everyReading
                            ? '0 sends an email for every reading outside the limit. A sensor that reports often can fill inboxes, and mail providers limit how many you may send.'
                            : 'Further readings within this time send nothing.'
                    }
                    value={data.repeat_interval_minutes}
                    onChange={(e) =>
                        setData('repeat_interval_minutes', e.target.value)
                    }
                    error={errors.repeat_interval_minutes}
                />
            </SettingsForm>
        </SettingsCard>
    );
}
