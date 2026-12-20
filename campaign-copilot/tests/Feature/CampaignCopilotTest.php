<?php

namespace Tests\Feature;

use App\Agent\LlmClient;
use App\Jobs\SendCampaignJob;
use App\Models\Attendance;
use App\Models\Brand;
use App\Models\Campaign;
use App\Models\Event;
use App\Models\MessageLog;
use App\Models\Review;
use App\Models\ToolCall;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Support\FakeLlm;
use Tests\TestCase;

/** None of these tests touch a real AI model: the LlmClient is replaced by FakeLlm. */
class CampaignCopilotTest extends TestCase
{
    use RefreshDatabase;

    private User $acme;
    private User $bloom;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->acme = User::where('email', 'admin1@acme.test')->firstOrFail();
        $this->bloom = User::where('email', 'admin1@bloom.test')->firstOrFail();
    }

    private function webinar(User $admin): Event
    {
        return Event::where('brand_id', $admin->brand_id)->orderByDesc('date')->firstOrFail();
    }

    private function chat(User $admin, array $script, string $text = 'hello')
    {
        $fake = new FakeLlm($script);
        $this->app->instance(LlmClient::class, $fake);

        return $this->actingAs($admin)->postJson('/chat', ['message' => $text]);
    }

    private function draftFor(User $admin): Campaign
    {
        $this->chat($admin, [
            FakeLlm::tool('create_campaign_draft', [
                'name' => 'Review ask', 'subject' => 'Review us', 'message' => 'Hi {name}, please review.',
                'event_id' => $this->webinar($admin)->id, 'attended' => true, 'reviewed' => false,
            ]),
            FakeLlm::say('Draft created.'),
        ])->assertOk();

        return Campaign::where('brand_id', $admin->brand_id)->latest('id')->firstOrFail();
    }

    public function test_search_finds_attended_but_not_reviewed_people_only_in_own_brand(): void
    {
        $event = $this->webinar($this->acme);
        $expected = Attendance::where('event_id', $event->id)->where('attended', true)
            ->whereNotIn('participant_id', Review::where('event_id', $event->id)->pluck('participant_id'))
            ->pluck('participant_id')->sort()->values()->all();

        $campaign = $this->draftFor($this->acme);

        $this->assertSame($expected, $campaign->recipients()->pluck('participants.id')->sort()->values()->all());
        $this->assertSame([$this->acme->brand_id], $campaign->recipients()->pluck('brand_id')->unique()->values()->all());
        $this->assertSame(Campaign::DRAFT, $campaign->status);
        $this->assertSame(0, MessageLog::where('campaign_id', $campaign->id)->count(), 'a draft must send nothing');
    }

    public function test_one_brand_cannot_use_or_see_another_brands_data(): void
    {
        $acmeEvent = $this->webinar($this->acme);
        $acmeCampaign = $this->draftFor($this->acme);

        // Bloom admin tries Acme's event id and Acme's campaign id through the agent tools.
        $this->chat($this->bloom, [
            FakeLlm::tool('search_participants', ['event_id' => $acmeEvent->id, 'attended' => true], 'a'),
            FakeLlm::tool('get_campaign_stats', ['campaign_id' => $acmeCampaign->id], 'b'),
            FakeLlm::tool('send_campaign', ['campaign_id' => $acmeCampaign->id], 'c'),
            FakeLlm::say('done'),
        ]);
        $calls = ToolCall::where('brand_id', $this->bloom->brand_id)->get();
        $this->assertCount(3, $calls);
        $this->assertTrue($calls->every->is_error, 'every cross-brand attempt must be rejected');

        // ...and through the HTTP approve endpoint.
        $this->actingAs($this->bloom)->postJson("/campaigns/{$acmeCampaign->id}/approve")->assertNotFound();
        $this->assertSame(Campaign::DRAFT, $acmeCampaign->fresh()->status);

        // Bloom's campaign list never contains Acme's campaigns.
        $ids = collect($this->actingAs($this->bloom)->getJson('/campaigns')->json())->pluck('id');
        $this->assertFalse($ids->contains($acmeCampaign->id));
    }

    public function test_nothing_is_sent_without_approval(): void
    {
        Queue::fake();
        $campaign = $this->draftFor($this->acme);

        // The model tries to send the unapproved draft.
        $this->chat($this->acme, [FakeLlm::tool('send_campaign', ['campaign_id' => $campaign->id]), FakeLlm::say('ok')]);
        Queue::assertNothingPushed();

        // Even if a job were queued by mistake, it refuses to run on a draft.
        (new SendCampaignJob($campaign->id))->handle();
        $this->assertSame(0, MessageLog::where('campaign_id', $campaign->id)->count());
        $this->assertSame(Campaign::DRAFT, $campaign->fresh()->status);
    }

    public function test_approval_queues_once_and_a_retry_never_sends_twice(): void
    {
        Queue::fake();
        $campaign = $this->draftFor($this->acme);
        $n = $campaign->recipients()->count();

        $this->actingAs($this->acme)->postJson("/campaigns/{$campaign->id}/approve")->assertOk()->assertJson(['approved' => true]);
        $this->actingAs($this->acme)->postJson("/campaigns/{$campaign->id}/approve")->assertOk()->assertJson(['approved' => false]);
        Queue::assertPushed(SendCampaignJob::class, 1);

        (new SendCampaignJob($campaign->id))->handle();
        $this->assertSame($n, MessageLog::where('campaign_id', $campaign->id)->count());
        $this->assertSame(Campaign::SENT, $campaign->fresh()->status);

        // Simulated retry / duplicate delivery: still exactly one row per recipient.
        (new SendCampaignJob($campaign->id))->handle();
        $this->assertSame($n, MessageLog::where('campaign_id', $campaign->id)->count());

        // And a partial earlier run is completed without duplicating what was already written.
        $other = $this->draftFor($this->acme);
        $first = $other->recipients()->first();
        $other->update(['status' => Campaign::APPROVED]);
        MessageLog::create(['campaign_id' => $other->id, 'participant_id' => $first->id, 'to_email' => $first->email,
            'subject' => 's', 'body' => 'b', 'sent_at' => now()]);
        (new SendCampaignJob($other->id))->handle();
        $this->assertSame($other->recipients()->count(), MessageLog::where('campaign_id', $other->id)->count());
    }

    public function test_every_tool_call_is_recorded_with_who_what_and_result(): void
    {
        $event = $this->webinar($this->acme);
        $this->chat($this->acme, [
            FakeLlm::tool('search_participants', ['event_id' => $event->id, 'attended' => true]),
            FakeLlm::say('Found them.'),
        ], 'who attended?');

        $call = ToolCall::firstOrFail();
        $this->assertSame($this->acme->id, $call->user_id);
        $this->assertSame($this->acme->brand_id, $call->brand_id);
        $this->assertSame('who attended?', $call->request);
        $this->assertSame('search_participants', $call->tool);
        $this->assertSame($event->id, $call->arguments['event_id']);
        $this->assertGreaterThan(0, $call->result['total']);
        $this->assertFalse($call->is_error);
    }

    public function test_unclear_request_without_recipients_creates_no_draft(): void
    {
        // "Send it to the usual people": a draft with no filter is refused, so the agent has to ask.
        $res = $this->chat($this->acme, [
            FakeLlm::tool('create_campaign_draft', ['name' => 'x', 'subject' => 'y', 'message' => 'z']),
            FakeLlm::say('Who do you mean by "the usual people"?'),
        ], 'Send it to the usual people.');

        $res->assertOk()->assertJsonPath('reply', 'Who do you mean by "the usual people"?');
        $this->assertSame(0, Campaign::where('brand_id', $this->acme->brand_id)->where('name', 'x')->count());
        $this->assertTrue(ToolCall::firstOrFail()->is_error);
    }

    public function test_stats_for_last_sent_campaign(): void
    {
        $this->chat($this->acme, [FakeLlm::tool('get_campaign_stats', []), FakeLlm::say('10 people.')]);
        $r = ToolCall::firstOrFail()->result;
        $this->assertSame('Welcome back', $r['name']);
        $this->assertSame(10, $r['recipients']);
        $this->assertSame(10, $r['delivered']);
    }

    public function test_guests_cannot_use_the_chat(): void
    {
        $this->postJson('/chat', ['message' => 'hi'])->assertUnauthorized();
        $this->getJson('/campaigns')->assertUnauthorized();
    }
}
