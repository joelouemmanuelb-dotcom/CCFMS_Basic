<?php

namespace App\Enums;

enum TicketActorType: string
{
    case Customer = 'customer';
    case Staff = 'staff';
    case System = 'system';
}
