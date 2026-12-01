import { Form, Head } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/components/button';
import { Icon } from '@/components/icon';
import { TextField } from '@/components/text-field';
import { store } from '@/routes/login';

const features = [
    'Live status and latest reading of every sensor',
    'Alerts when a value stays outside its limit',
    'Signed webhooks to your own system, with retries',
];

function Brand() {
    return (
        <div className="flex items-center gap-3">
            <span className="rounded-lg bg-sky-500 p-2 text-white">
                <Icon name="snowflake" className="size-6" />
            </span>
            <span className="text-lg font-semibold">Cold-Chain Alerts</span>
        </div>
    );
}

export default function Login() {
    const [showPassword, setShowPassword] = useState(false);

    return (
        <>
            <Head title="Log in" />
            <div className="grid min-h-screen bg-slate-50 text-slate-900 lg:grid-cols-2">
                <aside className="hidden flex-col justify-between bg-linear-to-br from-slate-900 via-slate-900 to-sky-900 p-12 text-white lg:flex">
                    <Brand />
                    <div className="max-w-md">
                        <p className="text-4xl leading-tight font-semibold">
                            Keep every cold room within its limit.
                        </p>
                        <ul className="mt-8 space-y-4 text-slate-300">
                            {features.map((feature) => (
                                <li key={feature} className="flex gap-3">
                                    <Icon
                                        name="check"
                                        className="mt-0.5 text-sky-400"
                                    />
                                    {feature}
                                </li>
                            ))}
                        </ul>
                    </div>
                    <p className="text-sm text-slate-400">
                        Temperature monitoring for pharmacies, food companies
                        and warehouses.
                    </p>
                </aside>

                <main className="flex flex-col items-center justify-center gap-8 p-6">
                    <div className="lg:hidden">
                        <Brand />
                    </div>
                    <div className="w-full max-w-sm rounded-xl border border-slate-200 bg-white p-8 shadow-sm">
                        <h1 className="text-2xl font-semibold">Welcome back</h1>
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
                                        placeholder="you@company.com"
                                        autoFocus
                                        required
                                        error={errors.email}
                                    />
                                    <TextField
                                        label="Password"
                                        name="password"
                                        type={
                                            showPassword ? 'text' : 'password'
                                        }
                                        autoComplete="current-password"
                                        required
                                        error={errors.password}
                                        trailing={
                                            <button
                                                type="button"
                                                aria-label="Show password"
                                                aria-pressed={showPassword}
                                                onClick={() =>
                                                    setShowPassword(
                                                        !showPassword,
                                                    )
                                                }
                                                className="cursor-pointer rounded p-1.5 text-slate-500 hover:text-slate-900"
                                            >
                                                <Icon
                                                    name={
                                                        showPassword
                                                            ? 'eyeOff'
                                                            : 'eye'
                                                    }
                                                />
                                            </button>
                                        }
                                    />
                                    <Button
                                        type="submit"
                                        disabled={processing}
                                        className="w-full py-2.5"
                                    >
                                        {processing ? 'Logging in…' : 'Log in'}
                                    </Button>
                                </>
                            )}
                        </Form>
                    </div>
                </main>
            </div>
        </>
    );
}
