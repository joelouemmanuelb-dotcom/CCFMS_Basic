<?php

namespace App\Enums;

enum TicketPermissionScope: string
{
    case ReviewQueue = 'tickets_review_queue';
    case IntakeCreate = 'ticket_intake_create';
    case AccessLinksManage = 'ticket_access_links_manage';
    case InvalidSubmissionsManage = 'ticket_invalid_submissions_manage';
    case RelationshipsManage = 'ticket_relationships_manage';

    public function label(): string
    {
        return match ($this) {
            self::ReviewQueue => 'Review ticket queue',
            self::IntakeCreate => 'Create ticket intake',
            self::AccessLinksManage => 'Manage ticket access links',
            self::InvalidSubmissionsManage => 'Manage invalid ticket submissions',
            self::RelationshipsManage => 'Manage ticket relationships',
        };
    }
}
