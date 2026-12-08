<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\User;
use App\Support\Tariffs\Tariffs;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MetrikaConversionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.yandex_metrika.token' => 'metrika-token', 'services.yandex_metrika.counter_id' => '555']);
        Http::fake(['api-metrika.yandex.net/*' => Http::response(['uploading' => ['id' => 1]])]);
    }

    /**
     * @param  array<string, mixed>  $tracking
     */
    private function register(array $tracking): void
    {
        $this->postJson('/api/register', [
            'name' => 'Test User',
            'email' => 'visitor@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            ...$tracking,
        ])->assertCreated();
    }

    public function test_registration_uploads_a_conversion_matched_by_the_metrika_client_id(): void
    {
        $this->register(['ym_client_id' => '1765000000123456', 'yclid' => '998877']);

        $this->assertDatabaseHas('users', ['email' => 'visitor@example.com', 'ym_client_id' => '1765000000123456', 'yclid' => '998877']);
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api-metrika.yandex.net/management/v1/counter/555/offline_conversions/upload?client_id_type=CLIENT_ID'
            && $request->hasHeader('Authorization', 'OAuth metrika-token')
            && str_contains($request->body(), "ClientId,Target,DateTime\n1765000000123456,registration,"));
    }

    public function test_registration_falls_back_to_the_direct_click_id_when_there_is_no_client_id(): void
    {
        $this->register(['yclid' => '998877']);

        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), 'client_id_type=YCLID')
            && str_contains($request->body(), "Yclid,Target,DateTime\n998877,registration,"));
    }

    public function test_registration_without_visit_ids_uploads_nothing(): void
    {
        $this->register(['ym_client_id' => 'not-a-number', 'yclid' => ['998877']]);

        $this->assertDatabaseHas('users', ['email' => 'visitor@example.com', 'ym_client_id' => null, 'yclid' => null]);
        Http::assertNothingSent();
    }

    public function test_nothing_is_uploaded_when_the_metrika_token_is_not_configured(): void
    {
        config(['services.yandex_metrika.token' => null]);

        $this->register(['ym_client_id' => '1765000000123456']);

        Http::assertNothingSent();
    }

    public function test_confirmed_payment_uploads_a_purchase_conversion_with_its_amount(): void
    {
        $user = User::factory()->create(['ym_client_id' => '1765000000123456']);
        $payment = Payment::factory()->create(['user_id' => $user->id, 'amount' => 1790, 'plan_code' => 'plus']);

        app(Tariffs::class)->confirm($payment);

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => str_contains($request->body(), "ClientId,Target,DateTime,Price,Currency\n1765000000123456,tariff_purchase,")
            && str_contains($request->body(), ',1790,RUB'));
    }

    public function test_plan_change_fully_covered_by_credit_is_not_a_purchase(): void
    {
        $user = User::factory()->create(['ym_client_id' => '1765000000123456']);
        $payment = Payment::factory()->create(['user_id' => $user->id, 'amount' => 0]);

        app(Tariffs::class)->confirm($payment);

        Http::assertNothingSent();
    }
}
