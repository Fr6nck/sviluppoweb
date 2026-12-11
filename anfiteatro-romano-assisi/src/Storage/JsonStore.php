<?php
declare(strict_types=1);

namespace App\Storage;

/** One JSON file per archive, written atomically under an exclusive lock, with optional history. */
final class JsonStore
{
    public const KEEP = 30;

    public function __construct(private readonly string $dir)
    {
        if (!is_dir("$dir/history")) {
            @mkdir("$dir/history", 0775, true);
        }
    }

    /** @return array<mixed> */
    public function read(string $name): array
    {
        $file = "$this->dir/$name.json";
        return is_file($file) ? (json_decode((string) file_get_contents($file), true) ?: []) : [];
    }

    /**
     * Read, change and write inside the lock, so two requests never lose each other's data.
     * With $history the previous content is kept (last 30 versions) for one-click restore.
     */
    public function update(string $name, callable $change, bool $history = false): array
    {
        $lock = fopen("$this->dir/$name.lock", 'c');
        if ($lock === false) {
            throw new \RuntimeException("storage not writable: $name");
        }
        flock($lock, LOCK_EX);
        try {
            $before = $this->read($name);
            $data = $change($before);
            $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $tmp = "$this->dir/$name." . bin2hex(random_bytes(4)) . '.tmp';
            file_put_contents($tmp, $json);
            rename($tmp, "$this->dir/$name.json");
            if ($history && $data !== $before) {
                // Microseconds in the name: two saves in the same second keep their order.
                file_put_contents("$this->dir/history/$name-" . sprintf('%.6F', microtime(true)) . '.json', $json);
                foreach (array_slice($this->versions($name), self::KEEP) as $old) {
                    @unlink("$this->dir/history/$name-{$old['id']}.json");
                }
            }
            return $data;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /** @return list<array{id: string, time: int}> newest first */
    public function versions(string $name): array
    {
        $out = [];
        foreach (glob("$this->dir/history/$name-*.json") ?: [] as $file) {
            $id = substr(basename($file, '.json'), strlen($name) + 1);
            $out[] = ['id' => $id, 'time' => (int) $id];
        }
        usort($out, static fn (array $a, array $b): int => (float) $b['id'] <=> (float) $a['id']);
        return $out;
    }

    public function version(string $name, string $id): ?array
    {
        $file = "$this->dir/history/$name-$id.json";
        return preg_match('/^\d+\.\d{6}$/', $id) && is_file($file) ? (json_decode((string) file_get_contents($file), true) ?? []) : null;
    }
}
