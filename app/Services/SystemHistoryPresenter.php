<?php

namespace App\Services;

use App\Models\SystemHistoryEvent;
use Illuminate\Support\Str;

class SystemHistoryPresenter
{
    public function summary(SystemHistoryEvent $event): string
    {
        $details = $event->details ?? [];
        $fields = implode(', ', array_map(fn ($field) => Str::headline((string) $field), $details['changed_fields'] ?? []));

        return match ($event->event_type) {
            'staff.created' => 'Created a staff account'.(isset($details['role']) ? ' with the '.Str::headline((string) $details['role']).' role' : ''),
            'staff.updated' => 'Updated staff identity'.($fields !== '' ? ': '.$fields : ''),
            'staff.role_changed' => 'Changed role from '.Str::headline((string) ($details['before_role'] ?? 'unknown')).' to '.Str::headline((string) ($details['after_role'] ?? 'unknown')),
            'staff.department_changed' => 'Transferred a staff account between departments',
            'staff.activated' => 'Activated a staff account',
            'staff.deactivated' => 'Deactivated a staff account',
            'governance.requested' => 'Submitted a '.Str::headline((string) ($details['request_type'] ?? 'governance')).' request',
            'governance.recommended' => 'Recorded a Super Admin recommendation',
            'governance.approved' => 'Approved a governance request',
            'governance.rejected' => 'Rejected a governance request',
            'governance.admin_account_change_requested' => 'Submitted an Admin account change request',
            'governance.admin_account_change_approved' => 'Approved an Admin account change request',
            'governance.admin_account_change_rejected' => 'Rejected an Admin account change request',
            'governance.admin_account_change_stale' => 'Marked an Admin account change request stale',
            'department.created' => 'Created a department',
            'department.updated' => 'Updated department details'.($fields !== '' ? ': '.$fields : ''),
            'department.activated' => 'Activated a department',
            'department.deactivated' => 'Deactivated a department',
            'message.created' => 'Created an Admin message',
            'message.recipient_assigned' => 'Assigned an Admin message to a recipient',
            'message.read' => 'Read an Admin message',
            'message.acknowledged' => 'Acknowledged an Admin message',
            'message.archived' => 'Archived an Admin message',
            'permission.granted' => 'Granted Customer Relations scope: '.Str::headline((string) ($details['scope'] ?? 'unknown')),
            'permission.revoked' => 'Revoked Customer Relations scope: '.Str::headline((string) ($details['scope'] ?? 'unknown')),
            'ticket.customer_submitted' => 'Customer submitted a ticket',
            'ticket.staff_encoded' => 'Staff recorded a customer ticket',
            'ticket.access_link_issued' => 'Customer ticket access link issued or replaced',
            'ticket.classification_changed' => 'Changed ticket classification',
            default => 'Recorded a system event',
        };
    }

    public function details(SystemHistoryEvent $event): array
    {
        $details = $event->details ?? [];
        $items = [];

        if (in_array($event->event_type, ['ticket.customer_submitted', 'ticket.staff_encoded'], true)) {
            foreach (['category' => 'Category', 'priority' => 'Priority', 'intake_source' => 'Intake source'] as $field => $label) {
                if (isset($details[$field])) {
                    $items[] = [$label, Str::headline((string) $details[$field])];
                }
            }
        } elseif ($event->event_type === 'ticket.access_link_issued') {
            if (isset($details['access_link_action'])) {
                $items[] = ['Access link action', Str::headline((string) $details['access_link_action'])];
            }
        } elseif ($event->event_type === 'ticket.classification_changed') {
            foreach (['previous_category' => 'Previous category', 'new_category' => 'New category', 'previous_subcategory' => 'Previous subcategory', 'new_subcategory' => 'New subcategory'] as $field => $label) {
                if (array_key_exists($field, $details)) {
                    $items[] = [$label, (string) ($details[$field] ?? 'None')];
                }
            }
        } elseif ($event->event_type === 'department.updated') {
            foreach (['name' => 'Name', 'code' => 'Code', 'is_active' => 'Status'] as $field => $label) {
                if (array_key_exists($field, $details['before'] ?? []) || array_key_exists($field, $details['after'] ?? [])) {
                    $items[] = [$label, $this->displayValue($details['before'][$field] ?? null).' → '.$this->displayValue($details['after'][$field] ?? null)];
                }
            }
        } elseif ($event->event_type === 'staff.department_changed') {
            $items[] = ['Previous department', $event->previous_department_snapshot['name'] ?? 'Unavailable'];
            $items[] = ['New department', $event->new_department_snapshot['name'] ?? 'Unavailable'];
        } elseif ($event->event_type === 'staff.role_changed') {
            $items[] = ['Previous role', Str::headline((string) ($details['before_role'] ?? 'Unavailable'))];
            $items[] = ['New role', Str::headline((string) ($details['after_role'] ?? 'Unavailable'))];
        } elseif (isset($details['scope'])) {
            $items[] = ['Scope', Str::headline((string) $details['scope'])];
        } elseif (isset($details['request_type'])) {
            $items[] = ['Request type', Str::headline((string) $details['request_type'])];
        } elseif (isset($details['changed_fields'])) {
            $items[] = ['Changed fields', implode(', ', array_map(fn ($field) => Str::headline((string) $field), $details['changed_fields']))];
        }

        return $items;
    }

    private function displayValue(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? 'Active' : 'Inactive';
        }

        return $value === null || $value === '' ? '—' : (string) $value;
    }
}
