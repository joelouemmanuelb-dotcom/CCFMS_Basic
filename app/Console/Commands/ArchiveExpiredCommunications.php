<?php
namespace App\Console\Commands;

use App\Models\CommunicationsMessage;
use App\Services\SystemHistoryWriter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ArchiveExpiredCommunications extends Command
{
    protected $signature='communications:archive-expired';
    protected $description='Record archival of communications past their 30-day active period';
    public function handle():int
    {
        CommunicationsMessage::query()->where('active_until','<=',now('UTC'))
            ->chunkById(100,function($messages):void{foreach($messages as $message){DB::transaction(fn()=>app(SystemHistoryWriter::class)->record('communications.archived',null,null,details:['message_id'=>$message->id,'category'=>$message->category],source:$message,deduplicationKey:'communication:'.$message->id.':archived',systemActorSnapshot:['type'=>'system','label'=>'Communications archival scheduler']));}});
        return self::SUCCESS;
    }
}
