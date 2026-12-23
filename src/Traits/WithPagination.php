<?php

namespace Speso\Ussd\Traits;

use Illuminate\Support\Facades\App;
use Illuminate\Support\Str;
use Speso\Ussd\Record;

trait WithPagination
{
    public function firstPage(): int
    {
        return 1;
    }

    public function currentPage(): int
    {
        /** @var Record */ $record = App::make(Record::class);
        $pageId = (string) Str::of(static::class)->replace('\\', '')->snake()->append('_page');
        $page = $record->get($pageId, 1);

        if ($page <= 1) {
            return 1;
        }

        // The list may have become shorter since the customer last saw it.
        return min($page, $this->lastPage());
    }

    public function lastPage(): int
    {
        return max(1, (int) ceil(count($this->getItems()) / $this->perPage()));
    }

    public function isFirstPage(): bool
    {
        return 1 === $this->currentPage();
    }

    public function isLastPage(): bool
    {
        return $this->currentPage() === $this->lastPage();
    }

    public function hasNextPage(): bool
    {
        return $this->currentPage() < $this->lastPage();
    }

    public function hasPreviousPage(): bool
    {
        return $this->currentPage() > 1;
    }

    abstract public function getItems(): array;

    abstract public function perPage(): int;
}
