<?php

namespace App\Enums;

enum StaffRole: string
{
    case SuperAdmin = 'super_admin';
    case Admin = 'admin';
    case Cr = 'cr';
    case DepartmentStaff = 'department_staff';
}
