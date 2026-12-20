<?php

declare(strict_types=1);

namespace App;

/** Runtime configuration, read from environment variables (see .env.example). */
final class Config
{
    /** @param list<string> $corsOrigins */
    public function __construct(
        public readonly string $dbPath,
        public readonly string $mlUrl,
        public readonly array $corsOrigins,
        public readonly ?string $seedCsv,
        public readonly int $tokenTtlHours,
        public readonly ValueRule $valueRule = new ValueRule(),
    ) {
    }

    public static function fromEnv(): self
    {
        $origins = array_values(array_filter(
            array_map('trim', explode(',', self::env('CORS_ORIGINS', 'http://localhost:4200'))),
            static fn (string $o): bool => $o !== '',
        ));
        $seed = self::env('SEED_CSV', '');

        return new self(
            self::env('DB_PATH', __DIR__ . '/../var/app.db'),
            rtrim(self::env('ML_SERVICE_URL', 'http://ml-service:5000'), '/'),
            $origins,
            $seed === '' ? null : $seed,
            max(1, (int) self::env('TOKEN_TTL_HOURS', '12')),
            new ValueRule((float) self::env('VALUE_RULE_R', '0.5'), (float) self::env('VALUE_RULE_K', '25')),
        );
    }

    private static function env(string $name, string $default): string
    {
        $value = getenv($name);

        return $value === false || $value === '' ? $default : $value;
    }
}
