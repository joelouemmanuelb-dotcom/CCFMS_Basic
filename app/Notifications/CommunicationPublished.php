<?php
namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class CommunicationPublished extends Notification
{
    use Queueable;
    public function __construct(public int $messageId, public string $subject, public string $category, public string $activeUntil){}
    public function via(object $notifiable):array{return ['database'];}
    public function toDatabase(object $notifiable):array{return ['lifecycle'=>'internal','communication_message_id'=>$this->messageId,'subject'=>$this->subject,'category'=>$this->category,'active_until'=>$this->activeUntil];}
}
