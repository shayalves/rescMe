<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Message;
use App\Models\MessageDelivery;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MessageTest extends TestCase
{
    use RefreshDatabase;

    public function test_message_routes_require_authentication(): void
    {
        $message = Message::factory()->create();

        $this->getJson('/api/messages')->assertUnauthorized();
        $this->postJson('/api/messages', [])->assertUnauthorized();
        $this->getJson("/api/messages/{$message->id}")->assertUnauthorized();
        $this->patchJson("/api/messages/{$message->id}", [])->assertUnauthorized();
        $this->deleteJson("/api/messages/{$message->id}")->assertUnauthorized();
        $this->postJson("/api/messages/{$message->id}/cancel")->assertUnauthorized();
    }

    public function test_user_can_list_only_their_messages(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $message = Message::factory()->create(['user_id' => $user->id]);
        Message::factory()->create(['user_id' => $otherUser->id]);

        Sanctum::actingAs($user);

        $response = $this->getJson('/api/messages');

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $message->id);
    }

    public function test_user_can_create_a_message(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $response = $this->postJson('/api/messages', [
            'title' => 'Found dog',
            'content' => 'A dog was found near the park.',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.title', 'Found dog')
            ->assertJsonPath('data.content', 'A dog was found near the park.')
            ->assertJsonPath('data.user_id', $user->id);

        $this->assertDatabaseHas('messages', [
            'id' => $response->json('data.id'),
            'user_id' => $user->id,
            'title' => 'Found dog',
        ]);
    }

    public function test_message_creation_requires_title_and_content(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $response = $this->postJson('/api/messages', []);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['title', 'content']);
        $this->assertDatabaseCount('messages', 0);
    }

    public function test_user_can_view_and_update_their_message(): void
    {
        $user = User::factory()->create();
        $message = Message::factory()->create(['user_id' => $user->id]);
        Sanctum::actingAs($user);

        $this->getJson("/api/messages/{$message->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $message->id);

        $this->patchJson("/api/messages/{$message->id}", [
            'title' => 'Updated title',
        ])->assertOk()
            ->assertJsonPath('data.title', 'Updated title');

        $this->assertDatabaseHas('messages', [
            'id' => $message->id,
            'title' => 'Updated title',
        ]);
    }

    public function test_user_can_cancel_their_message(): void
    {
        $user = User::factory()->create();
        $message = Message::factory()->for($user)->create();
        Sanctum::actingAs($user);

        $response = $this->postJson("/api/messages/{$message->id}/cancel");

        $response->assertOk()
            ->assertJsonPath('data.id', $message->id)
            ->assertJsonPath('data.status', Message::STATUS_CANCELED);
        $this->assertDatabaseHas('messages', [
            'id' => $message->id,
            'status' => Message::STATUS_CANCELED,
        ]);
        $this->assertNotNull($response->json('data.canceled_at'));
        $this->assertNotNull($message->fresh()->canceled_at);
    }

    public function test_user_cannot_edit_cancelled_message(): void
    {
        $user = User::factory()->create();
        $message = Message::factory()->for($user)->create(['status' => Message::STATUS_CANCELED]);
        Sanctum::actingAs($user);

        $response = $this->patchJson("/api/messages/{$message->id}", [
            'title' => 'Should not change',
        ]);

        $response->assertForbidden();
        $this->assertDatabaseHas('messages', [
            'id' => $message->id,
            'title' => $message->title,
            'status' => Message::STATUS_CANCELED,
        ]);
    }

    public function test_message_being_sent_cannot_be_cancelled_or_deleted(): void
    {
        $user = User::factory()->create();
        $message = Message::factory()->for($user)->create(['status' => Message::STATUS_SENDING]);
        Sanctum::actingAs($user);

        $this->postJson("/api/messages/{$message->id}/cancel")->assertConflict();
        $this->deleteJson("/api/messages/{$message->id}")->assertConflict();

        $this->assertSame(Message::STATUS_SENDING, $message->fresh()->status);
    }

    public function test_user_cannot_set_delivery_status_manually(): void
    {
        $user = User::factory()->create();
        $message = Message::factory()->for($user)->create(['status' => Message::STATUS_ACTIVE]);
        Sanctum::actingAs($user);

        $this->patchJson("/api/messages/{$message->id}", ['status' => Message::STATUS_SENT])
            ->assertUnprocessable()->assertJsonValidationErrors('status');

        $this->assertSame(Message::STATUS_ACTIVE, $message->fresh()->status);
    }

    public function test_message_details_include_delivery_status_without_destination(): void
    {
        $user = User::factory()->create();
        $message = Message::factory()->for($user)->create(['status' => Message::STATUS_SENDING]);
        $contact = Contact::factory()->create(['user_id' => $user->id]);
        $delivery = $message->deliveries()->create([
            'contact_id' => $contact->id,
            'channel' => 'email',
            'destination' => 'private@example.com',
            'status' => MessageDelivery::Accepted,
        ]);
        Sanctum::actingAs($user);

        $this->getJson("/api/messages/{$message->id}")
            ->assertOk()
            ->assertJsonPath('data.deliveries.0.id', $delivery->id)
            ->assertJsonPath('data.deliveries.0.status', MessageDelivery::Accepted)
            ->assertJsonMissingPath('data.deliveries.0.destination');
    }

    public function test_user_can_delete_their_message(): void
    {
        $user = User::factory()->create();
        $message = Message::factory()->create(['user_id' => $user->id]);
        Sanctum::actingAs($user);

        $this->deleteJson("/api/messages/{$message->id}")
            ->assertOk()
            ->assertJson(['message' => 'Message deleted successfully']);

        $this->assertSoftDeleted($message);
    }

    public function test_message_contacts_can_be_set_on_create_and_update(): void
    {
        $user = User::factory()->create();
        $first = Contact::factory()->create(['user_id' => $user->id]);
        $second = Contact::factory()->create(['user_id' => $user->id]);
        Sanctum::actingAs($user);

        $response = $this->postJson('/api/messages', [
            'title' => 'Help',
            'content' => 'Need help',
            'contact_ids' => [$first->id],
        ])->assertCreated()->assertJsonCount(1, 'data.contacts');

        $id = $response->json('data.id');

        $this->patchJson("/api/messages/{$id}", ['contact_ids' => [$first->id, $second->id]])
            ->assertOk()->assertJsonCount(2, 'data.contacts');
        $this->patchJson("/api/messages/{$id}", ['title' => 'Renamed'])
            ->assertOk()->assertJsonCount(2, 'data.contacts');
        $this->patchJson("/api/messages/{$id}", ['contact_ids' => [$second->id]])
            ->assertOk()->assertJsonCount(1, 'data.contacts');
    }

    public function test_message_rejects_contacts_of_other_users(): void
    {
        $user = User::factory()->create();
        $foreign = Contact::factory()->create(['user_id' => User::factory()->create()->id]);
        Sanctum::actingAs($user);

        $this->postJson('/api/messages', [
            'title' => 'Help',
            'content' => 'Need help',
            'contact_ids' => [$foreign->id],
        ])->assertUnprocessable()->assertJsonValidationErrors('contact_ids.0');
    }
}
