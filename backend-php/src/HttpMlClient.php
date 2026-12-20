<?php

declare(strict_types=1);

namespace App;

/** Talks to the Python/Flask research model service over the Docker network. */
final class HttpMlClient implements MlClientInterface
{
    public function __construct(private readonly string $baseUrl, private readonly int $timeoutSeconds = 10)
    {
    }

    public function predict(array $features): array
    {
        [$status, $body] = $this->request('POST', '/predict', json_encode($features, JSON_THROW_ON_ERROR));

        if ($status === 400) {
            throw new MlRejectedException('Model service rejected the input');
        }
        if ($status !== 200) {
            throw new MlUnavailableException('Model service returned HTTP ' . $status);
        }

        $data = json_decode($body, true);
        if (!is_array($data) || !isset($data['prediction']) || !is_numeric($data['prediction'])
            || !isset($data['probabilities']) || !is_array($data['probabilities'])) {
            throw new MlUnavailableException('Model service returned an unexpected response');
        }

        $probabilities = [];
        foreach ($data['probabilities'] as $p) {
            if (!is_numeric($p)) {
                throw new MlUnavailableException('Model service returned invalid probabilities');
            }
            $probabilities[] = (float) $p;
        }
        if (count($probabilities) !== 2) {
            throw new MlUnavailableException('Model service returned invalid probabilities');
        }

        return ['prediction' => (int) $data['prediction'], 'probabilities' => $probabilities];
    }

    public function isHealthy(): bool
    {
        try {
            [$status] = $this->request('GET', '/health', null);
        } catch (MlUnavailableException) {
            return false;
        }

        return $status === 200;
    }

    /**
     * @param non-empty-string $method
     * @return array{0: int, 1: string}
     */
    private function request(string $method, string $path, ?string $payload): array
    {
        $ch = curl_init($this->baseUrl . $path);
        if ($ch === false) {
            throw new MlUnavailableException('Could not initialise HTTP client');
        }
        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $this->timeoutSeconds,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_CUSTOMREQUEST => $method,
        ];
        if ($payload !== null) {
            $options[CURLOPT_POSTFIELDS] = $payload;
            $options[CURLOPT_HTTPHEADER] = ['Content-Type: application/json'];
        }
        curl_setopt_array($ch, $options);

        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $failed = $body === false;
        curl_close($ch);

        if ($failed || !is_string($body)) {
            throw new MlUnavailableException('Model service is unreachable');
        }

        return [$status, $body];
    }
}
