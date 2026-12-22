# Oushodh example: pharmacy POS backend (PHP)

This example is a small JSON server for a pharmacy till, with SQLite. Your own table holds your SKUs, prices and
stock, and the Oushodh medicine `uuid` beside them. The server looks medicines up in Oushodh when a person searches or
opens an item. A `check-changes` command tells a person which stocked medicines changed in Oushodh.

It is an example, not production software. It has no login, no stock receiving and no returns.

## Rules it shows

- The key stays on the server: read from `OUSHODH_API_KEY`. A browser or till screen talks to this server, never to
  the API.
- Store IDs, not API answers: `items` holds the `uuid` beside your own data. No generic, MRP or maker from an answer
  is saved. Search rows are answered and dropped.
- A sale line is your own record, so `sale_lines` keeps the name and price as shown on that day.
- Read details live: `GET /items/:sku` calls Get a medicine by `uuid` each time.
- No bulk collection: it never pages through the medicine list. Only the change check uses `updated_since`, and it
  keeps only the uuids already in `items`.
- Errors: when the API fails, `GET /items/:sku` answers with your record and `live: false`, and logs it. A sale never
  calls the API, so it is never stopped by it. The SDK retries `429 rate_limited` itself, and waits for
  `Retry-After`. A used-up daily or monthly limit is not retried.

## Setup

PHP 8.2 or newer, Composer, and the `pdo_sqlite` extension.

```sh
composer install
cp .env.example .env     # then put your key after OUSHODH_API_KEY=
```

Use a test key from the member portal (https://app.oushodh.dev) while you try it. A new account starts on the free
tier: one test key and 300 requests a month, enough to try this example. Sign up at https://app.oushodh.dev/sign-up.

| Variable | What it does |
|---|---|
| `OUSHODH_API_KEY` | Your API key. Required. Keep it on the server. |
| `OUSHODH_BASE_URL` | Optional. Default `https://api.oushodh.dev`. |
| `POS_DB` | Optional. Path of the SQLite file. Default `data/pos.sqlite`. |

The database is created on the first request. It starts with five items: four mapped to a medicine uuid (the matched
rows of the migration example) and one, `1019 Shop bag`, that is not a medicine and has no uuid.

## Run

```sh
php -S localhost:8080 public/index.php
```

```sh
curl 'localhost:8080/search?q=napa'
curl 'localhost:8080/items/1001'
curl -X POST localhost:8080/sales -d '{"lines":[{"sku":"1001","qty":2},{"sku":"1019","qty":1}]}'
bin/check-changes
```

| Route | What it does |
|---|---|
| `GET /search?q=` | At least 2 characters. Searches Oushodh (limit 10). Each row says `stocked` and gives your `sku`. |
| `GET /items/:sku` | Your record plus `live`: the details from Oushodh, `null` when the item has no uuid, `false` when the API did not answer. |
| `POST /sales` | `{"lines":[{"sku":"1001","qty":2}]}`. Writes the sale with the name and price as on that day and lowers stock. |
| `bin/check-changes` | Lists the SKUs whose medicine changed since the last check, for a person to review. Saves the check time. |

The first `check-changes` only saves the time, since there is nothing earlier to compare with. After that it calls
`meta()`, and when the last import is older than the last check it stops there. Otherwise it asks for the medicines
changed since the last check and keeps only your uuids.

The API gives 10 medicines a page, and each page is one request. A free or test key can read 20 such pages a day after
the first. If more changed, the check stops with an error and does not save the time.

Tests run with no network and no key:

```sh
composer test
```

## Files

- `public/index.php`: the router for the built-in server.
- `src/Pos.php`: the routes and the change check.
- `src/Db.php`: the tables and the seed items.
- `src/Env.php`: reads `.env` and makes the client.
- `bin/check-changes`: the change check command.

## Links

- Integration guide: https://oushodh.dev/docs/integration
- This example's page: https://oushodh.dev/docs/integration/pharmacy
- Terms of use: https://oushodh.dev/terms-of-use

Licence: MIT.
