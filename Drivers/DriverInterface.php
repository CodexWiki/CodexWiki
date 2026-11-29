<?php
interface WikiDriver
{

    public function readPage(string $title): string;

    public function savePage(string $title, string $content, string $author, string $summary = ''): bool;

    public function getHistory(string $title): array;

    public function readRevision(string $title, int $revId): string;

    public function uploadFile(string $filename, string $tmpPath, string $desc): string;

    public function search(string $keyword): array;

    public function rebuildIndex(): bool;

    public function listPages(): array;

    public function listRecent(int $limit = 50): array;

    public function listPagesChunk(int $offset, int $limit, string $prefix = ''): array;

    public function pageInitials(): array;

    public function countPages(string $prefix = ''): int;

    public function deletePage(string $title): bool;

    public function revisionMeta(string $title): array;
}
