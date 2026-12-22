<?php

declare(strict_types=1);

namespace App;

use Oushodh\Client;
use Oushodh\Exception\OushodhException;
use PDO;

/** The routes and the change check. Each route returns [status, data]. */
final class Pos
{
    public function __construct(private PDO $db, private Client $client)
    {
    }

    /** @return array{0: int, 1: array<string, mixed>} */
    public function handle(string $method, string $path, array $query = [], string $body = ''): array
    {
        if ($method === 'GET' && $path === '/search') {
            return $this->search((string) ($query['q'] ?? ''));
        }
        if ($method === 'GET' && preg_match('#^/items/([^/]+)$#', $path, $m)) {
            return $this->item(rawurldecode($m[1]));
        }
        if ($method === 'POST' && $path === '/sales') {
            return $this->sale(json_decode($body, true));
        }

        return [404, ['error' => 'not found']];
    }

    private function search(string $q): array
    {
        if (mb_strlen(trim($q)) < 2) {
            return [400, ['error' => 'q needs at least 2 characters']];
        }
        try {
            $result = $this->client->search(trim($q), limit: 10);
        } catch (OushodhException $e) {
            error_log('search failed: ' . $e->getMessage());

            return [502, ['error' => 'search is not available now']];
        }
        // Your own table, to say which rows you stock. The answer rows are not stored.
        $stocked = $this->db->prepare('SELECT sku FROM items WHERE oushodh_uuid = ?');
        $rows = [];
        foreach ($result->items as $m) {
            $stocked->execute([$m->uuid]);
            $sku = $stocked->fetchColumn();
            $rows[] = [
                'uuid' => $m->uuid, 'id' => $m->id, 'product_name' => $m->productName,
                'generic_name' => $m->genericName, 'manufacturer' => $m->manufacturer?->name,
                'stocked' => $sku !== false, 'sku' => $sku === false ? null : $sku,
            ];
        }

        return [200, ['items' => $rows, 'total' => $result->total]];
    }

    private function item(string $sku): array
    {
        $stmt = $this->db->prepare('SELECT sku, name, price, stock, oushodh_uuid FROM items WHERE sku = ?');
        $stmt->execute([$sku]);
        $item = $stmt->fetch();
        if ($item === false) {
            return [404, ['error' => 'no such sku']];
        }
        // null: not mapped. false: the API did not answer, so this is your record only.
        $item['live'] = null;
        if ($item['oushodh_uuid'] !== null) {
            try {
                $d = $this->client->getMedicine($item['oushodh_uuid']);
                $item['live'] = [
                    'id' => $d->id, 'product_name' => $d->productName, 'generic_name' => $d->genericName,
                    'strength' => $d->strength, 'dosage_form' => $d->dosageForm, 'manufacturer' => $d->manufacturer?->name,
                    'mrp' => $d->prices->unit?->amount,
                ];
            } catch (OushodhException $e) {
                error_log("details for $sku not available: " . $e->getMessage());
                $item['live'] = false;
            }
        }

        return [200, $item];
    }

    private function sale(mixed $input): array
    {
        $lines = is_array($input) ? ($input['lines'] ?? null) : null;
        if (!is_array($lines) || $lines === []) {
            return [400, ['error' => 'lines is required']];
        }
        $find = $this->db->prepare('SELECT sku, name, price, stock, oushodh_uuid FROM items WHERE sku = ?');
        $rows = [];
        foreach ($lines as $line) {
            $qty = is_array($line) ? ($line['qty'] ?? null) : null;
            if (!is_array($line) || !is_string($line['sku'] ?? null) || !is_int($qty) || $qty < 1) {
                return [400, ['error' => 'each line needs a sku and a whole qty of 1 or more']];
            }
            $find->execute([$line['sku']]);
            $item = $find->fetch();
            if ($item === false) {
                return [404, ['error' => "no such sku: {$line['sku']}"]];
            }
            if ($item['stock'] < $qty) {
                return [409, ['error' => "not enough stock: {$line['sku']}"]];
            }
            $rows[] = [$item, $qty];
        }

        // The name and price are copied: a sale line keeps what the customer was told that day.
        $this->db->beginTransaction();
        $this->db->prepare('INSERT INTO sales (created_at) VALUES (?)')->execute([gmdate('Y-m-d\TH:i:s\Z')]);
        $id = (int) $this->db->lastInsertId();
        $add = $this->db->prepare('INSERT INTO sale_lines (sale_id, sku, oushodh_uuid, name_as_sold, price_charged, qty) VALUES (?, ?, ?, ?, ?, ?)');
        $take = $this->db->prepare('UPDATE items SET stock = stock - ? WHERE sku = ?');
        $total = 0.0;
        foreach ($rows as [$item, $qty]) {
            $add->execute([$id, $item['sku'], $item['oushodh_uuid'], $item['name'], $item['price'], $qty]);
            $take->execute([$qty, $item['sku']]);
            $total += $item['price'] * $qty;
        }
        $this->db->commit();

        return [201, ['id' => $id, 'total' => round($total, 2), 'lines' => count($rows)]];
    }

    /**
     * Medicines changed since the last check, kept only when you stock them.
     * The first call only saves the time and returns null: there is no earlier time to compare with.
     *
     * @return list<array{sku: string, name: string, oushodh_uuid: string}>|null
     */
    public function checkChanges(): ?array
    {
        $meta = $this->client->meta();
        $since = $this->db->query('SELECT checked_at FROM checks ORDER BY id DESC LIMIT 1')->fetchColumn();
        $now = gmdate('Y-m-d\TH:i:s\Z');
        $flagged = [];

        // No import since the last check: nothing can have changed, so skip the list.
        $changed = $since !== false && ($meta->lastImport === null || $meta->lastImport >= $since);
        if ($changed) {
            $mine = $this->db->prepare('SELECT sku, name, oushodh_uuid FROM items WHERE oushodh_uuid = ?');
            foreach ($this->client->medicines(limit: 10, updatedSince: $since) as $m) {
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
