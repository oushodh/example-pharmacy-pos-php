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

    /**
     * @param array<mixed> $query
     * @return array{0: int, 1: array<string, mixed>}
     */
    private function ask(string $method, string $path, array $query = [], string $body = ''): array
    {
        $answer = $this->pos->handle($method, $path, $query, $body);

        return [$answer->status, json_decode($answer->body, true)];
    }

    public function testSearchSaysWhichRowsAreStockedAndStoresNothing(): void
    {
        $this->client->found = [
            Fixtures::medicine(['uuid' => '01a1ba6f-f4d6-7143-ac84-9376f520eef8']),
            Fixtures::medicine(['uuid' => 'not-stocked']),
        ];
        [$status, $data] = $this->ask('GET', '/search', ['q' => 'napa']);

        $this->assertSame(200, $status);
        $this->assertSame([true, false], array_column($data['items'], 'stocked'));
        $this->assertSame(['1001', null], array_column($data['items'], 'sku'));
        $this->assertSame('Beximco Pharmaceuticals Ltd.', $data['items'][0]['manufacturer']);
        $this->assertSame(5, (int) $this->db->query('SELECT COUNT(*) FROM items')->fetchColumn());
        foreach (['na', ['napa'], null] as $short) {
            $this->assertSame(400, $this->ask('GET', '/search', ['q' => $short])[0]);
        }
    }

    public function testItemShowsLiveDetailsAndFallsBackToYourRecord(): void
    {
        [, $item] = $this->ask('GET', '/items/1001');
        $this->assertSame('Napa 500 mg tab', $item['name']);
        $this->assertSame('Napa 500 mg Tablet', $item['live']['product_name']);
        $this->assertSame('Beximco Pharmaceuticals Ltd.', $item['live']['facts']['Manufacturer']);

        $this->client->down = true;
        [$status, $item] = $this->ask('GET', '/items/1001');
        $this->assertSame(200, $status);
        $this->assertFalse($item['live']);
        $this->assertSame(1.2, $item['price']);

        $this->assertNull($this->ask('GET', '/items/1019')[1]['live']);
        $this->assertSame(404, $this->ask('GET', '/items/nope')[0]);
    }

    public function testSaleKeepsNameAndPriceAndWorksWhenTheApiIsDown(): void
    {
        $this->client->down = true;
        [$status, $data] = $this->ask('POST', '/sales', [], json_encode(['lines' => [['sku' => '1001', 'qty' => 10], ['sku' => '1019', 'qty' => 1]]]));

        $this->assertSame(201, $status);
        $this->assertEquals(17, $data['total']);
        $this->db->exec("UPDATE items SET name = 'Renamed', price = 9 WHERE sku = '1001'");
        $line = $this->db->query("SELECT * FROM sale_lines WHERE sku = '1001'")->fetch();
        $this->assertSame('Napa 500 mg tab', $line['name_as_sold']);
        $this->assertSame(1.2, $line['price_charged']);
        $this->assertSame('01a1ba6f-f4d6-7143-ac84-9376f520eef8', $line['oushodh_uuid']);
        $this->assertSame(390, (int) $this->db->query("SELECT stock FROM items WHERE sku = '1001'")->fetchColumn());
    }

    public function testBadSalesAreRefused(): void
    {
        $this->assertSame(400, $this->ask('POST', '/sales', [], '{}')[0]);
        $this->assertSame(404, $this->ask('POST', '/sales', [], '{"lines":[{"sku":"x","qty":1}]}')[0]);
        $this->assertSame(409, $this->ask('POST', '/sales', [], '{"lines":[{"sku":"1001","qty":9999}]}')[0]);
        $this->assertSame(409, $this->ask('POST', '/sales', [], '{"lines":[{"sku":"1001","qty":300},{"sku":"1001","qty":300}]}')[0]);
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

    public function testTheTillWorksWithoutAKeyAndSaysWhatToDo(): void
    {
        $this->pos = new Pos($this->db, null);

        $this->assertStringContainsString('OUSHODH_API_KEY', $this->pos->handle('GET', '/')->body);
        [$status, $data] = $this->ask('GET', '/search', ['q' => 'napa']);
        $this->assertSame(503, $status);
        $this->assertSame(Pos::NO_KEY, $data['error']);
        $this->assertFalse($this->ask('GET', '/items/1001')[1]['live']);
        $this->assertSame(201, $this->ask('POST', '/sales', [], '{"lines":[{"sku":"1001","qty":1}]}')[0]);
    }

    public function testAMergedMedicineGetsItsNewId(): void
    {
        $this->client->uuid = '01a1ba6f-f366-77dc-b45f-a3a78d05b424';

        $this->assertSame($this->client->uuid, $this->ask('GET', '/items/1001')[1]['oushodh_uuid']);
        $this->assertSame($this->client->uuid, $this->db->query("SELECT oushodh_uuid FROM items WHERE sku = '1001'")->fetchColumn());
    }

    public function testAddingAnItemSavesTheIdAndYourOwnFields(): void
    {
        $item = ['sku' => 'F-1', 'name' => 'Fexo', 'price' => 9.5, 'stock' => 20, 'oushodh_uuid' => '01a1ba6f-f366-77dc-b45f-a3a78d05b424'];

        $this->assertSame([201, $item], $this->ask('POST', '/items', [], (string) json_encode($item)));
        $this->assertSame(409, $this->ask('POST', '/items', [], (string) json_encode($item))[0]);
        $this->assertContains('F-1', array_column($this->ask('GET', '/items')[1]['items'], 'sku'));
    }

    public function testABadItemIsRefused(): void
    {
        $good = ['sku' => 'F-1', 'name' => 'Fexo', 'price' => 9.5, 'stock' => 20];
        foreach ([['sku' => 'a b'], ['name' => ' '], ['price' => -1], ['price' => '9'], ['stock' => 1.5], ['oushodh_uuid' => 'x']] as $bad) {
            $this->assertSame(400, $this->ask('POST', '/items', [], (string) json_encode($bad + $good))[0]);
        }
        $this->assertSame(400, $this->ask('POST', '/items', [], 'not json')[0]);
        $this->assertSame(5, (int) $this->db->query('SELECT COUNT(*) FROM items')->fetchColumn());
    }

    public function testABadPictureNameIsRefused(): void
    {
        foreach (['..', '%2e%2e%2fmeta', 'a%20b.jpg'] as $name) {
            $this->assertSame(404, $this->ask('GET', "/images/$name")[0]);
        }
    }
}
