import { Form, Head } from '@inertiajs/react';
import { Button } from '@/components/button';
import { TextField } from '@/components/text-field';
import { store } from '@/routes/login';

export default function Login() {
    return (
        <>
            <Head title="Log in" />
            <main className="flex min-h-screen items-center justify-center bg-slate-50 p-4 text-slate-900">
                <div className="w-full max-w-sm rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
                    <h1 className="text-xl font-semibold">Cold-Chain Alerts</h1>
                    <p className="mt-1 text-sm text-slate-500">
                        Log in to your company account.
                    </p>
                    <Form
                        {...store.form()}
                        resetOnError={['password']}
                        className="mt-6 space-y-4"
                    >
                        {({ errors, processing }) => (
                            <>
                                <TextField
                                    label="Email"
                                    name="email"
                                    type="email"
                                    autoComplete="username"
                                    required
                                    error={errors.email}
                                />
                                <TextField
                                    label="Password"
                                    name="password"
                                    type="password"
                                    autoComplete="current-password"
                                    required
                                    error={errors.password}
                                />
                                <Button
                                    type="submit"
                                    disabled={processing}
                                    className="w-full"
                                >
                                    {processing ? 'Logging in…' : 'Log in'}
                                </Button>
                            </>
                        )}
                    </Form>
                </div>
            </main>
        </>
    );
}
