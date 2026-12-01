import { useEffect, useState } from 'react';
import { AlertStateBadge } from '@/components/alert-state-badge';
import { describeCondition, formatCountdown } from '@/lib/utils';
import type { SensorAlertRule } from '@/types';

type SensorAlertsProps = {
    rules: SensorAlertRule[];
    unit: string;
};

/** The rules of one sensor in the list, with the wait until each may alert. */
export function SensorAlerts({ rules, unit }: SensorAlertsProps) {
    if (rules.length === 0) {
        return <span className="text-slate-500">No rules</span>;
    }

    return (
        <ul className="space-y-3">
            {rules.map((rule) => (
                <li key={rule.id} className="space-y-1">
                    <RuleStatus rule={rule} unit={unit} />
                </li>
            ))}
        </ul>
    );
}

function RuleStatus({ rule, unit }: { rule: SensorAlertRule; unit: string }) {
    const secondsLeft = useCountdown(rule);
    const breaking = `${rule.operator === '>' ? 'above' : 'below'} ${rule.threshold} ${unit}`;

    return (
        <>
            <p className="text-xs whitespace-nowrap text-slate-500">
                {describeCondition(rule, unit)}
            </p>
            {secondsLeft === null ? (
                <AlertStateBadge state={rule.state} />
            ) : (
                <>
                    <span className="inline-block rounded-full bg-amber-100 px-2 py-1 text-xs font-medium whitespace-nowrap text-amber-800 tabular-nums">
                        {secondsLeft > 0
                            ? `Wait ${formatCountdown(secondsLeft)}`
                            : 'Ready to alert'}
                    </span>
                    <p className="max-w-56 text-xs text-slate-600">
                        {secondsLeft > 0 ? 'Then the' : 'The'} next reading{' '}
                        {breaking} raises the alert.
                    </p>
                </>
            )}
        </>
    );
}

/** The rule's remaining seconds, counted down between two loads of the list. */
function useCountdown(rule: SensorAlertRule): number | null {
    const [secondsLeft, setSecondsLeft] = useState(rule.seconds_until_alert);

    useEffect(() => {
        const seconds = rule.seconds_until_alert;

        if (seconds === null) {
            setSecondsLeft(null);

            return;
        }

        // Measured against a deadline, so a slowed down timer does not drift.
        const deadline = Date.now() + seconds * 1000;
        const tick = () =>
            setSecondsLeft(
                Math.max(0, Math.ceil((deadline - Date.now()) / 1000)),
            );

        tick();
        const timer = window.setInterval(tick, 1000);

        return () => window.clearInterval(timer);
    }, [rule]);

    return secondsLeft;
}
