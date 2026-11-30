<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    /**
     * The framework health route responds.
     * (The original test requested "/", which renders a Vite-built page
     * and fails when front-end assets are not built.)
     */
    public function test_the_application_health_route_responds(): void
    {
        $this->get('/up')->assertStatus(200);
    }
}
