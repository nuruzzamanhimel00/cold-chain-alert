import type { FormDataType } from '@inertiajs/core';
import { useHttp, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { login } from '@/routes';
import type { RouteDefinition } from '@/wayfinder';

type Method = 'get' | 'post' | 'put' | 'delete';

/**
 * JSON requests to the dashboard API. Adds the tenant header, exposes
 * validation errors through `http.errors` and any other failure as `failure`.
 */
export function useApi<TForm extends FormDataType<TForm>, TResponse>(
    data: TForm,
) {
    const { auth } = usePage().props;
    const http = useHttp<TForm, TResponse>(data);
    const [failure, setFailure] = useState<string | null>(null);

    function send(
        { method, url }: RouteDefinition<Method>,
        onSuccess?: (response: TResponse) => void,
    ) {
        setFailure(null);

        http.submit(method, url, {
            headers: { 'X-Tenant-ID': String(auth.user.tenant_id) },
            onSuccess,
            onHttpException: (response) => {
                // The session has expired: send the user back to the login page.
                if (response.status === 401 || response.status === 419) {
                    window.location.assign(login.url());

                    return;
                }

                setFailure(errorMessage(response.data));
            },
            onNetworkError: () => {
                setFailure('Could not reach the server. Please try again.');
            },
        }).catch(() => {
            // Already reported through the callbacks above.
        });
    }

    return { http, failure, send };
}

function errorMessage(body: string): string {
    const fallback = 'Something went wrong. Please try again.';

    try {
        return (JSON.parse(body) as { message?: string }).message || fallback;
    } catch {
        return fallback;
    }
}
