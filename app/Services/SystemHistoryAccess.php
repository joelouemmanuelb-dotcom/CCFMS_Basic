<?php

namespace App\Services;

use App\Models\SystemHistoryEvent;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;

class SystemHistoryAccess
{
    public function queryFor(User $viewer): Builder
    {
        abort_unless($viewer->can('view-system-history'), 403);

        $query = SystemHistoryEvent::query();
        if (! Schema::hasTable('system_history_events')) {
            return $query->whereRaw('1 = 0');
        }

        return $query->visibleTo($viewer);
    }
}
