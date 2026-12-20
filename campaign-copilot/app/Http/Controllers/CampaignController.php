<?php

namespace App\Http\Controllers;

use App\Agent\CampaignService;
use Illuminate\Http\Request;

class CampaignController extends Controller
{
    public function index(Request $r)
    {
        abort_unless($r->user()->brand_id, 403);

        return $r->user()->brand->campaigns()->withCount(['recipients', 'messageLogs'])->latest('id')->limit(30)->get()
            ->map(fn ($c) => [
                'id' => $c->id, 'name' => $c->name, 'subject' => $c->subject, 'message' => $c->message,
                'status' => $c->status, 'recipients' => $c->recipients_count, 'delivered' => $c->message_logs_count,
            ]);
    }

    public function approve(Request $r, int $id, CampaignService $svc)
    {
        abort_unless($r->user()->brand_id, 403);
        // Looked up through the admin's own brand: another brand's id is a 404.
        $campaign = $r->user()->brand->campaigns()->findOrFail($id);

        return ['approved' => $svc->approve($campaign, $r->user())];
    }
}
