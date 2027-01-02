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

    public function test_browser_icon_is_used_in_the_tab_and_removed_cleanly(): void
    {
        Storage::fake('public');
        $disk = Storage::disk('public');
        $this->save(['logo' => UploadedFile::fake()->image('logo.png', 900, 300)])->assertSessionHasNoErrors();
        $this->save(['browser_icon' => UploadedFile::fake()->image('i.png', 20, 20)])->assertSessionHasErrors('browser_icon');
        $this->save(['browser_icon' => UploadedFile::fake()->create('i.svg', 5, 'image/svg+xml')])->assertSessionHasErrors('browser_icon');

        $this->save(['browser_icon' => UploadedFile::fake()->image('i.png', 800, 800)])->assertSessionHasNoErrors();
        $logo = Setting::allCached()['logo'];
        $icon = Setting::allCached()['browser_icon'];
        foreach ([16, 32, 48, 192] as $n) {
            $png = $this->get("/brand/icon/{$n}.png")->assertOk()->getContent();
            $this->assertSame([$n, $n], array_slice(getimagesizefromstring($png), 0, 2));
            $disk->assertExists('brand/' . md5($icon) . "-{$n}.png");
        }
        // tab e icon, share chobi te logo; admin page eo ek-i icon
        foreach (['/', '/admin/settings'] as $url) {
            $this->get($url)->assertOk()->assertSee('/storage/brand/' . md5($icon) . '-32.png', false);
        }
        $this->get('/')->assertSee('/brand/icon/share.png?v=' . substr(md5($logo), 0, 8), false);

        $this->save(['remove_browser_icon' => 1])->assertSessionHasNoErrors();
        $this->assertSame([$logo], $disk->allFiles());
        $this->get('/')->assertSee('/brand/icon/32.png?v=' . substr(md5($logo), 0, 8), false);
    }

    public function test_typed_title_lines_are_cleaned_limited_and_replace_the_old_title(): void
    {
        Setting::set('hero_title', 'Play At');
        $this->save(['hero_lines' => "  মাঠ বুকিং হোক সহজে \r\n\r\n{name} আপনার সাথে আছে\r\n"])->assertSessionHasNoErrors();
        $this->get('/')->assertOk()->assertInertia(fn ($p) => $p
            ->where('settings.hero_lines', "মাঠ বুকিং হোক সহজে\n{name} আপনার সাথে আছে")->where('settings.hero_title', ''));

        $this->save(['hero_lines' => "1\n2\n3\n4\n5\n6"])->assertSessionHasErrors('hero_lines');
        $this->save(['hero_lines' => str_repeat('a', 91)])->assertSessionHasErrors('hero_lines');
    }

    public function test_hero_text_comes_from_the_backend_and_empty_boxes_bring_back_the_original(): void
    {
        $this->get('/')->assertOk()->assertInertia(fn ($p) => $p->where('settings.hero_lines', Setting::HERO['hero_lines'])
            ->where('settings.hero_text', Setting::HERO['hero_text'])->where('settings.hero_badge', Setting::HERO['hero_badge']));

        $this->save(['hero_text' => "One {name}\r\n\r\nTwo"])->assertSessionHasNoErrors();
        $this->get('/')->assertInertia(fn ($p) => $p->where('settings.hero_text', "One {name}\nTwo"));
        $this->get(route('admin.settings.index'))->assertInertia(fn ($p) => $p
            ->where('hero.hero_text', "One {name}\nTwo")->where('hero.hero_lines', Setting::HERO['hero_lines']));

        $this->save(['hero_text' => '', 'hero_lines' => ''])->assertSessionHasNoErrors();
        $this->get('/')->assertInertia(fn ($p) => $p->where('settings.hero_text', Setting::HERO['hero_text'])->where('settings.hero_lines', Setting::HERO['hero_lines']));
        $this->save(['hero_text' => "1\n2\n3\n4"])->assertSessionHasErrors('hero_text');
    }

    public function test_site_name_is_required_and_can_be_hidden_in_each_place(): void
    {
        Storage::fake('public');
        $logoOnly = fn () => array_keys(array_filter(Setting::footerData()['logo_only']));
        $this->save(['site_name' => '', 'logo' => UploadedFile::fake()->image('logo.png', 900, 300)])->assertSessionHasErrors('site_name');
        $this->save(['hide_name' => 'navbar,sidebar'])->assertSessionHasErrors('hide_name');

        // logo na thakle nam lukano jay na
        $this->save(['hide_name' => 'navbar,footer,reports'])->assertSessionHasNoErrors();
        $this->assertSame([], $logoOnly());

        $this->save(['hide_name' => 'navbar,footer,reports', 'logo' => UploadedFile::fake()->image('logo.png', 900, 300)])->assertSessionHasNoErrors();
        $this->get('/')->assertOk()->assertSee('<title inertia>My Indoor</title>', false)->assertInertia(fn ($p) => $p
            ->where('settings.logo_only.navbar', true)->where('footer.logo_only.footer', true)
            ->where('settings.site_name', 'My Indoor')->where('footer.site_name', 'My Indoor'));

        // report: lekhay shudhu logo, kintu title e nam thake
        foreach (['bookings', 'income', 'expenses', 'shop', 'dues'] as $type) {
            $html = $this->get('/admin/reports/' . $type)->assertOk()->getContent();
            $this->assertStringContainsString('brand logo-only', $html);
            $this->assertStringContainsString('— My Indoor</title>', $html);
            $this->assertStringNotContainsString('My Indoor', strip_tags(strstr($html, '<body')));
        }

        // protita jayga alada; form e na ashle ager ta thake
        $this->save(['hide_name' => 'footer'])->assertSessionHasNoErrors();
        $this->save()->assertSessionHasNoErrors();
        $this->assertSame(['footer'], $logoOnly());
        $this->get('/admin/reports/bookings')->assertSee('<h1>My Indoor</h1>', false)->assertDontSee('brand logo-only', false);

        $this->save(['hide_name' => ''])->assertSessionHasNoErrors();
        $this->assertSame([], $logoOnly());
    }

    public function test_old_empty_site_name_still_shows_only_the_logo(): void
    {
        Setting::set('site_name', '');
        Setting::set('logo', 'settings/a.webp');

        $name = \App\Support\Tenancy::current()->name;
        $this->assertSame($name, Setting::siteName());
        $this->assertSame(['navbar' => true, 'footer' => true, 'reports' => true], Setting::allCached()['logo_only']);
        $this->actingAs(User::factory()->create(['role' => 'admin']))->get('/admin/settings')
            ->assertInertia(fn ($p) => $p->where('siteName', $name)->where('logoOnly.navbar', true));
    }

    public function test_changing_or_removing_logo_leaves_nothing_of_the_old_one(): void
    {
        Storage::fake('public');
        $disk = Storage::disk('public');
        $icons = function () {
            foreach (['16', '32', '48', '96', '192', '512', 'apple', 'share'] as $n) {
                $this->get("/brand/icon/{$n}.png")->assertOk()->assertHeader('Content-Type', 'image/png');
            }
            $this->get('/favicon.ico')->assertOk();
            $this->get('/apple-touch-icon.png')->assertOk();
        };

        $this->save(['logo' => UploadedFile::fake()->image('a.png', 900, 300)])->assertSessionHasNoErrors();
        $a = Setting::allCached()['logo'];
        $icons();
        $this->assertCount(9, $disk->allFiles());   // logo + 8 ta icon

        $this->save(['logo' => UploadedFile::fake()->image('b.png', 300, 900)])->assertSessionHasNoErrors();
        $b = Setting::allCached()['logo'];
        $this->assertNotSame($a, $b);
        $this->assertSame([$b], $disk->allFiles());
        $this->assertSame([$b], Setting::where('key', 'logo')->pluck('value')->all());

        $icons();
        $this->assertCount(9, $disk->allFiles());
        $this->get('/')->assertOk()->assertSee('/storage/brand/' . md5($b) . '-share.png', false)->assertDontSee(md5($a), false);

        $this->save(['remove_logo' => 1])->assertSessionHasNoErrors();
        $this->assertSame([], $disk->allFiles());
        $this->get('/favicon.ico')->assertRedirect('/icons/icon-192.png');
        $this->get('/')->assertOk();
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
