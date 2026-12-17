<?php
namespace App\Services;

use App\Enums\StaffRole;
use App\Models\CommunicationRecipient;
use App\Models\CommunicationsMessage;
use App\Models\CustomerRelationsPermissionGrant;
use App\Models\Department;
use App\Models\User;
use App\Notifications\CommunicationPublished;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CommunicationsService
{
    public function publish(User $actor,array $data):CommunicationsMessage
    {
        abort_unless($actor->is_active,403);
        abort_unless(in_array($data['category']??null,['announcement','memo','warning'],true),422);
        if(($data['category']??null)==='warning')abort_unless(in_array($data['severity']??null,['low','moderate','high','critical'],true),422);
        $audience=$data['audience_type'];
        $scope=$data['category']==='warning'?'warnings_send':'communications_send';
        $allowed=$actor->role===StaffRole::SuperAdmin || ($actor->role===StaffRole::Admin && in_array($audience,['department','management','individual'],true) && $this->sameDepartmentTargets($actor,$data)) || ($this->hasSendGrant($actor,$scope) && $audience!=='organization' && $this->sameDepartmentTargets($actor,$data));
        abort_unless($allowed,403);
        return DB::transaction(function()use($actor,$data,$audience):CommunicationsMessage{
            $recipients=$this->resolveRecipients($actor,$audience,$data);
            if($recipients->isEmpty()) throw ValidationException::withMessages(['audience'=>'Select at least one eligible active recipient.']);
            $now=now('UTC');
            $message=CommunicationsMessage::create(['sender_id'=>$actor->id,'sender_snapshot'=>$this->snapshot($actor),'category'=>$data['category'],'severity'=>$data['severity']??null,'audience_type'=>$audience,'audience_snapshot'=>$recipients->map(fn($u)=>$this->snapshot($u))->values()->all(),'subject'=>$data['subject'],'body'=>$data['body'],'requires_acknowledgment'=>(bool)($data['requires_acknowledgment']??false),'published_at'=>$now,'active_until'=>$now->copy()->addDays(30)]);
            foreach($recipients as $recipient){
                $row=CommunicationRecipient::create(['communication_message_id'=>$message->id,'user_id'=>$recipient->id,'recipient_snapshot'=>$this->snapshot($recipient)]);
                app(SystemHistoryWriter::class)->record('communications.recipient_assigned',$actor,$recipient,details:['message_id'=>$message->id],source:$row);
                $recipient->notify(new CommunicationPublished($message->id,$message->subject,$message->category,$message->active_until->toIso8601String()));
            }
            app(SystemHistoryWriter::class)->record('communications.published',$actor,details:['category'=>$message->category,'recipient_count'=>$recipients->count()],source:$message);
            return $message;
        });
    }

    public function recipient(User $user,CommunicationsMessage $message):CommunicationRecipient
    {
        abort_unless($user->is_active,403);
        $row=$message->recipients()->where('user_id',$user->id)->firstOrFail();
        if(!$row->read_at){$row->forceFill(['read_at'=>now('UTC')])->save();}
        return $row;
    }

    public function acknowledge(User $user,CommunicationsMessage $message):void
    {
        abort_unless($message->requires_acknowledgment,404);
        DB::transaction(function()use($user,$message):void{
            $row=$message->recipients()->where('user_id',$user->id)->lockForUpdate()->firstOrFail();
            abort_unless($user->is_active,403);
            if(!$row->acknowledged_at){$row->forceFill(['acknowledged_at'=>now('UTC')])->save();app(SystemHistoryWriter::class)->record('communications.acknowledged',$user,$user,details:['message_id'=>$message->id],source:$row,deduplicationKey:'communication-recipient:'.$row->id.':acknowledged');}
        });
    }

    private function hasSendGrant(User $u,string $scope):bool
    {
        return in_array($u->role,[StaffRole::Cr,StaffRole::DepartmentStaff],true)&&$u->department_id!==null&&CustomerRelationsPermissionGrant::query()->where('user_id',$u->id)->where('department_id',$u->department_id)->where('scope',$scope)->where('status','active')->where(fn($q)=>$q->whereNull('expires_at')->orWhere('expires_at','>',now('UTC')))->exists();
    }
    private function sameDepartmentTargets(User $actor,array $data):bool
    {
        if($actor->role===StaffRole::SuperAdmin)return true;
        $deptIds=array_map('intval',$data['department_ids']??[]);$userIds=array_map('intval',$data['user_ids']??[]);
        return count(array_diff($deptIds,[(int)$actor->department_id]) )===0 && User::query()->whereIn('id',$userIds)->where(fn($q)=>$q->where('department_id',$actor->department_id)->orWhere(fn($q)=>$q->whereIn('role',[StaffRole::Admin->value,StaffRole::SuperAdmin->value])->where('department_id',$actor->department_id)))->count()===count(array_unique($userIds));
    }
    private function resolveRecipients(User $actor,string $audience,array $data)
    {
        return User::query()->where('is_active',true)->when($audience==='organization',fn($q)=>$q->where('id','<>',$actor->id))
            ->when($audience==='management',fn($q)=>$q->whereIn('role',[StaffRole::Admin->value,StaffRole::SuperAdmin->value]))
            ->when($audience==='department',fn($q)=>$q->whereIn('department_id',array_map('intval',$data['department_ids']??[])))
            ->when($audience==='individual',fn($q)=>$q->whereIn('id',array_map('intval',$data['user_ids']??[])))
            ->when($actor->role!==StaffRole::SuperAdmin,fn($q)=>$q->where('department_id',$actor->department_id))
            ->get();
    }
    private function snapshot(User $u):array{return ['id'=>$u->id,'name'=>$u->name,'role'=>$u->role->value,'department_id'=>$u->department_id,'department'=>$u->department?->name];}
}
