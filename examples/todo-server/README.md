# Todo server

A todo server in plain PHP that reads FeatureHub features from Redis through OpenFeature.

| Feature                      | Type    | Effect on a todo's title                             |
|------------------------------|---------|------------------------------------------------------|
| `FEATURE_TITLE_TO_UPPERCASE` | boolean | upper-cases every title when on                      |
| `FEATURE_STRING`             | string  | a todo titled `buy` becomes `buy <value>`            |
| `FEATURE_NUMBER`             | number  | a todo titled `pay` becomes `pay <value>`            |
| `FEATURE_JSON`               | JSON    | a todo titled `find` becomes `find <value of "foo">` |

## Running it

With Redis and the [state service](../../state-service), which copies the features from FeatureHub to Redis:

```bash
export FEATUREHUB_EDGE_URL=https://app.featurehub.io/vanilla/my-id
export FEATUREHUB_CLIENT_API_KEY='default/my-environment-id/my*key'
docker compose up --build
```

```bash
curl -X POST http://localhost:8099/todo/sam -H 'Content-Type: application/json' -d '{"id": "1", "title": "buy"}'
curl http://localhost:8099/todo/sam
```

If you run it yourself instead, it needs only `FEATUREHUB_CLIENT_API_KEY` and `FEATUREHUB_REDIS_URL` (by default
`redis://localhost:6379`).

## End-to-end tests

The tests are the JavaScript SDK's
[todo-server-tests](https://github.com/featurehub-io/featurehub-javascript-sdk/tree/main/examples/todo-server-tests).
They change features in FeatureHub, then check the titles this server gives. There are two ways the changes can reach
Redis:

- **The tests write them.** Run the todo server and Redis, without the state service, and give the tests the same Redis
  in `FEATUREHUB_REDIS_URL`.
- **The state service writes them.** Run everything, and leave `FEATUREHUB_REDIS_URL` unset for the tests.

```bash
cd featurehub-javascript-sdk/examples/todo-server-tests
FEATUREHUB_REDIS_URL=redis://localhost:6379 APP_SERVER_URL=http://localhost:8099 \
  FEATUREHUB_EDGE_URL=... FEATUREHUB_CLIENT_API_KEY=... pnpm run test
```
