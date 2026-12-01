import type { FormDataType } from '@inertiajs/core';
import { useEffect, useState } from 'react';
import type { SubmitEvent } from 'react';
import { useApi } from '@/hooks/use-api';
import type { RouteDefinition } from '@/wayfinder';

type SettingsRoutes = {
    show: RouteDefinition<'get'>;
    update: RouteDefinition<'put'>;
};

/**
 * One settings form: loads the saved values, fills the form with them and saves
 * it again.
 */
export function useSettingsForm<TForm extends FormDataType<TForm>, TResponse>(
    empty: TForm,
    routes: SettingsRoutes,
    toForm: (response: TResponse) => TForm,
    onSaved?: () => void,
) {
    const loading = useApi<Record<string, never>, TResponse>({});
    const saving = useApi<TForm, TResponse>(empty);
    const [response, setResponse] = useState<TResponse>();
    const [notice, setNotice] = useState<string | null>(null);

    function fill(loaded: TResponse) {
        saving.http.setData(toForm(loaded));
        setResponse(loaded);
    }

    useEffect(() => {
        loading.send(routes.show, fill);
    }, []);

    function submit(event: SubmitEvent) {
        event.preventDefault();
        setNotice(null);
        saving.send(routes.update, (saved) => {
            fill(saved);
            setNotice('The settings were saved.');
            onSaved?.();
        });
    }

    return {
        http: saving.http,
        /** Undefined until the saved values arrived. */
        response,
        loadFailure: loading.failure,
        failure: saving.failure,
        notice,
        submit,
    };
}
