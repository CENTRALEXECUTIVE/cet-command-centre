<?php

namespace Tests\Feature;

use App\Models\PhoneCall;
use App\Models\User;
use App\Services\Ai\AnthropicService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Test Sophie: type as a caller, see her real replies, nothing real happens (29 Nov 2026). */
class TestSophieTest extends TestCase
{
    use RefreshDatabase;

    private function fakeAi(array $content): void
    {
        $this->app->instance(AnthropicService::class, new class($content) extends AnthropicService {
            public function __construct(private array $c) {}

            public function chat(array $messages, ?string $system = null, array $tools = [], array $options = []): ?array
            {
                return ['content' => $this->c];
            }
        });
    }

    public function test_a_test_conversation_shows_sophies_reply_and_is_never_a_real_call(): void
    {
        $this->fakeAi([['type' => 'text', 'text' => 'Of course, where are you travelling from?']]);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('phone-calls.test'))->assertOk()->assertSee('Test Sophie')->assertSee('virtual assistant');
        $this->actingAs($admin)->post(route('phone-calls.test.say'), ['message' => 'I need a quote'])->assertRedirect(route('phone-calls.test'));
        $this->actingAs($admin)->get(route('phone-calls.test'))->assertSee('I need a quote')->assertSee('where are you travelling from');

        $call = PhoneCall::first();
        $this->assertStringStartsWith('test-', $call->call_sid);
        $this->assertFalse((bool) $call->needs_action);
        $this->actingAs($admin)->get(route('phone-calls.index'))->assertDontSee('I need a quote');
    }

    public function test_a_transfer_in_test_mode_places_no_call(): void
    {
        $this->fakeAi([['type' => 'tool_use', 'id' => 't1', 'name' => 'transfer_to_person', 'input' => ['reason' => 'complaint']],
            ['type' => 'text', 'text' => 'Let me put you through.']]);
        config(['cet.ai_voice.transfer' => '+447000000001']);
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->post(route('phone-calls.test.say'), ['message' => 'I want to complain']);
        $this->actingAs($admin)->get(route('phone-calls.test'))->assertSee('No real call placed');
    }

    public function test_starting_again_with_the_passenger_line_scenario(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->post(route('phone-calls.test.reset'), ['scenario' => 'masked-customer']);
        $this->actingAs($admin)->get(route('phone-calls.test'))->assertSee('help you reach your driver');
    }

    public function test_drivers_cannot_use_it(): void
    {
        $this->actingAs(User::factory()->driver()->create())->get(route('phone-calls.test'))->assertForbidden();
    }

    public function test_when_the_ai_does_not_answer_the_test_page_says_why(): void
    {
        config(['services.anthropic.key' => null]);
        $admin = \App\Models\User::factory()->admin()->create();
        $this->actingAs($admin)->post(route('phone-calls.test.say'), ['message' => 'How much is a minibus to Manchester Airport'])->assertRedirect();
        $this->actingAs($admin)->get(route('phone-calls.test'))
            ->assertSee('trouble on the line')->assertSee('the AI did not answer. Reason: No AI key is set');
    }
}
