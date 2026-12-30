<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SettingSaveTest extends TestCase
{
    use RefreshDatabase;

    private function save(array $data = [])
    {
        return $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->post(route('admin.settings.update'), $data + [
                'site_name' => 'My Indoor', 'advance_mode' => 'percent', 'advance_value' => 50,
            ]);
    }

    public function test_logo_change_replaces_old_file_and_shows_at_once(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('settings/old.webp', 'x');
        Setting::set('logo', 'settings/old.webp');
        Setting::allCached();   // cache gorom

        $this->save(['logo' => UploadedFile::fake()->image('logo.png', 1200, 400)])->assertSessionHasNoErrors();

        $logo = Setting::allCached()['logo'];
        $this->assertNotSame('settings/old.webp', $logo);
        Storage::disk('public')->assertExists($logo);
        Storage::disk('public')->assertMissing('settings/old.webp');
        $this->assertSame('My Indoor', Setting::allCached()['site_name']);
    }

    public function test_save_keeps_logo_removes_dropped_rows_and_uses_few_writes(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('settings/keep.webp', 'x');
        Setting::set('logo', 'settings/keep.webp');
        Setting::set('old_custom', '1');

        $writes = 0;
        DB::listen(function ($q) use (&$writes) {
            $writes += preg_match('/^(insert|update|delete)[^;]*settings/i', $q->sql);
        });
        $this->save(['extra' => json_encode([['key' => 'new_custom', 'value' => 'yes']])])->assertSessionHasNoErrors();

        $this->assertLessThanOrEqual(2, $writes);
        $this->assertDatabaseHas('settings', ['key' => 'new_custom', 'value' => 'yes']);
        $this->assertDatabaseMissing('settings', ['key' => 'old_custom']);
        $this->assertSame('settings/keep.webp', Setting::get('logo'));
        Storage::disk('public')->assertExists('settings/keep.webp');
    }

    public function test_remove_logo(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('settings/a.webp', 'x');
        Setting::set('logo', 'settings/a.webp');

        $this->save(['remove_logo' => 1])->assertSessionHasNoErrors();

        $this->assertSame('', Setting::get('logo'));
        Storage::disk('public')->assertMissing('settings/a.webp');
    }
}
