<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Services\PrivateChatService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ConversationOversightController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->can('private-chat-oversight'), 403);
        $filters = $request->validate(['search'=>['nullable','string','max:100'],'status'=>['nullable',Rule::in(['all','active','archived','restricted'])]]);
        $conversations = Conversation::query()->with(['participantOne:id,name,is_active,department_id','participantTwo:id,name,is_active,department_id'])
            ->when(($filters['search']??'')!=='',fn($q)=>$q->where(fn($w)=>$w->whereRaw('LOWER(CAST(participant_one_snapshot AS TEXT)) LIKE ?', ['%'.mb_strtolower($filters['search']).'%'])->orWhereRaw('LOWER(CAST(participant_two_snapshot AS TEXT)) LIKE ?', ['%'.mb_strtolower($filters['search']).'%'])->orWhere('id',$filters['search'])))
            ->when(($filters['status']??'all')==='active',fn($q)=>$q->where('is_archived',false)->where('is_restricted',false))
            ->when(($filters['status']??'all')==='archived',fn($q)=>$q->where('is_archived',true))
            ->when(($filters['status']??'all')==='restricted',fn($q)=>$q->where('is_restricted',true))
            ->latest()->paginate(30)->withQueryString();
        return view('conversation-oversight.index', compact('conversations','filters'));
    }

    public function show(Request $request, Conversation $conversation, PrivateChatService $chats): View
    {
        abort_unless($request->user()->can('private-chat-oversight'), 403);
        $data = $request->validate(['reason' => ['required','string','min:10','max:5000','regex:/\S/']]);
        $chats->review($request->user(), $conversation, $data['reason']);
        return view('conversation-oversight.show', ['conversation' => $conversation, 'messages' => $chats->oversightMessages($request->user(), $conversation)->paginate(100), 'reviews' => $conversation->oversightReviews()->with('reviewer:id,name')->latest('reviewed_at')->paginate(20)]);
    }

    public function archive(Request $request, Conversation $conversation, PrivateChatService $chats)
    {
        abort_unless($request->user()->can('private-chat-oversight'), 403);
        $data = $request->validate(['reason' => ['required','string','min:10','max:5000','regex:/\S/']]);
        $chats->changeState($request->user(), $conversation, 'archive', $data['reason']);
        return back();
    }

    public function restrict(Request $request, Conversation $conversation, PrivateChatService $chats)
    {
        abort_unless($request->user()->can('private-chat-oversight'), 403);
        $data = $request->validate(['reason' => ['required','string','min:10','max:5000','regex:/\S/']]);
        $chats->changeState($request->user(), $conversation, 'restrict', $data['reason']);
        return back();
    }
}
