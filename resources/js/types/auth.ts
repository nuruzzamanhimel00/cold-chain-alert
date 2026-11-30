export type Tenant = {
    id: number;
    name: string;
};

export type UserRole = 'owner' | 'staff';

export type User = {
    id: number;
    name: string;
    email: string;
    role: UserRole;
    tenant_id: number;
};

export type Auth = {
    user: User & { tenant: Tenant };
};
