<?php

namespace App\Enums;

enum TicketIntakeSource: string
{
    case CustomerSubmitted = 'customer_submitted';
    case StaffEncoded = 'staff_encoded';
}
