<?php

namespace App\Enums;

enum UserRole: string
{
    case Admin = 'admin';
    /** Institute Dean: the Admin's pages, for the programs of their own institute. */
    case Dean = 'dean';
    case Coordinator = 'coordinator';
    case Partner = 'partner';
    case Student = 'student';

    /** Admin and Dean share the admin pages; what they reach is limited by User::programScope(). */
    public function isAdminLevel(): bool
    {
        return $this === self::Admin || $this === self::Dean;
    }
}
