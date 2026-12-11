<?php
declare(strict_types=1);

namespace App\Storage;

/** One JSON file per archive, written atomically under an exclusive lock. */
final class JsonStore
{
    public function __construct(private readonly string $dir)
    {
    }

    /** @return array<mixed> */
    public function read(string $name): array
    {
        $file = "$this->dir/$name.json";
        return is_file($file) ? (json_decode((string) file_get_contents($file), true) ?: []) : [];
    }

    /** Read, change and write inside the lock, so two requests never lose each other's data. */
    public function update(string $name, callable $change): array
    {
        $lock = fopen("$this->dir/$name.lock", 'c');
        if ($lock === false) {
            throw new \RuntimeException("storage not writable: $name");
        }
        flock($lock, LOCK_EX);
        try {
            $data = $change($this->read($name));
            $tmp = "$this->dir/$name." . bin2hex(random_bytes(4)) . '.tmp';
            file_put_contents($tmp, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            rename($tmp, "$this->dir/$name.json");
            return $data;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
