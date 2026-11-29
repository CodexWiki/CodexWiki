<?php
declare(strict_types=1);

require_once __DIR__ . '/metrics.php';

function cwViewsFile(): string
{
    return CODEX_ROOT . '/Data/Stats/views.json';
}

function cwLegacyViewsMigrate(): void
{
    $legacyFile = cwViewsFile();
    if (!is_file($legacyFile)) { return; }
    $legacy = cwReadJson($legacyFile);
    foreach ($legacy as $title => $n) {
        $title = trim((string)$title);
        if ($title !== '' && (int)$n > 0) { cwMetricViewSeed('page:' . $title, (int)$n); }
    }
    @rename($legacyFile, $legacyFile . '.migrated');
}

function cwViewsRead(): array
{
    cwLegacyViewsMigrate();
    $out = [];
    foreach (cwMetricAllViews() as $subject => $n) {
        if (strpos($subject, 'page:') === 0) { $out[substr($subject, 5)] = (int)$n; }
    }
    return $out;
}

function cwBumpView(string $title): void
{
    cwLegacyViewsMigrate();
    $title = trim($title);
    if ($title !== '') { cwMetricViewBump('page:' . $title); }
}

function cwViewCount(string $title): int
{
    cwLegacyViewsMigrate();
    $title = trim($title);
    return $title === '' ? 0 : cwMetricViewCount('page:' . $title);
}

function cwReactionGet(string $title): array
{
    $subject = 'page:' . $title;
    return [
        'like'    => cwMetricLikeCount($subject),
        'dislike' => 0,
        'voters'  => cwMetricLikeVoters($subject),
    ];
}

function cwReactionToggle(string $title, string $user, string $type): void
{
    if ($type !== 'like' || $user === '') { return; }
    cwMetricLikeToggle('page:' . $title, $user);
}
