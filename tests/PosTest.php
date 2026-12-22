<?php

declare(strict_types=1);

namespace App\Tests;

use App\Db;
use App\Pos;
use PHPUnit\Framework\TestCase;

final class PosTest extends TestCase
{
    private FakeClient $client;
    private Pos $pos;
    private \PDO $db;

    protected function setUp(): void
    {
        $this->client = new FakeClient();
        $this->db = Db::open(':memory:');
        $this->pos = new Pos($this->db, $this->client);
    }

    public function testSearchSaysWhichRowsAreStockedAndStoresNothing(): void
    {
        $this->client->found = [
            Fixtures::medicine(['uuid' => '01a1ba6f-f4d6-7143-ac84-9376f520eef8']),
            Fixtures::medicine(['uuid' => 'not-stocked']),
        ];
        [$status, $data] = $this->pos->handle('GET', '/search', ['q' => 'napa']);

        $this->assertSame(200, $status);
        $this->assertSame([true, false], array_column($data['items'], 'stocked'));
        $this->assertSame(['1001', null], array_column($data['items'], 'sku'));
        $this->assertSame('Beximco Pharmaceuticals Ltd.', $data['items'][0]['manufacturer']);
        $this->assertSame(5, (int) $this->db->query('SELECT COUNT(*) FROM items')->fetchColumn());
        $this->assertSame(400, $this->pos->handle('GET', '/search', ['q' => 'n'])[0]);
    }

    public function testItemShowsLiveDetailsAndFallsBackToYourRecord(): void
    {
        [, $item] = $this->pos->handle('GET', '/items/1001');
        $this->assertSame('Napa 500 mg tab', $item['name']);
        $this->assertSame('Napa 500 mg Tablet', $item['live']['product_name']);
        $this->assertSame('Beximco Pharmaceuticals Ltd.', $item['live']['manufacturer']);

        $this->client->down = true;
        [$status, $item] = $this->pos->handle('GET', '/items/1001');
        $this->assertSame(200, $status);
        $this->assertFalse($item['live']);
        $this->assertSame(1.2, $item['price']);

        $this->assertNull($this->pos->handle('GET', '/items/1019')[1]['live']);
        $this->assertSame(404, $this->pos->handle('GET', '/items/nope')[0]);
    }

    public function testSaleKeepsNameAndPriceAndWorksWhenTheApiIsDown(): void
    {
        $this->client->down = true;
        [$status, $data] = $this->pos->handle('POST', '/sales', [], json_encode(['lines' => [['sku' => '1001', 'qty' => 10], ['sku' => '1019', 'qty' => 1]]]));

        $this->assertSame(201, $status);
        $this->assertSame(17.0, $data['total']);
        $this->db->exec("UPDATE items SET name = 'Renamed', price = 9 WHERE sku = '1001'");
        $line = $this->db->query("SELECT * FROM sale_lines WHERE sku = '1001'")->fetch();
        $this->assertSame('Napa 500 mg tab', $line['name_as_sold']);
        $this->assertSame(1.2, $line['price_charged']);
        $this->assertSame('01a1ba6f-f4d6-7143-ac84-9376f520eef8', $line['oushodh_uuid']);
        $this->assertSame(390, (int) $this->db->query("SELECT stock FROM items WHERE sku = '1001'")->fetchColumn());
    }

    public function testBadSalesAreRefused(): void
    {
        $this->assertSame(400, $this->pos->handle('POST', '/sales', [], '{}')[0]);
        $this->assertSame(404, $this->pos->handle('POST', '/sales', [], '{"lines":[{"sku":"x","qty":1}]}')[0]);
        $this->assertSame(409, $this->pos->handle('POST', '/sales', [], '{"lines":[{"sku":"1001","qty":9999}]}')[0]);
        $this->assertSame(0, (int) $this->db->query('SELECT COUNT(*) FROM sales')->fetchColumn());
    }

    public function testCheckChangesKeepsOnlyStockedUuidsAndSavesTheTime(): void
    {
        $this->assertNull($this->pos->checkChanges()); // first call: only saves the time
        $this->assertSame(0, $this->client->listCalls);

        $this->client->changed = [
            Fixtures::medicine(['uuid' => 'someone-elses']),
            Fixtures::medicine(['uuid' => '01a1ba6f-f71d-74e9-9b5d-7078fe508a55']),
        ];
        $this->client->lastImport = '2999-01-01T00:00:00Z';
        $flagged = $this->pos->checkChanges();

        $this->assertSame(['1007'], array_column($flagged, 'sku'));
        $this->assertSame(2, $this->client->listCalls);
        $this->assertSame(10, $this->client->lastLimit);
        $this->assertNotNull($this->client->lastSince);
        $this->assertSame(2, (int) $this->db->query('SELECT COUNT(*) FROM checks')->fetchColumn());
    }

    public function testNoImportSinceTheLastCheckSkipsTheList(): void
    {
        $this->pos->checkChanges();
        $this->client->lastImport = '2000-01-01T00:00:00Z';
        $this->assertSame([], $this->pos->checkChanges());
        $this->assertSame(0, $this->client->listCalls);
    }
}
