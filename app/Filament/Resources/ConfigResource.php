<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ConfigResource\Pages;
use App\Filament\Resources\ConfigResource\RelationManagers;
use App\Models\Config;
use App\Support\CheckoutBranding;
use App\Support\PublicUrl;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

use RuntimeException;
use Illuminate\Database\Eloquent\ModelNotFoundException;

class ConfigResource extends Resource
{
    protected static ?string $model = Config::class;

    protected static ?string $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static ?int $navigationSort = 3;

    protected static ?string $modelLabel = 'Configurações';

    protected static ?string $pluralModelLabel = 'Configurações';

    protected static ?string $navigationLabel = 'Configurações';

    public static function getRecord(): Config
    {
        static $cachedConfig = null;

        if ($cachedConfig) {
            return $cachedConfig;
        }

        if (!auth()->user() || !auth()->user()->account->id) {
            throw new RuntimeException('User not authenticated or missing account association');
        }

        try {
            $config = Config::first();
        } catch (ModelNotFoundException $e) {
            throw new RuntimeException('Associated account not found');
        }

        $cachedConfig = $config;
        return $config;
    }

    public static function form(Form $form): Form
    {
        return $form
            ->columns(1)
            ->schema([
                Forms\Components\Section::make('Integração')
                    ->description('Como o seu sistema se conecta ao Pagou num Click.')
                    ->icon('heroicon-o-link')
                    ->key('data.integration')
                    ->headerActions([
                        Forms\Components\Actions\Action::make('regenerateToken')
                            ->label('Regenerar token')
                            ->icon('heroicon-o-arrow-path')
                            ->color('danger')
                            ->size('sm')
                            ->outlined()
                            ->modalHeading('Regenerar token da API?')
                            ->modalDescription('O novo token aparece uma única vez. O token atual continua valendo por '.config('integration.api_token_rotation_grace_minutes').' min para você atualizar o seu sistema sem interromper cobranças, a menos que você o revogue agora.')
                            ->modalSubmitActionLabel('Regenerar token')
                            ->form([
                                Forms\Components\Toggle::make('revoke_now')
                                    ->label('Revogar o token atual imediatamente')
                                    ->helperText('Use se o token vazou. O seu sistema para de criar cobranças até receber o novo token.')
                                    ->default(false),
                            ])
                            ->action(function (array $data, Forms\Set $set) {
                                $config = Config::first();

                                if (! $config) {
                                    Notification::make()->title('Nenhuma configuração encontrada para esta conta.')->danger()->send();

                                    return;
                                }

                                $token = $config->rotateToken((bool) ($data['revoke_now'] ?? false));
                                $set('api_token', $token);

                                Notification::make()
                                    ->title('Token regenerado')
                                    ->body('Copie agora: por segurança ele não será exibido de novo. '.$token)
                                    ->success()
                                    ->persistent()
                                    ->send();
                            }),
                    ])
                    ->columns(2)
                    ->schema([
                        Forms\Components\TextInput::make('api_token')
                            ->label('Token de acesso')
                            ->helperText(fn ($record) => 'Envie no header Authorization: Bearer. O token completo só aparece ao gerar; para trocar, use "Regenerar token".'
                                .($record?->api_token_last_used_at ? ' Último uso: '.$record->api_token_last_used_at->timezone(config('app.timezone'))->format('d/m/Y H:i').'.' : ''))
                            // o valor do registro é nulo (só o hash existe): sem isto o Filament deixa o campo vazio
                            ->afterStateHydrated(fn (Forms\Components\TextInput $component, $record) => $component->state($record?->maskedApiToken() ?? 'Token não gerado ainda.'))
                            ->disabled()
                            ->dehydrated(false)
                            // só há o que copiar logo depois de gerar (token inteiro no campo); mascarado, copiar não serve
                            ->suffixAction(fn ($state) => Forms\Components\Actions\Action::make('copyToken')
                                ->icon('heroicon-m-clipboard-document')
                                ->tooltip('Copiar token')
                                ->visible(is_string($state) && str_starts_with($state, 'pnc_') && ! str_contains($state, '•'))
                                ->action(function (\Livewire\Component $livewire, $state) {
                                    $livewire->js('window.navigator.clipboard.writeText('.json_encode($state).')');
                                    Notification::make()->title('Token copiado')->success()->send();
                                }))
                            ->columnSpanFull(),
                        Forms\Components\TextInput::make('webhook_secret_preview')
                            ->label('Segredo do webhook')
                            ->helperText('Vai no header X-Webhook-Secret e assina o corpo (X-Webhook-Signature). Exclusivo da sua conta.')
                            ->afterStateHydrated(fn (Forms\Components\TextInput $component) => $component->state('••••••••••••'))
                            ->disabled()
                            ->dehydrated(false)
                            ->visibleOn('edit')
                            ->suffixActions([
                                Forms\Components\Actions\Action::make('showWebhookSecret')
                                    ->icon('heroicon-m-eye')
                                    ->tooltip('Mostrar segredo')
                                    ->action(fn () => Notification::make()
                                        ->title('Segredo do webhook')
                                        ->body(Config::first()?->webhookSecret())
                                        ->persistent()
                                        ->send()),
                                Forms\Components\Actions\Action::make('rotateWebhookSecret')
                                    ->icon('heroicon-m-arrow-path')
                                    ->color('danger')
                                    ->tooltip('Gerar novo segredo')
                                    ->requiresConfirmation()
                                    ->modalHeading('Gerar novo segredo do webhook?')
                                    ->modalDescription('O segredo atual deixa de valer na hora: atualize o seu sistema em seguida, ou ele vai recusar as próximas notificações.')
                                    ->action(fn () => Notification::make()
                                        ->title('Novo segredo do webhook')
                                        ->body(Config::first()?->rotateWebhookSecret())
                                        ->success()
                                        ->persistent()
                                        ->send()),
                            ])
                            ->columnSpanFull(),
                        Forms\Components\TextInput::make('notification_url')
                            ->label('URL de notificação (webhook)')
                            ->helperText('Recebe o aviso quando o pagamento muda de status.')
                            ->url()
                            ->rule(fn () => function (string $attribute, $value, \Closure $fail) {
                                if (! PublicUrl::privateAllowed() && PublicUrl::publicIp((string) $value) === null) {
                                    $fail('Use um endereço público (http ou https). Endereços locais ou de rede interna não são aceitos.');
                                }
                            })
                            ->required()
                            ->maxLength(255),
                        Forms\Components\TextInput::make('redirect_url')
                            ->label('URL de redirecionamento')
                            ->helperText('Para onde o pagador volta após concluir.')
                            ->url()
                            ->required()
                            ->maxLength(255),
                    ]),
                Forms\Components\Section::make('Checkout')
                    ->description('Validade do link de pagamento e identidade da sua marca. Logo e cores em branco usam o visual padrão.')
                    ->icon('heroicon-o-paint-brush')
                    ->columns(2)
                    ->schema([
                        Forms\Components\TextInput::make('duration')
                            ->label('Validade do checkout')
                            ->helperText('Vale para as novas cobranças.')
                            ->numeric()
                            ->minValue(1)
                            ->suffix('segundos')
                            ->required(),
                        Forms\Components\Group::make()->columnSpan(1),
                        Forms\Components\FileUpload::make('checkout_logo_path')
                            ->label('Logo')
                            ->helperText('PNG, JPG ou WebP, até 1 MB. Aparece no topo do checkout.')
                            ->disk(CheckoutBranding::DISK)
                            ->visibility('public')
                            ->image()
                            // SVG fica de fora de propósito: pode carregar script
                            ->acceptedFileTypes(['image/png', 'image/jpeg', 'image/webp'])
                            ->maxSize(1024)
                            // extensão pelo conteúdo e em minúsculas (o nome original pode ser `LOGO.PNG`)
                            ->getUploadedFileNameForStorageUsing(fn ($file) => \Illuminate\Support\Str::ulid().'.'.$file->guessExtension())
                            ->columnSpanFull(),
                        Forms\Components\ColorPicker::make('checkout_primary_color')
                            ->label('Cor primária')
                            ->helperText('Botões, aba selecionada, moldura do QR Code e ícones. Padrão: '.config('brand.primary.500'))
                            ->placeholder(config('brand.primary.500'))
                            ->regex(CheckoutBranding::HEX)
                            ->validationMessages(['regex' => 'Use uma cor no formato #RRGGBB.']),
                        Forms\Components\ColorPicker::make('checkout_secondary_color')
                            ->label('Cor secundária')
                            ->helperText('Fundo do cabeçalho, botão ao passar o mouse e destaques. Padrão: '.config('brand.primary.600').', ou um tom mais escuro da primária.')
                            ->placeholder(config('brand.primary.600'))
                            ->regex(CheckoutBranding::HEX)
                            ->validationMessages(['regex' => 'Use uma cor no formato #RRGGBB.']),
                    ]),
                Forms\Components\Section::make('Cartão de crédito')
                    ->description('Parcelamento sem juros oferecido no checkout. Vale para as novas cobranças.')
                    ->icon('heroicon-o-credit-card')
                    ->columns(2)
                    ->schema([
                        Forms\Components\Toggle::make('card_installments_enabled')
                            ->label('Permitir parcelamento')
                            ->helperText('Desligado: o cartão é cobrado sempre à vista (1x).')
                            ->default(true)
                            ->live()
                            ->columnSpanFull(),
                        Forms\Components\Select::make('card_max_installments')
                            ->label('Parcelas máximas')
                            ->options(fn () => collect(range(1, \App\Models\Config::MAX_INSTALLMENTS))
                                ->mapWithKeys(fn (int $n) => [$n => $n === 1 ? '1x (à vista)' : "até {$n}x"])
                                ->all())
                            ->default(\App\Models\Config::MAX_INSTALLMENTS)
                            ->required(fn (Forms\Get $get) => (bool) $get('card_installments_enabled'))
                            ->visible(fn (Forms\Get $get) => (bool) $get('card_installments_enabled'))
                            ->in(range(1, \App\Models\Config::MAX_INSTALLMENTS))
                            ->native(false),
                    ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            //'index' => Pages\ListConfigs::route('/'),
            'index' => Pages\CreateConfig::route('/create'),
            'edit' => Pages\EditConfig::route('/{record}/edit'),
        ];
    }
}
