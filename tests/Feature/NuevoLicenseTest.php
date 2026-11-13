<?php

namespace Tests\Feature;

use Tests\TestCase;

class NuevoLicenseTest extends TestCase
{
    public function test_serves_the_license_as_an_uncached_script(): void
    {
        config(['services.nuevo.license_key' => 'abc123']);

        $response = $this->get(route('nuevo.license'));

        $response->assertOk()
            ->assertHeader('Content-Type', 'application/javascript; charset=UTF-8')
            ->assertSeeText('window.nuevoLicenseKey = "abc123";', escape: false);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }

    public function test_escapes_the_license_so_it_cannot_break_out_of_the_script(): void
    {
        config(['services.nuevo.license_key' => '"</script><script>alert(1)</script>']);

        $this->get(route('nuevo.license'))
            ->assertOk()
            ->assertDontSee('</script>', escape: false);
    }

    public function test_fails_when_the_license_is_not_configured(): void
    {
        config(['services.nuevo.license_key' => null]);

        $this->get(route('nuevo.license'))->assertServiceUnavailable();
    }
}
