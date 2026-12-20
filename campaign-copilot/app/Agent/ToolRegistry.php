<?php

namespace App\Agent;

use App\Jobs\SendCampaignJob;
use App\Models\Brand;
use App\Models\Campaign;
use App\Models\ToolCall;
use App\Models\User;

/**
 * The only things the model can do. Every call is audited, scoped to the admin's brand,
 * and none of them can approve anything (approval is a button only the admin has).
 */
class ToolRegistry
{
    public function __construct(private CampaignService $campaigns) {}

    public function definitions(): array
    {
        $fn = fn (string $name, string $desc, array $props, array $required = []) => [
            'type' => 'function',
            'function' => [
                'name' => $name,
                'description' => $desc,
                'parameters' => ['type' => 'object', 'properties' => (object) $props, 'required' => $required],
            ],
        ];

        return [
            $fn('list_events', 'List this brand\'s events (id, title, date). Use it to resolve phrases like "last week\'s webinar".', []),
            $fn('search_participants', 'Count and list participants matching a filter. Read-only.', ParticipantFilter::schema()),
            $fn('create_campaign_draft', 'Create a DRAFT campaign for participants matching the filter. Nothing is sent; the admin must approve it. You may use {name} in the message for the first name.', [
                'name' => ['type' => 'string', 'description' => 'Short internal campaign name'],
                'subject' => ['type' => 'string'],
                'message' => ['type' => 'string'],
            ] + ParticipantFilter::schema(), ['name', 'subject', 'message']),
            $fn('get_campaign_stats', 'Recipient and delivery numbers for a campaign. Without campaign_id: the most recent sent campaign.', [
                'campaign_id' => ['type' => 'integer'],
            ]),
            $fn('send_campaign', 'Send a campaign. Only works once the admin has approved it; for a draft it just reports that approval is pending.', [
                'campaign_id' => ['type' => 'integer'],
            ], ['campaign_id']),
        ];
    }

    public function run(User $admin, string $tool, array $args, ?string $request = null): array
    {
        $log = ToolCall::create([
            'user_id' => $admin->id,
            'brand_id' => $admin->brand_id,
            'request' => $request,
            'tool' => $tool,
            'arguments' => $args,
        ]);

        try {
            $brand = $admin->brand ?? throw new ToolException('This admin has no brand.');

            $result = match ($tool) {
                'list_events' => $this->listEvents($brand),
                'search_participants' => $this->search($brand, $args),
                'create_campaign_draft' => $this->draft($admin, $brand, $args),
                'get_campaign_stats' => $this->stats($brand, $args),
                'send_campaign' => $this->send($brand, $args),
                default => throw new ToolException("Unknown tool '$tool'."),
            };
            $log->update(['result' => $result, 'is_error' => false]);

            return $result;
        } catch (ToolException $e) {
            $result = ['error' => $e->getMessage()];
        } catch (\Throwable $e) {
            report($e);
            $result = ['error' => 'Internal error while running the tool.'];
        }

        $log->update(['result' => $result, 'is_error' => true]);

        return $result;
    }

    private function listEvents(Brand $brand): array
    {
        return ['today' => now()->toDateString(), 'events' => $brand->events()->orderByDesc('date')->get()
            ->map(fn ($e) => ['id' => $e->id, 'title' => $e->title, 'date' => $e->date->toDateString()])->all()];
    }

    private function search(Brand $brand, array $a): array
    {
        $q = ParticipantFilter::query($brand, $a);
        $total = (clone $q)->count();
        // Names/emails only; notes are never sent to the model.
        $rows = $q->orderBy('name')->limit(25)->get(['id', 'name', 'email'])->toArray();

        return ['total' => $total, 'shown' => count($rows), 'participants' => $rows];
    }

    private function draft(User $admin, Brand $brand, array $a): array
    {
        foreach (['name', 'subject', 'message'] as $field) {
            if (! isset($a[$field]) || ! is_string($a[$field]) || trim($a[$field]) === '') {
                throw new ToolException("Missing '$field'.");
            }
        }
        $q = ParticipantFilter::query($brand, $a);
        if ((clone $q)->count() === 0) {
            throw new ToolException('No participants match that filter, so no draft was created.');
        }

        $c = $this->campaigns->createDraft($admin, trim($a['name']), trim($a['subject']), trim($a['message']), $q);

        return [
            'campaign_id' => $c->id,
            'status' => $c->status,
            'recipient_count' => $c->recipients()->count(),
            'sample_recipients' => $c->recipients()->orderBy('name')->limit(5)->pluck('name')->all(),
            'note' => 'DRAFT ONLY. Nothing has been sent. Tell the admin to review it and press Approve in the campaigns panel.',
        ];
    }

    private function stats(Brand $brand, array $a): array
    {
        $c = isset($a['campaign_id'])
            ? $brand->campaigns()->find((int) $a['campaign_id'])
            : ($brand->campaigns()->where('status', Campaign::SENT)->latest('id')->first() ?? $brand->campaigns()->latest('id')->first());
        if (! $c) {
            throw new ToolException('No such campaign for this brand.');
        }

        return [
            'campaign_id' => $c->id,
            'name' => $c->name,
            'status' => $c->status,
            'recipients' => $c->recipients()->count(),
            'delivered' => $c->messageLogs()->count(),
            'sent_at' => $c->sent_at?->toDateTimeString(),
        ];
    }

    private function send(Brand $brand, array $a): array
    {
        $c = $brand->campaigns()->find((int) ($a['campaign_id'] ?? 0)) ?? throw new ToolException('No such campaign for this brand.');

        return match ($c->status) {
            Campaign::DRAFT => ['status' => 'awaiting_approval', 'note' => 'Not sent. Only the admin can approve (Approve button).'],
            Campaign::APPROVED => (function () use ($c) {
                SendCampaignJob::dispatch($c->id); // safe to repeat: the job is idempotent
                return ['status' => 'queued', 'note' => 'Already approved; sending is queued.'];
            })(),
            default => ['status' => 'already_sent', 'sent_at' => $c->sent_at?->toDateTimeString()],
        };
    }
}
