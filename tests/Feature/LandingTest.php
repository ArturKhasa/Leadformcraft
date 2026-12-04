<?php

namespace Tests\Feature;

use Tests\TestCase;

class LandingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['app.url' => 'https://app.example.test']);
    }

    public function test_landing_domain_root_renders_landing_with_links_to_the_application(): void
    {
        $response = $this->get('http://'.config('app.landing_domain').'/');

        $response->assertOk()
            ->assertViewIs('landing')
            ->assertSee('href="https://app.example.test/register"', false)
            ->assertSee('href="https://app.example.test/login"', false);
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

    public function test_application_domain_root_renders_the_application_instead_of_the_landing(): void
    {
        $this->get('/')->assertOk()->assertViewIs('app');
    }
}
