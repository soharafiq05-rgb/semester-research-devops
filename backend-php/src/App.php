<?php

declare(strict_types=1);

namespace App;

/** Front controller: routing, CORS, authentication and orchestration of the research model. */
final class App
{
    private const DISCLAIMER = 'Research/teaching prototype only. Not for real booking decisions.';

    public function __construct(
        private readonly Config $config,
        private readonly Store $store,
        private readonly MlClientInterface $ml,
        private readonly ?\Closure $clock = null,
    ) {
    }

    public function handle(Request $request): Response
    {
        $cors = $this->corsHeaders($request);

        if ($request->method === 'OPTIONS') {
            return new Response(204, $cors, '');
        }

        try {
            $response = $this->route($request);
        } catch (HttpException $e) {
            $response = Response::json($e->status, ['error' => $e->getMessage()] + $e->extra);
        } catch (\Throwable $e) {
            error_log('Unhandled error: ' . $e::class . ': ' . $e->getMessage());
            $response = Response::json(500, ['error' => 'Internal server error']);
        }

        return $response->withHeaders($cors);
    }

    private function route(Request $r): Response
    {
        $method = $r->method;
        $path = rtrim($r->path, '/') === '' ? '/' : rtrim($r->path, '/');

        if ($path === '/api/health' && $method === 'GET') {
            return Response::json(200, ['status' => 'ok', 'service' => 'php-gateway']);
        }
        if ($path === '/api/ml/health' && $method === 'GET') {
            return $this->ml->isHealthy()
                ? Response::json(200, ['status' => 'ok', 'service' => 'ml-service'])
                : Response::json(503, ['status' => 'unavailable', 'service' => 'ml-service']);
        }
        if ($path === '/api/register' && $method === 'POST') {
            return $this->register($r);
        }
        if ($path === '/api/login' && $method === 'POST') {
            return $this->login($r);
        }

        // Everything below requires a valid bearer token.
        if (str_starts_with($path, '/api/')) {
            $known = $this->isKnownProtectedRoute($method, $path);
            if (!$known) {
                throw new HttpException(404, 'Not found');
            }
            $user = $this->authenticate($r);

            if ($path === '/api/me') {
                return Response::json(200, ['id' => $user['id'], 'email' => $user['email'], 'name' => $user['name']]);
            }
            if ($path === '/api/logout') {
                $token = $r->bearerToken();
                if ($token !== null) {
                    $this->store->deleteSession(hash('sha256', $token));
                }

                return Response::json(200, ['status' => 'logged out']);
            }
            if ($path === '/api/records') {
                return $this->listRecords($r);
            }
            if ($path === '/api/predictions') {
                return Response::json(200, ['items' => $this->store->predictionsForUser($user['id'], 50)]);
            }
            if ($path === '/api/predict') {
                return $this->predictFromBody($r, $user['id']);
            }
            if (preg_match('#^/api/records/(\d+)/predict$#', $path, $m) === 1) {
                return $this->predictForRecord((int) $m[1], $user['id']);
            }
            if (preg_match('#^/api/records/(\d+)$#', $path, $m) === 1) {
                return $this->showRecord((int) $m[1]);
            }
        }

        throw new HttpException(404, 'Not found');
    }

    private function isKnownProtectedRoute(string $method, string $path): bool
    {
        if ($method === 'GET') {
            return in_array($path, ['/api/me', '/api/records', '/api/predictions'], true)
                || preg_match('#^/api/records/\d+$#', $path) === 1;
        }
        if ($method === 'POST') {
            return in_array($path, ['/api/logout', '/api/predict'], true)
                || preg_match('#^/api/records/\d+/predict$#', $path) === 1;
        }

        return false;
    }

    // ---- auth --------------------------------------------------------------

    private function register(Request $r): Response
    {
        $body = $r->json() ?? throw new HttpException(400, 'Expected a JSON object');
        $email = strtolower(trim($this->str($body, 'email')));
        $name = trim($this->str($body, 'name'));
        $password = $this->str($body, 'password');

        $errors = [];
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'] = 'A valid email is required';
        }
        if ($name === '' || mb_strlen($name) > 100) {
            $errors['name'] = 'Name is required (max 100 characters)';
        }
        if (strlen($password) < 8) {
            $errors['password'] = 'Password must be at least 8 characters';
        }
        if ($errors !== []) {
            throw new HttpException(422, 'Validation failed', ['fields' => $errors]);
        }
        if ($this->store->findUserByEmail($email) !== null) {
            throw new HttpException(409, 'An account with this email already exists');
        }

        $id = $this->store->createUser($email, $name, password_hash($password, PASSWORD_DEFAULT));

        return Response::json(201, ['id' => $id, 'email' => $email, 'name' => $name]);
    }

    private function login(Request $r): Response
    {
        $body = $r->json() ?? throw new HttpException(400, 'Expected a JSON object');
        $email = strtolower(trim($this->str($body, 'email')));
        $password = $this->str($body, 'password');

        $user = $this->store->findUserByEmail($email);
        if ($user === null || !password_verify($password, $user['password_hash'])) {
            throw new HttpException(401, 'Invalid email or password');
        }

        $token = bin2hex(random_bytes(32));
        $this->store->createSession(
            $user['id'],
            hash('sha256', $token),
            $this->now() + $this->config->tokenTtlHours * 3600,
        );

        return Response::json(200, [
            'token' => $token,
            'token_type' => 'Bearer',
            'expires_in' => $this->config->tokenTtlHours * 3600,
            'user' => ['id' => $user['id'], 'email' => $user['email'], 'name' => $user['name']],
        ]);
    }

    /** @return array{id: int, email: string, name: string, password_hash: string} */
    private function authenticate(Request $r): array
    {
        $token = $r->bearerToken();
        $user = $token === null ? null : $this->store->userForToken(hash('sha256', $token), $this->now());
        if ($user === null) {
            throw new HttpException(401, 'Authentication required');
        }

        return $user;
    }

    // ---- records & predictions ----------------------------------------------

    private function listRecords(Request $r): Response
    {
        $page = max(1, (int) ($r->query['page'] ?? 1));
        $perPage = min(100, max(1, (int) ($r->query['per_page'] ?? 20)));
        $hotel = $r->query['hotel'] ?? null;
        if ($hotel !== null && !in_array($hotel, ['City Hotel', 'Resort Hotel'], true)) {
            throw new HttpException(422, 'hotel must be "City Hotel" or "Resort Hotel"');
        }
        $result = $this->store->recordsPage($page, $perPage, $hotel);

        return Response::json(200, [
            'items' => $result['items'],
            'page' => $page,
            'per_page' => $perPage,
            'total' => $result['total'],
        ]);
    }

    private function showRecord(int $id): Response
    {
        $record = $this->store->findRecord($id) ?? throw new HttpException(404, 'Record not found');

        return Response::json(200, $record);
    }

    private function predictForRecord(int $recordId, int $userId): Response
    {
        $record = $this->store->findRecord($recordId) ?? throw new HttpException(404, 'Record not found');
        $features = $record['features'];
        if (!is_array($features)) {
            throw new HttpException(500, 'Stored record is corrupted');
        }

        return $this->runPrediction($userId, $recordId, $this->normalise($features));
    }

    private function predictFromBody(Request $r, int $userId): Response
    {
        $body = $r->json() ?? throw new HttpException(400, 'Expected a JSON object');

        return $this->runPrediction($userId, null, $this->normalise($body));
    }

    /**
     * @param array<mixed> $input
     * @return array<string, int|float|string>
     */
    private function normalise(array $input): array
    {
        try {
            /** @var array<string, mixed> $input */
            return FeatureSchema::normalise($input);
        } catch (InvalidFeaturesException $e) {
            throw new HttpException(422, 'Input features do not match the model schema', [
                'missing' => $e->missing,
                'invalid' => $e->invalid,
                'unknown' => $e->unknown,
            ]);
        }
    }

    /** @param array<string, int|float|string> $features */
    private function runPrediction(int $userId, ?int $recordId, array $features): Response
    {
        try {
            $result = $this->ml->predict($features);
        } catch (MlRejectedException) {
            throw new HttpException(502, 'The model service rejected the request');
        } catch (MlUnavailableException) {
            throw new HttpException(503, 'The prediction service is unavailable, please retry shortly');
        }

        [$pNot, $pCancel] = $result['probabilities'];
        $id = $this->store->createPrediction($userId, $recordId, $features, $result['prediction'], $pNot, $pCancel);

        return Response::json(200, [
            'id' => $id,
            'record_id' => $recordId,
            'prediction' => $result['prediction'],
            'label' => $result['prediction'] === 1 ? 'Likely to cancel' : 'Not likely to cancel',
            'probabilities' => ['not_canceled' => $pNot, 'canceled' => $pCancel],
            'decision' => $this->config->valueRule->decide($pCancel, $features),
            'disclaimer' => self::DISCLAIMER,
        ]);
    }

    // ---- helpers -------------------------------------------------------------

    /** @param array<string, mixed> $body */
    private function str(array $body, string $key): string
    {
        $value = $body[$key] ?? '';

        return is_string($value) ? $value : '';
    }

    private function now(): int
    {
        return $this->clock === null ? time() : (int) ($this->clock)();
    }

    /** @return array<string, string> */
    private function corsHeaders(Request $r): array
    {
        $origin = $r->header('origin');
        if ($origin === null) {
            return [];
        }
        $allowed = in_array('*', $this->config->corsOrigins, true)
            || in_array($origin, $this->config->corsOrigins, true);
        if (!$allowed) {
            return [];
        }

        return [
            'Access-Control-Allow-Origin' => $origin,
            'Vary' => 'Origin',
            'Access-Control-Allow-Methods' => 'GET, POST, OPTIONS',
            'Access-Control-Allow-Headers' => 'Authorization, Content-Type',
            'Access-Control-Max-Age' => '600',
        ];
    }
}
