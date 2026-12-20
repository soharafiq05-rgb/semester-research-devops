<?php

declare(strict_types=1);

namespace Tests;

use App\MlClientInterface;
use App\MlUnavailableException;

/** Test double for the Flask model service. */
final class FakeMlClient implements MlClientInterface
{
    public bool $available = true;
    /** @var array<string, int|float|string>|null */
    public ?array $lastFeatures = null;

    /** @param list<float> $probabilities */
    public function __construct(private int $prediction = 0, private array $probabilities = [0.947, 0.053])
    {
    }

    public function predict(array $features): array
    {
        if (!$this->available) {
            throw new MlUnavailableException('down');
        }
        $this->lastFeatures = $features;

        return ['prediction' => $this->prediction, 'probabilities' => $this->probabilities];
    }

    public function isHealthy(): bool
    {
        return $this->available;
    }
}
