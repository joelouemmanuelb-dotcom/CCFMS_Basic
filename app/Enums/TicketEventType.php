<?php

namespace App\Enums;

enum TicketEventType: string
{
    case CustomerSubmitted = 'customer_submitted';
    case StaffEncoded = 'staff_encoded';
    case StatusChanged = 'status_changed';
    case TicketReopened = 'ticket_reopened';
    case AssignmentChanged = 'assignment_changed';
    case DepartmentChanged = 'department_changed';
    case PriorityChanged = 'priority_changed';
    case FollowUpCreated = 'follow_up_created';
    case RoutingWarningReviewed = 'routing_warning_reviewed';
    case DepartmentTransferCompleted = 'department_transfer_completed';
    case ClassificationChanged = 'classification_changed';
    case ResolutionReportSubmitted = 'resolution_report_submitted';
    case ResolutionReportRevised = 'resolution_report_revised';
    case ResolutionEvidenceUploaded = 'resolution_evidence_uploaded';
    case ResolutionVerificationDecided = 'resolution_verification_decided';
}
