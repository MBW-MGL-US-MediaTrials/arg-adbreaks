<?php

namespace Tests\Feature;

use Tests\TestCase;

class DevToolsAccessTest extends TestCase
{
    public function test_renders_the_overview_without_signing_in(): void
    {
        $this->get(route('dev.index'))
            ->assertOk()
            ->assertSee('Dev tools')
            ->assertSee('Creative pods');
    }
}
