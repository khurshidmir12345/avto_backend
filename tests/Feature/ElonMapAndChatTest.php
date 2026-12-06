<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\MoshinaElon;
use App\Models\User;
use App\Services\MoshinaElonService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ElonMapAndChatTest extends TestCase
{
    use RefreshDatabase;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->category = Category::create(['name' => 'Yengil', 'slug' => 'yengil', 'is_active' => true]);
    }

    private function user(string $phone): User
    {
        return User::create([
            'name' => 'U' . $phone,
            'phone' => $phone,
            'phone_verified_at' => now(),
            'welcome_bonus_received' => true,
        ]);
    }

    private function elon(User $owner, array $attrs = []): MoshinaElon
    {
        return MoshinaElon::create(array_merge([
            'user_id' => $owner->id,
            'category_id' => $this->category->id,
            'marka' => 'Chevrolet',
            'model' => 'Malibu',
            'yil' => 2020,
            'probeg' => 50000,
            'narx' => 25000,
            'valyuta' => 'USD',
            'yoqilgi_turi' => 'benzin',
            'uzatish_qutisi' => 'avtomat',
            'shahar' => "Farg'ona",
            'telefon' => '998901112233',
            'holati' => 'active',
        ], $attrs));
    }

    public function test_map_returns_only_active_located_elons_inside_bbox(): void
    {
        $owner = $this->user('998900000001');
        $inside = $this->elon($owner, ['latitude' => 40.38, 'longitude' => 71.78, 'rang' => 'oq']);
        $this->elon($owner, ['latitude' => 41.31, 'longitude' => 69.24]);              // bbox tashqarisida
        $this->elon($owner, ['latitude' => 40.39, 'longitude' => 71.79, 'holati' => 'sold']);
        $this->elon($owner);                                                            // joyi yo'q

        $res = $this->getJson('/api/elonlar/map?min_lat=40&max_lat=41&min_lng=71&max_lng=72')
            ->assertOk()
            ->assertJsonPath('truncated', false)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $inside->id)
            ->assertJsonPath('data.0.rang', 'oq')
            ->assertJsonPath('data.0.approx', false);

        $this->assertEqualsWithDelta(40.38, $res->json('data.0.lat'), 0.0001);
    }

    public function test_map_applies_listing_filters(): void
    {
        $owner = $this->user('998900000001');
        $this->elon($owner, ['latitude' => 40.38, 'longitude' => 71.78, 'narx' => 5000]);
        $cheap = $this->elon($owner, ['latitude' => 40.38, 'longitude' => 71.78, 'narx' => 3000]);

        $this->getJson('/api/elonlar/map?narx_max=4000')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $cheap->id);
    }

    public function test_exact_location_is_saved_and_returned(): void
    {
        $owner = $this->user('998900000001');
        $elon = app(MoshinaElonService::class)->update($this->elon($owner), [
            'latitude' => 40.5281234,
            'longitude' => 70.9431234,
            'location_address' => "Qo'qon avtobozori",
        ]);

        $this->getJson("/api/elonlar/{$elon->id}")
            ->assertOk()
            ->assertJsonPath('elon.location.address', "Qo'qon avtobozori")
            ->assertJsonPath('elon.location.approx', false);
    }

    public function test_listing_without_location_gets_approximate_point_from_city(): void
    {
        $owner = $this->user('998900000001');
        $elon = app(MoshinaElonService::class)->update($this->elon($owner), ['shahar' => 'quqon shaxar']);

        $this->assertTrue($elon->location_approx);
        $this->assertEqualsWithDelta(40.528, $elon->latitude, 0.01);
    }

    public function test_exact_location_is_not_overwritten_by_city_change(): void
    {
        $owner = $this->user('998900000001');
        $service = app(MoshinaElonService::class);
        $elon = $service->update($this->elon($owner), ['latitude' => 40.1, 'longitude' => 71.1]);
        $elon = $service->update($elon, ['shahar' => 'Namangan']);

        $this->assertFalse($elon->location_approx);
        $this->assertEqualsWithDelta(40.1, $elon->latitude, 0.0001);
    }

    public function test_message_can_reference_listing_and_both_sides_see_it(): void
    {
        $seller = $this->user('998900000001');
        $buyer = $this->user('998900000002');
        $elon = $this->elon($seller);
        $conv = Conversation::findOrCreateBetween($seller->id, $buyer->id);

        Sanctum::actingAs($buyer);
        $this->postJson("/api/chat/conversations/{$conv->id}/messages", [
            'body' => 'Hali sotilmadimi?',
            'elon_id' => $elon->id,
        ])->assertCreated()
            ->assertJsonPath('data.elon.id', $elon->id)
            ->assertJsonPath('data.elon.marka', 'Chevrolet');

        Sanctum::actingAs($seller);
        $this->getJson("/api/chat/conversations/{$conv->id}/messages")
            ->assertOk()
            ->assertJsonPath('data.0.elon.model', 'Malibu');

        $this->getJson('/api/chat/conversations')
            ->assertOk()
            ->assertJsonPath('data.0.last_elon.id', $elon->id)
            ->assertJsonPath('data.0.unread_count', 0);
    }

    public function test_cannot_reference_listing_of_a_third_user(): void
    {
        $a = $this->user('998900000001');
        $b = $this->user('998900000002');
        $stranger = $this->user('998900000003');
        $conv = Conversation::findOrCreateBetween($a->id, $b->id);

        Sanctum::actingAs($a);
        $this->postJson("/api/chat/conversations/{$conv->id}/messages", [
            'body' => 'salom',
            'elon_id' => $this->elon($stranger)->id,
        ])->assertStatus(422);

        $this->assertSame(0, Message::count());
    }

    public function test_unread_count_and_bulk_read(): void
    {
        $a = $this->user('998900000001');
        $b = $this->user('998900000002');
        $conv = Conversation::findOrCreateBetween($a->id, $b->id);
        foreach (range(1, 3) as $i) {
            Message::create(['conversation_id' => $conv->id, 'sender_id' => $b->id, 'body' => "m$i", 'type' => 'text']);
        }

        Sanctum::actingAs($a);
        $this->getJson('/api/chat/conversations')->assertJsonPath('data.0.unread_count', 3);
        $this->getJson("/api/chat/conversations/{$conv->id}/messages")->assertOk();
        $this->getJson('/api/chat/conversations')->assertJsonPath('data.0.unread_count', 0);
    }
}
