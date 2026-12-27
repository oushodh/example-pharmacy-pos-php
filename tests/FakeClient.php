<?php

declare(strict_types=1);

namespace App\Tests;

use Oushodh\Client;
use Oushodh\Exception\ServerException;
use Oushodh\MedicineType;
use Oushodh\Model\MedicineDetail;
use Oushodh\Model\Meta;
use Oushodh\Model\Page;
use Oushodh\Model\SearchResult;

/** Answers from arrays and never touches the network. */
final class FakeClient extends Client
{
    public bool $down = false;
    /** The uuid the API answers with, when it is not the one asked for. */
    public ?string $uuid = null;
    public ?string $lastSince = null;
    public ?int $lastLimit = null;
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

    public function search(string $q, ?int $limit = null, ?int $offset = null, ?string $form = null, ?int $manufacturer = null, MedicineType|string|null $type = null, ?bool $dgdaListed = null): SearchResult
    {
        $this->check();

        return new SearchResult(['items' => $this->found, 'total' => count($this->found)]);
    }

    public function getMedicine(string $ref): MedicineDetail
    {
        $this->check();

        return new MedicineDetail(Fixtures::medicine(['uuid' => $this->uuid ?? $ref]));
    }

    public function meta(): Meta
    {
        $this->check();

        return new Meta(['client' => 'acct', 'id_profile' => 'Pharmacy', 'medicines' => 1, 'last_import' => $this->lastImport]);
    }

    public function listMedicines(?int $limit = null, ?string $cursor = null, \DateTimeInterface|string|null $updatedSince = null, ?string $q = null, ?string $generic = null, ?string $form = null, ?int $manufacturer = null, MedicineType|string|null $type = null, ?bool $dgdaListed = null): Page
    {
        $this->check();
        $this->listCalls++;
        $this->lastSince = $updatedSince;
        $this->lastLimit = $limit;
        // One item a page: only `next` says where the list ends.
        $i = (int) $cursor;
        $next = $i + 1 < count($this->changed) ? (string) ($i + 1) : null;

        return new Page(['items' => array_slice($this->changed, $i, 1), 'next' => $next, 'total' => count($this->changed)]);
    }
}
