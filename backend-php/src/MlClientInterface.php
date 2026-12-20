<?php

declare(strict_types=1);

namespace App;

interface MlClientInterface
{
    /**
     * @param array<string, int|float|string> $features
     * @return array{prediction: int, probabilities: list<float>}
     * @throws MlUnavailableException when the model service cannot be reached or fails
     * @throws MlRejectedException    when the model service rejects the input
     */
    public function predict(array $features): array;

    public function isHealthy(): bool;
}
