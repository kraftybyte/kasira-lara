<?php

use App\Models\AppSetting;
use App\Models\Tenant;
use App\Models\TenantSetting;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;

test('the manifest carries the app name, standalone display, and default icons', function () {
    AppSetting::create(['app_name' => 'Warung Kita']);

    $this->get('/manifest.webmanifest')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/manifest+json')
        ->assertJsonPath('name', 'Warung Kita')
        ->assertJsonPath('display', 'standalone')
        ->assertJsonPath('start_url', '/admin')
        ->assertJsonPath('icons.1.sizes', '512x512')
        ->assertJsonPath('icons.1.src', url('pwa/icon-512.png'));

    expect(file_get_contents(public_path('sw.js')))->toContain("addEventListener('fetch'");
});

test('a square uploaded logo becomes the home screen icon, a wide wordmark keeps the default', function () {
    Storage::fake('public');
    Storage::disk('public')->putFileAs('app-logos', UploadedFile::fake()->image('wide.png', 300, 120), 'wide.png');
    AppSetting::create(['app_name' => 'Kasira', 'app_logo' => 'app-logos/wide.png']);
    expect($this->get('/manifest.webmanifest')->json('icons.1.src'))->toBe(url('pwa/icon-512.png'));
    AppSetting::query()->delete();

    $logo = UploadedFile::fake()->image('logo.png', 300, 300);
    Storage::disk('public')->putFileAs('app-logos', $logo, 'logo.png');
    AppSetting::create(['app_name' => 'Kasira', 'app_logo' => 'app-logos/logo.png']);

    $json = $this->get('/manifest.webmanifest')->assertOk()->json();

    expect($json['icons'][1]['src'])->toContain('/storage/pwa/')->toEndWith('-512.png');
    $generated = str_replace(Storage::disk('public')->url(''), '', $json['icons'][1]['src']);
    expect(Storage::disk('public')->exists($generated))->toBeTrue();
    [$w, $h] = getimagesizefromstring(Storage::disk('public')->get($generated));
    expect([$w, $h])->toBe([512, 512]);
});

test('a phone photo logo with EXIF orientation is rotated upright in the generated icon', function () {
    Storage::fake('public');
    $image = imagecreatetruecolor(40, 40);
    imagefilledrectangle($image, 0, 0, 39, 19, imagecolorallocate($image, 255, 0, 0));
    imagefilledrectangle($image, 0, 20, 39, 39, imagecolorallocate($image, 0, 0, 255));
    ob_start();
    imagejpeg($image, null, 100);
    $jpeg = (string) ob_get_clean();
    // APP1 EXIF: Orientation (0x0112) = 6, so the stored image must be rotated 90° CW to be viewed upright
    $tiff = "II*\0".pack('V', 8).pack('v', 1).pack('vvV', 0x0112, 3, 1).pack('v', 6)."\0\0".pack('V', 0);
    $app1 = "Exif\0\0".$tiff;
    Storage::disk('public')->put('app-logos/photo.jpg', substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($app1) + 2).$app1.substr($jpeg, 2));
    AppSetting::create(['app_name' => 'Kasira', 'app_logo' => 'app-logos/photo.jpg']);

    $src = $this->get('/manifest.webmanifest')->assertOk()->json('icons.1.src');
    $icon = imagecreatefromstring(Storage::disk('public')->get(str_replace(Storage::disk('public')->url(''), '', $src)));

    // Upright: red (stored top) ends up on the right, blue on the left
    $left = imagecolorsforindex($icon, imagecolorat($icon, 200, 256));
    $right = imagecolorsforindex($icon, imagecolorat($icon, 312, 256));
    expect($left['blue'])->toBeGreaterThan(200)->and($left['red'])->toBeLessThan(80)
        ->and($right['red'])->toBeGreaterThan(200)->and($right['blue'])->toBeLessThan(80);
});

test('admin pages and the kitchen display link the manifest and iOS icon', function () {
    Role::create(['name' => 'owner']);
    $tenant = Tenant::factory()->create(['slug' => 'kasira-demo']);
    TenantSetting::create(['tenant_id' => $tenant->id, 'kitchen_display_token' => str_repeat('a', 40)]);
    $owner = User::factory()->create();
    $owner->assignRole('owner');
    $owner->tenants()->attach($tenant->id, ['status' => 'active']);

    $this->get(route('kitchen.display', ['tenant' => 'kasira-demo', 'token' => str_repeat('a', 40)]))
        ->assertOk()
        ->assertSee('rel="manifest"', false)
        ->assertSee('start=', false)
        ->assertSee('apple-mobile-web-app-capable', false);

    $this->actingAs($owner);
    Filament::setTenant($tenant);
    $this->get(route('filament.admin.pages.kitchen', ['tenant' => 'kasira-demo']))
        ->assertOk()
        ->assertSee('rel="manifest"', false)
        ->assertSee('apple-touch-icon', false)
        ->assertSee('/sw.js', false);
});
