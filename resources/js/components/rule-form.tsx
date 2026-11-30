import type { SubmitEvent } from 'react';
import { Button } from '@/components/button';
import { Feedback } from '@/components/feedback';
import { SelectField } from '@/components/select-field';
import { TextField } from '@/components/text-field';
import { useApi } from '@/hooks/use-api';
import { store, update } from '@/routes/api/rules';
import type { AlertRule, Sensor } from '@/types';

type RuleFormData = {
    operator: AlertRule['operator'];
    threshold: string;
    duration_minutes: string;
};

type RuleFormProps = {
    sensor: Sensor;
    /** The rule being edited, or null to create a new one. */
    rule: AlertRule | null;
    onCancel: () => void;
    onSaved: () => void;
};

export function RuleForm({ sensor, rule, onCancel, onSaved }: RuleFormProps) {
    const { http, failure, send } = useApi<RuleFormData, { data: AlertRule }>({
        operator: rule?.operator ?? '>',
        threshold: String(rule?.threshold ?? ''),
        duration_minutes: String(rule?.duration_minutes ?? 10),
    });

    function submit(event: SubmitEvent) {
        event.preventDefault();
        send(rule ? update(rule.id) : store(sensor.id), onSaved);
    }

    return (
        <form onSubmit={submit} className="space-y-4">
            <Feedback error={failure} />
            <SelectField
                label="Alert when the value is"
                name="operator"
                value={http.data.operator}
                onChange={(e) =>
                    http.setData(
                        'operator',
                        e.target.value as RuleFormData['operator'],
                    )
                }
                error={http.errors.operator}
            >
                <option value=">">Above (&gt;)</option>
                <option value="<">Below (&lt;)</option>
            </SelectField>
            <TextField
                label={`Threshold (${sensor.unit})`}
                name="threshold"
                type="number"
                step="0.001"
                required
                value={http.data.threshold}
                onChange={(e) => http.setData('threshold', e.target.value)}
                error={http.errors.threshold}
            />
            <TextField
                label="For how many minutes (0 = immediately)"
                name="duration_minutes"
                type="number"
                required
                min={0}
                max={10080}
                value={http.data.duration_minutes}
                onChange={(e) =>
                    http.setData('duration_minutes', e.target.value)
                }
                error={http.errors.duration_minutes}
            />
            {rule?.state === 'ALERTING' && (
                <p className="text-sm text-slate-500">
                    Saving a different condition ends the active alert.
                </p>
            )}
            <div className="flex justify-end gap-2">
                <Button type="button" variant="secondary" onClick={onCancel}>
                    Cancel
                </Button>
                <Button type="submit" disabled={http.processing}>
                    {http.processing ? 'Saving…' : 'Save'}
                </Button>
            </div>
        </form>
    );
}
