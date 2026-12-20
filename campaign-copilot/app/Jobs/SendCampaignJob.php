<?php

namespace App\Jobs;

use App\Models\Campaign;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;

/**
 * "Sending" = writing one row per recipient to message_logs. Safe to retry:
 *  - it refuses to run unless the campaign is approved;
 *  - the unique (campaign_id, participant_id) key + insertOrIgnore means a re-run
 *    skips anyone already written, so nobody is ever sent twice.
 */
class SendCampaignJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;
    public int $backoff = 5;

    public function __construct(public int $campaignId) {}

    public function handle(): void
    {
        $campaign = Campaign::find($this->campaignId);
        if (! $campaign || $campaign->status !== Campaign::APPROVED) {
            return; // draft (not approved), already sent, or gone: do nothing
        }

        foreach ($campaign->recipients()->where('participants.brand_id', $campaign->brand_id)->get() as $p) {
            DB::table('message_logs')->insertOrIgnore([
                'campaign_id' => $campaign->id,
                'participant_id' => $p->id,
                'to_email' => $p->email,
                'subject' => $campaign->subject,
                'body' => str_replace('{name}', explode(' ', $p->name)[0], $campaign->message),
                'sent_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        Campaign::where('id', $campaign->id)->where('status', Campaign::APPROVED)
            ->update(['status' => Campaign::SENT, 'sent_at' => now()]);
    }
}
