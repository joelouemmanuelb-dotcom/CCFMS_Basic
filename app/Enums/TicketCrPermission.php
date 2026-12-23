<?php

namespace App\Enums;

enum TicketCrPermission: string
{
    case Review = 'review';
    case Lifecycle = 'lifecycle';
    case Assignment = 'assignment';
    case FollowUp = 'follow_up';
    case Priority = 'priority';
    case ResolutionVerify = 'resolution_verify';
}
