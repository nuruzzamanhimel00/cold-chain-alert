<?php

namespace App\Services;

use App\Enums\WebhookEvent;
use App\Models\Sensor;
use App\Models\Tenant;
use Illuminate\Support\Facades\DB;

class OfflineSensorService
{
    public function __construct(private WebhookPublisher $webhooks) {}

    /**
     * Report every sensor, of any tenant, whose deadline passed without a newer
     * reading.
     */
    public function detect(): void
    {
        // The one query across tenants. It only finds the overdue sensors; each
        // is then handled in its own tenant's context.
        $overdue = Sensor::withoutGlobalScope('tenant')->overdue()->get(['id', 'tenant_id']);

        foreach ($overdue as $sensor) {
            // A failure for one sensor must not stop the others.
            rescue(fn () => Tenant::runAs($sensor->tenant_id, fn () => $this->report($sensor->id)));
        }
    }

    /**
     * Mark the outage and record its event together, once per outage.
     */
    private function report(int $sensorId): void
    {
        DB::transaction(function () use ($sensorId): void {
            // The lock reading processing takes. Checked again under it: a
            // reading may have arrived, or another run may have been first.
            $sensor = Sensor::query()->overdue()->lockForUpdate()->find($sensorId);

            if ($sensor === null) {
                return;
            }

            $sensor->forceFill(['offline_since' => $sensor->offline_deadline_at])->save();

            $this->webhooks->publish(WebhookEvent::SensorOffline, [
                'sensor_id' => $sensor->external_id,
                'offline_after_minutes' => $sensor->offline_after_minutes,
                'last_reading_at' => $sensor->last_reading_at?->toIso8601ZuluString(),
                'occurred_at' => $sensor->offline_since->toIso8601ZuluString(),
            ]);
        }, attempts: 3);
    }
}
