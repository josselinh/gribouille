<?php

namespace App\Enums;

/**
 * Role of a user on the site: every user by default; moderators and administrators are only appointed with the
 * `app:set-user-role` command, never through the API.
 */
enum Role: string
{
    case User = 'user';

    case Moderator = 'moderator';

    case Admin = 'admin';
}
