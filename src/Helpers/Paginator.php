<?php

namespace App\Helpers;

final class Paginator
{
    public readonly int $page;
    public readonly int $perPage;

    public function __construct(int $perPage = 25)
    {
        $this->page = max(1, (int) ($_GET['page'] ?? 1));
        $this->perPage = $perPage;
    }

    public function offset(): int { return ($this->page - 1) * $this->perPage; }

    public function pages(int $total): int { return max(1, (int) ceil($total / $this->perPage)); }

    public function query(int $page): string
    {
        $query = $_GET;
        $query['page'] = $page;
        return '?' . http_build_query($query);
    }
}
