<?php

namespace Tests\Feature;

use App\Http\Controllers\GuideController;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LandingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['app.url' => 'https://app.example.test']);
        // Мини-приложение VK настроено, как в production: инструкции про ВКонтакте опубликованы.
        config(['services.vk' => ['secret' => 'secret', 'app_id' => '1', 'ok_app_id' => '2']]);
    }

    public function test_landing_domain_root_renders_landing_with_links_to_the_application(): void
    {
        $response = $this->get('http://'.config('app.landing_domain').'/');

        $response->assertOk()
            ->assertViewIs('landing')
            ->assertSee('href="https://app.example.test/register"', false)
            ->assertSee('href="https://app.example.test/login"', false);
    }

    public function test_landing_presents_vk_and_ok_only_when_their_mini_app_is_configured(): void
    {
        $landingUrl = 'http://'.config('app.landing_domain').'/';
        config(['services.vk' => ['secret' => null, 'app_id' => null, 'ok_app_id' => null]]);

        $this->get($landingUrl)
            ->assertOk()
            ->assertSee('Конструктор лид-форм в MAX и Telegram — LeadFormCraft')
            ->assertDontSee('ВКонтакте')
            ->assertDontSee('Одноклассниках');

        config(['services.vk' => ['secret' => 'secret', 'app_id' => '1', 'ok_app_id' => '2']]);

        $this->get($landingUrl)
            ->assertOk()
            ->assertSee('Конструктор лид-форм в MAX, ВКонтакте, Telegram и Одноклассниках — LeadFormCraft')
            ->assertSee('Заявки из сообщества ВКонтакте');
    }

    public function test_other_landing_domain_addresses_redirect_to_the_same_address_of_the_application(): void
    {
        $this->get('http://'.config('app.landing_domain').'/f/0b0f6d4e-58a5-4a39-9a0c-2f6b8f4f0a11?utm_source=vk')
            ->assertRedirect('https://app.example.test/f/0b0f6d4e-58a5-4a39-9a0c-2f6b8f4f0a11?utm_source=vk');

        $this->post('http://'.config('app.landing_domain').'/api/login')
            ->assertRedirect('https://app.example.test/api/login');
    }

    public function test_landing_domain_robots_allows_crawling_and_points_to_the_sitemap(): void
    {
        $landingUrl = 'http://'.config('app.landing_domain');

        $this->get($landingUrl.'/robots.txt')
            ->assertOk()
            ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
            ->assertSeeInOrder(['User-agent: *', 'Disallow:', 'Sitemap: '.$landingUrl.'/sitemap.xml']);
    }

    public function test_application_domain_robots_does_not_advertise_the_landing_sitemap(): void
    {
        $this->get('/robots.txt')
            ->assertOk()
            ->assertSee('User-agent: *')
            ->assertDontSee('Sitemap');
    }

    public function test_landing_sitemap_lists_the_landing_page(): void
    {
        $landingUrl = 'http://'.config('app.landing_domain');

        $this->get($landingUrl.'/sitemap.xml')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
            ->assertSee('<loc>'.$landingUrl.'</loc>', false);
    }

    public function test_landing_sitemap_lists_every_guide(): void
    {
        $landingUrl = 'http://'.config('app.landing_domain');

        $response = $this->get($landingUrl.'/sitemap.xml')->assertSee('<loc>'.$landingUrl.'/guides</loc>', false);

        foreach (array_keys(GuideController::GUIDES) as $slug) {
            $response->assertSee('<loc>'.$landingUrl.'/guides/'.$slug.'</loc>', false);
        }
    }

    public function test_guides_index_links_to_every_guide(): void
    {
        $landingUrl = 'http://'.config('app.landing_domain');

        $response = $this->get($landingUrl.'/guides')->assertOk();

        foreach (GuideController::GUIDES as $slug => $guide) {
            $response->assertSee('href="'.$landingUrl.'/guides/'.$slug.'"', false)->assertSee($guide['title']);
        }
    }

    #[DataProvider('guideSlugs')]
    public function test_guide_renders_its_title_and_canonical_address(string $slug): void
    {
        $url = 'http://'.config('app.landing_domain').'/guides/'.$slug;

        $this->get($url)
            ->assertOk()
            ->assertSee(GuideController::GUIDES[$slug]['title'])
            ->assertSee('<link rel="canonical" href="'.$url.'">', false);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function guideSlugs(): array
    {
        return array_map(fn (string $slug): array => [$slug], array_combine(array_keys(GuideController::GUIDES), array_keys(GuideController::GUIDES)));
    }

    public function test_landing_includes_the_metrika_counter_only_in_production(): void
    {
        config(['services.yandex_metrika.counter_id' => '123456']);
        $landingUrl = 'http://'.config('app.landing_domain').'/';

        $this->get($landingUrl)->assertOk()->assertDontSee('mc.yandex.ru');

        $this->app->detectEnvironment(fn (): string => 'production');

        $this->get($landingUrl)
            ->assertOk()
            ->assertSee('https://mc.yandex.ru/metrika/tag.js?id=123456', false)
            ->assertSee("ym(123456, 'init'", false);
    }

    public function test_landing_omits_the_metrika_counter_when_no_counter_is_configured(): void
    {
        config(['services.yandex_metrika.counter_id' => '']);
        $this->app->detectEnvironment(fn (): string => 'production');

        $this->get('http://'.config('app.landing_domain').'/')->assertOk()->assertDontSee('mc.yandex.ru');
    }

    public function test_guides_about_vk_are_published_only_when_the_vk_mini_app_is_configured(): void
    {
        $landingUrl = 'http://'.config('app.landing_domain');
        config(['services.vk' => ['secret' => null, 'app_id' => null, 'ok_app_id' => null]]);

        $this->get($landingUrl.'/guides/lid-forma-vk')->assertNotFound();
        $this->get($landingUrl.'/guides')->assertOk()->assertDontSee('/guides/lid-forma-vk');
        $this->get($landingUrl.'/sitemap.xml')->assertOk()->assertDontSee('/guides/lid-forma-vk');
        $this->get($landingUrl.'/guides/lid-forma-telegram')->assertOk();
    }

    public function test_pricing_page_lists_every_plan_with_its_price(): void
    {
        config(['tariffs.plans' => [
            'free' => ['name' => 'Демо', 'max_forms' => 2, 'max_leads' => 10, 'price' => 0],
            'premium' => ['name' => 'Премиум', 'max_forms' => 200, 'max_leads' => null, 'price' => 4990],
        ]]);

        $this->get('http://'.config('app.landing_domain').'/pricing')
            ->assertOk()
            ->assertSeeInOrder(['Демо', 'Бесплатно', 'Премиум', '4 990', 'Без ограничений']);
    }

    public function test_llms_file_summarises_the_service_with_links_to_guides_and_prices(): void
    {
        $landingUrl = 'http://'.config('app.landing_domain');

        $this->get($landingUrl.'/llms.txt')
            ->assertOk()
            ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
            ->assertSee('# LeadFormCraft')
            ->assertSee($landingUrl.'/guides/chto-takoe-lid-forma')
            ->assertSee($landingUrl.'/pricing');
    }

    public function test_unknown_guide_returns_404(): void
    {
        $this->get('http://'.config('app.landing_domain').'/guides/unknown')->assertNotFound();
    }

    public function test_application_domain_root_renders_the_application_instead_of_the_landing(): void
    {
        $this->get('/')->assertOk()->assertViewIs('app');
    }
}
