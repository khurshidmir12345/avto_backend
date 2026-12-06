<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\MoshinaElon;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SimplifiedElonCreateTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private array $payload;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $category = Category::create(['name' => 'Yengil', 'slug' => 'yengil', 'is_active' => true]);
        $this->user = User::create([
            'name' => 'Sotuvchi',
            'phone' => '998900000001',
            'phone_verified_at' => now(),
            'welcome_bonus_received' => true,
        ]);
        $this->user->forceFill(['balance' => 100_000])->save();
        Sanctum::actingAs($this->user);

        // Yangi ilova yuboradigan eng kam ma'lumot
        $this->payload = [
            'category_id' => $category->id,
            'marka' => 'Chevrolet Cobalt',
            'yil' => 2021,
            'probeg' => 45000,
            'narx' => 11500,
            'valyuta' => 'USD',
            'telefon' => '998901112233',
            'latitude' => 40.531,
            'longitude' => 70.949,
        ];
    }

    public function test_creates_elon_without_city_fuel_and_gearbox(): void
    {
        $this->postJson('/api/elonlar', $this->payload + ['tavsif' => 'Rangi oq, gaz-benzin, avtomat'])
            ->assertCreated()
            ->assertJsonPath('elon.marka', 'Chevrolet Cobalt')
            ->assertJsonPath('elon.shahar', "Qo'qon")      // xaritadagi joyga eng yaqin shahar
            ->assertJsonPath('elon.rang', 'Oq')            // izohdan topilgan rang
            ->assertJsonPath('elon.yoqilgi_turi', null)
            ->assertJsonPath('elon.uzatish_qutisi', null);

        $this->assertSame(75_000, $this->user->fresh()->balance);
    }

    public function test_color_is_not_guessed_from_part_of_a_word(): void
    {
        $this->postJson('/api/elonlar', $this->payload + ['tavsif' => "Kraskasi toza, yoqilg'i gaz"])
            ->assertCreated()
            ->assertJsonPath('elon.rang', null);
    }

    public function test_location_or_city_is_required(): void
    {
        unset($this->payload['latitude'], $this->payload['longitude']);

        $this->postJson('/api/elonlar', $this->payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors('shahar');
    }

    public function test_old_app_payload_still_works(): void
    {
        unset($this->payload['latitude'], $this->payload['longitude']);

        $this->postJson('/api/elonlar', $this->payload + [
            'model' => 'LTZ',
            'shahar' => 'Andijon',
            'yoqilgi_turi' => 'benzin',
            'uzatish_qutisi' => 'avtomat',
            'bank_kredit' => false,
            'general' => false,
        ])->assertCreated()->assertJsonPath('elon.shahar', 'Andijon');
    }

    public function test_same_car_cannot_be_posted_twice_and_is_not_charged(): void
    {
        $first = $this->postJson('/api/elonlar', $this->payload)->assertCreated()->json('elon.id');

        // Boshqacha yozilish va boshqa narx — baribir o'sha mashina
        $this->postJson('/api/elonlar', ['marka' => ' chevrolet  COBALT ', 'narx' => 11000] + $this->payload)
            ->assertStatus(409)
            ->assertJsonPath('code', 'duplicate_elon')
            ->assertJsonPath('existing_id', $first);

        $this->assertSame(1, MoshinaElon::count());
        $this->assertSame(75_000, $this->user->fresh()->balance);
    }

    public function test_car_can_be_posted_again_after_previous_elon_is_closed(): void
    {
        $first = $this->postJson('/api/elonlar', $this->payload)->assertCreated()->json('elon.id');
        MoshinaElon::find($first)->update(['holati' => 'sold']);

        $this->postJson('/api/elonlar', $this->payload)->assertCreated();
    }

    public function test_different_car_of_same_owner_is_allowed(): void
    {
        $this->postJson('/api/elonlar', $this->payload)->assertCreated();
        $this->postJson('/api/elonlar', ['probeg' => 90000] + $this->payload)->assertCreated();
    }
}
