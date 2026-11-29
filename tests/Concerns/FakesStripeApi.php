<?php

namespace Tests\Concerns;

use App\Services\Payments\PaymentGateway;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;
use Stripe\Util\CaseInsensitiveArray;

/**
 * The real StripeGateway (stripe-php) talking to a stand-in for Stripe's API: each request is recorded, and the
 * answer is the next one queued for "METHOD /v1/path" (the last one repeats until a new one is queued). Lets the
 * tests run the card matrix — success, decline, insufficient funds, 3-D Secure — and refunds without keys or a
 * network.
 */
trait FakesStripeApi
{
    /** @var list<array{method: string, path: string, params: array<string, mixed>, idempotency_key: ?string}> */
    public array $stripeRequests = [];

    /** @var array<string, list<array{0: int, 1: array<string, mixed>}>> */
    private array $stripeAnswers = [];

    protected function fakeStripeApi(): void
    {
        config(['payments.driver' => 'stripe', 'payments.stripe.key' => 'pk_test_x', 'payments.stripe.secret' => 'sk_test_x', 'payments.stripe.webhook_secret' => 'whsec_x']);
        $this->app->forgetInstance(PaymentGateway::class);

        $test = $this;
        ApiRequestor::setHttpClient(new class($test) implements ClientInterface
        {
            public function __construct(private object $test) {}

            public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
            {
                return $this->test->answerStripe((string) $method, (string) $absUrl, (array) $headers, (array) $params);
            }
        });
        $this->beforeApplicationDestroyed(fn () => ApiRequestor::setHttpClient(null));
    }

    /** @var array<string, true> routes whose last answer was already given (a new answer replaces it) */
    private array $stripeServed = [];

    /** @param  array<string, mixed>  $body */
    protected function stripeAnswers(string $route, array $body, int $code = 200): void
    {
        if (isset($this->stripeServed[$route])) {
            $this->stripeAnswers[$route] = [];
            unset($this->stripeServed[$route]);
        }
        $this->stripeAnswers[$route][] = [$code, $body];
    }

    /**
     * @param  list<string>  $headers
     * @param  array<string, mixed>  $params
     * @return array{0: string, 1: int, 2: CaseInsensitiveArray}
     */
    public function answerStripe(string $method, string $absUrl, array $headers, array $params): array
    {
        $path = (string) parse_url($absUrl, PHP_URL_PATH);
        $key = collect($headers)->first(fn ($header) => str_starts_with(strtolower((string) $header), 'idempotency-key:'));
        $this->stripeRequests[] = ['method' => strtoupper($method), 'path' => $path, 'params' => $params, 'idempotency_key' => $key ? trim(substr($key, 16)) : null];

        $route = strtoupper($method).' '.$path;
        $queue = $this->stripeAnswers[$route] ?? [];
        $this->assertNotEmpty($queue, "No Stripe answer queued for {$route}");
        if (count($queue) > 1) {
            [$code, $body] = array_shift($this->stripeAnswers[$route]);
        } else {
            [$code, $body] = $queue[0];
            $this->stripeServed[$route] = true;
        }

        return [json_encode($body, JSON_THROW_ON_ERROR), $code, new CaseInsensitiveArray(['request-id' => 'req_test'])];
    }

    /** The last request to "METHOD /v1/path". @return array{method: string, path: string, params: array<string, mixed>, idempotency_key: ?string} */
    protected function lastStripeRequest(string $route): array
    {
        $request = collect($this->stripeRequests)->last(fn ($request) => $route === $request['method'].' '.$request['path']);
        $this->assertNotNull($request, "No request to {$route}");

        return $request;
    }

    /**
     * A PaymentIntent as Stripe sends it.
     *
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    protected function stripeIntent(string $status, int $amount, array $extra = []): array
    {
        return $extra + ['id' => 'pi_test_1', 'object' => 'payment_intent', 'amount' => $amount, 'currency' => 'usd', 'status' => $status, 'client_secret' => 'pi_test_1_secret_1', 'latest_charge' => null, 'payment_method' => null, 'last_payment_error' => null];
    }
}
