<?php

namespace App\Http\Controllers;

use App\Agent\CampaignAgent;
use App\Models\ChatMessage;
use Illuminate\Http\Request;

class ChatController extends Controller
{
    public function index(Request $r)
    {
        abort_unless($r->user()->brand_id, 403);
        $history = ChatMessage::where('user_id', $r->user()->id)->latest('id')->limit(50)->get()->reverse()->values();

        return view('chat', ['brand' => $r->user()->brand, 'history' => $history]);
    }

    public function send(Request $r, CampaignAgent $agent)
    {
        abort_unless($r->user()->brand_id, 403);
        $data = $r->validate(['message' => 'required|string|max:2000']);

        try {
            return response()->json(['reply' => $agent->handle($r->user(), $data['message'])]);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['reply' => 'The AI service is unavailable right now. Please try again.'], 502);
        }
    }
}
