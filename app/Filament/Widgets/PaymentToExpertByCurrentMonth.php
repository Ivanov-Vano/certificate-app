<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\CertificateResource;
use Carbon\Carbon;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;
use Illuminate\Support\Facades\Log;

class PaymentToExpertByCurrentMonth extends BaseWidget
{

    protected static ?int $sort = 5;

    protected int | string | array $columnSpan = 'full';

    protected static ?string $heading = 'Статистика по экспертам за месяц';

    public static function canView():bool
    {
        return auth()->user()->hasAnyRole(['Администратор', 'Суперпользователь', 'Руководитель', 'Эксперт']);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(
                CertificateResource::getEloquentQuery()
            )

            ->defaultPaginationPageOption(0)
            ->columns([
                TextColumn::make('cost')
                    ->summarize(Sum::make()->money('RUB'))
                    ->label('Cтоимость'),
            ])
            ->groups([
                Group::make('expert.full_name')
                    ->label('ФИО')
                    ->collapsible(),
            ])
            ->defaultGroup('expert.full_name')
            ->groupsOnly()
            ->filters([
                SelectFilter::make('period')
                    ->label('Период')
                    ->options(function () {
                        $current  = Carbon::now()->startOfMonth();
                        $previous = Carbon::now()->subMonthNoOverflow()->startOfMonth();

                        return [
                            $current->format('Y-m')  => 'текущий (' . $current->translatedFormat('F Y') . ')',
                            $previous->format('Y-m') => 'предыдущий (' . $previous->translatedFormat('F Y') . ')',
                        ];
                    })
                    ->default(Carbon::now()->startOfMonth()->format('Y-m'))
                    ->query(function ($query, array $data) {
                        $value = $data['value'] ?? null;

                        if (blank($value)) {
                            return $query;
                        }

                        // $value = 'Y-m' → строим границы месяца с учётом года
                        $start = Carbon::createFromFormat('Y-m', $value)->startOfMonth();
                        $end   = $start->copy()->endOfMonth();

                        return $query->whereBetween('certificate_date', [
                            $start->copy()->startOfDay(),
                            $end->copy()->endOfDay(),
                        ]);
                    }),
            ]);
    }
}
