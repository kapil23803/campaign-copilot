<?php

namespace App\Agent;

use App\Models\Brand;
use App\Models\Participant;
use Illuminate\Database\Eloquent\Builder;

/**
 * Turns the model's filter arguments into a query that is ALWAYS scoped to one brand.
 * The model never supplies a brand id; ids it supplies (event, campaign) are looked up
 * inside the brand, so another brand's ids simply "don't exist".
 */
class ParticipantFilter
{
    public static function schema(): array
    {
        return [
            'event_id' => ['type' => 'integer', 'description' => 'Event id from list_events. Only used together with attended and/or reviewed.'],
            'attended' => ['type' => 'boolean', 'description' => 'true = attended the event, false = did not attend. Needs event_id.'],
            'reviewed' => ['type' => 'boolean', 'description' => 'true = left a review for the event, false = has not. Needs event_id.'],
            'campaign_id' => ['type' => 'integer', 'description' => 'A previous campaign id. Use with received.'],
            'received' => ['type' => 'boolean', 'description' => 'true (default) = got that campaign, false = did not. Needs campaign_id.'],
            'query' => ['type' => 'string', 'description' => 'Text to match in name, email or notes.'],
        ];
    }

    public static function query(Brand $brand, array $a): Builder
    {
        $q = Participant::query()->where('brand_id', $brand->id);
        $applied = false;

        $attended = self::bool($a, 'attended');
        $reviewed = self::bool($a, 'reviewed');

        if (isset($a['event_id'])) {
            $event = $brand->events()->find((int) $a['event_id']);
            if (! $event) {
                throw new ToolException('Event not found for this brand. Call list_events.');
            }
            if ($attended === null && $reviewed === null) {
                throw new ToolException('event_id needs attended and/or reviewed.');
            }
            if ($attended !== null) {
                $cond = fn ($x) => $x->where('event_id', $event->id)->where('attended', true);
                $attended ? $q->whereHas('attendances', $cond) : $q->whereDoesntHave('attendances', $cond);
                $applied = true;
            }
            if ($reviewed !== null) {
                $cond = fn ($x) => $x->where('event_id', $event->id);
                $reviewed ? $q->whereHas('reviews', $cond) : $q->whereDoesntHave('reviews', $cond);
                $applied = true;
            }
        } elseif ($attended !== null || $reviewed !== null) {
            throw new ToolException('attended/reviewed need an event_id. Call list_events first.');
        }

        if (isset($a['campaign_id'])) {
            $campaign = $brand->campaigns()->find((int) $a['campaign_id']);
            if (! $campaign) {
                throw new ToolException('Campaign not found for this brand.');
            }
            $received = self::bool($a, 'received') ?? true;
            $cond = fn ($x) => $x->where('campaign_id', $campaign->id);
            $received ? $q->whereHas('messageLogs', $cond) : $q->whereDoesntHave('messageLogs', $cond);
            $applied = true;
        }

        if (! empty($a['query']) && is_string($a['query'])) {
            $like = '%' . addcslashes($a['query'], '%_\\') . '%';
            $q->where(fn ($x) => $x->where('name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('notes', 'like', $like));
            $applied = true;
        }

        if (! $applied) {
            // Deliberate: no filter must never mean "everyone". Make the agent ask instead.
            throw new ToolException('No recipient filter given. Ask the admin exactly who should be included.');
        }

        return $q;
    }

    private static function bool(array $a, string $key): ?bool
    {
        return array_key_exists($key, $a) ? filter_var($a[$key], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) : null;
    }
}
