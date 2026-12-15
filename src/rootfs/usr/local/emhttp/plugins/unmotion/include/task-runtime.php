<?php
// SPDX-License-Identifier: GPL-3.0-only
// Copyright (C) 2026 Richard Skinner
declare(strict_types=1);

/** Shell workers use the same private, flat log names under /var/log/unmotion.
 * The optional legacy directory is only for reading pre-upgrade logs. */
function unmTaskLog(string $kind, string $id, string $name, ?string $legacy = null): string {
    if (!in_array($kind, ['job','seed','live','incoming'], true)
        || !preg_match('/\A[A-Za-z0-9_-][A-Za-z0-9_.-]{0,127}\z/D', $id)
        || !preg_match('/\A[a-z-]+\.log\z/D', $name))
        throw new InvalidArgumentException('Invalid unMotion log identity.');
    $path = '/var/log/unmotion/'.$kind.'-'.$id.'-'.$name;
    if ($legacy !== null && !file_exists($path)) $path = $legacy.'/'.$name;
    if (is_link($path)) throw new RuntimeException('Redirected log.');
    return $path;
}

/** Presentation only. Workers still commit real phase transitions; a late
 * percentage must never change the state or resurrect a cancelled operation. */
function unmTransferView(string $kind, array $record, ?array $sample = null, string $base = '/run/unmotion/progress'): array {
    $id = (string)($record['id'] ?? '');
    if (!in_array($record['state'] ?? '', ['TRANSFERRING','CONVERTING'], true)
        || !in_array($kind, ['job','seed'], true)
        || !preg_match('/\A[A-Za-z0-9_-][A-Za-z0-9_.-]{0,127}\z/D', $id)) return $record;
    $path = "$base/$kind-$id.json";
    $revision = hash('sha256', UnmAppdata::json($record));
    if ($sample !== null) {
        if ($record['state'] === $sample['state']) {
            unmAtomicJson($path, ['revision'=>$revision, 'progress'=>max(0,min(100,(int)$sample['progress'])), 'message'=>(string)$sample['message']]);
        }
        return $record;
    }
    $view = unmLoadJson($path);
    if (($view['revision'] ?? null) === $revision && is_int($view['progress'] ?? null) && is_string($view['message'] ?? null)) {
        $record['progress'] = $view['progress'];
        $record['message'] = $view['message'];
    }
    return $record;
}
