import { router, usePage } from '@inertiajs/react';
import { SelectField } from '@/components/select-field';
import { SettingsCard, SettingsForm } from '@/components/settings-card';
import { TextField } from '@/components/text-field';
import { useSettingsForm } from '@/hooks/use-settings-form';
import { show, update } from '@/routes/api/settings/general';
import type { GeneralSettings } from '@/types';

type Form = { company_name: string; timezone: string };

type Response = { data: GeneralSettings; timezones: string[] };

/** The company's name and time zone. */
export function GeneralSettingsForm() {
    const { auth } = usePage().props;
    const form = useSettingsForm<Form, Response>(
        { company_name: '', timezone: '' },
        { show: show(), update: update() },
        ({ data }) => ({
            company_name: data.company_name ?? '',
            timezone: data.timezone,
        }),
        // The name and time zone are used on every page.
        () => router.reload({ only: ['company'] }),
    );

    return (
        <SettingsCard
            title="General"
            description="Company name and time zone used across the dashboard and in emails."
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
                    label="Company name"
                    name="company_name"
                    marker="optional"
                    maxLength={255}
                    placeholder={auth.user.tenant.name}
                    hint="Left empty, the name your account was created with is shown."
                    value={form.http.data.company_name}
                    onChange={(e) =>
                        form.http.setData('company_name', e.target.value)
                    }
                    error={form.http.errors.company_name}
                />
                <SelectField
                    label="Time zone"
                    name="timezone"
                    hint="Used for times on the pages and in alert emails. The default is Asia/Dhaka."
                    value={form.http.data.timezone}
                    onChange={(e) =>
                        form.http.setData('timezone', e.target.value)
                    }
                    error={form.http.errors.timezone}
                >
                    {form.response?.timezones.map((timezone) => (
                        <option key={timezone} value={timezone}>
                            {timezone}
                        </option>
                    ))}
                </SelectField>
            </SettingsForm>
        </SettingsCard>
    );
}
