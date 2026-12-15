<?php

namespace App\Enums;

enum RequirementState: string
{
    case BLOCKED = 'blocked';
    case DRAFT = 'draft';
    case IMPLEMENTED = 'implemented';
    case OPEN = 'open';
    case VERIFIED = 'verified';
}
