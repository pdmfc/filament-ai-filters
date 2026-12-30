<?php

declare(strict_types=1);

namespace Pdmfc\FilamentAiFilters\Tests\Fixtures;

use Closure;
use Filament\Forms\Components\TextInput;
use Filament\QueryBuilder\Constraints\Operators\Operator;
use Filament\Schemas\Components\Component;
use Illuminate\Database\Eloquent\Builder;

class RangeOperator extends Operator
{
    private ?Closure $input = null;

    private bool $hasTwoInputs = false;

    public function apply(Builder $query, string $qualifiedColumn): Builder
    {
        $number = (int) ($this->getSettings()['number'] ?? $this->getSettings()['group']['number'] ?? 0);

        return $query->{$this->isInverse() ? 'whereNotBetween' : 'whereBetween'}($qualifiedColumn, [$number - 5, $number + 5]);
    }

    public function getFormSchema(): array
    {
        $input = $this->input === null ? TextInput::make('number')->numeric()->maxValue(1000)->required() : ($this->input)($this);

        return $this->hasTwoInputs ? [$input, TextInput::make('other')->numeric()] : [$input];
    }

    /**
     * @param  Closure(self): Component  $input
     */
    public function usingInput(Closure $input): static
    {
        $this->input = $input;

        return $this;
    }

    public function withTwoInputs(): static
    {
        $this->hasTwoInputs = true;

        return $this;
    }
}
