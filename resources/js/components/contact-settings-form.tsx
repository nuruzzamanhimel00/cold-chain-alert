import { SettingsCard, SettingsForm } from '@/components/settings-card';
import { TextField } from '@/components/text-field';
import { useSettingsForm } from '@/hooks/use-settings-form';
import { show, update } from '@/routes/api/settings/general';
import type { GeneralSettings } from '@/types';

type Form = { contact_email: string };

/** Where the company's users can ask questions about an alert email. */
export function ContactSettingsForm() {
    const form = useSettingsForm<Form, { data: GeneralSettings }>(
        { contact_email: '' },
        { show: show(), update: update() },
        ({ data }) => ({ contact_email: data.contact_email ?? '' }),
    );

    return (
        <SettingsCard
            title="Contact"
            description="Shown at the end of alert emails. Replies go to this address."
        >
            <SettingsForm
                loaded={!!form.response}
                loadFailure={form.loadFailure}
                processing={form.http.processing}
                notice={form.notice}
                failure={form.failure}
                onSubmit={form.submit}
            >
                <TextField
                    label="Contact email"
                    name="contact_email"
                    marker="optional"
                    type="email"
                    maxLength={255}
                    placeholder="support@company.com"
                    value={form.http.data.contact_email}
                    onChange={(e) =>
                        form.http.setData('contact_email', e.target.value)
                    }
                    error={form.http.errors.contact_email}
                />
            </SettingsForm>
        </SettingsCard>
    );
}
