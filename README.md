# Official FeatureHub PHP SDK

## Overview
To control the feature flags from the FeatureHub Admin console, either create a SaaS account at [app.featurehub.io](https://app.featurehub.io) (free 30-day trial) or install the app using our guide [here](https://docs.featurehub.io/featurehub/latest/installation.html)

PHP 8.1+ is required.

## SDK installation

```bash
composer require featurehub/php-sdk
```

## Options to get feature updates

There are 2 ways to request for feature updates via this SDK:

- **Polling client (GET request updates)** - *Recommended for PHP*

    In this mode you can set an interval (from 0 - just once) to any number of seconds between polling. This is the recommended approach for PHP's request lifecycle, where each request typically creates a fresh SDK instance, polls once, and evaluates features.

- **SSE (Server Sent Events) streaming**

    A thin streaming implementation using Guzzle. This is more suitable for long-running PHP processes (e.g. workers, daemons). For typical web requests, polling is preferred.

## Quick start

### Connecting to FeatureHub
There are 3 steps to connecting:
1) Copy FeatureHub API Key from the FeatureHub Admin Console
2) Create FeatureHub config
3) Check FeatureHub Repository readiness and request feature state

#### 1. API Key from the FeatureHub Admin Console
Find and copy your API Key from the FeatureHub Admin Console on the API Keys page -
you will use this in your code to configure feature updates for your environments.
It should look similar to this: `default/71ed3c04-122b-4312-9ea8-06b2b8d6ceac/fsTmCrcZZoGyl56kPHxfKAkbHrJ7xZMKO3dlBiab5IqUXjgKvqpjxYdI8zdXiJqYCpv92Jrki0jY5taE`.
There are two options - a Server Evaluated API Key and a Client Evaluated API Key. More on this [here](https://docs.featurehub.io/#_client_and_server_api_keys)

Client Side evaluation is intended for use in secure environments (such as microservices) and is intended for rapid client side evaluation, per request for example.

Server Side evaluation is more suitable when you are using an _insecure client_ (e.g. command line tool). This also means you evaluate one user per client.

#### 2. Create FeatureHub config:

Create `FeatureHubConfig`. You need to provide the API Key and the URL of the FeatureHub Edge server.

```php
use FeatureHub\Sdk\FeatureHubConfig;

$edgeUrl = 'http://localhost:8085/';
$clientEvalKey = 'default/3f7a1a34-642b-4054-a82f-1ca2d14633ed/aH0l9TDXzauYq6rKQzVUPwbzmzGRqe*oPqyYqhUlVC50RxAzSmx';

$config = new FeatureHubConfig($edgeUrl, [$clientEvalKey]);
$config->init();
```

By default, this SDK will use the streaming edge service. To use the polling client instead (recommended for PHP web requests):

```php
$config->usePollingEdgeService(30);
// OR
$config->usePollingEdgeService(); // uses environment variable FEATUREHUB_POLL_INTERVAL or default of 30
```

In this case it is configured for requesting an update every 30 seconds.

For single-request usage (poll once and evaluate):

```php
$config->usePollingEdgeService(0); // interval of 0 = poll once only
$config->init();
```

#### 3. Check FeatureHub Repository readiness and request feature state

Check for FeatureHub Repository readiness:
```php
if ($config->repository()->isReady()) {
    // do something
}
```

If you are not intending to use rollout strategies, you can pass empty context to the SDK:

```php
function nameArg(FeatureHubConfig $config): string
{
    if ($config->newContext()->buildSync()->feature('FEATURE_TITLE_TO_UPPERCASE')->getFlag()) {
        return "HELLO WORLD";
    }
    return "hello world";
}
```

If you are using rollout strategies and targeting rules, they are all determined by the active _user context_. In this example we pass `userKey` to the context:

```php
function nameArg(string $name, FeatureHubConfig $config): string
{
    $ctx = $config->newContext()->userKey($name)->build();
    if ($ctx->feature('FEATURE_TITLE_TO_UPPERCASE')->getFlag()) {
        return "HELLO WORLD";
    }
    return "hello world";
}
```

## Context attributes

You can set various attributes on the context for use with rollout strategies:

```php
$ctx = $config->newContext()
    ->userKey('user@example.com')
    ->sessionKey('session-id')
    ->country(StrategyAttributeCountryName::NewZealand)
    ->device(StrategyAttributeDeviceName::Mobile)
    ->platform(StrategyAttributePlatformName::Android)
    ->version('1.2.3')
    ->attributeValues('warehouse_id', ['city', 'smaller-city'])
    ->build();
```

## Feature value types

```php
// Boolean / flag
$flag = $ctx->feature('MY_FLAG')->getFlag();       // ?bool
$enabled = $ctx->feature('MY_FLAG')->isEnabled();   // bool (false if null)

// String
$value = $ctx->feature('MY_STRING')->getString();   // ?string

// Number
$number = $ctx->feature('MY_NUMBER')->getNumber();  // int|float|null

// JSON
$json = $ctx->feature('MY_JSON')->getRawJson();     // ?string (raw JSON)

// Convenience methods on context
$ctx->getFlag('MY_FLAG');       // ?bool
$ctx->getBoolean('MY_FLAG');    // ?bool
$ctx->getString('MY_STRING');   // ?string
$ctx->getNumber('MY_NUMBER');   // int|float|null
$ctx->getRawJson('MY_JSON');    // ?string
$ctx->getJson('MY_JSON');       // mixed (decoded JSON)
$ctx->isEnabled('MY_FLAG');     // bool
$ctx->isSet('MY_FLAG');         // bool
$ctx->exists('MY_FLAG');        // bool
```

## Value interceptors

You can override feature values using environment variables. This is useful for local development and testing.

```php
use FeatureHub\Sdk\Interceptors\EnvironmentInterceptor;

// Enable overrides by setting environment variables:
// FEATUREHUB_OVERRIDE_FEATURES=true
// FEATUREHUB_MY_FEATURE=some_value

$repo = $config->repository();
$repo->registerInterceptor(new EnvironmentInterceptor());
```

## Client vs Server evaluation

The SDK automatically detects the evaluation mode based on the API key format:

- **Client Evaluated** keys contain `*` - strategies are evaluated locally in the SDK
- **Server Evaluated** keys have no `*` - strategies are evaluated on the FeatureHub server

```php
// Client eval - context sent with each feature lookup
$config = new FeatureHubConfig($edgeUrl, [$clientEvalKey]);
$ctx = $config->newContext()->userKey('user@email')->build();
$flag = $ctx->feature('MY_FLAG')->getFlag(); // evaluated client-side

// Server eval - context sent to server, features pre-evaluated
$config = new FeatureHubConfig($edgeUrl, [$serverEvalKey]);
$ctx = $config->newContext()->userKey('user@email')->build();
$flag = $ctx->feature('MY_FLAG')->getFlag(); // already evaluated server-side
```

## Running tests

```bash
composer install
./vendor/bin/phpunit
```
