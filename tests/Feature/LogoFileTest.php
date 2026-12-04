<?php

namespace Tests\Feature;

use Tests\TestCase;

class LogoFileTest extends TestCase
{
    public function test_the_logo_has_a_proper_name_and_the_old_file_name_still_works(): void
    {
        $new = public_path('images/logos/oqto-logo.svg');
        $old = public_path('images/logos/logga02.svg');

        $this->assertFileExists($new);

        // Det gamla filnamnet behålls så att befintliga länkar fortsätter fungera.
        $this->assertFileExists($old);
        $this->assertFileEquals($old, $new);
    }

    public function test_the_navbar_uses_the_new_logo_file(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('src="/images/logos/oqto-logo.svg"', false)
            ->assertDontSee('logga02.svg', false);
    }
}
