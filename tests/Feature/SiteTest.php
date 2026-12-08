<?php
namespace Tests\Feature;

use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\OnboardingFixtures;
use Tests\TestCase;

class SiteTest extends TestCase
{
    use RefreshDatabase, OnboardingFixtures;

    private const PAGES = ['/', '/pricing', '/terms', '/privacy', '/contact'];

    public function test_public_pages_render_without_login(): void
    {
        (new PlanSeeder)->run();
        foreach (self::PAGES as $p) { $this->get($p)->assertOk(); }
    }

    public function test_public_pages_and_account_forms_share_one_navigation_and_complete_footer(): void
    {
        foreach (array_merge(self::PAGES, ['/login', '/register', '/forgot-password', '/reset-password/demo?email=demo@example.test']) as $path) {
            $html = $this->get($path)->assertOk()->getContent();
            $this->assertSame(1, substr_count($html, 'data-public-nav>'), $path);
            $this->assertSame(1, substr_count($html, '<footer class="site-footer"'), $path);
            $this->assertStringContainsString('aria-controls="site-nav"', $html, $path);
            foreach (['/', '/#workflow', '/pricing', '/contact', '/login', '/register', '/terms', '/privacy', '/forgot-password'] as $href) {
                $this->assertStringContainsString('href="'.$href.'"', $html, $path);
            }
        }
    }

    public function test_navigation_identifies_the_current_page(): void
    {
        foreach (['/' => 'Home', '/pricing' => 'Pricing', '/contact' => 'Contact', '/login' => 'Sign in', '/register' => 'Get started'] as $path => $label) {
            $html = $this->get($path)->assertOk()->getContent();
            $dom = new \DOMDocument;
            @$dom->loadHTML($html);
            $active = (new \DOMXPath($dom))->query('//header//a[@aria-current="page"]');
            $this->assertCount(1, $active, $path);
            $this->assertStringContainsString($label, $active->item(0)->textContent, $path);
        }
    }

    public function test_contact_uses_only_configured_details_and_help_links(): void
    {
        config(['business.email' => 'support@example.test']);
        $this->get('/contact')->assertOk()->assertSee('mailto:support@example.test', false)->assertSee('href="/forgot-password"', false);
        config(['business.email' => null]);
        $html = $this->get('/contact')->assertOk()->getContent();
        $this->assertStringNotContainsString('mailto:', $html);
        $this->assertStringContainsString('[business email]', $html);
    }

    public function test_home_demonstrates_dhiran_with_a_public_synthetic_screen_and_keeps_registration_available(): void
    {
        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('data-laptop-hero', $html);
        $this->assertStringContainsString('data-laptop-model="/models/landing/tevy-laptop.glb"', $html);
        $this->assertStringNotContainsString('class="hl-deck"', $html);
        $this->assertStringContainsString('data-laptop-screen="/images/landing/dhiran-active-loan.jpg"', $html);
        $this->assertStringContainsString('src="/images/landing/dhiran-active-laptop.jpg"', $html);
        $this->assertFileExists(public_path('images/landing/dhiran-active-laptop.jpg'));
        $this->assertStringContainsString('Synthetic demonstration data', $html);
        $this->assertStringContainsString('href="/register"', $html);
        $this->assertStringNotContainsString('/dhiran/borrowers/', $html);
        $this->assertStringNotContainsString('/dhiran/attachments/', $html);
        $this->assertSame([1280, 720], array_slice(getimagesize(public_path('images/landing/dhiran-active-loan.jpg')), 0, 2));
    }

    public function test_home_keeps_hero_actions_and_animation_without_the_extra_notes_or_scroll_button(): void
    {
        $html = $this->get('/')->assertOk()->getContent();
        $hero = substr($html, strpos($html, '<section class="hl-hero"'));
        $hero = substr($hero, 0, strpos($hero, '</section>'));
        $this->assertStringContainsString('href="/register"', $hero);
        $this->assertStringContainsString('href="/pricing"', $hero);
        $this->assertStringContainsString('data-laptop-hero', $hero);
        $this->assertStringContainsString('id="laptop-open"', $hero);
        $this->assertStringNotContainsString('One year of access after shop approval', $hero);
        $this->assertStringNotContainsString('Scroll to open your book', $hero);
        $this->assertStringNotContainsString('<figcaption>', $hero);
    }

    public function test_pricing_shows_the_one_year_term_without_prices_or_buy_button(): void
    {
        (new PlanSeeder)->run();
        $this->get('/pricing')->assertOk()
            ->assertSee('Access is granted for 1 year after we approve your shop; we extend it when the year ends.')
            ->assertDontSee('₹')->assertDontSee('Razorpay')->assertDontSee('Refund');
        $this->get('/refund')->assertNotFound();
    }

    public function test_footer_links_on_register_and_checkout(): void
    {
        (new PlanSeeder)->run();
        $owner = $this->newOwner();
        $pages = [$this->get('/register'), $this->get('/login'), $this->actingAs($owner)->get(route('dhiran.onboarding'))];
        foreach ($pages as $r) {
            $r->assertOk();
            foreach (['/pricing', '/terms', '/privacy', '/contact'] as $href) { $r->assertSee('href="'.$href.'"', false); }
        }
        $this->get('/register')->assertSee('href="/terms"', false)->assertSee('href="/privacy"', false);
    }

    public function test_no_jewelflow_text_on_public_pages(): void
    {
        (new PlanSeeder)->run();
        foreach (array_merge(self::PAGES, ['/register', '/login']) as $p) {
            $this->assertDoesNotMatchRegularExpression('/jewelflow/i', $this->get($p)->getContent(), $p);
        }
    }

    public function test_guest_root_is_home_and_signed_in_root_goes_to_app(): void
    {
        $this->get('/')->assertOk()->assertSee('Get started');
        $this->actingAs($this->newOwner())->get('/')->assertRedirect(route('dhiran.dashboard'));
        // shopless owner still lands in the onboarding chain
        $this->actingAs($this->newOwner())->followingRedirects()->get('/')->assertSee('Set up your MyDhiranBook business');
    }

    public function test_every_public_auth_and_checkout_page_has_viewport_and_one_shared_footer(): void
    {
        (new PlanSeeder)->run();
        $guest = array_merge(self::PAGES, ['/login', '/register', '/forgot-password', '/reset-password/abc?email=a@b.test']);
        $pages = array_map(fn ($p) => $this->get($p), $guest);
        $unverified = $this->newOwner(['email_verified_at' => null]);
        $pages[] = $this->actingAs($unverified)->get(route('dhiran.verify-email'));
        $owner = $this->newOwner();
        foreach ([route('dhiran.onboarding'), route('subscription.status')] as $url) {
            $pages[] = $this->actingAs($owner)->get($url);
        }
        $paid = $this->newOwner(); $this->paidShopless($paid);
        $pages[] = $this->actingAs($paid)->get(route('dhiran.onboarding'));
        foreach ($pages as $r) {
                        $html = $r->assertOk()->getContent();
            $this->assertSame(1, substr_count($html, '<footer class="site-footer"'), 'footer count');
            $this->assertStringContainsString('<meta name="viewport"', $html);
        }
        $this->assertCount(13, $pages); // 5 site pages (the refund page is gone) + 4 auth + verify-email + 2 owner pages + 1 paid shopless
    }

    public function test_login_fields_are_wired_for_password_managers_and_errors(): void
    {
        $this->get('/login')->assertOk()
            ->assertSee('autocomplete="username"', false)->assertSee('autocomplete="current-password"', false)
            ->assertSee('data-reveal', false)->assertSee('Forgot password?')->assertDontSee('admin/login', false);
        foreach (array_merge(self::PAGES, ['/register', '/forgot-password']) as $p) { $this->get($p)->assertDontSee('admin/login', false); }
        $this->from('/login')->post('/login', ['email' => 'nobody@example.test', 'password' => 'wrong-password-1'])
            ->assertRedirect('/login');
        $this->get('/login')->assertSee('id="email-err"', false)->assertSee('aria-invalid="true"', false)->assertSee('aria-describedby="email-err"', false);
    }

    public function test_footer_is_styled_on_shop_layout_pages(): void
    {
        $this->get('/register')->assertSee('site-', false);
        $this->get('/pricing')->assertSee('build/assets/site-', false);
        $this->get('/register')->assertSee('build/assets/site-', false);
    }

    /** Shared view code escapes at the sink: a title/description/label with markup is shown as text, never injected. */
    public function test_shared_head_and_field_escape_their_input(): void
    {
        $head = view('site._head', ['title' => '<script>alert(1)</script>', 'description' => '"><script>x</script>'])->render();
        $this->assertStringNotContainsString('<script>alert(1)</script>', $head);
        $this->assertStringNotContainsString('"><script>x</script>', $head);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $head);

        view()->share('errors', new \Illuminate\Support\ViewErrorBag);
        $field = \Illuminate\Support\Facades\Blade::render('<x-site.field name="n" label="<img src=x onerror=alert(1)>" />');
        $this->assertStringNotContainsString('<img src=x', $field);
        $this->assertStringContainsString('&lt;img src=x', $field);
    }
}
