<?php

namespace App\Enums;

enum ResolutionDecision: string
{
    case Verified = 'verified';
    case ChangesRequested = 'changes_requested';
    case Rejected = 'rejected';
}
