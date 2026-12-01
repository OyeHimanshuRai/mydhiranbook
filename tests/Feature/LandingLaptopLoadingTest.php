<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Live 2026-12-01: the landing page showed the photo of an OPEN laptop for the seconds the 3D laptop (3 MB) took to load, then jumped to
 * the closed 3D one. The photo is held back until the 3D scene is ready or failed; reduced-motion and no-script visitors still get it.
 */
class LandingLaptopLoadingTest extends TestCase
{
    public function test_the_open_laptop_photo_is_held_back_while_the_3d_laptop_loads_and_still_shown_without_script_or_motion(): void
    {
        $css = file_get_contents(resource_path('css/landing.css'));
        $this->assertMatchesRegularExpression('/@media \(prefers-reduced-motion: no-preference\) \{\s*\.hl-laptop:not\(\[data-ready\]\):not\(\[data-laptop-state="fallback"\]\) \.hl-laptop-fallback \{ opacity: 0; animation: hl-fallback-safety 0s 15s forwards; \}\s*\}/', $css);
        $this->assertStringContainsString('@keyframes hl-fallback-safety { to { opacity: 1; } }', $css);

        $js = file_get_contents(resource_path('js/landing.js'));
        $this->assertStringContainsString("device.dataset.laptopState = 'fallback'", $js, 'a failed 3D scene must switch the photo back on');

        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('<noscript><style>.hl-laptop-fallback { opacity: 1 !important; animation: none !important; }</style></noscript>', $html);
    }
}
