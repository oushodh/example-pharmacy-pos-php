<?php

declare(strict_types=1);

namespace App;

use Oushodh\Client;
use Oushodh\Exception\OushodhException;
use PDO;

/** The routes and the change check. Without a key there is no client: the till still sells, and says what to do. */
final class Pos
{
    public const NO_KEY = 'Set OUSHODH_API_KEY in .env, then start again. Get a free key: https://app.oushodh.dev/keys';

    public function __construct(private PDO $db, private ?Client $client)
    {
    }

    /** @param array<mixed> $query */
    public function handle(string $method, string $path, array $query = [], string $body = ''): Response
    {
        return match (true) {
            $method === 'GET' && $path === '/' => new Response(View::page('till', 'Till', $this->client !== null)),
            $method === 'GET' && $path === '/search' => $this->search($query['q'] ?? null),
            $method === 'GET' && $path === '/items' => $this->items(),
            $method === 'POST' && $path === '/items' => $this->add(json_decode($body, true)),
            $method === 'GET' && preg_match('#^/items/([^/]+)$#', $path, $m) === 1 => $this->item(rawurldecode($m[1])),
            $method === 'POST' && $path === '/sales' => $this->sale(json_decode($body, true)),
            $method === 'GET' && preg_match('#^/images/([^/]+)$#', $path, $m) === 1 => $this->image(rawurldecode($m[1])),
            default => self::error(404, 'Not found.'),
        };
    }

    private function search(mixed $q): Response
    {
        $q = is_string($q) ? trim($q) : '';
        if (mb_strlen($q) < 3 || mb_strlen($q) > 100) {
            return self::error(400, 'Type at least 3 letters.');
        }
        if (!$this->client) {
            return self::error(503, self::NO_KEY);
        }
        try {
            $result = $this->client->search($q, limit: 10);
        } catch (OushodhException $e) {
            error_log('Oushodh: search failed: ' . $e->getMessage());

            return self::error(502, 'Search is not available right now. Try again in a moment.');
        }
        // Your own table, to say which rows you stock. The answer rows are not stored.
        $stocked = $this->db->prepare('SELECT sku FROM items WHERE oushodh_uuid = ?');
        $rows = [];
        foreach ($result->items as $m) {
            $stocked->execute([$m->uuid]);
            $mine = $stocked->fetch();
            $rows[] = ['id' => $m->id] + (new Medicine($m))->row() + ['stocked' => $mine !== false, 'sku' => $mine['sku'] ?? null];
        }

        return Response::json(['items' => $rows, 'total' => $result->total]);
    }

    /** Your own records only: no API call. */
    private function items(): Response
    {
        return Response::json(['items' => $this->db->query('SELECT sku, name, price, stock, oushodh_uuid FROM items ORDER BY sku')->fetchAll()]);
    }

    private function add(mixed $in): Response
    {
        $sku = $in['sku'] ?? null;
        $name = is_string($in['name'] ?? null) ? trim($in['name']) : '';
        $price = $in['price'] ?? null;
        $stock = $in['stock'] ?? null;
        $uuid = $in['oushodh_uuid'] ?? null;
        $problem = match (true) {
            !is_string($sku) || !preg_match('/^[A-Za-z0-9_-]{1,50}$/D', $sku) => 'The SKU needs 1 to 50 letters, numbers, - and _.',
            $name === '' || mb_strlen($name) > 150 => 'The name needs 1 to 150 letters.',
            !(is_int($price) || is_float($price)) || $price < 0 || $price > 9999999 => 'The price must be a number of 0 or more.',
            !is_int($stock) || $stock < 0 || $stock > 9999999 => 'The stock must be a whole number of 0 or more.',
            $uuid !== null && (!is_string($uuid) || !preg_match('/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/D', $uuid)) => 'The medicine is not a uuid.',
            default => null,
        };
        if ($problem !== null) {
            return self::error(400, $problem);
        }
        if ($this->find($sku)) {
            return self::error(409, 'You already have an item with this SKU.');
        }
        $item = ['sku' => $sku, 'name' => $name, 'price' => round($price, 2), 'stock' => $stock, 'oushodh_uuid' => $uuid];
        $this->db->prepare('INSERT INTO items (sku, name, price, stock, oushodh_uuid) VALUES (?, ?, ?, ?, ?)')->execute(array_values($item));

        return Response::json($item, 201);
    }

    private function item(string $sku): Response
    {
        $item = $this->find($sku);
        if (!$item) {
            return self::error(404, 'No such SKU.');
        }
        // null: not mapped. false: the API did not answer, so this is your record only.
        $item['live'] = null;
        if ($item['oushodh_uuid'] !== null) {
            $item['live'] = false;
            try {
                if ($answer = $this->client?->getMedicine($item['oushodh_uuid'])) {
                    $medicine = new Medicine($answer);
                    $item['live'] = [
                        'id' => $answer->id, 'product_name' => $medicine->name, 'facts' => $medicine->facts(),
                        'mrp' => $medicine->prices(), 'picture' => $medicine->picture(),
                    ];
                    // Two records were merged: the answer carries the ID to keep.
                    if ($medicine->uuid !== $item['oushodh_uuid']) {
                        $this->db->prepare('UPDATE items SET oushodh_uuid = ? WHERE sku = ?')->execute([$medicine->uuid, $sku]);
                        $item['oushodh_uuid'] = $medicine->uuid;
                    }
                }
            } catch (OushodhException $e) {
                error_log("Oushodh: no details for $sku: " . $e->getMessage());
            }
        }

        return Response::json($item);
    }

    private function image(string $file): Response
    {
        if (!$this->client || !Medicine::isPictureName($file)) {
            return self::error(404, 'No such picture.');
        }
        try {
            return Response::picture($this->client->getImage($file));
        } catch (OushodhException) {
            return self::error(404, 'No such picture.');
        }
    }

    /** @return array<string, mixed>|false */
    private function find(string $sku): array|false
    {
        $stmt = $this->db->prepare('SELECT sku, name, price, stock, oushodh_uuid FROM items WHERE sku = ?');
        $stmt->execute([$sku]);

        return $stmt->fetch();
    }

    private static function error(int $status, string $message): Response
    {
        return Response::json(['error' => $message], $status);
    }

    private function sale(mixed $input): Response
    {
        $lines = is_array($input) ? ($input['lines'] ?? null) : null;
        if (!is_array($lines) || $lines === []) {
            return self::error(400, 'lines is required');
        }
        $rows = [];
        $asked = [];
        foreach ($lines as $line) {
            $qty = is_array($line) ? ($line['qty'] ?? null) : null;
            if (!is_array($line) || !is_string($line['sku'] ?? null) || !is_int($qty) || $qty < 1) {
                return self::error(400, 'each line needs a sku and a whole qty of 1 or more');
            }
            $item = $this->find($line['sku']);
            if (!$item) {
                return self::error(404, "no such sku: {$line['sku']}");
            }
            // The same SKU can be on two lines: together they must fit the stock.
            $asked[$item['sku']] = ($asked[$item['sku']] ?? 0) + $qty;
            if ($item['stock'] < $asked[$item['sku']]) {
                return self::error(409, "not enough stock: {$line['sku']}");
            }
            $rows[] = [$item, $qty];
        }

        // The name and price are copied: a sale line keeps what the customer was told that day.
        $this->db->beginTransaction();
        $this->db->prepare('INSERT INTO sales (created_at) VALUES (?)')->execute([gmdate('Y-m-d\TH:i:s\Z')]);
        $id = (int) $this->db->lastInsertId();
        $add = $this->db->prepare('INSERT INTO sale_lines (sale_id, sku, oushodh_uuid, name_as_sold, price_charged, qty) VALUES (?, ?, ?, ?, ?, ?)');
        $take = $this->db->prepare('UPDATE items SET stock = stock - ? WHERE sku = ? AND stock >= ?');
        $total = 0.0;
        foreach ($rows as [$item, $qty]) {
            $add->execute([$id, $item['sku'], $item['oushodh_uuid'], $item['name'], $item['price'], $qty]);
            $take->execute([$qty, $item['sku'], $qty]);
            if ($take->rowCount() !== 1) { // another till sold it in between
                $this->db->rollBack();

                return self::error(409, "not enough stock: {$item['sku']}");
            }
            $total += $item['price'] * $qty;
        }
        $this->db->commit();

        return Response::json(['id' => $id, 'total' => round($total, 2), 'lines' => count($rows)], 201);
    }

    /**
     * Medicines changed since the last check, kept only when you stock them.
     * The first call only saves the time and returns null: there is no earlier time to compare with.
     *
     * @return list<array{sku: string, name: string, oushodh_uuid: string}>|null
     */
    public function checkChanges(): ?array
    {
        $client = $this->client ?? throw new \LogicException(self::NO_KEY);
        $meta = $client->meta();
        $since = $this->db->query('SELECT checked_at FROM checks ORDER BY id DESC LIMIT 1')->fetchColumn();
        $now = gmdate('Y-m-d\TH:i:s\Z');
        $flagged = [];

        // No import since the last check: nothing can have changed, so skip the list.
        $changed = $since !== false && ($meta->lastImport === null || $meta->lastImport >= $since);
        if ($changed) {
            $mine = $this->db->prepare('SELECT sku, name, oushodh_uuid FROM items WHERE oushodh_uuid = ?');
            foreach ($client->medicines(limit: 10, updatedSince: $since) as $m) {
                $mine->execute([$m->uuid]);
                if ($row = $mine->fetch()) {
                    $flagged[] = $row;
                }
            }
        }
        // Saved last, so a failed check is run again from the same time.
        $this->db->prepare('INSERT INTO checks (checked_at) VALUES (?)')->execute([$now]);

        return $since === false ? null : $flagged;
    }
}
