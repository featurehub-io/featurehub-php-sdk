# FeatureHub PHP SDK

An [OpenFeature](https://openfeature.dev) provider for [FeatureHub](https://featurehub.io).

PHP keeps nothing between requests, so this SDK never connects to FeatureHub. It reads your features from a store you
already have, such as Redis, and evaluates their rollout strategies in your application. Something else keeps the store
up to date: either the [state service](state-service) in this repository, or any other application of yours that uses a
FeatureHub SDK with its Redis store.

```
FeatureHub  ──►  state service, or another FeatureHub SDK  ──►  Redis  ──►  your PHP application
```

## Installation

PHP 8.2 or later is required.

```bash
composer require featurehub/php-sdk
```

To read from Redis you also need either the [phpredis](https://github.com/phpredis/phpredis) extension or
[Predis](https://github.com/predis/predis) (`composer require predis/predis`).

## Getting started

You need a **client evaluated** API key (one containing a `*`), from the API Keys page of the FeatureHub Admin Console,
and at least one store:

```php
use FeatureHub\Sdk\FeatureHubProvider;
use FeatureHub\Sdk\Store\RedisFeatureStore;
use OpenFeature\implementation\flags\Attributes;
use OpenFeature\implementation\flags\EvaluationContext;
use OpenFeature\OpenFeatureAPI;

$redis = new Predis\Client('redis://localhost:6379');

$api = OpenFeatureAPI::getInstance();
$api->setProvider(new FeatureHubProvider('default/my-environment-id/my*key', new RedisFeatureStore($redis)));

$client = $api->getClient('my-application', '1.0');
$context = new EvaluationContext('user-1234', new Attributes(['country' => 'new_zealand', 'plan' => 'premium']));

if ($client->getBooleanValue('new-checkout', false, $context)) {
    // ...
}
```

Pass `null` as the API key to take it from the environment variable `FEATUREHUB_CLIENT_API_KEY`.

A server evaluated API key is refused: its features are already evaluated for a single user, so they cannot be shared.

## Redis

The keys and their format are the same in every FeatureHub SDK that has a Redis store:

| Key                               |                              |
|-----------------------------------|------------------------------|
| `<prefix>_<environment id>`       | a JSON array of the features |
| `<prefix>_<environment id>_sha`   | a hash of their versions     |

The prefix is `featurehub` unless you change it, which you must do in whatever writes the features too:

```php
new RedisFeatureStore($redis, prefix: 'my-prefix');
```

phpredis connects as soon as you ask it to. Give the store a function to connect only when a feature is first needed,
and to fall back to your default values if Redis cannot be reached:

```php
new RedisFeatureStore(function () {
    $redis = new Redis();
    $redis->connect('localhost', 6379, timeout: 1);

    return $redis;
});
```

The function is called again if Redis fails. A long running process that uses phpredis needs that: once phpredis has
failed to reconnect it does not try again, so a connection you pass in yourself would never recover. Predis reconnects
by itself.

With Swoole, do not share the connection with the rest of your application, as two coroutines cannot use one at the same
time. The provider only reads from one coroutine at a time. Until it has its first features, other coroutines that
evaluate a flag wait for that read, so the function that connects, or a store of your own, must not wait for one
of them.

For a password or TLS, configure the Redis client you pass in. With Predis:

```php
$redis = new Predis\Client([
    'scheme' => 'tls',
    'host' => 'my-redis',
    'port' => 6380,
    'username' => 'my-user', // if Redis has users
    'password' => getenv('REDIS_PASSWORD'),
    'ssl' => ['cafile' => '/etc/ssl/my-ca.pem'], // for a private certificate authority
]);
```

With phpredis:

```php
$redis = new Redis();
$redis->connect('tls://my-redis', 6380, timeout: 1, context: ['stream' => ['cafile' => '/etc/ssl/my-ca.pem']]);
$redis->auth(['my-user', getenv('REDIS_PASSWORD')]);
```

Do not set a serializer, compression or key prefix on the Redis client. Redis Cluster is not supported.

## When features are read

- Nothing is read until the first flag is evaluated. All the features are then read at once, and used for the rest of
  the request.
- A long running process, such as a queue worker, Swoole or FrankenPHP's worker mode, checks for changes every 5
  seconds, when a flag is evaluated. Change that with `refreshInterval: 30` (in seconds). A failed store is retried
  after the same interval.
- If a store fails, or is emptied, the features already read are kept, and the failure is logged to the
  `Psr\Log\LoggerInterface` given as `logger:`. For Redis that is only the kind of error, such as `WRONGPASS`, as its
  own messages can repeat the password. With no features at all, evaluations return your default value with the
  error `PROVIDER_NOT_READY`.
- What a Redis client, or anything else you give the provider, writes or holds is your responsibility. phpredis raises
  PHP warnings, which go wherever PHP's errors do and can contain the host you gave it, so give the password to
  `auth()`, not in the host. An error reporter that sends everything in a stack trace's arguments can reach your client
  through the provider, and with Predis its password, so turn that off, or set PHP's `zend.exception_ignore_args` to
  `On`.

`$provider->isReady()` tells you whether there are any features, for a health check.

## Evaluation

The targeting key of the evaluation context is FeatureHub's user key. The attributes `country`, `device`, `platform`,
`version` and `session` are the ones FeatureHub knows about; the enums `StrategyAttributeCountryName`,
`StrategyAttributeDeviceName` and `StrategyAttributePlatformName` have the values the first three can take. Any other
attribute can be matched by a custom strategy. Attributes are strings, numbers, booleans, `DateTime`s or lists of
those.

Regular expressions in strategies are JavaScript's, as in every FeatureHub SDK, with two exceptions:

- A lookbehind that can match text of different lengths: PHP never matches one of unlimited length, such as `(?<=a+)`,
  and older versions of PHP refuse others too, such as `(?<=a{1,2})`.
- An emoji, or any other character above U+FFFF, is one character here and two in JavaScript: `^.$` matches one here,
  and `^..$` does in JavaScript. A pattern that names the two halves, such as `[\ud800-\udfff]`, never matches here.

| FeatureHub type | OpenFeature methods                     |
|-----------------|-----------------------------------------|
| `BOOLEAN`       | `getBooleanValue`                       |
| `STRING`        | `getStringValue`                        |
| `NUMBER`        | `getIntegerValue`, `getFloatValue`      |
| `JSON`          | `getObjectValue` (it must be an object) |

The `...Details` methods also give:

| Reason            |                                                                                             |
|-------------------|---------------------------------------------------------------------------------------------|
| `STATIC`          | the feature's default value                                                                 |
| `TARGETING_MATCH` | a strategy matched; the variant is its id                                                   |
| `SPLIT`           | a percentage rollout matched; the variant is its id                                         |
| `DISABLED`        | the feature has no value, so you were given your default                                    |
| `ERROR`           | `FLAG_NOT_FOUND`, `TYPE_MISMATCH`, `PARSE_ERROR`, `INVALID_CONTEXT` or `PROVIDER_NOT_READY` |

The metadata has the `featureVersion`, the `featureType`, and the feature's own properties.

## Overriding values

An interceptor can replace the value of a feature that exists, for example during development:

```php
use FeatureHub\Sdk\Interceptor\EnvironmentInterceptor;

$provider->addInterceptor(new EnvironmentInterceptor());
```

With `FEATUREHUB_OVERRIDE_FEATURES=true`, `FEATUREHUB_<feature key>` then overrides that feature, unless
it is blank and the feature is not a string. Implement `ValueInterceptor` for your own. Add `allowLockOverride: false`
to leave locked features alone.

## Other stores

Implement `FeatureHub\Sdk\Store\FeatureStore` to read features from somewhere else. You can give the provider several
stores: it uses the features of the last one that has any, whatever their versions, and the stores before it only until
then. So put Redis last, after a store of your own with features to start from.

## Example

[examples/todo-server](examples/todo-server) is a small application with everything it needs to run.

## Development

```bash
composer install
composer test                       # add REDIS_HOST=localhost to run the Redis tests too
composer analyse
```

[HOWTORELEASE.md](HOWTORELEASE.md) describes how a new version is published.

## License

[MIT](LICENSE)
