import { Head, router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Button } from '@/components/button';
import { Pagination } from '@/components/pagination';
import { UserFormModal } from '@/components/user-form-modal';
import { useApi } from '@/hooks/use-api';
import { destroy, index } from '@/routes/api/users';
import type { Paginated, User } from '@/types';

export default function UsersIndex() {
    const { auth } = usePage().props;
    const list = useApi<Record<string, never>, Paginated<User>>({});
    const removal = useApi<Record<string, never>, null>({});
    // `null` creates a new user, `undefined` means the form is closed.
    const [editing, setEditing] = useState<User | null>();
    const [notice, setNotice] = useState<string | null>(null);

    const users = list.http.response?.data;
    const meta = list.http.response?.meta;
    const failure = list.failure ?? removal.failure;
    // Validation errors of a refused delete, such as removing the last owner.
    const refusal = Object.values(removal.http.errors)[0] as string | undefined;

    function load(page = 1) {
        list.send(index({ query: { page } }), (response) => {
            // The last row of the last page was removed.
            if (response.data.length === 0 && page > 1) {
                load(page - 1);
            }
        });
    }

    useEffect(() => {
        load();
    }, []);

    function saved(user: User) {
        setEditing(undefined);
        setNotice(`${user.name} was saved.`);
        load(meta?.current_page);

        // The header shows the signed-in user's own name.
        if (user.id === auth.user.id) {
            router.reload();
        }
    }

    function remove(user: User) {
        if (!window.confirm(`Delete ${user.name}? This cannot be undone.`)) {
            return;
        }

        setNotice(null);
        removal.send(destroy(user.id), () => {
            setNotice(`${user.name} was deleted.`);
            load(meta?.current_page);
        });
    }

    return (
        <>
            <Head title="Users" />
            <div className="flex items-center justify-between gap-3">
                <h1 className="text-xl font-semibold">Users</h1>
                <Button
                    type="button"
                    onClick={() => {
                        setNotice(null);
                        setEditing(null);
                    }}
                >
                    Add user
                </Button>
            </div>

            {notice && (
                <p role="status" className="mt-4 text-sm text-green-700">
                    {notice}
                </p>
            )}
            {(failure || refusal) && (
                <p role="alert" className="mt-4 text-sm text-red-600">
                    {failure ?? refusal}
                </p>
            )}

            {!users && !failure && (
                <p className="mt-4 animate-pulse text-sm text-slate-500">
                    Loading…
                </p>
            )}

            {users?.length === 0 && (
                <p className="mt-4 text-sm text-slate-500">No users found.</p>
            )}

            {users && users.length > 0 && (
                // `relative` keeps the screen-reader label inside the scroll box.
                <div className="relative mt-4 overflow-x-auto rounded-lg border border-slate-200 bg-white">
                    <table className="w-full text-left text-sm">
                        <thead className="border-b border-slate-200 text-slate-500">
                            <tr>
                                <th className="px-4 py-3 font-medium">Name</th>
                                <th className="px-4 py-3 font-medium">Email</th>
                                <th className="px-4 py-3 font-medium">Role</th>
                                <th className="px-4 py-3">
                                    <span className="sr-only">Actions</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100">
                            {users.map((user) => (
                                <tr key={user.id}>
                                    <td className="px-4 py-3">{user.name}</td>
                                    <td className="px-4 py-3">{user.email}</td>
                                    <td className="px-4 py-3 capitalize">
                                        {user.role}
                                    </td>
                                    <td className="px-4 py-3">
                                        <div className="flex justify-end gap-2">
                                            <Button
                                                type="button"
                                                variant="secondary"
                                                onClick={() => {
                                                    setNotice(null);
                                                    setEditing(user);
                                                }}
                                            >
                                                Edit
                                            </Button>
                                            {user.id !== auth.user.id && (
                                                <Button
                                                    type="button"
                                                    variant="danger"
                                                    disabled={
                                                        removal.http.processing
                                                    }
                                                    onClick={() => remove(user)}
                                                >
                                                    Delete
                                                </Button>
                                            )}
                                        </div>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}

            {meta && (
                <Pagination
                    meta={meta}
                    disabled={list.http.processing}
                    onChange={load}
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
