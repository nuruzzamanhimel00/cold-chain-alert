import { usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/components/button';
import { Feedback } from '@/components/feedback';
import { SelectField } from '@/components/select-field';
import { SettingsCard, SettingsForm } from '@/components/settings-card';
import { TextField } from '@/components/text-field';
import { useApi } from '@/hooks/use-api';
import { useSettingsForm } from '@/hooks/use-settings-form';
import { show, test, update } from '@/routes/api/settings/mail';
import type { MailSettings, SmtpEncryption } from '@/types';

type Form = {
    smtp_host: string;
    smtp_port: string;
    smtp_encryption: SmtpEncryption;
    smtp_username: string;
    smtp_password: string;
    from_address: string;
    from_name: string;
};

type Response = { data: MailSettings; allows_local_servers: boolean };

const empty: Form = {
    smtp_host: '',
    smtp_port: '587',
    smtp_encryption: 'starttls',
    smtp_username: '',
    smtp_password: '',
    from_address: '',
    from_name: '',
};

/** The company's own mail server, and a test of the saved settings. */
export function MailSettingsForm() {
    const form = useSettingsForm<Form, Response>(
        empty,
        { show: show(), update: update() },
        ({ data }) => ({
            smtp_host: data.smtp_host ?? '',
            smtp_port: String(data.smtp_port ?? empty.smtp_port),
            smtp_encryption: data.smtp_encryption ?? empty.smtp_encryption,
            smtp_username: data.smtp_username ?? '',
            // An empty password keeps the saved one.
            smtp_password: '',
            from_address: data.from_address ?? '',
            from_name: data.from_name ?? '',
        }),
    );
    const { data, errors, setData } = form.http;
    const ownServer = data.smtp_host.trim() !== '';
    const needed = ownServer ? 'required' : undefined;

    return (
        <div className="space-y-6">
            <SettingsCard
                title="Mail"
                description="The SMTP server that sends your company's alert emails. Leave the host empty to use the system's mail server."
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
                        label="SMTP host"
                        name="smtp_host"
                        marker="optional"
                        maxLength={255}
                        autoComplete="off"
                        placeholder="smtp.gmail.com"
                        value={data.smtp_host}
                        onChange={(e) => setData('smtp_host', e.target.value)}
                        error={errors.smtp_host}
                    />
                    <div className="grid gap-5 sm:grid-cols-2">
                        <TextField
                            label="Port"
                            name="smtp_port"
                            marker={needed}
                            type="number"
                            min={1}
                            max={65535}
                            required={ownServer}
                            value={data.smtp_port}
                            onChange={(e) =>
                                setData('smtp_port', e.target.value)
                            }
                            error={errors.smtp_port}
                        />
                        <SelectField
                            label="Encryption"
                            name="smtp_encryption"
                            marker={needed}
                            value={data.smtp_encryption}
                            onChange={(e) =>
                                setData(
                                    'smtp_encryption',
                                    e.target.value as SmtpEncryption,
                                )
                            }
                            error={errors.smtp_encryption}
                        >
                            <option value="starttls">
                                STARTTLS (usually 587)
                            </option>
                            <option value="tls">TLS (usually 465)</option>
                            {form.response?.allows_local_servers && (
                                <option value="none">
                                    None (local development only)
                                </option>
                            )}
                        </SelectField>
                    </div>
                    <TextField
                        label="User name"
                        name="smtp_username"
                        marker="optional"
                        maxLength={255}
                        autoComplete="off"
                        value={data.smtp_username}
                        onChange={(e) =>
                            setData('smtp_username', e.target.value)
                        }
                        error={errors.smtp_username}
                    />
                    <TextField
                        label="Password"
                        name="smtp_password"
                        type="password"
                        maxLength={255}
                        autoComplete="new-password"
                        hint={
                            form.response?.data.has_password
                                ? 'A password is saved. Leave empty to keep it; it is needed again if the server or user name changes.'
                                : 'For Gmail, use an app password.'
                        }
                        value={data.smtp_password}
                        onChange={(e) =>
                            setData('smtp_password', e.target.value)
                        }
                        error={errors.smtp_password}
                    />
                    <div className="grid gap-5 sm:grid-cols-2">
                        <TextField
                            label="From address"
                            name="from_address"
                            marker={needed}
                            type="email"
                            maxLength={255}
                            required={ownServer}
                            placeholder="alerts@company.com"
                            value={data.from_address}
                            onChange={(e) =>
                                setData('from_address', e.target.value)
                            }
                            error={errors.from_address}
                        />
                        <TextField
                            label="From name"
                            name="from_name"
                            marker="optional"
                            maxLength={255}
                            value={data.from_name}
                            onChange={(e) =>
                                setData('from_name', e.target.value)
                            }
                            error={errors.from_name}
                        />
                    </div>
                </SettingsForm>
            </SettingsCard>

            <TestEmail />
        </div>
    );
}

function TestEmail() {
    const { auth } = usePage().props;
    const sending = useApi<Record<string, never>, { message: string }>({});
    const [notice, setNotice] = useState<string | null>(null);
    // A mail server failure is reported like a validation error.
    const refusal = (sending.http.errors as Record<string, string>).mail;

    function sendTest() {
        setNotice(null);
        sending.send(test(), ({ message }) => setNotice(message));
    }

    return (
        <SettingsCard
            title="Test email"
            description={`Sends an email to ${auth.user.email} with the saved settings. Save your changes first.`}
        >
            <Button
                type="button"
                variant="secondary"
                disabled={sending.http.processing}
                onClick={sendTest}
            >
                {sending.http.processing ? 'Sending…' : 'Send test email'}
            </Button>
            <Feedback notice={notice} error={sending.failure ?? refusal} />
        </SettingsCard>
    );
}
