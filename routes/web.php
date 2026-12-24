<?php

use App\Http\Controllers\AiFormCloneController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\FormAnalyticsController;
use App\Http\Controllers\FormBlockController;
use App\Http\Controllers\FormController;
use App\Http\Controllers\FormWebhookController;
use App\Http\Controllers\GuideController;
use App\Http\Controllers\ImageController;
use App\Http\Controllers\LeadController;
use App\Http\Controllers\LlmsController;
use App\Http\Controllers\MaxBotController;
use App\Http\Controllers\ProductEventController;
use App\Http\Controllers\PublicForms\PublicFormController;
use App\Http\Controllers\PublicForms\PublicMaxBotController;
use App\Http\Controllers\RedirectToAppController;
use App\Http\Controllers\RobotsController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\SupportController;
use App\Http\Controllers\SupportWebhookController;
use App\Http\Controllers\WorkspaceController;
use App\Http\Controllers\WorkspaceTariffController;
use App\Http\Controllers\WorkspaceUserController;
use App\Http\Controllers\WorkspaceWebhookController;
use App\Http\Controllers\YooKassaWebhookController;
use App\Http\Middleware\AuthorizeWorkspaceAdmin;
use App\Models\MaxBot;
use Illuminate\Support\Facades\Route;

// Лендинг живёт на корневом домене; остальные его адреса уходят в приложение (старые ссылки на формы).
if ($landingDomain = config('app.landing_domain')) {
    Route::domain($landingDomain)->group(function () {
        Route::view('/', 'landing')->name('landing');
        Route::view('/pricing', 'pricing')->name('landing.pricing');
        Route::get('/llms.txt', LlmsController::class)->name('landing.llms');
        Route::get('/guides', [GuideController::class, 'index'])->name('landing.guides.index');
        Route::get('/guides/{slug}', [GuideController::class, 'show'])->name('landing.guides.show');
        Route::get('/sitemap.xml', SitemapController::class)->name('landing.sitemap');
        Route::get('/robots.txt', RobotsController::class);
        Route::any('/{any}', RedirectToAppController::class)->where('any', '.*');
    });
}

Route::prefix('api')->group(function () {
    Route::middleware(['guest', 'throttle:10,1'])->group(function () {
        Route::post('/register', [AuthController::class, 'register']);
        Route::post('/login', [AuthController::class, 'login']);
    });

    Route::middleware('auth')->group(function () {
        Route::get('/user', [AuthController::class, 'user']);
        Route::post('/logout', [AuthController::class, 'logout']);

        // Куда написать в поддержку сервиса: ссылки на его ботов в мессенджерах.
        Route::get('/support', [SupportController::class, 'index'])->name('support.index');

        // Первое пространство создаётся сразу после регистрации, следующие — когда угодно.
        Route::post('/workspace', [WorkspaceController::class, 'store'])->middleware('throttle:10,1')->name('workspace.store');
        Route::post('/workspaces/{workspace}/switch', [WorkspaceController::class, 'switch'])->name('workspaces.switch');

        Route::middleware('workspace')->group(function () {
            Route::patch('/workspace', [WorkspaceController::class, 'update'])->middleware(AuthorizeWorkspaceAdmin::class)->name('workspace.update');

            // Команда: участников создаёт и настраивает только админ.
            Route::middleware(AuthorizeWorkspaceAdmin::class)->prefix('workspace/users')->group(function () {
                Route::get('/', [WorkspaceUserController::class, 'index'])->name('workspace.users.index');
                Route::post('/', [WorkspaceUserController::class, 'store'])->middleware('throttle:30,1')->name('workspace.users.store');
                Route::patch('/{user}', [WorkspaceUserController::class, 'update'])->name('workspace.users.update');
                Route::post('/{user}/password', [WorkspaceUserController::class, 'resetPassword'])
                    ->middleware('throttle:30,1')
                    ->name('workspace.users.password');
            });

            // Тариф пространства: лимиты видят все участники, оплатой распоряжается админ.
            Route::get('/workspace/tariff', [WorkspaceTariffController::class, 'show'])->name('workspace.tariff.show');
            Route::middleware(AuthorizeWorkspaceAdmin::class)->prefix('workspace/tariff')->group(function () {
                Route::post('/payments', [WorkspaceTariffController::class, 'store'])->middleware('throttle:20,1')->name('workspace.tariff.payments.store');
                Route::post('/payments/{payment}/sync', [WorkspaceTariffController::class, 'sync'])->middleware('throttle:30,1')->name('workspace.tariff.payments.sync');
                Route::get('/company', [WorkspaceTariffController::class, 'company'])->middleware('throttle:30,1')->name('workspace.tariff.company');
                Route::get('/payments/{payment}/invoice', [WorkspaceTariffController::class, 'invoice'])->name('workspace.tariff.payments.invoice');
                Route::delete('/payments/{payment}', [WorkspaceTariffController::class, 'destroy'])->name('workspace.tariff.payments.destroy');
                Route::post('/cancel', [WorkspaceTariffController::class, 'cancel'])->name('workspace.tariff.cancel');
            });

            // Интеграции пространства: адреса CRM, которые участники выбирают в своих формах.
            Route::middleware(AuthorizeWorkspaceAdmin::class)->prefix('workspace/webhooks')->group(function () {
                Route::get('/', [WorkspaceWebhookController::class, 'index'])->name('workspace.webhooks.index');
                Route::post('/', [WorkspaceWebhookController::class, 'store'])->middleware('throttle:30,1')->name('workspace.webhooks.store');
                Route::patch('/{webhook}', [WorkspaceWebhookController::class, 'update'])->name('workspace.webhooks.update');
                Route::delete('/{webhook}', [WorkspaceWebhookController::class, 'destroy'])->name('workspace.webhooks.destroy');
            });

            Route::post('/images', [ImageController::class, 'store'])->middleware('throttle:60,1')->name('images.store');

            Route::get('/max-bots', [MaxBotController::class, 'index'])->name('max-bots.index');
            Route::post('/max-bots', [MaxBotController::class, 'store'])->middleware(['can:create,'.MaxBot::class, 'throttle:20,1'])->name('max-bots.store');
            Route::patch('/max-bots/{maxBot}', [MaxBotController::class, 'update'])->middleware('can:update,maxBot')->name('max-bots.update');
            Route::delete('/max-bots/{maxBot}', [MaxBotController::class, 'destroy'])->middleware('can:delete,maxBot')->name('max-bots.destroy');

            Route::post('/events', [ProductEventController::class, 'store'])->middleware('throttle:60,1')->name('events.store');

            Route::get('/ai-clone', [AiFormCloneController::class, 'show'])->name('ai-clone.show');

            Route::get('/forms', [FormController::class, 'index'])->name('forms.index');
            Route::post('/forms', [FormController::class, 'store'])->name('forms.store');

            Route::prefix('forms/{form}')->scopeBindings()->group(function () {
                Route::middleware('can:view,form')->group(function () {
                    Route::get('/', [FormController::class, 'show'])->name('forms.show');
                    Route::get('/webhook', [FormWebhookController::class, 'show'])->name('forms.webhook.show');
                    Route::get('/webhook/deliveries', [FormWebhookController::class, 'deliveries'])->name('forms.webhook.deliveries');
                    Route::get('/leads', [LeadController::class, 'index'])->name('forms.leads.index');
                    Route::get('/leads/filters', [LeadController::class, 'filters'])->name('forms.leads.filters');
                    Route::get('/analytics', FormAnalyticsController::class)->name('forms.analytics');
                    // Копию может сделать любой, кто видит форму; копия достаётся ему
                    Route::post('/duplicate', [FormController::class, 'duplicate'])->middleware('throttle:30,1')->name('forms.duplicate');
                    // Копия с правками нейросети: суточный лимит на пользователя считает сам контроллер
                    Route::post('/ai-clone', [AiFormCloneController::class, 'store'])->middleware('throttle:10,1')->name('forms.ai-clone');
                });

                Route::middleware('can:update,form')->group(function () {
                    Route::patch('/', [FormController::class, 'update'])->name('forms.update');

                    Route::post('/blocks', [FormBlockController::class, 'store'])->name('forms.blocks.store');
                    Route::post('/blocks/reorder', [FormBlockController::class, 'reorder'])->name('forms.blocks.reorder');
                    Route::patch('/blocks/{block}', [FormBlockController::class, 'update'])->name('forms.blocks.update');
                    Route::delete('/blocks/{block}', [FormBlockController::class, 'destroy'])->name('forms.blocks.destroy');

                    Route::put('/webhook', [FormWebhookController::class, 'update'])->name('forms.webhook.update');
                    Route::post('/webhook/test', [FormWebhookController::class, 'test'])
                        ->middleware('throttle:10,1')
                        ->name('forms.webhook.test');
                    Route::post('/webhook/deliveries/{delivery}/retry', [FormWebhookController::class, 'retry'])
                        ->middleware('throttle:30,1')
                        ->name('forms.webhook.retry');

                    Route::delete('/leads/{lead}', [LeadController::class, 'destroy'])->name('forms.leads.destroy');
                });

                Route::delete('/', [FormController::class, 'destroy'])->middleware('can:delete,form')->name('forms.destroy');
            });
        });
    });

    // Картинки показываются на публичных формах, поэтому доступны без входа по неугадываемому id.
    Route::get('/images/{image}', [ImageController::class, 'show'])->name('images.show');

    // Мини-приложение MAX: форма по умолчанию для кнопки бота.
    Route::get('/public/bots/{platform}/{username}', PublicMaxBotController::class)
        ->whereIn('platform', ['max', 'telegram'])
        ->middleware('throttle:120,1')
        ->name('public.bots.show');
    Route::get('/public/max-bots/{username}', PublicMaxBotController::class)
        ->middleware('throttle:120,1')
        ->name('public.max-bots.show');

    // Уведомления ЮKassa об оплате тарифа: без сессии и CSRF, статус перепроверяется запросом в ЮKassa.
    Route::post('/public/yookassa/webhook', YooKassaWebhookController::class)->middleware('throttle:120,1')->name('yookassa.webhook');

    // Сообщения боту поддержки от MAX и Telegram: без сессии и CSRF, подлинность подтверждает секрет в заголовке.
    Route::post('/public/support/{channel}', SupportWebhookController::class)->middleware('throttle:600,1')->name('support.webhook');

    // Публичный API формы: без сессии посетителя и без CSRF (форма может быть встроена в чужой сайт).
    Route::prefix('public/forms/{form}')->middleware('throttle:120,1')->group(function () {
        Route::get('/', [PublicFormController::class, 'show'])->name('public.forms.show');
        Route::post('/views', [PublicFormController::class, 'view'])->name('public.forms.view');
        Route::put('/draft', [PublicFormController::class, 'draft'])->name('public.forms.draft');
        Route::post('/leads', [PublicFormController::class, 'submit'])->middleware('throttle:20,1')->name('public.forms.submit');
    });
});

// robots.txt отдаёт приложение, а не статический файл: у лендинга он свой, со ссылкой на sitemap.
Route::get('/robots.txt', RobotsController::class)->name('robots');

// Публичная страница формы.
Route::view('/f/{form}', 'app')->whereUuid('form')->name('forms.public');

// SPA: все остальные адреса отдаёт Vue Router.
Route::view('/{any?}', 'app')->where('any', '^(?!api(/|$)|up$).*');
