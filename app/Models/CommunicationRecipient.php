<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CommunicationRecipient extends Model
{
    protected $guarded=['id'];
    protected function casts():array{return ['recipient_snapshot'=>'array','read_at'=>'immutable_datetime','acknowledged_at'=>'immutable_datetime'];}
    public function message():BelongsTo{return $this->belongsTo(CommunicationsMessage::class,'communication_message_id');}
    public function user():BelongsTo{return $this->belongsTo(User::class);}
}
