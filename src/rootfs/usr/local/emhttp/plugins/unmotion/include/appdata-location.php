<?php
declare(strict_types=1);
// SPDX-License-Identifier: GPL-3.0-only
// Copyright (C) 2026 Richard Skinner
// Also embedded as readable pre-install PHP. No installed version is required.

final class UnmAppdataLocation {
    public const DISPLAY = '/mnt/user/appdata/unmotion';
    public function __construct(
        public readonly string $boot = '/boot/config/plugins/unmotion',
        private readonly string $mount = '/mnt',
        private readonly string $ini = '/var/local/emhttp/var.ini',
        private readonly string $mountinfo = '/proc/self/mountinfo'
    ) {}

    /** Null means the array has not started. Never create /mnt/user on rootfs. */
    public function share(): ?string {
        $vars = @parse_ini_file($this->ini, false, INI_SCANNER_RAW) ?: [];
        $state = strtoupper((string)($vars['mdState'] ?? $vars['MD_STATE'] ?? ''));
        if (!in_array($state, ['STARTED', 'STARTED,READY'], true)) return null;
        $user = $this->mount.'/user';
        $mounts = $this->mounts();
        if (($mounts[$user] ?? '') !== 'fuse.shfs' || realpath($user) !== $user)
            throw new RuntimeException('Unraid user shares are unavailable. Enable user shares and check '.self::DISPLAY.'.');
        $share = $user.'/appdata';
        if (is_link($share)) {
            // Only the Unraid "exclusive share" layout may bypass shfs.
            $target = realpath($share);
            if (!$target || !$this->physicalShare($target, $mounts) || readlink($share) !== $target)
                throw new RuntimeException('Unsupported appdata share link. Check '.self::DISPLAY.'.');
        } elseif (file_exists($share) && (!is_dir($share) || realpath($share) !== $share)) {
            throw new RuntimeException('The Unraid appdata share is not a directory.');
        }
        return $share;
    }

    private function mounts(): array {
        $out = [];
        foreach (@file($this->mountinfo, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            $sides = explode(' - ', $line, 2);
            $path = explode(' ', $sides[0])[4] ?? '';
            if (isset($sides[1]) && str_starts_with($path, $this->mount.'/'))
                $out[$path] = explode(' ', $sides[1])[0];
        }
        return $out;
    }

    private function physicalShare(string $dir, array $mounts): bool {
        $volume = dirname($dir);
        return dirname($volume) === $this->mount && basename($dir) === 'appdata'
            && !in_array(basename($volume), ['user','user0','disks','remotes','addons'], true)
            && in_array($mounts[$dir] ?? $mounts[$volume] ?? '', ['zfs','btrfs','xfs','ext4','reiserfs'], true)
            && realpath($dir) === $dir;
    }

    /** shfs chooses placement on creation. All journal I/O thereafter uses one
     * real filesystem, including the directory fsync following atomic rename. */
    public function backing(string $share, ?string $volume = null): ?string {
        clearstatcache(true);
        $visible = $share.'/unmotion';
        $mounts = $this->mounts();
        $found = [];
        foreach ($mounts as $mount => $fs) {
            $dir = dirname($mount) === $this->mount ? $mount.'/appdata' : $mount;
            if ($volume !== null && $dir !== $this->mount.'/'.$volume.'/appdata') continue;
            if (!$this->physicalShare($dir, $mounts)) continue;
            $path = $dir.'/unmotion';
            if (file_exists($path) || is_link($path)) $found[$path] = true;
        }
        if (!$found && !file_exists($visible) && !is_link($visible)) return null;
        $path = array_key_first($found);
        if (count($found) !== 1 || !is_dir($visible) || is_link($visible) ||
            !is_dir($path) || realpath($path) !== $path || (is_link($share) && realpath($visible) !== $path))
            throw new RuntimeException(self::DISPLAY.' is redirected, unavailable, or split across disks. Keep this folder on one mounted local volume.');
        foreach ($mounts as $point => $fs) {
            if (str_starts_with($point, $path.'/') || ($point === $path && !in_array($fs, ['zfs','btrfs','xfs','ext4'], true)))
                throw new RuntimeException('Unexpected mount inside '.self::DISPLAY.'.');
        }
        return $path;
    }

    public function binding(): ?array {
        $path = $this->boot.'/appdata.json';
        if (!file_exists($path) && !is_link($path)) return null;
        $binding = !is_link($path) && is_file($path) ? json_decode((string)@file_get_contents($path), true) : null;
        $host = trim((string)@file_get_contents($this->boot.'/host_id'));
        if (($binding['version'] ?? null) !== 1 || !preg_match('/\A[a-f0-9-]{32,36}\z/iD', $host)
            || !preg_match('/\A[A-Za-z0-9][A-Za-z0-9_.-]*\z/D', (string)($binding['volume'] ?? ''))
            || ($binding['hostId'] ?? null) !== $host || !preg_match('/\A[a-f0-9]{64}\z/D', (string)($binding['key'] ?? '')))
            throw new RuntimeException('Invalid unMotion appdata binding. Restore the matching flash configuration and appdata backup.');
        return $binding;
    }

    public static function owner(array $binding): string {
        return hash_hmac('sha256', 'unmotion-appdata-v1:'.$binding['hostId'].':'.$binding['volume'], $binding['key']);
    }

    /** Never claim an existing path based on its name, contents, or emptiness. */
    public function check(bool $scanAll = true, ?string &$onlineShare = null): ?string {
        $onlineShare = $share = $this->share();
        if ($share === null) return null;
        $binding = $this->binding();
        // Do not probe sleeping array disks on every scheduler tick.
        $path = $this->backing($share, $scanAll ? null : ($binding['volume'] ?? null));
        if ($path === null) {
            if ($binding !== null) throw new RuntimeException(self::DISPLAY.' is missing. Restore the matching appdata backup; an empty replacement is not safe.');
            foreach (['/replications/*/state.json','/replicas/*/*/manifest.json'] as $pattern) {
                foreach (glob($this->boot.$pattern) ?: [] as $file) {
                    $entry = json_decode((string)@file_get_contents($file), true);
                    if (!is_array($entry) || isset($entry['appdataVersion']) || isset($entry['journalId']))
                        throw new RuntimeException('Missing unMotion appdata binding or invalid checkpoint. Restore matching flash and appdata backups.');
                }
            }
            return null;
        }
        $marker = $path.'/.unmotion-owner';
        if ($binding === null || $binding['volume'] !== basename(dirname($path, 2))
            || !is_file($marker) || is_link($marker) || stat($marker)['nlink'] !== 1 || fileowner($path) !== posix_geteuid()
            || (fileperms($path) & 0077) !== 0 || fileowner($marker) !== posix_geteuid() || (fileperms($marker) & 0077) !== 0
            || !hash_equals(self::owner($binding)."\n", (string)@file_get_contents($marker)))
            throw new RuntimeException(self::DISPLAY.' already exists and cannot be verified as this installation’s private folder. Nothing was overwritten. Check the folder and move it aside if unrelated, or restore the matching flash and appdata backups.');
        return $path;
    }
}
