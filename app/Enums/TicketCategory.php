<?php

namespace App\Enums;

enum TicketCategory: string
{
    case Complaint = 'complaint';
    case Concern = 'concern';
    case Request = 'request';
    case Inquiry = 'inquiry';
}
