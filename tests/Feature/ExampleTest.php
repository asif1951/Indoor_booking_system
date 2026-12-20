<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_page_loads(): void
    {
        $this->get('/')->assertStatus(200);
    }

    public function test_slots_endpoint_returns_closure_info(): void
    {
        $this->getJson('/slots?date=' . now('Asia/Dhaka')->addDay()->toDateString())
            ->assertOk()
            ->assertJsonStructure(['closed', 'closedReason', 'closures', 'slots']);
    }
}
