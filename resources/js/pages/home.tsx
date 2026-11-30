import { Head } from '@inertiajs/react';
import { useEffect } from 'react';
import { useApi } from '@/hooks/use-api';
import { me } from '@/routes/api';
import type { Auth } from '@/types';

export default function Home() {
    const { http, failure, send } = useApi<
        Record<string, never>,
        { data: Auth['user'] }
    >({});

    useEffect(() => {
        send(me());
    }, []);

    const user = http.response?.data;

    return (
        <>
            <Head title="Home" />
            <h1 className="text-xl font-semibold">Your account</h1>

            {failure && (
                <p role="alert" className="mt-4 text-sm text-red-600">
                    {failure}
                </p>
            )}

            {!user && !failure && (
                <p className="mt-4 animate-pulse text-sm text-slate-500">
                    Loading…
                </p>
            )}

            {user && (
                <dl className="mt-4 grid max-w-md grid-cols-[8rem_1fr] gap-y-2 rounded-lg border border-slate-200 bg-white p-4 text-sm">
                    <dt className="text-slate-500">Company</dt>
                    <dd>{user.tenant.name}</dd>
                    <dt className="text-slate-500">Name</dt>
                    <dd>{user.name}</dd>
                    <dt className="text-slate-500">Email</dt>
                    <dd>{user.email}</dd>
                    <dt className="text-slate-500">Role</dt>
                    <dd className="capitalize">{user.role}</dd>
                </dl>
            )}
        </>
    );
}
