<?php

declare(strict_types=1);

namespace App;

/** Minimal immutable HTTP request value object (keeps the app testable without a web server). */
final class Request
{
    /**
     * @param array<string, string> $query   query-string parameters
     * @param array<string, string> $headers header names in lower case
     */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $query = [],
        public readonly array $headers = [],
        public readonly string $body = '',
    ) {
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    public function bearerToken(): ?string
    {
        $value = $this->header('authorization');
        if ($value === null || stripos($value, 'Bearer ') !== 0) {
            return null;
        }
        $token = trim(substr($value, 7));

        return $token === '' ? null : $token;
    }

    /** @return array<string, mixed>|null decoded JSON object, or null when the body is not a JSON object */
    public function json(): ?array
    {
        if ($this->body === '') {
            return null;
        }
        $data = json_decode($this->body, true);
        if (!is_array($data) || array_is_list($data)) {
            return null;
        }

        /** @var array<string, mixed> $data */
        return $data;
    }

    public static function fromGlobals(): self
    {
        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (!is_string($value)) {
                continue;
            }
            if (str_starts_with($key, 'HTTP_')) {
                $headers[strtolower(str_replace('_', '-', substr($key, 5)))] = $value;
            } elseif ($key === 'CONTENT_TYPE') {
                $headers['content-type'] = $value;
            }
        }
        if (!isset($headers['authorization']) && function_exists('apache_request_headers')) {
            $apacheHeaders = apache_request_headers();
            foreach ($apacheHeaders as $name => $value) {
                if (strtolower($name) === 'authorization') {
                    $headers['authorization'] = $value;
                }
            }
        }
        $query = [];
        foreach ($_GET as $key => $value) {
            if (is_string($key) && is_string($value)) {
                $query[$key] = $value;
            }
        }
        $method = is_string($_SERVER['REQUEST_METHOD'] ?? null) ? $_SERVER['REQUEST_METHOD'] : 'GET';
        $uri = is_string($_SERVER['REQUEST_URI'] ?? null) ? $_SERVER['REQUEST_URI'] : '/';
        $path = parse_url($uri, PHP_URL_PATH);
        $body = file_get_contents('php://input');

        return new self(
            strtoupper($method),
            is_string($path) ? $path : '/',
            $query,
            $headers,
            $body === false ? '' : $body,
        );
    }
}
