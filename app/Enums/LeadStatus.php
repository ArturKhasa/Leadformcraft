<?php

namespace App\Enums;

enum LeadStatus: string
{
    case Draft = 'draft';
    case Completed = 'completed';
    case Missed = 'missed';
}
