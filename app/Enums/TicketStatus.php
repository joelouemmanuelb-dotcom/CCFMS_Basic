<?php

namespace App\Enums;

enum TicketStatus: string
{
    case Submitted = 'submitted';
    case Open = 'open';
    case InProgress = 'in_progress';
    case AwaitingCustomer = 'awaiting_customer';
    case Resolved = 'resolved';
    case Closed = 'closed';
}
