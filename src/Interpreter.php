<?php

declare(strict_types=1);

namespace Pdmfc\FilamentAiFilters;

use Illuminate\Support\Arr;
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
     * Create a new interpreter.
     *
     * @param  array<array-key, Lab|string>|Lab|string|null  $provider
     */
    public function __construct(
        private FilterAgent $agent,
        private array|Lab|string|null $provider = null,
    ) {}

    /**
     * Get the answer to a description, from the cache if it was asked before.
     *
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
     * Get the answer to a description from the model.
     *
     * @return array<mixed>
     */
    private function ask(string $description): array
    {
        return $this->decode($this->agent->prompt($description, provider: $this->provider())->text);
    }

    /**
     * Get the key that an answer is cached under.
     */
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
     * Get the JSON object in an answer.
     *
     * Some models wrap it in a code fence or in a sentence, however they are asked not to,
     * or give a second one to correct the first.
     *
     * @return array<mixed>
     */
    private function decode(string $text): array
    {
        // Balanced braces, except for those within a JSON string.
        preg_match_all('/\{(?:[^{}"]|"(?:[^"\\\\]|\\\\.)*+"|(?R))*+\}/s', $text, $matches);

        $answer = collect($matches[0])
            ->map(fn (string $json): mixed => json_decode($json, true))
            ->last($this->isAnswer(...));

        return is_array($answer)
            ? $answer
            : throw new UnexpectedValueException('The model did not answer with a JSON object.');
    }

    /**
     * Determine if this is a whole answer, and not what is left of one that was cut short.
     */
    private function isAnswer(mixed $json): bool
    {
        return $json === [] || (is_array($json) && Arr::hasAny($json, ['conditions', 'search', 'sort', 'unsupported']));
    }

    /**
     * Get the provider of the action or, failing that, of the configuration.
     *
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
