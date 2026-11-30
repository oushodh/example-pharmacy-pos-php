<?php

declare(strict_types=1);

namespace App\Tests;

use Oushodh\Client;
use Oushodh\Exception\ServerException;
use Oushodh\Model\MedicineDetail;
use Oushodh\Model\Meta;
use Oushodh\Model\Page;
use Oushodh\Model\SearchResult;

/** Answers from arrays and never touches the network. */
final class FakeClient extends Client
{
    public bool $down = false;
    public ?string $lastSince = null;
    public int $listCalls = 0;
    /** @var list<array<string, mixed>> */
    public array $found = [];
    /** @var list<array<string, mixed>> */
    public array $changed = [];
    public ?string $lastImport = '2026-11-20T00:00:00Z';

    public function __construct()
    {
        parent::__construct('test-key');
    }

    private function check(): void
    {
        if ($this->down) {
            throw new ServerException('down', 500);
        }
    }

    public function search(string $q, ?int $limit = null): SearchResult
    {
        $this->check();

        return new SearchResult(['items' => $this->found, 'total' => count($this->found)]);
    }

    public function getMedicine(string $ref): MedicineDetail
    {
        $this->check();

        return new MedicineDetail(Fixtures::medicine(['uuid' => $ref]));
    }

    public function meta(): Meta
    {
        $this->check();

        return new Meta(['client' => 'acct', 'id_profile' => 'Pharmacy', 'medicines' => 1, 'last_import' => $this->lastImport]);
    }

    public function listMedicines(?int $limit = null, ?string $cursor = null, \DateTimeInterface|string|null $updatedSince = null, ?string $q = null): Page
    {
        $this->check();
        $this->listCalls++;
        $this->lastSince = $updatedSince;

        return new Page(['items' => $this->changed, 'next' => null, 'total' => count($this->changed)]);
    }
}
