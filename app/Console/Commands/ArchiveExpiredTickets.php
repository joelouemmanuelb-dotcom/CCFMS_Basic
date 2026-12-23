<?php

namespace App\Console\Commands;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ArchiveExpiredTickets extends Command
{
    protected $signature = 'tickets:archive-expired';

    protected $description = 'Mark expired completed tickets as historical';

    public function handle(): int
    {
        Ticket::query()->whereIn('status', [TicketStatus::Resolved->value, TicketStatus::Closed->value])
            ->whereNotNull('done_confirmed_at')->where('customer_access_expires_at', '<=', now('UTC'))
            ->whereNull('archived_at')->orderBy('id')->chunkById(100, function ($tickets): void {
                foreach ($tickets as $ticket) {
                    DB::transaction(function () use ($ticket): void {
                        $locked = Ticket::query()->lockForUpdate()->find($ticket->id);
                        if ($locked !== null && $locked->archived_at === null
                            && in_array($locked->status, [TicketStatus::Resolved, TicketStatus::Closed], true)
                            && $locked->customer_access_expires_at?->isPast()) {
                            $locked->forceFill(['archived_at' => now('UTC')])->save();
                        }
                    });
                }
            });

        return self::SUCCESS;
    }
}
