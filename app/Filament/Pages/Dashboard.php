<?php

namespace App\Filament\Pages;

use App\Enums\DashboardPeriodEnum;
use App\Filament\Widgets\DashboardChart;
use App\Filament\Widgets\DashboardStats;
use App\Filament\Widgets\DashboardStatusStats;
use App\Support\PaymentsReport;
use Filament\Forms\Components\Select;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Components\Flex;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Symfony\Component\HttpFoundation\StreamedResponse;

class Dashboard extends BaseDashboard
{
    use HasFiltersForm {
        mountHasFilters as private mountStoredFilters;
    }

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-chart-bar';

    protected static ?string $navigationLabel = 'Dashboard';

    protected static ?string $title = 'Dashboard';

    protected static ?int $navigationSort = 0;

    /** Sem filtro salvo na sessão/URL, abre em "Hoje" (o select do formulário reflete o mesmo valor). */
    public function mountHasFilters(): void
    {
        $this->mountStoredFilters();

        if (blank($this->filters['period'] ?? null)) {
            $this->filters = ['period' => DashboardPeriodEnum::TODAY->value];
            $this->getFiltersForm()->fill($this->filters);
        }
    }

    public function filtersForm(Schema $schema): Schema
    {
        return $schema->components([
            Flex::make([
                Select::make('period')
                    ->label('Período')
                    ->options(DashboardPeriodEnum::options())
                    ->default(DashboardPeriodEnum::TODAY->value)
                    ->selectablePlaceholder(false)
                    ->native(false)
                    ->prefixIcon('heroicon-o-calendar')
                    ->live()
                    ->grow(false)
                    ->extraFieldWrapperAttributes(['style' => 'min-width: 14rem']),
                View::make('filament.pages.dashboard-download-button')->grow(false),
            ])->columnSpanFull()->from('sm'),
        ]);
    }

    /** Baixa o CSV dos pagamentos do período selecionado. */
    public function downloadReport(): StreamedResponse
    {
        $report = new PaymentsReport(DashboardPeriodEnum::fromFilters($this->filters));

        return response()->streamDownload(function () use ($report) {
            $out = fopen('php://output', 'w');
            $report->write($out);
            fclose($out);
        }, $report->filename(), ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function getWidgets(): array
    {
        return [
            DashboardStats::class,
            DashboardChart::class,
            DashboardStatusStats::class,
        ];
    }

    public function getColumns(): int|array
    {
        return 1;
    }
}
