<?php

namespace App\Enums;

enum TicketIntakeChannel: string
{
    case PublicWeb = 'public_web';
    case StaffEncoded = 'staff_encoded';
}
