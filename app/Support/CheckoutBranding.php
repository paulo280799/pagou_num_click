<?php

namespace App\Support;

use App\Models\Config;
use Illuminate\Support\Facades\Storage;

/** Identidade visual do checkout de uma conta. O que estiver em branco cai no padrão do produto. */
class CheckoutBranding
{
    public const DISK = 'branding';

    public const HEX = '/^#[0-9a-fA-F]{6}$/';

    /** Nome de arquivo de logo aceito (sem diretórios): o mesmo formato que a rota `branding.logo` serve. */
    public const LOGO_NAME = '/\A[A-Za-z0-9]+\.(png|jpe?g|webp)\z/';

    private function __construct(
        public readonly string $primary,
        public readonly string $secondary,
        public readonly ?string $logoUrl,
        private readonly bool $customColors,
    ) {}

    public static function fromConfig(?Config $config): self
    {
        // só hex entra no CSS da página, venha o que vier do banco
        $custom = fn (?string $color) => $color !== null && preg_match(self::HEX, $color) ? $color : null;

        $primary = $custom($config?->checkout_primary_color);
        $secondary = $custom($config?->checkout_secondary_color)
            // só a primária definida: a secundária é um tom mais escuro dela, nunca o verde padrão
            ?? ($primary ? self::darken($primary) : config('brand.primary.600'));

        $logo = $config?->checkout_logo_path;

        return new self(
            $primary ?? config('brand.primary.500'),
            $secondary,
            $logo ? Storage::disk(self::DISK)->url($logo) : null,
            $primary !== null || $custom($config?->checkout_secondary_color) !== null,
        );
    }

    /** Variáveis CSS consumidas pelas views do checkout. */
    public function cssVariables(): string
    {
        // o fundo claro padrão é um tom próprio da marca; com cor do cliente, deriva da primária
        $soft = $this->primary === config('brand.primary.500')
            ? config('brand.primary.50')
            : "color-mix(in srgb, {$this->primary} 12%, white)";

        $textOnPrimary = self::textOn($this->primary);
        $textOnSecondary = self::textOn($this->secondary);

        // áreas que no visual padrão são neutras e só ganham cor quando a conta personaliza
        [$headerBg, $headerText, $headerMuted, $headerLine, $tabBg, $tabText, $frame, $accent] = $this->customColors
            ? [
                $this->secondary, $textOnSecondary, "color-mix(in srgb, {$textOnSecondary} 72%, {$this->secondary})",
                $this->primary, $this->primary, $textOnPrimary, $this->primary, $this->primary,
            ]
            : ['#FFFFFF', '#141413', '#6B6A64', '#E8E6DF', '#FFFFFF', '#141413', '#E8E6DF', '#6B6A64'];

        // hover do botão: a secundária clareada (se escura) ou escurecida (se clara), sempre visível
        $hoverTarget = $textOnSecondary === '#FFFFFF' ? '#FFFFFF' : '#000000';
        $secondaryHover = "color-mix(in srgb, {$hoverTarget} 18%, {$this->secondary})";

        return "--brand: {$this->primary}; --brand-2: {$this->secondary}; --brand-2-hover: {$secondaryHover}; --brand-soft: {$soft};"
            ." --brand-on: {$textOnPrimary}; --brand-2-on: {$textOnSecondary};"
            ." --header-bg: {$headerBg}; --header-text: {$headerText}; --header-muted: {$headerMuted}; --header-line: {$headerLine};"
            ." --tab-bg: {$tabBg}; --tab-text: {$tabText}; --frame: {$frame}; --accent: {$accent};";
    }

    /** Texto sobre a cor: branco, exceto em cores claras (amarelo, bege...), onde ele sumiria. */
    private static function textOn(string $hex): string
    {
        [$r, $g, $b] = array_map(function (int $channel) {
            $c = $channel / 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, self::rgb($hex));

        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b > 0.45 ? '#141413' : '#FFFFFF';
    }

    private static function darken(string $hex): string
    {
        return sprintf('#%02X%02X%02X', ...array_map(fn (int $c) => (int) round($c * 0.78), self::rgb($hex)));
    }

    /** @return array{int, int, int} */
    private static function rgb(string $hex): array
    {
        return sscanf($hex, '#%02x%02x%02x');
    }
}
