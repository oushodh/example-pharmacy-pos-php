# Oushodh example: a pharmacy till (PHP)

A small till in plain PHP: a counter page, your items and stock in SQLite, and a medicine search with live details from
the [Oushodh API](https://oushodh.dev/docs) through its PHP SDK.

## Start in 3 steps

You need PHP 8.2 or newer with `pdo_sqlite`, `mbstring` and `fileinfo`, and Composer.

1. Clone it and set it up. This installs the packages and makes `.env`.

   ```sh
   git clone https://github.com/oushodh/example-pharmacy-pos-php.git
   cd example-pharmacy-pos-php
   composer setup
   ```

2. Get a free key at https://app.oushodh.dev/keys and put it in `.env`:

   ```
   OUSHODH_API_KEY=your-key
   ```

3. Start it, then open http://localhost:8080.

   ```sh
   composer start
   ```

The first request creates a SQLite database with five items. With no key the till still opens and sells your own
items, and says what to do.

## What you get

| Route or command | What it does |
|---|---|
| `GET /` | The counter page. It uses the routes below. |
| `GET /search?q=` | At least 3 letters. At most 10 rows. Each says if it is `stocked` and gives your `sku`. |
| `GET /items` | Your items, with price and stock. No API call. |
| `POST /items` | `{"sku":"F-1","name":"Fexo","price":9.5,"stock":20,"oushodh_uuid":"..."}`. Adds an item. Leave `oushodh_uuid` out for something that is not a medicine. |
| `GET /items/{sku}` | Your record plus `live`: the details from Oushodh, `null` when the item has no uuid, `false` when the API did not answer. |
| `POST /sales` | `{"lines":[{"sku":"1001","qty":2}]}`. Writes the sale with the name and price of that day, and lowers the stock. |
| `GET /images/{file}` | A medicine picture, passed through this app. |
| `bin/check-changes` | Lists the SKUs whose medicine changed since the last check, for a person to review. |

The routes speak JSON, so your own till screen can use them in place of the page:

```sh
curl 'localhost:8080/search?q=napa'
curl 'localhost:8080/items/1001'
curl -X POST localhost:8080/sales -d '{"lines":[{"sku":"1001","qty":2},{"sku":"1019","qty":1}]}'
```

There is no login, no stock receiving and no returns.

## How it works

- **The SDK.** The app calls the API with [`oushodh/oushodh-php`](https://oushodh.dev/docs/sdks). `src/Env.php` makes
  the client, and `src/Pos.php` uses it.
- **The key** stays on the server, in `OUSHODH_API_KEY`. The till screen talks only to this app, for pictures too.
- **IDs, not answers.** The `items` table holds the `uuid` beside your own data. No generic name, MRP or manufacturer
  from an answer is saved. When two records are merged, the answer carries the `uuid` to keep, and the app saves it.
- **A sale is your own record**, so `sale_lines` keeps your name and price for the item as they were that day.
- **Live details.** `GET /items/{sku}` reads the medicine each time. A `null` is left out, never shown as 0. Prices from
  the API are MRPs with their source beside them. The till charges your price.
- **Errors.** A sale never calls the API, so the API can never stop it. When the API does not answer, an item shows your
  record and "Medicine details are not available right now." The SDK tries a `5xx`, a network error and `rate_limited`
  up to two more times, and never repeats `quota_exceeded` or a daily limit. One try takes 8 seconds at most.
- **No long waits.** The SDK waits as long as `Retry-After` says, which can be a minute. A customer at the counter
  should not wait that long, so `src/PageClient.php` turns a wait of more than 5 seconds into an error.
  `bin/check-changes` uses the SDK's own client, because nobody waits for it.
- **The change check** never reads the whole list. The first run only saves the time. A later run asks for the medicines
  changed since the last one, and keeps only yours. Each page of 10 is one request. If a limit stops it, it says so and
  does not save the time.
- PHP's error log gets the status, the error code and the `X-Request-Id`, never the key.
- A request sent from another site is refused (`src/Csrf.php`).

## Where to change things

| I want to… | File |
|---|---|
| change the timeout or the retries | `src/PageClient.php` |
| add a route | `src/Pos.php` |
| show another field of a medicine | `src/Medicine.php` |
| add a column or other first items | `src/Db.php` |
| change the counter page | `views/till.php`, `public/till.js` |
| change the look | `public/app.css` |
| change the search box | `public/search.js` |

## Tests

```sh
composer test      # no key and no network
composer types     # type check, with PHPStan
```

## Put it online

1. Set these on the server, or in `.env`:

   | Variable | What it is |
   |---|---|
   | `OUSHODH_API_KEY` | Your key. A live site needs a production key, which needs a plan. |
   | `OUSHODH_BASE_URL` | Optional. Default `https://api.oushodh.dev`. |
   | `POS_DB` | Optional. Path of the SQLite file. Default `data/pos.sqlite`. |

2. Run `composer install --no-dev --optimize-autoloader`.
3. Point the web server at `public/`, and send every address that is not a file there to `public/index.php`. PHP must
   be able to write to the folder of the SQLite file. `composer start` is for your own computer only.
4. Put a login in front of the whole app first. Without one, anybody can add items, save sales and use up your
   requests.
5. Run `bin/check-changes` on a schedule, such as once a day with cron, and have a person read its output.

## Limits

- [Limits and quota](https://oushodh.dev/docs/rate-limits): a free account has 300 requests a month, 10 a minute, and 30 searches a minute.
  Each search and each item you open is one request.
- [What you may store](https://oushodh.dev/docs/what-you-may-store): IDs and your own records, not a copy of the answers.

## Links

- This example's page: https://oushodh.dev/docs/integration/pharmacy
- SDKs: https://oushodh.dev/docs/sdks
- Terms of use: https://oushodh.dev/terms-of-use

Not medical advice: the data describes medicines.

Licence: MIT.
