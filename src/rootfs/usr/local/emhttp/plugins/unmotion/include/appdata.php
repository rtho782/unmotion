<?php
declare(strict_types=1);
// SPDX-License-Identifier: GPL-3.0-only
// Copyright (C) 2026 Richard Skinner
require_once __DIR__.'/appdata-location.php';

/** No calls from synchronous libvirt hooks. Bootstrap and start authority stay
 * on flash; only the two exact hot journals may use this store. */
final class UnmAppdata {
    public function __construct(private readonly UnmAppdataLocation $location = new UnmAppdataLocation()) {}

    public static function syncDir(string $dir): void {
        $fp = @fopen($dir, 'r');
        if (!$fp) throw new RuntimeException("Cannot open directory for sync: $dir");
        try {
            if (!fsync($fp)) throw new RuntimeException("Cannot sync directory: $dir");
        } finally { fclose($fp); }
    }

    public static function commit(string $path, string $bytes, bool $durable = true): void {
        clearstatcache(true, $path);
        if (is_link($path) || (file_exists($path) && (!is_file($path) || stat($path)['nlink'] !== 1)))
            throw new RuntimeException('Cannot replace a linked or non-regular unMotion record.');
        if (is_file($path) && file_get_contents($path) === $bytes) {
            if ($durable) self::syncDir(dirname($path));
            return;
        }
        $tmp = $path.'.tmp.'.bin2hex(random_bytes(12));
        $old = umask(0077);
        try { $fp = @fopen($tmp, 'xb'); } finally { umask($old); }
        if (!$fp) throw new RuntimeException("Cannot create temporary record for $path");
        try {
            // umask above gives 0600 on Unix filesystems. FAT flash mounts
            // emulate permissions and may refuse chmod.
            if (fwrite($fp, $bytes) !== strlen($bytes) || !fflush($fp) || ($durable && !fsync($fp)))
                throw new RuntimeException("Cannot persist $path");
            if (!fclose($fp) || !rename($tmp, $path)) throw new RuntimeException("Cannot commit $path");
            if ($durable) self::syncDir(dirname($path));
        } finally {
            if (is_resource($fp)) fclose($fp);
            if (is_file($tmp)) @unlink($tmp);
        }
    }

    public static function json(array $record): string {
        return json_encode($record, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
    }

    /** Called under the local bootstrap lock. Never adopt or chmod an existing folder. */
    public function initialize(): ?string {
        $existing = $this->location->check(false, $share);
        if ($existing !== null) return $existing;
        if ($share === null) return null;
        $boot = $this->location->boot;
        $host = trim((string)@file_get_contents($boot.'/host_id'));
        if (!preg_match('/\A[a-f0-9-]{32,36}\z/iD', $host)) throw new RuntimeException('Missing persistent unMotion host identity.');
        if (!is_dir($share)) {
            // rc.unmotion runs with umask 077. Do not make a new shared
            // appdata parent private just because our child must be.
            $previous = umask(0022);
            try {
                if (!@mkdir($share, 0755) && !is_dir($share)) throw new RuntimeException('Cannot create the appdata share.');
            } finally { umask($previous); }
        }
        if ($this->location->share() !== $share) return null;
        // mkdir without -p is the exclusive claim. A folder appearing since
        // preflight, even an empty one, belongs to somebody else.
        if (!@mkdir($share.'/unmotion', 0700)) throw new RuntimeException('Cannot create '.UnmAppdataLocation::DISPLAY.'; check for an existing folder.');
        $root = $this->location->backing($share);
        if (!$root || fileowner($root) !== posix_geteuid() || (fileperms($root) & 0077) !== 0)
            throw new RuntimeException('Cannot verify private permissions on the new unMotion appdata folder.');
        $binding = ['version'=>1, 'hostId'=>$host, 'volume'=>basename(dirname($root, 2)), 'key'=>bin2hex(random_bytes(32))];
        self::commit($root.'/.unmotion-owner', UnmAppdataLocation::owner($binding)."\n");
        self::syncDir(dirname($root));
        self::commit($boot.'/appdata.json', self::json($binding));
        return $this->root();
    }

    public function root(): string {
        return $this->location->check(false) ?? throw new RuntimeException('unMotion appdata is not ready. Start the array and check '.UnmAppdataLocation::DISPLAY.'.');
    }

    public static function privateDir(string $root, string $name, bool $create): string {
        if (!preg_match('/\A[a-z0-9][a-z0-9_-]{0,95}\z/D', $name)) throw new RuntimeException('Invalid private directory name.');
        $dir = $root.'/'.$name;
        if ($create && !file_exists($dir) && !is_link($dir)) {
            if (!@mkdir($dir, 0700) && !is_dir($dir)) throw new RuntimeException('Cannot create private unMotion appdata directory.');
            self::syncDir($root);
        }
        clearstatcache(true, $dir);
        if (is_link($dir) || !is_dir($dir) || realpath($dir) !== $dir || fileowner($dir) !== posix_geteuid() || (fileperms($dir) & 0077) !== 0)
            throw new RuntimeException('Private unMotion appdata directory is missing, redirected or unsafe.');
        return $dir;
    }

    public static function journal(string $path, string $boot): bool {
        return str_starts_with($path, $boot.'/') && preg_match('~\A(?:replications/repl-[a-f0-9]{24}/state|replicas/[A-Za-z0-9_.-]{8,80}/repl-[a-f0-9]{24}/manifest)\.json\z~D', substr($path, strlen($boot)+1)) === 1;
    }

    /** Flash anchors contain only immutable identity, not a usable old generation.
     * A pre-0.5.5 reader must refuse the unknown incarnation/storage plan. */
    private function pointer(string $path, array $record): array {
        $id = basename(dirname($path));
        $index = ['appdataVersion'=>1, 'journalId'=>bin2hex(random_bytes(16)), 'state'=>'APPDATA'];
        if (basename($path) === 'state.json') {
            if (($record['id'] ?? '') !== $id) throw new RuntimeException('Source checkpoint identity mismatch.');
            return $index + ['id'=>$id, 'generation'=>-1, 'baseSnapshot'=>'appdata-v1', 'baseStorage'=>[]];
        }
        if (($record['replicationId'] ?? '') !== $id || ($record['sourceHostId'] ?? '') !== basename(dirname($path, 2))
            || empty($record['vmUuid']) || empty($record['destinationHostId']))
            throw new RuntimeException('Replica checkpoint identity mismatch.');
        return $index + ['replicationId'=>$id, 'sourceHostId'=>$record['sourceHostId'], 'destinationHostId'=>$record['destinationHostId'],
            'vmUuid'=>$record['vmUuid'], 'incarnation'=>'appdata-v1'];
    }

    private function file(string $path, array $index, bool $create): string {
        if (!self::journal($path, $this->location->boot) || ($index['appdataVersion'] ?? null) !== 1 ||
            !preg_match('/\A[a-f0-9]{32}\z/D', (string)($index['journalId'] ?? '')))
            throw new RuntimeException('Invalid unMotion journal locator.');
        $dir = self::privateDir($this->root(), 'journals', $create);
        $dir = self::privateDir($dir, $index['journalId'], $create);
        return $dir.'/'.basename($path);
    }

    private function mac(string $path, array $index, array $data): string {
        $binding = $this->location->binding() ?? throw new RuntimeException('Missing appdata binding.');
        $relative = substr($path, strlen($this->location->boot)+1);
        return hash_hmac('sha256', self::json([$binding['hostId'], $relative, $index, $data]), $binding['key']);
    }

    public function read(string $path, array $index): array {
        $file = $this->file($path, $index, false);
        clearstatcache(true, $file);
        if (is_link($file) || !is_file($file) || fileowner($file) !== posix_geteuid() || (fileperms($file) & 0077) !== 0 || stat($file)['nlink'] !== 1)
            throw new RuntimeException('The replication journal is missing or unsafe in appdata. Restore the matching backup; no older state was used.');
        $saved = json_decode((string)file_get_contents($file), true, 128, JSON_THROW_ON_ERROR);
        if (!is_array($saved['record'] ?? null) || !hash_equals($this->mac($path, $index, $saved['record']), (string)($saved['mac'] ?? '')))
            throw new RuntimeException('Replication journal identity or integrity check failed in appdata.');
        return $saved['record'];
    }

    /** Callers hold the same policy / destination VM locks as before. Copy an
     * existing checkpoint before switching the flash index. A failed switch
     * never leaves a pointer to a missing file or authorizes reuse of an orphan. */
    public function write(string $path, array $record): void {
        if (!self::journal($path, $this->location->boot) || is_link($path)) throw new RuntimeException('Invalid replication journal path.');
        $raw = is_file($path) ? unmJournalIndex($path) : null;
        $promote = $raw === null || !array_key_exists('appdataVersion', $raw);
        $index = $promote ? $this->pointer($path, $record) : $raw;
        $file = $this->file($path, $index, $promote);
        if ($promote) {
            if (file_exists($file) || is_link($file)) throw new RuntimeException('The new journal path is occupied.');
            if ($raw !== null) {
                $this->assertIdentity($path, $index, $raw);
                self::commit(dirname($file).'/before-upgrade.json', self::json($raw));
            }
        } else {
            // Do not turn an unavailable or damaged journal into a fresh chain.
            $this->read($path, $index);
        }
        $this->assertIdentity($path, $index, $record);
        self::commit($file, self::json(['record'=>$record, 'mac'=>$this->mac($path, $index, $record)]));
        if ($this->read($path, $index) !== $record) throw new RuntimeException('Appdata journal read-back mismatch.');
        if ($promote) self::commit($path, self::json($index));
    }

    private function assertIdentity(string $path, array $index, array $record): void {
        $expected = $this->pointer($path, $record);
        unset($index['journalId'], $expected['journalId']);
        if ($index !== $expected) throw new RuntimeException('Replication journal changed host or VM identity.');
    }
}

function unmJournalIndex(string $path): array {
    if (is_link($path) || !is_file($path)) throw new RuntimeException('Missing or redirected replication checkpoint.');
    $record = json_decode((string)file_get_contents($path), true, 128, JSON_THROW_ON_ERROR);
    if (!is_array($record) || !$record || ((!empty($record['journalId']) || ($record['state']??'')==='APPDATA')
        && !isset($record['appdataVersion'])))
        throw new RuntimeException('Unreadable replication checkpoint.');
    return $record;
}

function unmAppdataJournalRead(string $path): array {
    $record = unmJournalIndex($path);
    return array_key_exists('appdataVersion', $record) ? (new UnmAppdata())->read($path, $record) : $record;
}
