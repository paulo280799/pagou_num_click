<?php

namespace Tests\Feature;

use App\Filament\Resources\ConfigResource\Pages\EditConfig;
use App\Models\Account;
use App\Models\Config;
use App\Models\Payment;
use App\Models\User;
use App\Support\CheckoutBranding;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\TestCase;

class CheckoutBrandingTest extends TestCase
{
    use RefreshDatabase;

    private function checkout(array $branding): TestResponse
    {
        $account = Account::factory()->create();
        Config::factory()->create(['account_id' => $account->id] + $branding);
        $payment = Payment::factory()->pending()->create(['account_id' => $account->id]);

        return $this->get("/checkout/{$payment->id}")->assertOk();
    }

    private function editor(): array
    {
        $account = Account::factory()->create();
        $this->actingAs(User::factory()->create(['account_id' => $account->id]));
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $config = Config::factory()->create(['account_id' => $account->id]);

        return [$config, Livewire::test(EditConfig::class, ['record' => $config->id])];
    }

    public function test_checkout_without_customization_keeps_the_default_identity(): void
    {
        $this->checkout([])
            ->assertSee('--brand: #00B389; --brand-2: #0D8A6F; --brand-2-hover: color-mix(in srgb, #FFFFFF 18%, #0D8A6F); --brand-soft: #E4F7EF; --brand-on: #FFFFFF;', false)
            ->assertSee('--header-bg: #FFFFFF;', false)
            ->assertSee('--tab-bg: #FFFFFF;', false)
            ->assertDontSee('/branding/', false);
    }

    public function test_checkout_uses_the_account_logo_and_colors(): void
    {
        $this->checkout([
            'checkout_logo_path' => 'abc123.png',
            'checkout_primary_color' => '#1D4ED8',
            'checkout_secondary_color' => '#9333EA',
        ])
            ->assertSee('--brand: #1D4ED8; --brand-2: #9333EA;', false)
            ->assertSee('--header-bg: #9333EA;', false)
            ->assertSee('--tab-bg: #1D4ED8;', false)
            ->assertSee('/branding/abc123.png', false);
    }

    public function test_secondary_follows_the_primary_and_light_colors_get_dark_text(): void
    {
        $config = new Config(['checkout_primary_color' => '#FFE000']);
        $css = CheckoutBranding::fromConfig($config)->cssVariables();

        $this->assertStringContainsString('--brand-2: #C7AF00;', $css);
        $this->assertStringContainsString('--brand-on: #141413;', $css);
    }

    public function test_non_hex_value_in_the_database_never_reaches_the_css(): void
    {
        $config = new Config(['checkout_primary_color' => 'red;}body{display:none']);

        $this->assertStringContainsString('--brand: #00B389;', CheckoutBranding::fromConfig($config)->cssVariables());
    }

    public function test_panel_saves_logo_and_colors_and_removes_the_replaced_file(): void
    {
        Storage::fake('branding');
        [$config, $form] = $this->editor();

        $form->fillForm(['checkout_logo_path' => UploadedFile::fake()->image('LOGO.PNG'), 'checkout_primary_color' => '#1D4ED8'])
            ->call('save')
            ->assertHasNoFormErrors();

        $first = $config->refresh()->checkout_logo_path;
        $this->assertSame('#1D4ED8', $config->checkout_primary_color);
        $this->assertNull($config->checkout_secondary_color);
        Storage::disk('branding')->assertExists($first);
        $this->get("/branding/{$first}")->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');

        $config->update(['checkout_logo_path' => null]);
        Storage::disk('branding')->assertMissing($first);
    }

    public function test_panel_rejects_invalid_color_and_svg(): void
    {
        Storage::fake('branding');
        [, $form] = $this->editor();

        $form->fillForm([
            'checkout_logo_path' => UploadedFile::fake()->create('logo.svg', 1, 'image/svg+xml'),
            'checkout_primary_color' => 'azul',
        ])->call('save')->assertHasFormErrors(['checkout_logo_path', 'checkout_primary_color']);
    }

    public function test_an_account_cannot_adopt_and_delete_another_accounts_logo(): void
    {
        Storage::fake('branding');
        Storage::disk('branding')->put('victim.png', 'x');
        $victim = Config::factory()->create(['account_id' => Account::factory()->create()->id, 'checkout_logo_path' => 'victim.png']);
        [$config] = $this->editor();

        // estado adulterado no navegador, inclusive com o mesmo arquivo escrito de outras formas
        foreach (['victim.png', './victim.png', '/victim.png', 'x/../victim.png'] as $path) {
            $form = Livewire::test(EditConfig::class, ['record' => $config->id]);
            $form->set('data.checkout_logo_path', ['k' => $path])->call('save');
            $this->assertNull($config->refresh()->checkout_logo_path, $path);

            Livewire::test(EditConfig::class, ['record' => $config->id])->set('data.checkout_logo_path', [])->call('save');
        }

        Storage::disk('branding')->assertExists('victim.png');
        $this->assertSame('victim.png', Config::withoutGlobalScopes()->find($victim->id)->checkout_logo_path);
    }

    public function test_unknown_logo_is_404(): void
    {
        Storage::fake('branding');

        $this->get('/branding/nada.png')->assertNotFound();
    }

    public function test_panel_shows_and_rotates_the_webhook_secret_of_the_account(): void
    {
        [$config, $form] = $this->editor();
        $old = $config->webhookSecret();

        $form->assertDontSee($old)->callAction(TestAction::make('rotateWebhookSecret')->schemaComponent('data.integration.webhook_secret_preview'));

        $this->assertNotSame($old, $config->refresh()->webhook_secret);
        $this->assertStringStartsWith('whsec_', $config->webhook_secret);
    }
}
