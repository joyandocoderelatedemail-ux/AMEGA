<?php

use App\Models\Conversation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function guestToken(): string
{
    return 'gst_'.Str::random(24);
}

test('a guest cannot chat without giving a name and email', function () {
    $token = guestToken();

    $this->postJson('/chat/send', ['guest_token' => $token, 'message' => 'Hello'])
        ->assertStatus(422)
        ->assertJson(['success' => false, 'needs_details' => true]);

    $this->postJson('/chat/send', ['guest_token' => $token, 'message' => 'Hello', 'guest_name' => 'Juan'])
        ->assertStatus(422);

    $this->postJson('/chat/request-agent', ['guest_token' => $token])
        ->assertStatus(422);

    expect(Conversation::where('guest_token', $token)->first()->messages()->count())->toBe(0);
});

test('a guest who gives a name and email can chat', function () {
    $token = guestToken();

    $this->postJson('/chat/send', [
        'guest_token' => $token,
        'message' => 'Hello',
        'guest_name' => 'Juan Dela Cruz',
        'guest_email' => 'juan@gmail.com',
    ])->assertOk()->assertJson(['success' => true]);

    $conversation = Conversation::where('guest_token', $token)->firstOrFail();

    expect($conversation->guest_name)->toBe('Juan Dela Cruz')
        ->and($conversation->guest_email)->toBe('juan@gmail.com');

    // Given once at the start, the details stay on the conversation.
    $this->postJson('/chat/send', ['guest_token' => $token, 'message' => 'Are you there?'])->assertOk();
    $this->postJson('/chat/request-agent', ['guest_token' => $token])->assertOk();
});

test('a signed-in visitor is already known and can chat straight away', function () {
    $client = User::factory()->create(['role' => 'client']);

    $this->actingAs($client)
        ->postJson('/chat/send', ['guest_token' => guestToken(), 'message' => 'Hello'])
        ->assertOk();
});

test('the chat asks for a name and email before the first message', function () {
    $html = $this->get(route('home'))->assertOk()->getContent();

    expect($html)->toContain('@submit.prevent="startChat()"')
        ->and($html)->toContain('autocomplete="name"')
        ->and($html)->toContain('autocomplete="email"')
        ->and($html)->not->toContain('Your Contact Details (Optional)');
});

test('a quick question saves its auto-reply so agents see it', function () {
    $token = guestToken();
    $quick = config('chat.quick_questions')[0];

    $response = $this->postJson('/chat/send', [
        'guest_token' => $token,
        'message' => $quick['question'],
        'quick_question_id' => $quick['id'],
        'guest_name' => 'Rona Magat',
        'guest_email' => 'rona@gmail.com',
    ])->assertOk();

    $messages = Conversation::where('guest_token', $token)->firstOrFail()->messages()->orderBy('id')->get();

    expect($messages)->toHaveCount(2)
        ->and($messages[1]->sender_type)->toBe('admin')
        ->and($messages[1]->message)->toBe($quick['reply'])
        ->and($messages[1]->sender_name)->toBe('Auto-reply')
        ->and($response->json('reply.id'))->toBe($messages[1]->id);

    // A typed message, or an unknown id, gets no canned answer.
    $this->postJson('/chat/send', ['guest_token' => $token, 'message' => 'Hi', 'quick_question_id' => 999])
        ->assertOk()->assertJson(['reply' => null]);
});

test('a chat window opened but never written in is not listed for the staff', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $silent = guestToken();
    $talking = guestToken();

    // Opening the chat saves a conversation; only one of the two guests writes.
    $this->postJson('/chat/init', ['guest_token' => $silent])->assertOk();
    $this->postJson('/chat/init', ['guest_token' => $talking])->assertOk();
    $this->postJson('/chat/send', ['guest_token' => $talking, 'message' => 'Hello', 'guest_name' => 'Juan Dela Cruz', 'guest_email' => 'juan@gmail.com'])->assertOk();

    $response = $this->actingAs($admin)->getJson(route('admin.chats.index'))->assertOk();
    $listed = collect($response->json('conversations'))->pluck('id');

    expect($listed->all())->toBe([Conversation::where('guest_token', $talking)->value('id')])
        ->and($response->json('stats.total'))->toBe(1)
        ->and(Conversation::count())->toBe(2);
});
