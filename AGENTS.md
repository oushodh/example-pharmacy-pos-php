# AGENTS.md

A pharmacy till in plain PHP on the Oushodh API, through the SDK `oushodh/oushodh-php` (https://oushodh.dev/docs/sdks).

## Rules

- The key is read in `src/Env.php` only. Never send it to a browser, write it in a file under git, or log it.
- Never read the whole list with `medicines()` or `manufacturers()`: the terms do not allow it. Only `checkChanges()`
  calls `medicines()`, and always with `updatedSince`.
- Save the medicine's `uuid` and your own fields. Never save or cache a name, price or text from an answer. When an
  answer has another `uuid` than the one asked for, save the returned one.
- Leave out a `null`. Never show 0 or "N/A" for it. Never show or compute a dose.
- An API price is an MRP: show its source beside it.
- A sale never calls the API. The till must open and sell when the API is down or the key is missing.
- Pictures go through `/images/{file}`, with the name check in `Medicine::isPictureName()`.
- Escape every value: `$e()` in a view, `textContent` in JavaScript.
- Do not invent a field: https://oushodh.dev/docs/medicine lists them.

## Commands

- `composer setup`: packages and `.env`
- `composer start`: start on http://localhost:8080
- `composer test`: tests, no network
- `composer types`: type check
