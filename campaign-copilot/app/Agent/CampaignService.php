<?php

namespace App\Agent;

use App\Jobs\SendCampaignJob;
use App\Models\Campaign;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class CampaignService
{
    public function createDraft(User $admin, string $name, string $subject, string $message, Builder $recipients): Campaign
    {
        return DB::transaction(function () use ($admin, $name, $subject, $message, $recipients) {
            $campaign = Campaign::create([
                'brand_id' => $admin->brand_id,
                'created_by' => $admin->id,
                'name' => $name,
                'subject' => $subject,
                'message' => $message,
                'status' => Campaign::DRAFT,
            ]);
            $campaign->recipients()->attach($recipients->pluck('participants.id')->all());

            return $campaign;
        });
    }

    /**
     * Human approval. The draft -> approved flip is a single atomic UPDATE, so two clicks
     * (or two requests) cannot both win and cannot queue the job twice.
     */
    public function approve(Campaign $campaign, User $admin): bool
    {
        $won = Campaign::where('id', $campaign->id)
            ->where('brand_id', $admin->brand_id)
            ->where('status', Campaign::DRAFT)
            ->update(['status' => Campaign::APPROVED, 'approved_by' => $admin->id, 'approved_at' => now()]);

        if ($won) {
            SendCampaignJob::dispatch($campaign->id);
        }

        return (bool) $won;
    }
}
