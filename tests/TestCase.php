<?php

namespace Tests;

use App\Models\Tenant;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Tenancy::set(null);
        if (in_array(RefreshDatabase::class, class_uses_recursive(static::class), true)) {
            Tenancy::set(Tenant::find(Tenancy::DEFAULT_ID));   // purono test gulo default client er
        }
    }
}
