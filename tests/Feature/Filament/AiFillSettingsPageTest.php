<?php

namespace Tests\Feature\Filament;

use App\Filament\Pages\AiFillSettings;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\AiFillSettings as AiFillSettingsService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use Tests\TestCase;

class AiFillSettingsPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        config()->set('admin.filament_enabled', true);
        Filament::setCurrentPanel(Filament::getPanel('control'));
    }

    public function test_administrator_sees_default_pack(): void
    {
        $this->actingAs($this->createAdministrator());

        Livewire::test(AiFillSettings::class)
            ->assertOk()
            ->assertFormSet(['pack_size' => 20, 'pack_price' => '50.00', 'free_per_shop' => 3]);
    }

    public function test_regular_user_cannot_open_settings(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/admin/ai-fill-settings')
            ->assertForbidden();
    }

    public function test_administrator_changes_pack(): void
    {
        $this->actingAs($this->createAdministrator());

        Livewire::test(AiFillSettings::class)
            ->fillForm(['pack_size' => 30, 'pack_price' => '60', 'free_per_shop' => 5])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified();

        $settings = app(AiFillSettingsService::class);
        $this->assertSame(30, $settings->packSize());
        $this->assertSame(6000, $settings->packPriceInCents());
        $this->assertSame(5, $settings->freePerShop());
    }

    private function createAdministrator(): User
    {
        $role = Role::query()->create([
            'name' => 'admin-'.uniqid(),
            'display_name' => 'Администратор',
        ]);
        $permission = Permission::query()->create([
            'key' => 'browse_admin',
            'table_name' => null,
        ]);
        $role->permissions()->attach($permission);

        return User::factory()->create(['role_id' => $role->id]);
    }
}
