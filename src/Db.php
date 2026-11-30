<?php

declare(strict_types=1);

namespace App;

use PDO;

final class Db
{
    /** Opens the SQLite file (or ':memory:'), creates the tables, and seeds a few items when it is new. */
    public static function open(string $path): PDO
    {
        $pdo = new PDO('sqlite:' . $path, options: [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $pdo->exec(<<<'SQL'
            CREATE TABLE IF NOT EXISTS items (
                sku TEXT PRIMARY KEY,
                name TEXT NOT NULL,
                price REAL NOT NULL,
                stock INTEGER NOT NULL,
                oushodh_uuid TEXT
            );
            CREATE TABLE IF NOT EXISTS sales (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                created_at TEXT NOT NULL
            );
            CREATE TABLE IF NOT EXISTS sale_lines (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                sale_id INTEGER NOT NULL REFERENCES sales(id),
                sku TEXT NOT NULL,
                oushodh_uuid TEXT,
                name_as_sold TEXT NOT NULL,
                price_charged REAL NOT NULL,
                qty INTEGER NOT NULL
            );
            CREATE TABLE IF NOT EXISTS checks (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                checked_at TEXT NOT NULL
            );
        SQL);

        if ($pdo->query('SELECT COUNT(*) FROM items')->fetchColumn() === 0) {
            self::seed($pdo);
        }

        return $pdo;
    }

    /** Own names and prices. The uuids are the matched rows of the migration example. */
    private static function seed(PDO $pdo): void
    {
        $insert = $pdo->prepare('INSERT INTO items (sku, name, price, stock, oushodh_uuid) VALUES (?, ?, ?, ?, ?)');
        foreach ([
            ['1001', 'Napa 500 mg tab', 1.20, 400, '01a1ba6f-f4d6-7143-ac84-9376f520eef8'],
            ['1007', 'Seclo 20 mg cap', 7.00, 120, '01a1ba6f-f71d-74e9-9b5d-7078fe508a55'],
            ['1008', 'Ace 500 mg tab', 1.00, 300, '01a1ba6f-f258-7524-8967-572db5b736fc'],
            ['1011', 'Maxpro 20 mg tab', 7.00, 90, '01a1ba6f-f482-76e9-9ee6-8d884e8d77a5'],
            ['1019', 'Shop bag', 5.00, 50, null], // not a medicine: no uuid
        ] as $row) {
            $insert->execute($row);
        }
    }
}
