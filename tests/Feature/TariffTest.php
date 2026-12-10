<?php

namespace Tests\Feature;

use App\Enums\BlockType;
use App\Enums\PaymentStatus;
use App\Enums\WorkspaceRole;
use App\Jobs\DeliverWebhook;
use App\Models\Form;
use App\Models\FormBlock;
use App\Models\Lead;
use App\Models\Payment;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Tariffs\Invoices;
use App\Support\Tariffs\Tariffs;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class TariffTest extends TestCase
{
    use RefreshDatabase;

    private function tariffs(): Tariffs
    {
        return app(Tariffs::class);
    }

    /**
     * Форма с единственным необязательным к согласию полем телефона.
     *
     * @return array{0: Form, 1: FormBlock}
     */
    private function formWithPhone(User $owner): array
    {
        $form = Form::factory()->for($owner)->withWebhook()->create(['privacy_enabled' => false]);

        return [$form, FormBlock::factory()->for($form)->ofType(BlockType::InputPhone)->create()];
    }

    public function test_new_workspace_is_on_free_plan_and_sees_its_usage_and_prices(): void
    {
        $admin = User::factory()->create();
        $form = Form::factory()->for($admin)->create();
        Form::factory()->for($admin)->archived()->create();
        Lead::factory()->for($form)->count(3)->create();
        Lead::factory()->for($form)->missed()->create();
        Lead::factory()->create();

        $response = $this->actingAs($admin)->getJson('/api/workspace/tariff');

        $response->assertOk()
            ->assertJsonPath('plan', ['code' => 'free', 'name' => 'Демо', 'maxForms' => 2, 'maxLeads' => 10, 'isFree' => true])
            ->assertJsonPath('subscription', null)
            ->assertJsonPath('usage', ['forms' => 1, 'leads' => 3, 'lockedLeads' => 0])
            ->assertJsonPath('canManage', true)
            ->assertJsonCount(7, 'plans')
            ->assertJsonPath('plans.1.code', 'start')
            ->assertJsonPath('plans.1.prices.1', [
                'days' => 180, 'discountPercent' => 10, 'regularTotal' => 4740, 'total' => 4266,
                'per30Days' => 711, 'savingsTotal' => 474, 'credit' => 0, 'amountDue' => 4266,
            ])
            ->assertJsonPath('plans.6.maxLeads', null);
    }

    public function test_member_sees_limits_but_not_payments(): void
    {
        $admin = User::factory()->create();
        $member = User::factory()->member($admin->workspace)->create();
        Payment::factory()->for($admin->workspace)->create();

        $this->actingAs($member)->getJson('/api/workspace/tariff')
            ->assertOk()
            ->assertJsonPath('canManage', false)
            ->assertJsonPath('payments', [])
            ->assertJsonPath('pendingPayment', null);

        $this->postJson('/api/workspace/tariff/payments', ['plan' => 'start', 'days' => 30])->assertForbidden();
        $this->postJson('/api/workspace/tariff/cancel')->assertForbidden();
    }

    public function test_active_forms_over_plan_limit_get_422_on_create_copy_and_unarchive(): void
    {
        $admin = User::factory()->create();
        $member = User::factory()->member($admin->workspace)->create();
        $first = Form::factory()->for($admin)->create();
        Form::factory()->for($member)->create();
        $archived = Form::factory()->for($admin)->archived()->create();
        $message = 'На тарифе «Демо» может быть не больше 2 активных форм. Отправьте лишние в архив или повысьте тариф.';

        $this->actingAs($admin)->postJson('/api/forms')->assertUnprocessable()->assertJsonValidationErrors(['plan' => $message]);
        $this->postJson("/api/forms/{$first->id}/duplicate")->assertUnprocessable()->assertJsonValidationErrors('plan');
        $this->patchJson("/api/forms/{$archived->id}", ['status' => 'active'])->assertUnprocessable()->assertJsonValidationErrors('plan');
        // Правка активной формы под лимит не попадает.
        $this->patchJson("/api/forms/{$first->id}", ['status' => 'active', 'title' => 'Новый'])->assertOk();

        $this->assertSame(3, Form::count());

        $this->patchJson("/api/forms/{$first->id}", ['status' => 'archive'])->assertOk();
        $this->postJson('/api/forms')->assertCreated();
    }

    public function test_paid_plan_raises_the_form_limit(): void
    {
        $admin = User::factory()->create();
        Form::factory()->for($admin)->count(2)->create();
        $this->tariffs()->activate($admin->workspace, $this->tariffs()->plan('start'), 30);

        $this->actingAs($admin)->postJson('/api/forms')->assertCreated();
    }

    public function test_additional_workspace_has_no_free_plan_until_it_is_paid(): void
    {
        $admin = User::factory()->create();
        $first = $admin->workspace;
        $this->actingAs($admin)->postJson('/api/workspace', ['name' => 'Второе'])->assertCreated();
        $second = $admin->refresh()->workspace;

        $this->getJson('/api/workspace/tariff')
            ->assertOk()
            ->assertJsonPath('plan', ['code' => 'none', 'name' => 'Без тарифа', 'maxForms' => 0, 'maxLeads' => 0, 'isFree' => true]);
        $this->postJson('/api/forms')->assertUnprocessable()->assertJsonValidationErrors('plan');
        $this->assertSame(0, $this->tariffs()->leadsLeft($second));

        // Первое пространство остаётся на бесплатном тарифе.
        $this->assertSame('free', $this->tariffs()->planOf($first)->code);

        $this->tariffs()->activate($second, $this->tariffs()->plan('start'), 30);
        $this->postJson('/api/forms')->assertCreated();

        // Когда оплата закончилась, бесплатный тариф во втором пространстве не включается.
        $this->travel(31)->days();
        $this->assertSame('none', $this->tariffs()->planOf($second->refresh())->code);
    }

    public function test_lead_in_unpaid_additional_workspace_is_stored_hidden(): void
    {
        Queue::fake([DeliverWebhook::class]);
        $admin = User::factory()->create();
        $second = Workspace::factory()->create(['owner_id' => $admin->id, 'created_at' => now()->addMinute()]);
        $second->addMember($admin, WorkspaceRole::Admin);
        $admin->forceFill(['workspace_id' => $second->id])->save();
        [$form, $phone] = $this->formWithPhone($admin);

        $this->postJson("/api/public/forms/{$form->id}/leads", ['visitorId' => 'v1', 'values' => [$phone->id => '+79991112233']])
            ->assertCreated();

        $this->assertTrue(Lead::sole()->isLocked());
        Queue::assertNothingPushed();
    }

    public function test_lead_over_monthly_limit_is_stored_hidden_and_not_sent_to_webhook(): void
    {
        Queue::fake([DeliverWebhook::class]);
        $admin = User::factory()->create();
        [$form, $phone] = $this->formWithPhone($admin);
        Lead::factory()->for($form)->count(10)->create(['created_at' => now()->subHour()]);

        $this->postJson("/api/public/forms/{$form->id}/leads", ['visitorId' => 'v1', 'values' => [$phone->id => '+79991112233']])
            ->assertCreated();

        $lead = Lead::where('visitor_id', 'v1')->sole();
        $this->assertTrue($lead->isLocked());
        $this->assertSame('+79991112233', $lead->phone);
        Queue::assertNothingPushed();

        $this->actingAs($admin)->getJson("/api/forms/{$form->id}/leads")
            ->assertOk()
            ->assertJsonPath('data.0.id', $lead->id)
            ->assertJsonPath('data.0.isLocked', true)
            ->assertJsonPath('data.0.phone', null)
            ->assertJsonPath('data.0.answers', [])
            ->assertJsonPath('data.0.ip', null);

        $this->getJson("/api/forms/{$form->id}/leads?search=79991112233")->assertJsonCount(0, 'data');
        $this->getJson('/api/workspace/tariff')->assertJsonPath('usage', ['forms' => 1, 'leads' => 10, 'lockedLeads' => 1]);
    }

    public function test_leads_of_previous_period_and_other_workspaces_do_not_spend_the_limit(): void
    {
        Queue::fake([DeliverWebhook::class]);
        $workspace = Workspace::factory()->create(['created_at' => now()->subDays(45)]);
        $admin = User::factory()->adminOf($workspace)->create();
        [$form, $phone] = $this->formWithPhone($admin);
        // Текущий отрезок начался 15 дней назад: эти заявки остались в прошлом.
        Lead::factory()->for($form)->count(10)->create(['completed_at' => now()->subDays(20)]);
        Lead::factory()->count(10)->create();

        $this->assertSame(10, $this->tariffs()->leadsLeft($workspace));

        $this->postJson("/api/public/forms/{$form->id}/leads", ['visitorId' => 'v1', 'values' => [$phone->id => '+79991112233']])
            ->assertCreated();

        $this->assertFalse(Lead::where('visitor_id', 'v1')->sole()->isLocked());
        Queue::assertPushed(DeliverWebhook::class, 1);
    }

    public function test_abandoned_draft_over_limit_becomes_hidden_missed_lead(): void
    {
        Queue::fake([DeliverWebhook::class]);
        $admin = User::factory()->create();
        [$form] = $this->formWithPhone($admin);
        Lead::factory()->for($form)->count(10)->create();
        $draft = Lead::factory()->for($form)->draft()->create(['updated_at' => now()->subHour()]);

        $this->artisan('leads:mark-missed')->assertSuccessful();

        $this->assertTrue($draft->refresh()->isLocked());
        Queue::assertNothingPushed();
    }

    public function test_admin_requests_a_plan_and_new_request_replaces_the_unpaid_one(): void
    {
        $admin = User::factory()->create();

        $first = $this->actingAs($admin)->postJson('/api/workspace/tariff/payments', ['plan' => 'start', 'days' => 30])
            ->assertCreated()
            ->assertJsonPath('data.amount', 790)
            ->assertJsonPath('data.status', 'pending')
            ->json('data.id');

        $second = $this->postJson('/api/workspace/tariff/payments', ['plan' => 'plus', 'days' => 180])
            ->assertCreated()
            ->assertJsonPath('data.amount', 9666)
            ->json('data.id');

        $this->assertSame(PaymentStatus::Canceled, Payment::find($first)->status);
        $this->getJson('/api/workspace/tariff')
            ->assertJsonPath('pendingPayment.id', $second)
            ->assertJsonCount(2, 'payments')
            // Запрос сам по себе тариф не включает.
            ->assertJsonPath('plan.code', 'free');
    }

    public function test_payment_request_rejects_free_plan_and_unknown_period(): void
    {
        $this->actingAs(User::factory()->create())
            ->postJson('/api/workspace/tariff/payments', ['plan' => 'free', 'days' => 90])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['plan', 'days']);

        $this->assertDatabaseEmpty('payments');
    }

    public function test_admin_cancels_own_pending_request_but_not_foreign_or_paid(): void
    {
        $admin = User::factory()->create();
        $own = Payment::factory()->for($admin->workspace)->create();
        $paid = Payment::factory()->for($admin->workspace)->paid()->create();
        $foreign = Payment::factory()->create();

        $this->actingAs($admin)->deleteJson("/api/workspace/tariff/payments/{$foreign->id}")->assertNotFound();
        $this->deleteJson("/api/workspace/tariff/payments/{$paid->id}")->assertNotFound();
        $this->deleteJson("/api/workspace/tariff/payments/{$own->id}")->assertNoContent();

        $this->assertSame(PaymentStatus::Canceled, $own->refresh()->status);
        $this->assertSame(PaymentStatus::Pending, $foreign->refresh()->status);
        $this->assertSame(PaymentStatus::Paid, $paid->refresh()->status);
    }

    public function test_confirmed_payment_enables_plan_and_releases_hidden_leads_to_webhook(): void
    {
        Queue::fake([DeliverWebhook::class]);
        $this->freezeSecond();
        $admin = User::factory()->create();
        [$form] = $this->formWithPhone($admin);
        Lead::factory()->for($form)->count(10)->create();
        $hidden = Lead::factory()->for($form)->create(['locked_at' => now()]);
        $payment = Payment::factory()->for($admin->workspace)->create(['plan_code' => 'start', 'period_days' => 180]);

        $this->artisan('tariffs:confirm', ['payment' => $payment->id])->assertSuccessful();

        $this->assertSame(PaymentStatus::Paid, $payment->refresh()->status);
        $subscription = $admin->workspace->subscription()->sole();
        $this->assertSame('start', $subscription->plan_code);
        $this->assertEquals(now()->addDays(180), $subscription->expires_at);
        $this->assertFalse($hidden->refresh()->isLocked());
        Queue::assertPushed(DeliverWebhook::class, fn (DeliverWebhook $job): bool => $job->delivery->lead_id === $hidden->id);

        // Второй раз тот же запрос не подтверждается.
        $this->artisan('tariffs:confirm', ['payment' => $payment->id])->assertFailed();
        $this->assertEquals(now()->addDays(180), $subscription->refresh()->expires_at);
    }

    public function test_hidden_leads_are_released_only_up_to_the_new_limit(): void
    {
        Queue::fake([DeliverWebhook::class]);
        $admin = User::factory()->create();
        [$form] = $this->formWithPhone($admin);
        Lead::factory()->for($form)->count(40)->create(['locked_at' => now()]);

        $this->tariffs()->activate($admin->workspace, $this->tariffs()->plan('start'), 30);

        $this->assertSame(10, Lead::whereNotNull('locked_at')->count());
        Queue::assertPushed(DeliverWebhook::class, 30);
    }

    public function test_same_plan_is_extended_from_the_paid_end_and_other_plan_starts_now_with_credit(): void
    {
        $this->freezeSecond();
        $workspace = Workspace::factory()->create();
        $start = $this->tariffs()->plan('start');
        $plus = $this->tariffs()->plan('plus');

        $this->tariffs()->activate($workspace, $start, 30);
        $this->travel(10)->days();
        $renewed = $this->tariffs()->activate($workspace, $start, 30);

        $this->assertEquals(now()->subDays(10), $renewed->starts_at);
        $this->assertEquals(now()->addDays(50), $renewed->expires_at);

        // 50 оплаченных дней «Старта» по 790 ₽ за 30 дней засчитываются в цену «Плюса».
        $quote = $this->tariffs()->quote($workspace, $plus, 30);
        $this->assertSame(1316, $quote['credit']);
        $this->assertSame(474, $quote['amountDue']);
        $this->assertSame(0, $this->tariffs()->quote($workspace, $start, 30)['credit']);

        $upgraded = $this->tariffs()->activate($workspace, $plus, 30);
        $this->assertEquals(now(), $upgraded->starts_at);
        $this->assertEquals(now()->addDays(30), $upgraded->expires_at);
    }

    public function test_plan_ends_on_expiry_and_on_cancel(): void
    {
        $admin = User::factory()->create();
        $this->tariffs()->activate($admin->workspace, $this->tariffs()->plan('premium'), 30);

        $this->actingAs($admin)->getJson('/api/workspace/tariff')
            ->assertJsonPath('plan.code', 'premium')
            ->assertJsonPath('subscription.daysLeft', 30);

        $this->postJson('/api/workspace/tariff/cancel')->assertNoContent();
        $this->getJson('/api/workspace/tariff')->assertJsonPath('plan.code', 'free')->assertJsonPath('subscription', null);

        $other = Workspace::factory()->create();
        $this->tariffs()->activate($other, $this->tariffs()->plan('start'), 30);
        $this->travel(31)->days();
        $this->assertSame('free', $this->tariffs()->planOf($other->refresh())->code);
    }

    public function test_grant_command_enables_plan_and_rejects_unknown_plan(): void
    {
        $workspace = Workspace::factory()->create();

        $this->artisan('tariffs:grant', ['workspace' => $workspace->id, 'plan' => 'gold'])->assertFailed();
        $this->artisan('tariffs:grant', ['workspace' => $workspace->id, 'plan' => 'free'])->assertFailed();
        $this->assertDatabaseEmpty('subscriptions');

        $this->artisan('tariffs:grant', ['workspace' => $workspace->id, 'plan' => 'business', '--days' => 90])->assertSuccessful();

        $this->assertSame('business', $this->tariffs()->planOf($workspace->refresh())->code);
        $this->assertDatabaseHas('payments', ['workspace_id' => $workspace->id, 'plan_code' => 'business', 'amount' => 0, 'status' => 'paid']);
    }

    public function test_pending_payments_command_lists_requests(): void
    {
        $payment = Payment::factory()->create();

        $this->artisan('tariffs:payments')->expectsOutputToContain($payment->id)->assertSuccessful();
    }

    private function enableInvoices(): void
    {
        config(['tariffs.invoice' => [
            ...config('tariffs.invoice'),
            'name' => 'ИП ИВАНОВ ИВАН ИВАНОВИЧ',
            'inn' => '500100732259',
            'address' => 'г Москва',
            'bank' => 'АО «Тестбанк»',
            'bik' => '044525000',
            'correspondent_account' => '30101810100000000000',
            'account' => '40802810000000000001',
        ]]);
    }

    /**
     * @return array<string, mixed>
     */
    private function invoiceRequest(array $buyer = []): array
    {
        return [
            'plan' => 'premium',
            'days' => 30,
            'byInvoice' => true,
            'buyer' => ['name' => 'ООО «Ромашка»', 'inn' => '7707083893', 'kpp' => '770701001', 'address' => 'г Казань', ...$buyer],
        ];
    }

    public function test_admin_gets_numbered_invoice_instead_of_online_payment(): void
    {
        $this->enableInvoices();
        $this->enableYooKassa();
        Http::fake();
        $admin = User::factory()->create();
        Payment::factory()->create(['invoice_number' => 4]);

        $response = $this->actingAs($admin)->postJson('/api/workspace/tariff/payments', $this->invoiceRequest());

        $payment = Payment::query()->where('workspace_id', $admin->workspace->id)->sole();
        $response->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.invoiceNumber', 'ЛФ-5')
            ->assertJsonPath('data.invoiceUrl', route('workspace.tariff.payments.invoice', $payment->id))
            ->assertJsonPath('data.confirmationUrl', null);
        Http::assertNothingSent();
        $this->assertSame('free', $this->tariffs()->planOf($admin->workspace)->code);

        $this->getJson('/api/workspace/tariff')
            ->assertJsonPath('invoicePlan', 'premium')
            ->assertJsonPath('billingDetails', ['name' => 'ООО «Ромашка»', 'inn' => '7707083893', 'kpp' => '770701001', 'address' => 'г Казань']);
    }

    public function test_invoice_page_shows_seller_buyer_service_and_amount_in_words(): void
    {
        $this->enableInvoices();
        $admin = User::factory()->create();
        $this->actingAs($admin)->postJson('/api/workspace/tariff/payments', $this->invoiceRequest(['name' => 'ООО <Ромашка>', 'kpp' => null]));
        $payment = Payment::query()->sole();

        $this->get("/api/workspace/tariff/payments/{$payment->id}/invoice")
            ->assertOk()
            ->assertSeeText('Счет на оплату № ЛФ-1 от '.now('Europe/Moscow')->format('j'))
            ->assertSeeText('ИП ИВАНОВ ИВАН ИВАНОВИЧ, ИНН 500100732259, г Москва')
            ->assertSeeText('40802810000000000001')
            ->assertSeeText('ООО <Ромашка>, ИНН 7707083893, г Казань')
            ->assertDontSee('ООО <Ромашка>', false)
            ->assertSeeText('Доступ к сервису Leadformcraft')
            ->assertSeeText('4 990,00')
            ->assertSeeText('Четыре тысячи девятьсот девяносто рублей');
    }

    public function test_invoice_page_is_closed_to_members_other_workspaces_and_online_payments(): void
    {
        $this->enableInvoices();
        $admin = User::factory()->create();
        $member = User::factory()->member($admin->workspace)->create();
        $invoice = Payment::factory()->for($admin->workspace)->create(['invoice_number' => 1, 'buyer' => ['name' => 'ООО «Ромашка»', 'inn' => '7707083893']]);
        $online = Payment::factory()->for($admin->workspace)->create();

        $this->get("/api/workspace/tariff/payments/{$invoice->id}/invoice")->assertRedirect('/login');
        $this->actingAs($admin)->get("/api/workspace/tariff/payments/{$online->id}/invoice")->assertNotFound();
        $this->actingAs($member)->get("/api/workspace/tariff/payments/{$invoice->id}/invoice")->assertForbidden();
        $this->actingAs(User::factory()->create())->get("/api/workspace/tariff/payments/{$invoice->id}/invoice")->assertNotFound();
    }

    public function test_invoice_request_rejects_bad_requisites_and_is_unavailable_without_seller_requisites(): void
    {
        config(['tariffs.invoice.account' => null]);
        $admin = User::factory()->create();

        $this->actingAs($admin)->postJson('/api/workspace/tariff/payments', $this->invoiceRequest())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['byInvoice']);

        $this->enableInvoices();

        $this->postJson('/api/workspace/tariff/payments', $this->invoiceRequest(['name' => '', 'inn' => '77070838', 'kpp' => '12']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['buyer.name', 'buyer.inn', 'buyer.kpp']);
        $this->postJson('/api/workspace/tariff/payments', [...$this->invoiceRequest(), 'plan' => 'business_pro'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['byInvoice']);
        $this->postJson('/api/workspace/tariff/payments', ['plan' => 'premium', 'days' => 30, 'byInvoice' => true])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['buyer']);

        $this->assertDatabaseEmpty('payments');
    }

    public function test_admin_finds_payer_requisites_by_inn(): void
    {
        config(['services.dadata.token' => 'dadata-token']);
        Http::fake(['suggestions.dadata.ru/*' => Http::sequence()
            ->push(['suggestions' => [[
                'value' => 'ООО "РОМАШКА"',
                'data' => [
                    'inn' => '7707083893',
                    'kpp' => '770701001',
                    'name' => ['short_with_opf' => 'ООО "РОМАШКА"'],
                    'address' => ['value' => 'г Казань, ул Баумана, д 1', 'unrestricted_value' => '420111, г Казань, ул Баумана, д 1'],
                ],
            ]]])
            ->push(['suggestions' => []])
            ->push(status: 500)]);
        $admin = User::factory()->create();

        $this->actingAs($admin)->getJson('/api/workspace/tariff/company?inn=7707083893')
            ->assertOk()
            ->assertExactJson(['name' => 'ООО "РОМАШКА"', 'inn' => '7707083893', 'kpp' => '770701001', 'address' => '420111, г Казань, ул Баумана, д 1']);
        Http::assertSent(fn (HttpRequest $request): bool => $request->hasHeader('Authorization', 'Token dadata-token')
            && $request['query'] === '7707083893');

        $this->getJson('/api/workspace/tariff/company?inn=7707083894')->assertNotFound();
        $this->getJson('/api/workspace/tariff/company?inn=7707083895')->assertStatus(502);
        $this->getJson('/api/workspace/tariff/company?inn=77')->assertUnprocessable()->assertJsonValidationErrors(['inn']);
        $this->getJson('/api/workspace/tariff')->assertJsonPath('companyLookup', true);
    }

    public function test_payer_lookup_is_for_admins_and_needs_dadata_key(): void
    {
        Http::fake();
        $admin = User::factory()->create();
        $member = User::factory()->member($admin->workspace)->create();

        config(['services.dadata.token' => null]);
        $this->actingAs($admin)->getJson('/api/workspace/tariff/company?inn=7707083893')->assertNotFound();
        $this->getJson('/api/workspace/tariff')->assertJsonPath('companyLookup', false);

        config(['services.dadata.token' => 'dadata-token']);
        $this->actingAs($member)->getJson('/api/workspace/tariff/company?inn=7707083893')->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_invoice_amount_in_words_declines_rubles(): void
    {
        $invoices = app(Invoices::class);

        $this->assertSame('Один рубль', $invoices->amountInWords(1));
        $this->assertSame('Двадцать два рубля', $invoices->amountInWords(22));
        $this->assertSame('Одиннадцать тысяч рублей', $invoices->amountInWords(11000));
    }

    private function enableYooKassa(): void
    {
        config(['services.yookassa.shop_id' => '100500', 'services.yookassa.secret_key' => 'test_secret']);
    }

    /**
     * @return array<string, mixed>
     */
    private function yooKassaPayment(string $status, string $amount = '790.00'): array
    {
        return [
            'id' => 'yk-1',
            'status' => $status,
            'paid' => $status === 'succeeded',
            'amount' => ['value' => $amount, 'currency' => 'RUB'],
            'confirmation' => ['type' => 'redirect', 'confirmation_url' => 'https://yoomoney.ru/checkout/payments/v2/contract?orderId=yk-1'],
        ];
    }

    public function test_payment_request_creates_sbp_payment_in_yookassa_and_returns_pay_link(): void
    {
        $this->enableYooKassa();
        Http::fake(['api.yookassa.ru/v3/payments' => Http::response($this->yooKassaPayment('pending'))]);
        $admin = User::factory()->create();

        $response = $this->actingAs($admin)->postJson('/api/workspace/tariff/payments', ['plan' => 'start', 'days' => 30]);

        $response->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.confirmationUrl', 'https://yoomoney.ru/checkout/payments/v2/contract?orderId=yk-1');
        $payment = Payment::sole();
        $this->assertSame('yk-1', $payment->provider_payment_id);
        Http::assertSent(fn (HttpRequest $request): bool => $request->hasHeader('Idempotence-Key', $payment->id)
            && $request->hasHeader('Authorization', 'Basic '.base64_encode('100500:test_secret'))
            && $request['amount'] === ['value' => '790.00', 'currency' => 'RUB']
            && $request['payment_method_data'] === ['type' => 'sbp']
            && $request['capture'] === true
            && $request['receipt']['customer'] === ['email' => $admin->email]
            && $request['receipt']['items'][0]['amount'] === ['value' => '790.00', 'currency' => 'RUB']
            && $request['receipt']['items'][0]['vat_code'] === 1
            && str_ends_with($request['confirmation']['return_url'], "/tariff?payment={$payment->id}"));
    }

    public function test_payment_request_is_canceled_when_yookassa_rejects_it(): void
    {
        $this->enableYooKassa();
        Http::fake(['api.yookassa.ru/*' => Http::response(['type' => 'error'], 401)]);

        $this->actingAs(User::factory()->create())
            ->postJson('/api/workspace/tariff/payments', ['plan' => 'start', 'days' => 30])
            ->assertStatus(502);

        $this->assertSame(PaymentStatus::Canceled, Payment::sole()->status);
    }

    public function test_yookassa_webhook_enables_plan_once_after_checking_status_in_yookassa(): void
    {
        $this->enableYooKassa();
        $this->freezeSecond();
        Http::fake(['api.yookassa.ru/v3/payments/yk-1' => Http::response($this->yooKassaPayment('succeeded'))]);
        $admin = User::factory()->create();
        // Запрос успели отменить, но деньги пришли — тариф всё равно включается.
        $payment = Payment::factory()->for($admin->workspace)->create([
            'status' => PaymentStatus::Canceled, 'provider_payment_id' => 'yk-1', 'confirmation_url' => 'https://pay.test',
        ]);
        $notification = ['type' => 'notification', 'event' => 'payment.succeeded', 'object' => ['id' => 'yk-1', 'status' => 'succeeded']];

        $this->postJson('/api/public/yookassa/webhook', $notification)->assertOk();
        $this->postJson('/api/public/yookassa/webhook', $notification)->assertOk();

        $this->assertSame(PaymentStatus::Paid, $payment->refresh()->status);
        $this->assertNull($payment->confirmation_url);
        $this->assertEquals(now()->addDays(30), $admin->workspace->subscription()->sole()->expires_at);
    }

    public function test_yookassa_webhook_does_not_trust_its_body_or_a_wrong_amount(): void
    {
        $this->enableYooKassa();
        Http::fakeSequence('api.yookassa.ru/*')
            ->push($this->yooKassaPayment('pending'))
            ->push($this->yooKassaPayment('succeeded', '1.00'));
        $payment = Payment::factory()->create(['provider_payment_id' => 'yk-1', 'confirmation_url' => 'https://pay.test']);
        $notification = ['event' => 'payment.succeeded', 'object' => ['id' => 'yk-1', 'status' => 'succeeded', 'paid' => true]];

        $this->postJson('/api/public/yookassa/webhook', $notification)->assertOk();
        $this->postJson('/api/public/yookassa/webhook', $notification)->assertOk();
        $this->postJson('/api/public/yookassa/webhook', ['object' => ['id' => 'unknown']])->assertOk();

        $this->assertSame(PaymentStatus::Pending, $payment->refresh()->status);
        $this->assertDatabaseEmpty('subscriptions');
    }

    public function test_admin_syncs_own_payment_and_canceled_in_yookassa_closes_request(): void
    {
        $this->enableYooKassa();
        Http::fake(['api.yookassa.ru/*' => Http::response($this->yooKassaPayment('canceled'))]);
        $admin = User::factory()->create();
        $payment = Payment::factory()->for($admin->workspace)->create(['provider_payment_id' => 'yk-1', 'confirmation_url' => 'https://pay.test']);
        $foreign = Payment::factory()->create(['provider_payment_id' => 'yk-2']);

        $this->actingAs($admin)->postJson("/api/workspace/tariff/payments/{$foreign->id}/sync")->assertNotFound();
        $this->postJson("/api/workspace/tariff/payments/{$payment->id}/sync")
            ->assertOk()
            ->assertJsonPath('data.status', 'canceled');

        $this->assertNull($payment->refresh()->confirmation_url);
    }

    public function test_sync_command_confirms_paid_payment_when_notification_was_lost(): void
    {
        $this->enableYooKassa();
        Http::fake(['api.yookassa.ru/*' => Http::response($this->yooKassaPayment('succeeded'))]);
        $payment = Payment::factory()->create(['provider_payment_id' => 'yk-1', 'confirmation_url' => 'https://pay.test']);

        $this->artisan('tariffs:sync-payments')->assertSuccessful();

        $this->assertSame(PaymentStatus::Paid, $payment->refresh()->status);
        $this->assertSame('start', $payment->workspace->subscription->plan_code);
    }

    public function test_plan_switch_fully_covered_by_credit_is_enabled_without_payment(): void
    {
        $admin = User::factory()->create();
        $this->tariffs()->activate($admin->workspace, $this->tariffs()->plan('premium'), 180);

        $this->actingAs($admin)->postJson('/api/workspace/tariff/payments', ['plan' => 'start', 'days' => 30])
            ->assertCreated()
            ->assertJsonPath('data.amount', 0)
            ->assertJsonPath('data.status', 'paid');

        $this->assertSame('start', $admin->workspace->subscription()->sole()->plan_code);
    }
}
