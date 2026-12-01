/** How the signed in user's company is shown on every page. */
export type Company = {
    name: string;
    /** The zone all times are shown in. */
    timezone: string;
};

export type GeneralSettings = {
    company_name: string | null;
    contact_email: string | null;
    timezone: string;
};

export type SmtpEncryption = 'tls' | 'starttls' | 'none';

export type MailSettings = {
    /** Null uses the system's mail server. */
    smtp_host: string | null;
    smtp_port: number | null;
    smtp_encryption: SmtpEncryption | null;
    smtp_username: string | null;
    /** The password itself is never sent to the browser. */
    has_password: boolean;
    from_address: string | null;
    from_name: string | null;
};

export type MailRecipients = 'all' | 'owners' | 'staff' | 'none';

export type AlertEmailSettings = {
    recipients: MailRecipients;
    /** 0 emails for every further reading outside the limit. */
    repeat_interval_minutes: number;
};
