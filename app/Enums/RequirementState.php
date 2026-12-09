<?php

namespace App\Enums;

enum RequirementState: string
{
    case BLOCKED = 'blocked';
    case COMPLETE = 'complete';
    case DRAFT = 'draft';
    case IMPLEMENTED = 'implemented';
    case OPEN = 'open';
}
