import { useState } from 'react';
import { AlertStateBadge } from '@/components/alert-state-badge';
import { Button } from '@/components/button';
import { DataTable } from '@/components/data-table';
import { Feedback } from '@/components/feedback';
import { Modal } from '@/components/modal';
import { Pagination } from '@/components/pagination';
import { RowActions } from '@/components/row-actions';
import { RuleForm } from '@/components/rule-form';
import { useResourceList } from '@/hooks/use-resource-list';
import { describeCondition } from '@/lib/utils';
import { destroy, index } from '@/routes/api/rules';
import type { AlertRule, Sensor } from '@/types';

/** The alert rules of one sensor. The form replaces the list while editing. */
export function RulesModal({
    sensor,
    onClose,
}: {
    sensor: Sensor;
    onClose: () => void;
}) {
    const rules = useResourceList<AlertRule>((page) =>
        index(sensor.id, { query: { page } }),
    );
    // `null` creates a new rule, `undefined` shows the list.
    const [editing, setEditing] = useState<AlertRule | null>();

    function openForm(rule: AlertRule | null) {
        rules.clearNotice();
        setEditing(rule);
    }

    function saved() {
        setEditing(undefined);
        rules.succeeded('The rule was saved.');
    }

    return (
        <Modal title={`Alert rules of ${sensor.name}`} onClose={onClose}>
            {editing !== undefined ? (
                <RuleForm
                    sensor={sensor}
                    rule={editing}
                    onCancel={() => setEditing(undefined)}
                    onSaved={saved}
                />
            ) : (
                <>
                    <Feedback notice={rules.notice} error={rules.error} />
                    <DataTable
                        columns={['Rule']}
                        items={rules.items}
                        emptyMessage="No rules yet."
                        failed={!!rules.error}
                        hasActions
                        row={(rule) => (
                            <>
                                <td className="space-y-2">
                                    <p>
                                        {describeCondition(rule, sensor.unit)}
                                    </p>
                                    <AlertStateBadge state={rule.state} />
                                </td>
                                <td>
                                    <RowActions
                                        onEdit={() => openForm(rule)}
                                        onDelete={() =>
                                            rules.remove(
                                                `Rule "${describeCondition(rule, sensor.unit)}"`,
                                                destroy(rule.id),
                                            )
                                        }
                                        deleting={rules.removing}
                                    />
                                </td>
                            </>
                        )}
                    />

                    {rules.meta && (
                        <Pagination
                            meta={rules.meta}
                            hasNext={rules.hasNext}
                            disabled={rules.loading}
                            onChange={rules.load}
                        />
                    )}

                    <div className="mt-4 flex justify-end gap-2">
                        <Button
                            type="button"
                            variant="secondary"
                            onClick={onClose}
                        >
                            Close
                        </Button>
                        <Button type="button" onClick={() => openForm(null)}>
                            Add rule
                        </Button>
                    </div>
                </>
            )}
        </Modal>
    );
}
