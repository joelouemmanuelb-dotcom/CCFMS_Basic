<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Models\ConversationMessage;
use App\Models\User;
use App\Services\PrivateChatService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PrivateChatController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user(); abort_unless($user->is_active, 403);
        $conversations = Conversation::query()->where(fn($q)=>$q->where('participant_one_id',$user->id)->orWhere('participant_two_id',$user->id))
            ->where('is_archived',false)->where('is_restricted',false)
            ->whereHas('messages')->with(['messages'=>fn($q)=>$q->latest('id')->limit(1),'participantOne.department:id,name','participantTwo.department:id,name'])
            ->withCount(['messages as unread_count'=>fn($q)=>$q->where('sender_id','<>',$user->id)->whereRaw('id > COALESCE((SELECT last_read_message_id FROM conversation_reads WHERE conversation_id = conversation_messages.conversation_id AND user_id = ?), 0)',[$user->id])])
            ->orderByDesc(ConversationMessage::select('created_at')->whereColumn('conversation_id','conversations.id')->latest('id')->limit(1))->paginate(20);
        $staff = User::query()->where('is_active',true)->where('id','<>',$user->id)->with('department:id,name')->orderBy('name')->get(['id','name','role','department_id']);
        return view('private-chat.index', compact('conversations','staff'));
    }

    public function start(Request $request, PrivateChatService $chats): RedirectResponse
    {
        abort_unless($request->user()->is_active,403);
        $data=$request->validate(['user_id'=>['required','integer',Rule::exists('users','id')->where('is_active',true)]]);
        $other=User::query()->whereKey($data['user_id'])->where('is_active',true)->firstOrFail();
        $conversation=$chats->findOrCreate($request->user(),$other);
        return to_route('private-chat.show',$conversation);
    }

    public function show(Request $request, Conversation $conversation, PrivateChatService $chats): View
    {
        $chats->participantConversation($request->user(),$conversation);
        $search=$request->validate(['search'=>['nullable','string','max:100']])['search']??null;
        $chats->setRead($request->user(),$conversation);
        $messages=$chats->messages($request->user(),$conversation,$search)->with('sender:id,name')->orderBy('id')->paginate(50)->withQueryString();
        $otherId=$conversation->participant_one_id===$request->user()->id?$conversation->participant_two_id:$conversation->participant_one_id;
        $other=User::query()->with('department:id,name')->find($otherId);
        return view('private-chat.show',compact('conversation','messages','other','search'));
    }

    public function send(Request $request, Conversation $conversation, PrivateChatService $chats): RedirectResponse
    {
        $data=$request->validate(['body'=>['required','string','min:1','max:10000','regex:/\S/']]);
        $chats->send($request->user(),$conversation,$data['body']);
        return to_route('private-chat.show',$conversation)->with('status','Message sent.');
    }
}
