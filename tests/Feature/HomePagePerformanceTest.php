<?php

namespace Tests\\Feature;

use Illuminate\\Foundation\\Testing\\RefreshDatabase;
use Tests\\TestCase;

class HomePagePerformanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_page_renders_with_settlement_aggregates(): void
    {
        $response = $this->get(route('home'));

        $response->assertOk();
        $response->assertSee('Orangbaik.id');
    }
}
