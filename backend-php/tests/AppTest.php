<?php

declare(strict_types=1);

namespace Tests;

use App\App;
use App\Config;
use App\Database;
use App\Request;
use App\Store;
use PHPUnit\Framework\TestCase;

final class AppTest extends TestCase
{
    private App $app;
    private Store $store;
    private FakeMlClient $ml;
    private int $now = 1_800_000_000;

    protected function setUp(): void
    {
        $this->store = new Store(Database::connect(':memory:'));
        $this->store->migrate();
        $this->ml = new FakeMlClient();
        $config = new Config(':memory:', 'http://ml-service:5000', ['http://localhost:4200'], null, 12);
        $this->app = new App($config, $this->store, $this->ml, fn (): int => $this->now);
    }

    /**
     * @param array<string, mixed>|null $body
     * @param array<string, string> $headers
     * @param array<string, string> $query
     * @return array{0: int, 1: array<string, mixed>, 2: array<string, string>}
     */
    private function call(string $method, string $path, ?array $body = null, ?string $token = null, array $headers = [], array $query = []): array
    {
        if ($token !== null) {
            $headers['authorization'] = 'Bearer ' . $token;
        }
        $request = new Request($method, $path, $query, $headers, $body === null ? '' : json_encode($body, JSON_THROW_ON_ERROR));
        $response = $this->app->handle($request);
        $decoded = $response->body === '' ? [] : json_decode($response->body, true);

        return [$response->status, is_array($decoded) ? $decoded : [], $response->headers];
    }

    private function loginToken(): string
    {
        $this->call('POST', '/api/register', ['email' => 'soha@example.com', 'name' => 'Soha', 'password' => 'correct-horse']);
        [, $data] = $this->call('POST', '/api/login', ['email' => 'soha@example.com', 'password' => 'correct-horse']);
        $this->assertIsString($data['token']);

        return $data['token'];
    }

    public function testHealthEndpoint(): void
    {
        [$status, $data] = $this->call('GET', '/api/health');

        $this->assertSame(200, $status);
        $this->assertSame('ok', $data['status']);
    }

    public function testRegisterLoginAndMe(): void
    {
        $token = $this->loginToken();
        [$status, $data] = $this->call('GET', '/api/me', null, $token);

        $this->assertSame(200, $status);
        $this->assertSame('soha@example.com', $data['email']);
    }

    public function testRegisterValidatesInput(): void
    {
        [$status, $data] = $this->call('POST', '/api/register', ['email' => 'nope', 'name' => '', 'password' => 'short']);

        $this->assertSame(422, $status);
        $this->assertArrayHasKey('fields', $data);
        $this->assertCount(3, (array) $data['fields']);
    }

    public function testDuplicateEmailIsRejected(): void
    {
        $this->loginToken();
        [$status] = $this->call('POST', '/api/register', ['email' => 'SOHA@example.com', 'name' => 'Again', 'password' => 'another-pass']);

        $this->assertSame(409, $status);
    }

    public function testWrongPasswordIsRejected(): void
    {
        $this->loginToken();
        [$status] = $this->call('POST', '/api/login', ['email' => 'soha@example.com', 'password' => 'wrong-password']);

        $this->assertSame(401, $status);
    }

    public function testProtectedRoutesNeedAToken(): void
    {
        [$status] = $this->call('GET', '/api/records');
        $this->assertSame(401, $status);

        [$status] = $this->call('GET', '/api/records', null, 'not-a-real-token');
        $this->assertSame(401, $status);
    }

    public function testExpiredTokenIsRejected(): void
    {
        $token = $this->loginToken();
        $this->now += 13 * 3600;

        [$status] = $this->call('GET', '/api/me', null, $token);

        $this->assertSame(401, $status);
    }

    public function testLogoutInvalidatesToken(): void
    {
        $token = $this->loginToken();
        $this->call('POST', '/api/logout', null, $token);

        [$status] = $this->call('GET', '/api/me', null, $token);

        $this->assertSame(401, $status);
    }

    public function testRecordCatalogueListAndDetails(): void
    {
        $token = $this->loginToken();
        $second = ['hotel' => 'City Hotel'] + SampleData::booking();
        $this->store->insertRecord(SampleData::booking(), 0);
        $this->store->insertRecord($second, 1);

        [$status, $list] = $this->call('GET', '/api/records', null, $token, [], ['per_page' => '1']);
        $this->assertSame(200, $status);
        $this->assertSame(2, $list['total']);
        $this->assertCount(1, (array) $list['items']);

        [, $city] = $this->call('GET', '/api/records', null, $token, [], ['hotel' => 'City Hotel']);
        $this->assertSame(1, $city['total']);

        [$status, $detail] = $this->call('GET', '/api/records/1', null, $token);
        $this->assertSame(200, $status);
        $this->assertSame('Resort Hotel', $detail['hotel']);
        $this->assertArrayHasKey('features', $detail);

        [$status] = $this->call('GET', '/api/records/999', null, $token);
        $this->assertSame(404, $status);

        [$status] = $this->call('GET', '/api/records', null, $token, [], ['hotel' => 'Moon Base']);
        $this->assertSame(422, $status);
    }

    public function testPredictionForRecordIsStoredAndListed(): void
    {
        $token = $this->loginToken();
        $this->store->insertRecord(SampleData::booking(), null);

        [$status, $data] = $this->call('POST', '/api/records/1/predict', null, $token);

        $this->assertSame(200, $status);
        $this->assertSame(0, $data['prediction']);
        $this->assertSame('Not likely to cancel', $data['label']);
        $this->assertEqualsWithDelta(0.947, ((array) $data['probabilities'])['not_canceled'], 0.0001);
        // zero-value sample booking: nothing at risk, so the value rule does not act
        $this->assertFalse(((array) $data['decision'])['act']);
        $this->assertNotNull($this->ml->lastFeatures);
        $this->assertCount(28, $this->ml->lastFeatures);

        [, $history] = $this->call('GET', '/api/predictions', null, $token);
        $this->assertCount(1, (array) $history['items']);
    }

    public function testPredictFromBodyValidatesSchema(): void
    {
        $token = $this->loginToken();
        $partial = SampleData::booking();
        unset($partial['adr']);

        [$status, $data] = $this->call('POST', '/api/predict', $partial, $token);
        $this->assertSame(422, $status);
        $this->assertSame(['adr'], $data['missing']);

        [$status, $data] = $this->call('POST', '/api/predict', SampleData::booking(), $token);
        $this->assertSame(200, $status);
        $this->assertSame('Not likely to cancel', $data['label']);
    }

    public function testLikelyToCancelLabel(): void
    {
        $this->ml = new FakeMlClient(1, [0.12, 0.88]);
        $this->app = new App(
            new Config(':memory:', 'http://ml-service:5000', [], null, 12),
            $this->store,
            $this->ml,
            fn (): int => $this->now,
        );
        $token = $this->loginToken();

        [, $data] = $this->call('POST', '/api/predict', SampleData::booking(), $token);

        $this->assertSame('Likely to cancel', $data['label']);
    }

    public function testModelServiceOutageReturns503(): void
    {
        $token = $this->loginToken();
        $this->ml->available = false;

        [$status] = $this->call('POST', '/api/predict', SampleData::booking(), $token);
        $this->assertSame(503, $status);

        [$status] = $this->call('GET', '/api/ml/health');
        $this->assertSame(503, $status);
    }

    public function testCorsPreflightAndOriginPolicy(): void
    {
        [$status, , $headers] = $this->call('OPTIONS', '/api/login', null, null, ['origin' => 'http://localhost:4200']);
        $this->assertSame(204, $status);
        $this->assertSame('http://localhost:4200', $headers['Access-Control-Allow-Origin']);

        [, , $headers] = $this->call('GET', '/api/health', null, null, ['origin' => 'http://evil.example']);
        $this->assertArrayNotHasKey('Access-Control-Allow-Origin', $headers);
    }

    public function testUnknownRouteIs404(): void
    {
        [$status] = $this->call('GET', '/api/nothing-here');
        $this->assertSame(404, $status);

        [$status] = $this->call('GET', '/');
        $this->assertSame(404, $status);
    }

    public function testBadJsonBodyIs400(): void
    {
        $response = $this->app->handle(new Request('POST', '/api/login', [], [], 'not json'));

        $this->assertSame(400, $response->status);
    }
}
