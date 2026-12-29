<?php

namespace App\Services\Installer;

use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * Small, dependency-free .env reader/writer used by the web installer.
 *
 * Values are written double quoted with Dotenv's escape rules (quotes,
 * backslashes, dollar signs and control characters) so passwords, URLs and
 * names containing those characters survive a round trip through phpdotenv.
 */
class EnvFileWriter
{
    public function path(): string
    {
        return config('installer.env_path', base_path('.env'));
    }

    public function examplePath(): string
    {
        return config('installer.env_example_path', base_path('.env.example'));
    }

    public function exists(): bool
    {
        return File::exists($this->path());
    }

    public function ensureExists(): void
    {
        $path = $this->path();

        if (File::exists($path)) {
            return;
        }

        $directory = dirname($path);
        if (! File::isDirectory($directory)) {
            File::makeDirectory($directory, 0755, true);
        }

        if (File::exists($this->examplePath())) {
            File::copy($this->examplePath(), $path);
            return;
        }

        File::put($path, '');
    }

    public function get(string $key): ?string
    {
        if (! $this->exists()) {
            return null;
        }

        $lines = preg_split('/\r\n|\r|\n/', (string) File::get($this->path()));

        foreach ($lines as $line) {
            if (preg_match('/^\s*'.preg_quote($key, '/').'\s*=\s*(.*)$/', $line, $matches)) {
                $value = trim($matches[1]);

                if ($value === '') {
                    return '';
                }

                $first = $value[0];
                if (($first === '"' || $first === "'") && str_ends_with($value, $first)) {
                    $value = substr($value, 1, -1);
                }

                if ($first === '"') {
                    $value = str_replace(['\\"', '\\\\', '\\$'], ['"', '\\', '$'], $value);
                }

                return $value;
            }
        }

        return null;
    }

    public function hasNonEmpty(string $key): bool
    {
        $value = $this->get($key);

        return $value !== null && trim($value) !== '';
    }

    /**
     * Write several values at once, preserving every unrelated line.
     *
     * @param  array<string, string|null>  $values
     */
    public function setMany(array $values): void
    {
        $this->ensureExists();

        $path = $this->path();
        $content = (string) File::get($path);
        $newline = str_contains($content, "\r\n") ? "\r\n" : "\n";

        foreach ($values as $key => $value) {
            $line = $key.'='.$this->encodeValue($value);
            $pattern = '/^[ \t]*'.preg_quote($key, '/').'[ \t]*=.*$/m';

            if (preg_match($pattern, $content)) {
                $content = preg_replace_callback($pattern, fn () => $line, $content, 1);
            } else {
                if ($content !== '' && ! str_ends_with($content, "\n") && ! str_ends_with($content, "\r")) {
                    $content .= $newline;
                }
                $content .= $line.$newline;
            }
        }

        $this->writeAtomically($path, $content);
    }

    public function set(string $key, ?string $value): void
    {
        $this->setMany([$key => $value]);
    }

    /**
     * Generate and persist an application key when the environment lacks one.
     * Returns the new key, or null when a key already exists.
     */
    public function ensureAppKey(): ?string
    {
        if ($this->hasNonEmpty('APP_KEY')) {
            return null;
        }

        $this->ensureExists();

        $cipher = config('app.cipher', 'AES-256-CBC');
        $key = 'base64:'.base64_encode(Encrypter::generateKey($cipher));

        $this->set('APP_KEY', $key);

        return $key;
    }

    public function encodeValue(?string $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        $escaped = str_replace(
            ['\\', '"', '$', "\n", "\r", "\t", "\v", "\f"],
            ['\\\\', '\\"', '\\$', '\\n', '\\r', '\\t', '\\v', '\\f'],
            $value
        );

        return '"'.$escaped.'"';
    }

    private function writeAtomically(string $path, string $content): void
    {
        $directory = dirname($path);

        if (! File::isDirectory($directory)) {
            File::makeDirectory($directory, 0755, true);
        }

        $temp = @tempnam($directory, '.env.tmp-');
        if ($temp === false) {
            throw new RuntimeException('Unable to create a temporary environment file.');
        }

        try {
            if (@file_put_contents($temp, $content, LOCK_EX) === false) {
                throw new RuntimeException('Unable to write the environment file.');
            }

            if (File::exists($path)) {
                $permissions = @fileperms($path);
                if ($permissions !== false) {
                    @chmod($temp, $permissions & 0777);
                }
            }

            if (! @rename($temp, $path)) {
                // Windows can refuse to replace an existing file via rename().
                if (File::exists($path) && @unlink($path) && @rename($temp, $path)) {
                    return;
                }

                throw new RuntimeException('Unable to replace the environment file.');
            }
        } finally {
            if (File::exists($temp)) {
                @unlink($temp);
            }
        }
    }
}
