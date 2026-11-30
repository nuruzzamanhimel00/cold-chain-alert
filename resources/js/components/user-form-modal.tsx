import { usePage } from '@inertiajs/react';
import type { SubmitEvent } from 'react';
import { Button } from '@/components/button';
import { Modal } from '@/components/modal';
import { SelectField } from '@/components/select-field';
import { TextField } from '@/components/text-field';
import { useApi } from '@/hooks/use-api';
import { store, update } from '@/routes/api/users';
import type { User, UserRole } from '@/types';

type UserForm = {
    name: string;
    email: string;
    role: UserRole;
    password: string;
};

type UserFormModalProps = {
    /** The user being edited, or null to create a new one. */
    user: User | null;
    onClose: () => void;
    onSaved: (user: User) => void;
};

export function UserFormModal({ user, onClose, onSaved }: UserFormModalProps) {
    const { auth } = usePage().props;
    const { http, failure, send } = useApi<UserForm, { data: User }>({
        name: user?.name ?? '',
        email: user?.email ?? '',
        role: user?.role ?? 'staff',
        password: '',
    });
    const isSelf = user?.id === auth.user.id;

    function submit(event: SubmitEvent) {
        event.preventDefault();
        send(user ? update(user.id) : store(), ({ data }) => onSaved(data));
    }

    return (
        <Modal title={user ? 'Edit user' : 'Add user'} onClose={onClose}>
            <form onSubmit={submit} className="space-y-4">
                {failure && (
                    <p role="alert" className="text-sm text-red-600">
                        {failure}
                    </p>
                )}
                <TextField
                    label="Name"
                    name="name"
                    required
                    value={http.data.name}
                    onChange={(e) => http.setData('name', e.target.value)}
                    error={http.errors.name}
                />
                <TextField
                    label="Email"
                    name="email"
                    type="email"
                    required
                    autoComplete="off"
                    value={http.data.email}
                    onChange={(e) => http.setData('email', e.target.value)}
                    error={http.errors.email}
                />
                <SelectField
                    label="Role"
                    name="role"
                    disabled={isSelf}
                    value={http.data.role}
                    onChange={(e) =>
                        http.setData('role', e.target.value as UserRole)
                    }
                    error={http.errors.role}
                >
                    <option value="staff">Staff (view only)</option>
                    <option value="owner">Owner (full access)</option>
                </SelectField>
                <TextField
                    label={user ? 'New password (optional)' : 'Password'}
                    name="password"
                    type="password"
                    required={!user}
                    minLength={8}
                    autoComplete="new-password"
                    value={http.data.password}
                    onChange={(e) => http.setData('password', e.target.value)}
                    error={http.errors.password}
                />
                <div className="flex justify-end gap-2">
                    <Button type="button" variant="secondary" onClick={onClose}>
                        Cancel
                    </Button>
                    <Button type="submit" disabled={http.processing}>
                        {http.processing ? 'Saving…' : 'Save'}
                    </Button>
                </div>
            </form>
        </Modal>
    );
}
