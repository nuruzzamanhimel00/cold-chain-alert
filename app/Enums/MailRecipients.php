<?php

namespace App\Enums;

/**
 * Which users of a company are emailed about its alerts.
 */
enum MailRecipients: string
{
    case All = 'all';
    case Owners = 'owners';
    case Staff = 'staff';
    case Nobody = 'none';

    /**
     * @return list<UserRole>
     */
    public function roles(): array
    {
        return match ($this) {
            self::All => [UserRole::Owner, UserRole::Staff],
            self::Owners => [UserRole::Owner],
            self::Staff => [UserRole::Staff],
            self::Nobody => [],
        };
    }

    public function includes(UserRole $role): bool
    {
        return in_array($role, $this->roles(), true);
    }
}
