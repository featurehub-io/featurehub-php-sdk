<?php

declare(strict_types=1);

/**
 * A todo server whose todos' titles depend on FeatureHub features, which it reads from Redis with OpenFeature.
 */

use FeatureHub\Sdk\Enum\StrategyAttributeCountryName;
use FeatureHub\Sdk\Enum\StrategyAttributeDeviceName;
use FeatureHub\Sdk\Enum\StrategyAttributePlatformName;
use FeatureHub\Sdk\FeatureHubProvider;
use FeatureHub\Sdk\Store\RedisFeatureStore;
use OpenFeature\implementation\flags\Attributes;
use OpenFeature\implementation\flags\EvaluationContext;
use OpenFeature\interfaces\flags\Client as FeatureClient;
use OpenFeature\interfaces\flags\EvaluationDetails;
use OpenFeature\OpenFeatureAPI;
use Predis\Client as RedisClient;
use Psr\Log\AbstractLogger;

require __DIR__ . '/../vendor/autoload.php';

/** @param array<mixed> $body */
function respond(int $status, array $body): never
{
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/** the feature exists and has a value */
function hasValue(EvaluationDetails $details): bool
{
    return $details->getError() === null && $details->getReason() !== 'DISABLED';
}

function processTitle(FeatureClient $features, string $title): string
{
    if ($title === 'buy' && hasValue($features->getStringDetails('FEATURE_STRING', ''))) {
        $title .= ' ' . $features->getStringValue('FEATURE_STRING', '');
    }

    $number = $features->getFloatDetails('FEATURE_NUMBER', 0.0);
    if ($title === 'pay' && hasValue($number)) {
        $title .= ' ' . json_encode($number->getValue()); // 1 and not 1.0
    }

    $json = $features->getObjectDetails('FEATURE_JSON', []);
    if ($title === 'find' && hasValue($json)) {
        $title .= ' ' . ((array) $json->getValue())['foo']; // expecting {"foo":"bar"}
    }

    return $features->getBooleanValue('FEATURE_TITLE_TO_UPPERCASE', false) ? mb_strtoupper($title) : $title;
}

$redis = new RedisClient(getenv('FEATUREHUB_REDIS_URL') ?: 'redis://localhost:6379', ['parameters' => ['timeout' => 2]]);

// the API key comes from FEATUREHUB_CLIENT_API_KEY
$provider = new FeatureHubProvider(null, new RedisFeatureStore($redis), logger: new class extends AbstractLogger {
    public function log($level, string|Stringable $message, array $context = []): void
    {
        $values = array_filter($context, is_string(...));
        $names = array_map(fn (int|string $name) => '{' . $name . '}', array_keys($values));
        error_log("$level: " . str_replace($names, $values, (string) $message));
    }
});
$api = OpenFeatureAPI::getInstance();
$api->setProvider($provider);
$features = $api->getClient('todo-server', '1.0');

$method = $_SERVER['REQUEST_METHOD'];
$path = explode('/', trim((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/'));

if ($path === ['health', 'liveness']) {
    respond(200, ['status' => 'ok']);
}
if ($path === ['health', 'readiness']) {
    $ready = $provider->isReady();
    respond($ready ? 200 : 503, ['status' => $ready ? 'ok' : 'no features in the store']);
}
if ($path[0] !== 'todo' || !isset($path[1])) {
    respond(404, ['error' => 'not found']);
}

$user = rawurldecode($path[1]);
$id = isset($path[2]) ? rawurldecode($path[2]) : null;

// in a real application these would come from the user
$features->setEvaluationContext(new EvaluationContext($user, new Attributes([
    'country' => StrategyAttributeCountryName::NewZealand->value,
    'device' => StrategyAttributeDeviceName::Browser->value,
    'platform' => StrategyAttributePlatformName::Macos->value,
])));

// PHP keeps nothing between requests, so the todos are in Redis as well: a hash for each user, by todo id
$key = "todo-server:$user";

switch ($method . ' ' . match (true) {
    $id === null => 'todos',
    ($path[3] ?? null) === null => 'todo',
    default => $path[3],
}) {
    case 'GET todos':
        break;
    case 'POST todos':
        $body = json_decode((string) file_get_contents('php://input'), true);
        if (!is_array($body) || !is_string($body['title'] ?? null)) {
            respond(400, ['error' => 'a todo needs a title']);
        }
        $id = is_string($body['id'] ?? null) && $body['id'] !== '' ? $body['id'] : bin2hex(random_bytes(4));
        $todo = ['id' => $id, 'title' => $body['title'], 'resolved' => ($body['resolved'] ?? false) === true];
        $redis->hset($key, $id, json_encode($todo, JSON_THROW_ON_ERROR));
        break;
    case 'DELETE todos':
        $redis->del($key);
        break;
    case 'DELETE todo':
        $redis->hdel($key, [(string) $id]);
        break;
    case 'PUT resolve':
        $todo = json_decode((string) $redis->hget($key, (string) $id), true);
        if (!is_array($todo)) {
            respond(404, ['error' => 'no such todo']);
        }
        $redis->hset($key, (string) $id, json_encode(['resolved' => true] + $todo, JSON_THROW_ON_ERROR));
        break;
    default:
        respond(404, ['error' => 'not found']);
}

respond(200, array_map(function (string $json) use ($features) {
    $todo = json_decode($json, true, flags: JSON_THROW_ON_ERROR);

    return ['title' => processTitle($features, $todo['title'])] + $todo;
}, array_values($redis->hgetall($key))));
