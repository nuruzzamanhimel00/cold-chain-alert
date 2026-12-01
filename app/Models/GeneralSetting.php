<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Database\Factories\GeneralSettingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A tenant's own settings. An empty value means the default.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string|null $company_name
 * @property string|null $contact_email
 * @property string|null $timezone
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['company_name', 'contact_email', 'timezone'])]
class GeneralSetting extends Model
{
    /** @use HasFactory<GeneralSettingFactory> */
    use BelongsToTenant, HasFactory;

    /** Times are shown in this zone until the company chooses another. */
    public const DEFAULT_TIMEZONE = 'Asia/Dhaka';

    public function timezoneOrDefault(): string
    {
        return $this->timezone ?? self::DEFAULT_TIMEZONE;
    }
}
