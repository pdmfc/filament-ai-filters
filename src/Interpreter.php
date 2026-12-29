<?php

declare(strict_types=1);

namespace Pdmfc\FilamentAiFilters;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Str;
use Laravel\Ai\Enums\Lab;
use Pdmfc\FilamentAiFilters\Agents\FilterAgent;
use UnexpectedValueException;

/**
 * Gets the model's answer to a description, decoded and still to be checked.
 */
final readonly class Interpreter
{
    /**
     * @param  array<array-key, Lab|string>|Lab|string|null  $provider
     */
    public function __construct(
        private FilterAgent $agent,
        private array|Lab|string|null $provider = null,
    ) {}

    /**
     * @return array<mixed>
     */
    public function interpret(string $description): array
    {
        $ttl = Config::integer('filament-ai-filters.cache_ttl');

        if ($ttl <= 0) {
            return $this->ask($description);
        }

        // Failures throw, so only usable answers are kept.
        return Cache::remember($this->cacheKey($description), $ttl, fn (): array => $this->ask($description));
    }

    /**
     * @return array<mixed>
     */
    private function ask(string $description): array
    {
        return $this->decode($this->agent->prompt($description, provider: $this->provider())->text);
    }

    private function cacheKey(string $description): string
    {
        return 'filament-ai-filters:'.hash('sha256', serialize([
            $this->agent->instructions(),
            $this->agent->model(),
            $this->provider(),
            $description,
        ]));
    }

    /**
     * Some models wrap the JSON in a code fence or in a sentence, however they are asked not to.
     *
     * @return array<mixed>
     */
    private function decode(string $text): array
    {
        $start = strpos($text, '{');
        $end = strrpos($text, '}');

        $answer = $start === false || $end === false
            ? null
            : json_decode(substr($text, $start, max(0, $end - $start + 1)), true);

        return is_array($answer)
            ? $answer
            : throw new UnexpectedValueException('The model did not answer with a JSON object.');
    }

    /**
     * @return array<array-key, Lab|string>|Lab|string|null
     */
    private function provider(): array|Lab|string|null
    {
        if ($this->provider !== null) {
            return $this->provider;
        }

        $names = Str::of(Config::string('filament-ai-filters.provider'))->explode(',')->map(fn (string $name): string => trim($name))->filter()->values()->all();

        return count($names) > 1 ? $names : ($names[0] ?? null);
    }
}
