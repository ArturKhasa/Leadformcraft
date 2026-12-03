<?php

namespace App\Enums;

enum WorkspaceRole: string
{
    /** Управляет участниками и ботами, видит и правит формы всех участников. */
    case Admin = 'admin';

    /** Работает только со своими формами. */
    case Member = 'member';
}
