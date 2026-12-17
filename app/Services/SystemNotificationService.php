<?php
namespace App\Services;

use App\Models\User;
use App\Notifications\LifecycleSystemNotification;
use App\Notifications\CommunicationPublished;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;

/** Extension point for internal notices and event-linked operational notifications. */
class SystemNotificationService
{
    public function isActive(DatabaseNotification $notification):bool
    {
        $data=$notification->data;
        if(($data['lifecycle']??null)==='operational')return empty($data['completed_at']);
        $expiry=$data['active_until']??null;
        return $expiry!==null && \Illuminate\Support\Carbon::parse($expiry)->isFuture();
    }

    public function activeUnreadCount(User $user):int
    {
        return $user->notifications()->whereNull('read_at')->whereIn('type',[CommunicationPublished::class,LifecycleSystemNotification::class])->get()->filter(fn(DatabaseNotification $n)=>$this->isActive($n))->count();
    }

    public function internal(User $recipient,string $subject,string $body,string $destination='communications.index'):void
    {
        abort_unless($recipient->is_active,403);
        abort_unless(in_array($destination,['communications.index','pending-events.index'],true),422);
        $recipient->notify(new LifecycleSystemNotification(['lifecycle'=>'internal','subject'=>$subject,'body'=>$body,'destination'=>$destination,'created_at'=>now('UTC')->toIso8601String(),'active_until'=>now('UTC')->addDays(30)->toIso8601String()]));
    }

    public function operational(User $recipient,string $eventType,int|string $eventId,string $subject,string $destination='pending-events.index'):void
    {
        abort_unless($recipient->is_active,403);
        abort_unless($destination==='pending-events.index',422,'Operational destination requires an authorized workflow mapping.');
        $recipient->notify(new LifecycleSystemNotification(['lifecycle'=>'operational','event_type'=>$eventType,'event_id'=>(string)$eventId,'subject'=>$subject,'destination'=>$destination,'created_at'=>now('UTC')->toIso8601String(),'completed_at'=>null]));
    }

    public function completeOperationalEvent(string $eventType,int|string $eventId):int
    {
        $items=DB::table('notifications')->where('type',LifecycleSystemNotification::class)->where('data->lifecycle','operational')->where('data->event_type',$eventType)->where('data->event_id',(string)$eventId)->get();
        foreach($items as $item){$data=json_decode($item->data,true)??[];if(($data['completed_at']??null)===null){$data['completed_at']=now('UTC')->toIso8601String();DB::table('notifications')->where('id',$item->id)->update(['data'=>json_encode($data),'updated_at'=>now()]);}}
        return $items->count();
    }
}
