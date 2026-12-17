<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class CommunicationsMessage extends Model
{
    protected $guarded=['id'];
    protected function casts():array{return ['sender_snapshot'=>'array','audience_snapshot'=>'array','requires_acknowledgment'=>'boolean','published_at'=>'immutable_datetime','active_until'=>'immutable_datetime'];}
    protected static function booted():void{static::updating(fn()=>throw new LogicException('Published communications are immutable.'));static::deleting(fn()=>throw new LogicException('Published communications are retained.'));}
    public function sender():BelongsTo{return $this->belongsTo(User::class,'sender_id');}
    public function recipients():HasMany{return $this->hasMany(CommunicationRecipient::class,'communication_message_id');}
}
