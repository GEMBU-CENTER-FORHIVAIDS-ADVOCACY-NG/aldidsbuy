<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_guests_are_redirected_to_login(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->get('/dashboard')->assertRedirect('/login');
        $this->get('/login')->assertOk();
    }

    /** Regression (starter-kit entry): app.tsx must use createInertiaApp's layout
     *  resolver rather than a hand-rolled setup() that can drop initialPage. */
    public function test_inertia_entry_point_uses_starter_kit_layout_resolver(): void
    {
        $entry = file_get_contents(resource_path('js/app.tsx'));
        $this->assertStringContainsString('createInertiaApp', $entry);
        $this->assertStringContainsString('layout: (name)', $entry);
        $this->assertStringNotContainsString('createRoot(el).render(<App />)', $entry);
    }
}
