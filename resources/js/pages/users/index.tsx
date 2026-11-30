import { Head, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/components/button';
import { DataTable } from '@/components/data-table';
import { Feedback } from '@/components/feedback';
import { PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { RowActions } from '@/components/row-actions';
import { UserFormModal } from '@/components/user-form-modal';
import { useResourceList } from '@/hooks/use-resource-list';
import { destroy, index } from '@/routes/api/users';
import type { User } from '@/types';

export default function UsersIndex() {
    const { auth } = usePage().props;
    const users = useResourceList<User>((page) => index({ query: { page } }));
    // `null` creates a new user, `undefined` means the form is closed.
    const [editing, setEditing] = useState<User | null>();

    function openForm(user: User | null) {
        users.clearNotice();
        setEditing(user);
    }

    function saved(user: User) {
        setEditing(undefined);
        users.succeeded(`${user.name} was saved.`);

        // The header shows the signed-in user's own name.
        if (user.id === auth.user.id) {
            router.reload();
        }
    }

    return (
        <>
            <Head title="Users" />
            <PageHeader title="Users">
                <Button type="button" onClick={() => openForm(null)}>
                    Add user
                </Button>
            </PageHeader>
            <Feedback notice={users.notice} error={users.error} />

            <DataTable
                columns={['Name', 'Email', 'Role']}
                items={users.items}
                emptyMessage="No users found."
                failed={!!users.error}
                hasActions
                row={(user) => (
                    <>
                        <td>{user.name}</td>
                        <td>{user.email}</td>
                        <td className="capitalize">{user.role}</td>
                        <td>
                            <RowActions
                                onEdit={() => openForm(user)}
                                onDelete={
                                    user.id === auth.user.id
                                        ? undefined
                                        : () =>
                                              users.remove(
                                                  user.name,
                                                  destroy(user.id),
                                              )
                                }
                                deleting={users.removing}
                            />
                        </td>
                    </>
                )}
            />

            {users.meta && (
                <Pagination
                    meta={users.meta}
                    hasNext={users.hasNext}
                    disabled={users.loading}
                    onChange={users.load}
                />
            )}

            {editing !== undefined && (
                <UserFormModal
                    user={editing}
                    onClose={() => setEditing(undefined)}
                    onSaved={saved}
                />
            )}
        </>
    );
}
