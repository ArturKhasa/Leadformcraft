<?php

namespace App\Enums;

enum WebhookEvent: string
{
    case LeadCompleted = 'lead.completed';
    case LeadMissed = 'lead.missed';
    case Test = 'test';
}
