<?php

namespace App\Models;

use App\Enums\MailRecipients;
use App\Enums\SmtpEncryption;
use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Database\Factories\MailSettingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A tenant's mail server and who is emailed about alerts.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string|null $smtp_host Null uses the application's own mailer.
 * @property int|null $smtp_port
 * @property SmtpEncryption|null $smtp_encryption
 * @property string|null $smtp_username
 * @property string|null $smtp_password Never returned by the API.
 * @property string|null $from_address
 * @property string|null $from_name
 * @property MailRecipients $recipients
 * @property int $repeat_interval_minutes 0 emails for every further bad reading.
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([
    'smtp_host', 'smtp_port', 'smtp_encryption', 'smtp_username', 'smtp_password',
    'from_address', 'from_name', 'recipients', 'repeat_interval_minutes',
])]
#[Hidden(['smtp_password'])]
class MailSetting extends Model
{
    /** @use HasFactory<MailSettingFactory> */
    use BelongsToTenant, HasFactory;

    /** @var array<string, mixed> */
    protected $attributes = [
        'recipients' => MailRecipients::All->value,
        'repeat_interval_minutes' => 0,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'smtp_port' => 'integer',
            'smtp_encryption' => SmtpEncryption::class,
            'smtp_password' => 'encrypted',
            'recipients' => MailRecipients::class,
            'repeat_interval_minutes' => 'integer',
        ];
    }

    public function usesOwnServer(): bool
    {
        return $this->smtp_host !== null;
    }
}
