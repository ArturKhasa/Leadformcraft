<?php

namespace Tests\Feature;

use App\Enums\BlockType;
use App\Mail\FirstLeadReminderMail;
use App\Mail\NewLeadMail;
use App\Mail\WelcomeMail;
use App\Models\Form;
use App\Models\FormBlock;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class OwnerMailTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Отправляет заявку с именем в форму без согласия на обработку данных.
     */
    private function submitLead(Form $form, string $name = 'Анна'): void
    {
        $block = FormBlock::factory()->for($form)->ofType(BlockType::InputFirstName)->create(['position' => 1]);

        $this->postJson("/api/public/forms/{$form->id}/leads", ['visitorId' => 'visitor-1', 'values' => [$block->id => $name]])->assertCreated();
    }

    public function test_registration_queues_a_welcome_mail_to_the_new_user(): void
    {
        Mail::fake();

        $this->postJson('/api/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertCreated();

        Mail::assertQueued(WelcomeMail::class, fn (WelcomeMail $mail): bool => $mail->hasTo('test@example.com'));
    }

    public function test_submitted_lead_is_mailed_to_the_author_of_the_form(): void
    {
        Mail::fake();
        $form = Form::factory()->create(['privacy_enabled' => false]);

        $this->submitLead($form);

        Mail::assertQueued(NewLeadMail::class, fn (NewLeadMail $mail): bool => $mail->hasTo($form->user->email) && $mail->lead->is(Lead::sole()));
    }

    public function test_form_with_notifications_turned_off_mails_nothing(): void
    {
        Mail::fake();
        $form = Form::factory()->create(['privacy_enabled' => false, 'notify_on_lead' => false]);

        $this->submitLead($form);

        Mail::assertNothingQueued();
    }

    public function test_author_can_turn_lead_mails_off(): void
    {
        $form = Form::factory()->create();

        $this->actingAs($form->user)
            ->patchJson("/api/forms/{$form->id}", ['notifyOnLead' => false])
            ->assertOk()
            ->assertJsonPath('data.notifyOnLead', false);

        $this->assertFalse($form->refresh()->notify_on_lead);
    }

    public function test_lead_mail_shows_the_answers_as_plain_text(): void
    {
        $form = Form::factory()->create(['name' => 'Запись на урок']);
        $lead = Lead::factory()->for($form)->create([
            'utm_source' => 'vk',
            'utm_medium' => 'cpc',
            'answers' => [
                ['blockId' => 'a', 'type' => 'InputFirstName', 'label' => 'Имя', 'value' => '[Анна](https://evil.example) <b>'],
                ['blockId' => 'b', 'type' => 'ListOptions', 'label' => 'Доставка', 'options' => [['id' => 'yes', 'label' => 'Да']], 'freeText' => 'после шести'],
            ],
        ]);

        $mail = new NewLeadMail($lead);

        $mail->assertHasSubject('Новая заявка — «Запись на урок»');
        $mail->assertSeeInHtml('[Анна](https://evil.example) <b>');
        $mail->assertDontSeeInHtml('href="https://evil.example"', false);
        $mail->assertSeeInOrderInHtml(['Доставка', 'Да, после шести', 'vk / cpc']);
        $mail->assertSeeInHtml("/forms/{$form->id}?tab=leads");
    }

    public function test_lead_over_the_tariff_limit_is_mailed_without_answers(): void
    {
        Mail::fake();
        $form = Form::factory()->create(['privacy_enabled' => false]);
        Lead::factory()->for($form)->count(config('tariffs.plans.free.max_leads'))->create();

        $this->submitLead($form, 'Секретная Анна');

        Mail::assertQueued(NewLeadMail::class, function (NewLeadMail $mail): bool {
            $mail->assertSeeInHtml('лимит заявок вашего тарифа исчерпан');
            $mail->assertDontSeeInHtml('Секретная Анна');
            $mail->assertSeeInHtml(url('/tariff'));

            return $mail->lead->isLocked();
        });
    }

    public function test_owner_without_leads_is_reminded_once_a_day_after_registration(): void
    {
        Mail::fake();
        $owner = User::factory()->create(['created_at' => now()->subHours(25)]);
        $form = Form::factory()->for($owner)->create();

        $this->artisan('onboarding:remind')->assertSuccessful();
        $this->artisan('onboarding:remind')->assertSuccessful();

        Mail::assertQueuedCount(1);
        Mail::assertQueued(FirstLeadReminderMail::class, fn (FirstLeadReminderMail $mail): bool => $mail->hasTo($owner->email) && $mail->form->is($form));
        $this->assertNotNull($owner->refresh()->first_lead_reminded_at);
    }

    public function test_reminder_skips_those_it_is_not_meant_for(): void
    {
        Mail::fake();
        $registeredToday = User::factory()->create(['created_at' => now()->subHours(23)]);
        $registeredLongAgo = User::factory()->create(['created_at' => now()->subDays(15)]);
        $withLead = User::factory()->create(['created_at' => now()->subHours(25)]);
        Lead::factory()->for(Form::factory()->for($withLead))->create();
        User::factory()->member($withLead->workspace)->create(['created_at' => now()->subHours(25)]);

        $this->artisan('onboarding:remind')->assertSuccessful();

        Mail::assertNothingQueued();
        $this->assertNull($registeredToday->refresh()->first_lead_reminded_at);
        $this->assertNull($registeredLongAgo->refresh()->first_lead_reminded_at);
    }

    public function test_reminder_content_depends_on_whether_the_owner_has_a_form(): void
    {
        $owner = User::factory()->create();
        $form = Form::factory()->for($owner)->create(['name' => 'Запись на урок']);

        $withForm = new FirstLeadReminderMail($owner, $form);
        $withForm->assertHasSubject('Ваша форма готова — осталось её разместить');
        $withForm->assertSeeInHtml("/forms/{$form->id}?tab=share");
        $withForm->assertSeeInHtml(route('forms.public', ['form' => $form->id]));

        $withoutForm = new FirstLeadReminderMail($owner, null);
        $withoutForm->assertHasSubject('Соберите первую лид-форму за пару минут');
        $withoutForm->assertSeeInHtml('Создать форму');
    }
}
