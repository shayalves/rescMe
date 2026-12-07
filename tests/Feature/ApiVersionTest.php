<?php

namespace Tests\Feature;

use Tests\TestCase;

class ApiVersionTest extends TestCase
{
    public function test_it_returns_the_api_and_minimum_supported_app_versions(): void
    {
        config([
            'app.api_version' => '1.2.3',
            'app.minimum_app_version' => '2.3.4',
        ]);

        $response = $this->getJson('/api/version');

        $response->assertOk()
            ->assertExactJson([
                'api_version' => '1.2.3',
                'minimum_app_version' => '2.3.4',
            ]);
    }
}
